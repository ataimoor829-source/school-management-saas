<?php

namespace App\Services\WhatsApp;

use App\Enums\AttendanceStatus;
use App\Enums\ChallanStatus;
use App\Enums\MessageStatus;
use App\Enums\MessageType;
use App\Models\FeeChallan;
use App\Models\FeePayment;
use App\Models\MessageTemplate;
use App\Models\StudentAttendance;
use App\Models\WhatsappMessage;
use App\Support\Fmt;
use App\Support\Money;
use App\Support\Phone;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Zero-cost WhatsApp: renders bilingual templates and builds wa.me deep links.
 * Nothing is sent by the server; the clerk opens each link (or copies the text)
 * and confirms. The `whatsapp_messages` table is the daily dispatch queue/log.
 */
class WhatsAppMessenger
{
    public function __construct(private readonly TenantContext $tenant) {}

    public static function link(string $phone, string $text): string
    {
        return 'https://wa.me/'.Phone::normalize($phone).'?text='.rawurlencode($text);
    }

    public function feeReminderText(FeeChallan $challan, string $locale): string
    {
        $challan->loadMissing(['family.activeStudents']);

        return $this->render(MessageType::FeeReminder, $locale, [
            'father_name' => $challan->family->father_name,
            'student_names' => $challan->family->activeStudents->pluck('name')->join($locale === 'ur' ? '، ' : ', '),
            'amount' => Money::pkr($challan->balance),
            'due_date' => Fmt::date($challan->due_date),
            'month' => Fmt::month($challan->billing_month ?? $challan->issue_date, $locale),
            'challan_no' => $challan->challan_no,
        ]);
    }

    public function receiptText(FeePayment $payment, string $locale): string
    {
        $payment->loadMissing('family');

        return $this->render(MessageType::PaymentReceipt, $locale, [
            'father_name' => $payment->family->father_name,
            'amount' => Money::pkr($payment->amount),
            'receipt_no' => $payment->receipt_no,
            'date' => Fmt::date($payment->paid_on),
            'balance' => Money::pkr(max(0, $payment->family->netBalance())),
        ]);
    }

    public function absenceText(StudentAttendance $attendance, string $locale): string
    {
        $attendance->loadMissing(['student.family', 'student.schoolClass', 'student.section']);
        $student = $attendance->student;

        return $this->render(MessageType::AbsenceAlert, $locale, [
            'father_name' => $student->family->father_name,
            'student_name' => $student->name,
            'class' => trim(($student->schoolClass?->name ?? '').' '.($student->section?->name ?? '')),
            'date' => Fmt::date($attendance->date),
        ]);
    }

    /**
     * Queue a reminder for every open challan with a balance (optionally overdue only
     * or one billing month). Families already queued today for that challan are skipped.
     */
    public function queueFeeReminders(CarbonInterface $date, bool $overdueOnly = false, ?CarbonInterface $month = null): int
    {
        $challans = FeeChallan::query()
            ->open()
            ->where('balance', '>', 0)
            ->when($overdueOnly, fn ($q) => $q->where('status', ChallanStatus::Overdue))
            ->when($month, fn ($q) => $q->forMonth($month))
            ->whereDoesntHave('family', fn ($q) => $q->where('is_active', false))
            ->with(['family.activeStudents'])
            ->get();

        return $this->queueMany($date, MessageType::FeeReminder, $challans, fn (FeeChallan $c) => [
            'recipient' => $c->family,
            'family_id' => $c->family_id,
            'student_id' => $c->student_id,
            'text' => fn (string $locale) => $this->feeReminderText($c, $locale),
        ]);
    }

    /** Queue an alert for each student marked absent on a date who hasn't been alerted. */
    public function queueAbsenceAlerts(CarbonInterface $date): int
    {
        $absences = StudentAttendance::query()
            ->whereDate('date', $date)
            ->where('status', AttendanceStatus::Absent)
            ->whereNull('alert_sent_at')
            ->with(['student.family', 'student.schoolClass', 'student.section'])
            ->get();

        return $this->queueMany($date, MessageType::AbsenceAlert, $absences, fn (StudentAttendance $a) => [
            'recipient' => $a->student->family,
            'family_id' => $a->student->family_id,
            'student_id' => $a->student_id,
            'text' => fn (string $locale) => $this->absenceText($a, $locale),
        ]);
    }

