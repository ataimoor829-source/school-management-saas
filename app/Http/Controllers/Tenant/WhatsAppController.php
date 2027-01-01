<?php

namespace App\Http\Controllers\Tenant;

use App\Enums\MessageStatus;
use App\Enums\MessageType;
use App\Http\Controllers\Controller;
use App\Http\Resources\WhatsappMessageResource;
use App\Models\WhatsappMessage;
use App\Services\WhatsApp\WhatsAppMessenger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The clerk's daily WhatsApp dispatch queue (wa.me deep links, no paid API).
 */
class WhatsAppController extends Controller
{
    public function index(Request $request, WhatsAppMessenger $whatsapp): Response
    {
        $whatsapp->skipStaleReminders();

        $filters = $request->validate([
            'date' => ['nullable', 'date'],
            'type' => ['nullable', Rule::enum(MessageType::class)],
            'status' => ['nullable', Rule::in(['pending', ...array_column(MessageStatus::cases(), 'value')])],
        ]);
        $date = CarbonImmutable::parse($filters['date'] ?? now()->toDateString());
        $filters['date'] = $date->toDateString();
        $filters['status'] ??= 'pending';

        $base = WhatsappMessage::query()->whereDate('queue_date', $date)
            ->when($filters['type'] ?? null, fn (Builder $q, $t) => $q->where('type', $t));

        $counts = (clone $base)->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');

        $messages = (clone $base)
            ->when($filters['status'] === 'pending', fn (Builder $q) => $q->whereIn('status', [MessageStatus::Queued, MessageStatus::Opened]))
            ->when($filters['status'] !== 'pending', fn (Builder $q) => $q->where('status', $filters['status']))
            ->with(['family', 'student'])
            ->orderBy('status')->orderBy('id')
            ->paginate(50)->withQueryString();

        return Inertia::render('whatsapp/index', [
            'messages' => WhatsappMessageResource::collection($messages),
            'counts' => [
                'queued' => (int) ($counts['queued'] ?? 0),
                'opened' => (int) ($counts['opened'] ?? 0),
                'sent' => (int) ($counts['sent'] ?? 0),
                'skipped' => (int) ($counts['skipped'] ?? 0),
            ],
            'filters' => $filters,
        ]);
    }

    /** Build today's queue: fee reminders (all dues or overdue only) or absence alerts. */
    public function store(Request $request, WhatsAppMessenger $whatsapp): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(['fee_reminders', 'overdue_reminders', 'absence_alerts'])],
            'date' => ['nullable', 'date'],
        ]);
        $date = CarbonImmutable::parse($data['date'] ?? now()->toDateString());

        $whatsapp->skipStaleReminders();

        $count = match ($data['kind']) {
            'fee_reminders' => $whatsapp->queueFeeReminders($date),
            'overdue_reminders' => $whatsapp->queueFeeReminders($date, overdueOnly: true),
            'absence_alerts' => $whatsapp->queueAbsenceAlerts($date),
        };

        return redirect()->route('whatsapp.index', ['date' => $date->toDateString()])
            ->with('success', $count > 0 ? "{$count} message(s) added to the queue." : 'Nothing new to add: everyone is already queued.');
    }

    public function update(Request $request, WhatsappMessage $message, WhatsAppMessenger $whatsapp): RedirectResponse
    {
        $status = $request->validate([
            'status' => ['required', Rule::in([MessageStatus::Opened->value, MessageStatus::Sent->value, MessageStatus::Skipped->value, MessageStatus::Queued->value])],
        ])['status'];

        $whatsapp->mark($message, MessageStatus::from($status), $request->user()->id);

        return back();
    }
}
