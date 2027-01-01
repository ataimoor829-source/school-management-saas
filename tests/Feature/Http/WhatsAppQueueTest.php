<?php

namespace Tests\Feature\Http;

use App\Enums\MessageStatus;
use App\Enums\UserRole;
use App\Models\AttendanceSession;
use App\Models\Family;
use App\Models\Section;
use App\Models\StudentAttendance;
use App\Models\WhatsappMessage;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\ActsAsSchoolUser;
use Tests\Concerns\BuildsFeeSetup;
use Tests\TestCase;

class WhatsAppQueueTest extends TestCase
{
    use ActsAsSchoolUser, BuildsFeeSetup, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->setUpFeeSchool();
        $this->actingAsRole(UserRole::Clerk);
    }

    private function familyWithChallan(array $attributes = []): Family
    {
        $family = Family::factory()->create($attributes);
        $this->student($family, $this->class5);
        $this->challans()->generateForFamily($family, $this->monthOptions('2026-10-01'));

        return $family;
    }

    public function test_building_fee_reminders_queues_each_family_once_with_a_deep_link(): void
    {
        $urdu = $this->familyWithChallan(['preferred_language' => 'ur', 'primary_whatsapp_number' => '923001234567']);
        $this->familyWithChallan(['preferred_language' => 'en']);
        $this->familyWithChallan(['primary_whatsapp_number' => '924235123456']); // landline: cannot receive WhatsApp

        $this->post($this->url('fees/whatsapp/queue'), ['kind' => 'fee_reminders'])
            ->assertRedirect($this->url('fees/whatsapp?date=2026-10-01'))
            ->assertSessionHas('success', '2 message(s) added to the queue.');

        // Building again the same day adds nothing.
        $this->post($this->url('fees/whatsapp/queue'), ['kind' => 'fee_reminders'])
            ->assertSessionHas('success', 'Nothing new to add: everyone is already queued.');
        $this->assertSame(2, WhatsappMessage::query()->count());

        $message = WhatsappMessage::query()->where('family_id', $urdu->id)->sole();
        $this->assertSame('ur', $message->locale);
        $this->assertStringStartsWith('https://wa.me/923001234567?text=', $message->deepLink());
        $this->assertStringContainsString('3,000', urldecode($message->deepLink()));

        $this->get($this->url('fees/whatsapp'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('whatsapp/index')
                ->has('messages.data', 2)
                ->where('counts.queued', 2)
                ->where('messages.data.0.link', fn ($link) => str_starts_with($link, 'https://wa.me/')));
    }

    public function test_overdue_only_skips_challans_that_are_not_yet_due(): void
    {
        $this->familyWithChallan();

        $this->post($this->url('fees/whatsapp/queue'), ['kind' => 'overdue_reminders'])->assertRedirect();
        $this->assertSame(0, WhatsappMessage::query()->count());
    }

    public function test_absence_alerts_are_queued_for_absent_students(): void
    {
        $family = Family::factory()->create();
        $section = Section::factory()->create(['school_class_id' => $this->class5->id]);
        $absent = $this->student($family, $this->class5, ['section_id' => $section->id, 'name' => 'Zainab']);
        $present = $this->student(Family::factory()->create(), $this->class5, ['section_id' => $section->id]);

        $session = AttendanceSession::query()->create(['section_id' => $section->id, 'date' => '2026-10-01']);
        foreach ([[$absent, 'absent'], [$present, 'present']] as [$student, $status]) {
            StudentAttendance::query()->create([
                'attendance_session_id' => $session->id, 'student_id' => $student->id, 'date' => '2026-10-01', 'status' => $status,
            ]);
        }

        $this->post($this->url('fees/whatsapp/queue'), ['kind' => 'absence_alerts'])->assertSessionHas('success', '1 message(s) added to the queue.');

        $message = WhatsappMessage::query()->sole();
        $this->assertSame($absent->id, $message->student_id);
        $this->assertStringContainsString('Zainab', $message->body);
    }

    public function test_marking_a_message_sent_moves_it_out_of_the_pending_list(): void
    {
        $family = $this->familyWithChallan();
        $this->post($this->url('fees/whatsapp/queue'), ['kind' => 'fee_reminders']);
        $message = WhatsappMessage::query()->sole();

        $this->patch($this->url("fees/whatsapp/{$message->id}"), ['status' => 'opened'])->assertRedirect();
        $this->assertSame(MessageStatus::Opened, $message->fresh()->status);

        $this->patch($this->url("fees/whatsapp/{$message->id}"), ['status' => 'sent'])->assertRedirect();
        $this->assertSame(MessageStatus::Sent, $message->fresh()->status);
        $this->assertNotNull($family->challans()->first()->reminder_sent_at);

        $this->get($this->url('fees/whatsapp'))->assertInertia(fn (Assert $page) => $page->has('messages.data', 0)->where('counts.sent', 1));
        $this->get($this->url('fees/whatsapp?status=sent'))->assertInertia(fn (Assert $page) => $page->has('messages.data', 1));

        $this->patch($this->url("fees/whatsapp/{$message->id}"), ['status' => 'failed'])->assertSessionHasErrors('status');
    }

    public function test_the_queue_for_another_day_is_separate(): void
    {
        $this->familyWithChallan();
        $this->post($this->url('fees/whatsapp/queue'), ['kind' => 'fee_reminders']);

        $this->travelTo(CarbonImmutable::parse('2026-10-02 09:00'));
        $this->get($this->url('fees/whatsapp'))->assertInertia(fn (Assert $page) => $page->where('filters.date', '2026-10-02')->has('messages.data', 0));
        $this->get($this->url('fees/whatsapp?date=2026-10-01'))->assertInertia(fn (Assert $page) => $page->has('messages.data', 1));
    }

    public function test_reminders_are_skipped_once_the_challan_is_paid_or_carried_forward(): void
    {
        $paid = $this->familyWithChallan();
        $carried = $this->familyWithChallan();
        $this->post($this->url('fees/whatsapp/queue'), ['kind' => 'fee_reminders']);
        $this->assertSame(2, WhatsappMessage::query()->where('status', 'queued')->count());

        $this->payments()->collect($paid, 3000);
        $this->challans()->generateForFamily($carried, $this->monthOptions('2026-11-01', '2026-10-01'));

        $this->get($this->url('fees/whatsapp'))->assertInertia(fn (Assert $page) => $page->has('messages.data', 0)->where('counts.skipped', 2));

        // Rebuilding queues the new November challan with the right amount.
        $this->post($this->url('fees/whatsapp/queue'), ['kind' => 'fee_reminders'])->assertSessionHas('success', '1 message(s) added to the queue.');
        $fresh = WhatsappMessage::query()->where('status', 'queued')->sole();
        $this->assertSame($carried->challans()->open()->sole()->id, $fresh->related_id);
    }
}