    /** Log a receipt message (used when the clerk sends it from the receipt screen). */
    public function logReceipt(FeePayment $payment, string $locale, ?int $userId): WhatsappMessage
    {
        $payment->loadMissing('family');

        $message = $this->makeMessage(now(), MessageType::PaymentReceipt, $payment, [
            'recipient' => $payment->family,
            'family_id' => $payment->family_id,
            'student_id' => null,
            'text' => fn (string $l) => $this->receiptText($payment, $l),
        ], $locale);

        $message->forceFill(['status' => MessageStatus::Opened, 'opened_at' => now(), 'handled_by' => $userId])->save();

        return $message;
    }

    /** Record what the clerk did with a queued message and stamp the source record. */
    public function mark(WhatsappMessage $message, MessageStatus $status, ?int $userId): WhatsappMessage
    {
        $message->status = $status;
        $message->handled_by = $userId;

        if ($status === MessageStatus::Opened) {
            $message->opened_at ??= now();
        }

        if ($status === MessageStatus::Sent) {
            $message->opened_at ??= now();
            $message->sent_at = now();

            $column = match ($message->type) {
                MessageType::FeeReminder => 'reminder_sent_at',
                MessageType::AbsenceAlert => 'alert_sent_at',
                MessageType::PaymentReceipt => 'receipt_sent_at',
                default => null,
            };

            if ($column && $message->loadMissing('related')->related) {
                $message->related->forceFill([$column => now()])->save();
            }
        }

        $message->save();

        return $message;
    }

    /**
     * Skip pending fee reminders whose challan no longer needs paying (paid,
     * carried into a newer challan, or cancelled), so the clerk never sends a
     * parent an old amount. Returns how many were skipped.
     */
    public function skipStaleReminders(): int
    {
        $stale = WhatsappMessage::query()
            ->where('type', MessageType::FeeReminder)
            ->whereIn('status', [MessageStatus::Queued, MessageStatus::Opened])
            ->where('related_type', (new FeeChallan)->getMorphClass())
            ->whereNotIn('related_id', FeeChallan::query()->open()->where('balance', '>', 0)->select('id'))
            ->pluck('id');

        if ($stale->isNotEmpty()) {
            WhatsappMessage::query()->whereKey($stale)->update(['status' => MessageStatus::Skipped, 'updated_at' => now()]);
        }

        return $stale->count();
    }

    // ------------------------------------------------------------------ helpers

    private function queueMany(CarbonInterface $date, MessageType $type, iterable $records, \Closure $describe): int
    {
        $created = 0;

        foreach ($records as $record) {
            $already = WhatsappMessage::query()
                ->whereDate('queue_date', $date)
                ->where('type', $type)
                ->where('related_type', $record->getMorphClass())
                ->where('related_id', $record->getKey())
                ->exists();

            if ($already) {
                continue;
            }

            $info = $describe($record);

            if (! Phone::isValidMobile($info['recipient']->primary_whatsapp_number)) {
                continue;
            }

            $this->makeMessage($date, $type, $record, $info, $info['recipient']->preferred_language ?: 'ur');
            $created++;
        }

        return $created;
    }

    private function makeMessage(CarbonInterface $date, MessageType $type, Model $related, array $info, string $locale): WhatsappMessage
    {
        $message = new WhatsappMessage([
            'type' => $type,
            'queue_date' => $date->toDateString(),
            'recipient_phone' => $info['recipient']->primary_whatsapp_number,
            'recipient_name' => $info['recipient']->father_name,
            'family_id' => $info['family_id'],
            'student_id' => $info['student_id'],
            'locale' => $locale,
            'body' => ($info['text'])($locale),
            'status' => MessageStatus::Queued,
        ]);
        $message->related()->associate($related);
        $message->save();

        return $message;
    }

    private function render(MessageType $type, string $locale, array $values): string
    {
        $school = $this->tenant->schoolOrFail();
        $values['school_name'] = $locale === 'ur' && $school->name_ur ? $school->name_ur : $school->name;

        $template = MessageTemplate::resolve($type, $locale) ?? MessageTemplate::resolve($type, 'en');

        return $template?->render($values) ?? implode(' ', $values);
    }
}
