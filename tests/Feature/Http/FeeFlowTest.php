<?php

namespace Tests\Feature\Http;

use App\Enums\ChallanStatus;
use App\Enums\PaymentMethod;
use App\Enums\UserRole;
use App\Models\ChallanBatch;
use App\Models\Family;
use App\Models\FeeChallan;
use App\Models\FeePayment;
use App\Models\School;
use App\Models\WhatsappMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\ActsAsSchoolUser;
use Tests\Concerns\BuildsFeeSetup;
use Tests\TestCase;

class FeeFlowTest extends TestCase
{
    use ActsAsSchoolUser, BuildsFeeSetup, RefreshDatabase;

    private Family $siblings;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->setUpFeeSchool(['name' => 'Al-Noor Grammar School', 'name_ur' => 'النور گرامر اسکول']);

        $this->siblings = $this->family();
        $this->student($this->siblings, $this->class5, ['name' => 'Ayesha']);
        $this->student($this->siblings, $this->class2, ['name' => 'Bilal']);
    }

    /** Class 5 PKR 3,000 + Class 2 PKR 2,000 - 10% sibling discount (200) = 4,800. */
    private function generateOctober(): FeeChallan
    {
        $this->post($this->url('fees/generate'), [
            'month' => '2026-10',
            'issue_date' => '2026-10-01',
            'due_date' => '2026-10-10',
        ])->assertRedirect();

        return FeeChallan::query()->where('family_id', $this->siblings->id)->firstOrFail();
    }

    public function test_generate_screen_shows_defaults_and_classes(): void
    {
        $this->actingAsRole(UserRole::Clerk)->get($this->url('fees/generate'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('fees/generate')
                ->where('defaults.month', '2026-10')
                ->where('defaults.due_date', '2026-10-10')
                ->where('month_status.families', 1)
                ->has('classes', 2));
    }

    public function test_generating_challans_creates_a_batch_and_one_family_challan(): void
    {
        $this->actingAsRole(UserRole::Clerk);
        $challan = $this->generateOctober();

        $batch = ChallanBatch::query()->sole();
        $this->assertSame('completed', $batch->status);
        $this->assertSame(1, $batch->generated_count);
        $this->assertSame(4800, $challan->total_amount);

        $this->get($this->url("fees/batches/{$batch->id}"))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('fees/batch')->where('batch.generated_count', 1)->where('batch.total_amount', 4800));

        // Running it again for the same month creates nothing new.
        $this->generateOctober();
        $this->assertSame(1, FeeChallan::query()->count());
    }

    public function test_generate_validates_dates(): void
    {
        $this->actingAsRole(UserRole::Clerk)
            ->post($this->url('fees/generate'), ['month' => '10-2026', 'issue_date' => '2026-10-05', 'due_date' => '2026-10-01'])
            ->assertSessionHasErrors(['month', 'due_date']);
    }

    public function test_lookup_finds_the_family_with_open_challans(): void
    {
        $this->actingAsRole(UserRole::Clerk);
        $challan = $this->generateOctober();

        $this->getJson($this->url('fees/lookup?q=Bilal'))->assertOk()
            ->assertJsonPath('data.0.id', $this->siblings->id)
            ->assertJsonPath('data.0.outstanding', 4800)
            ->assertJsonPath('data.0.open_challans.0.challan_no', $challan->challan_no)
            ->assertJsonCount(2, 'data.0.children');
    }

    public function test_partial_payment_redirects_to_the_receipt_and_is_idempotent(): void
    {
        $this->actingAsRole(UserRole::Clerk);
        $challan = $this->generateOctober();
        $uuid = (string) Str::uuid();

        $payload = [
            'family_id' => $this->siblings->id,
            'challan_id' => $challan->id,
            'amount' => 3000,
            'method' => 'cash',
            'paid_on' => '2026-10-01',
            'client_uuid' => $uuid,
        ];

        $response = $this->post($this->url('fees/payments'), $payload);
        $payment = FeePayment::query()->sole();
        $response->assertRedirect($this->url("fees/payments/{$payment->id}"));

        // A double-click / resubmission with the same uuid does not charge twice.
        $this->post($this->url('fees/payments'), $payload)->assertRedirect($this->url("fees/payments/{$payment->id}"));
        $this->assertSame(1, FeePayment::query()->count());

        $challan->refresh();
        $this->assertSame(ChallanStatus::Partial, $challan->status);
        $this->assertSame(1800, $challan->balance);

        $this->get($this->url("fees/payments/{$payment->id}"))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('fees/payments/show')
                ->where('payment.amount', 3000)
                ->where('balance.outstanding', 1800)
                ->where('whatsapp.en', fn ($link) => str_contains($link, 'wa.me/'.$this->siblings->primary_whatsapp_number)));
    }

    public function test_non_cash_payment_requires_a_reference_and_future_dates_are_refused(): void
    {
        $this->actingAsRole(UserRole::Clerk);
        $this->generateOctober();

        $this->post($this->url('fees/payments'), [
            'family_id' => $this->siblings->id,
            'amount' => 1000,
            'method' => 'jazzcash',
            'paid_on' => '2026-10-02',
        ])->assertSessionHasErrors(['reference_no', 'paid_on']);
    }

    public function test_payment_cannot_be_recorded_for_another_schools_family(): void
    {
        $this->actingAsRole(UserRole::Clerk);
        $foreign = tenant()->runAs(School::factory()->create(), fn () => Family::factory()->create());

        $this->post($this->url('fees/payments'), [
            'family_id' => $foreign->id,
            'amount' => 1000,
            'method' => 'cash',
            'paid_on' => '2026-10-01',
        ])->assertSessionHasErrors('family_id');
        $this->assertSame(0, FeePayment::query()->count());
    }

    public function test_only_the_owner_can_void_a_receipt_and_a_reason_is_required(): void
    {
        $this->actingAsRole(UserRole::Clerk);
        $challan = $this->generateOctober();
        $payment = $this->payments()->collect($this->siblings, 4800);

        $this->post($this->url("fees/payments/{$payment->id}/void"), ['reason' => 'Entered twice'])->assertForbidden();

        $this->actingAsRole(UserRole::Owner);
        $this->post($this->url("fees/payments/{$payment->id}/void"), ['reason' => 'no'])->assertSessionHasErrors('reason');
        $this->post($this->url("fees/payments/{$payment->id}/void"), ['reason' => 'Entered twice'])->assertSessionHas('success');

        $this->assertNotNull($payment->fresh()->voided_at);
        $this->assertSame(4800, $challan->fresh()->balance);
    }

    public function test_owner_can_cancel_an_unpaid_challan_but_clerks_cannot(): void
    {
        $this->actingAsRole(UserRole::Clerk);
        $challan = $this->generateOctober();

        $this->post($this->url("fees/challans/{$challan->id}/cancel"), ['reason' => 'Wrong month'])->assertForbidden();

        $this->actingAsRole(UserRole::Owner)
            ->post($this->url("fees/challans/{$challan->id}/cancel"), ['reason' => 'Wrong month'])
            ->assertSessionHas('success');
        $this->assertSame(ChallanStatus::Cancelled, $challan->fresh()->status);
    }

    public function test_challan_list_filters_and_totals(): void
    {
        $this->actingAsRole(UserRole::Clerk);
        $this->generateOctober();

        $this->get($this->url('fees/challans?status=open&month=2026-10'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('fees/challans/index')
                ->has('challans.data', 1)
                ->where('summary.balance', 4800));

        $this->get($this->url('fees/challans?status=paid'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('challans.data', 0));
    }

    public function test_challan_page_groups_lines_and_offers_a_reminder(): void
    {
        $this->actingAsRole(UserRole::Clerk);
        $challan = $this->generateOctober();

        $this->get($this->url("fees/challans/{$challan->id}"))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('fees/challans/show')
                ->where('challan.total_amount', 4800)
                ->has('challan.items', 3)
                ->has('reminder.ur'));
    }

    public function test_a4_challan_prints_three_copies_with_amount_in_words(): void
    {
        $this->actingAsRole(UserRole::Clerk);
        $challan = $this->generateOctober();

        $this->get($this->url("fees/print/challans/{$challan->id}"))->assertOk()
            ->assertSeeInOrder(['BANK COPY', 'SCHOOL COPY', 'PARENT COPY'])
            ->assertSee($challan->challan_no)
            ->assertSee('Ayesha')
            ->assertSee('Bilal')
            ->assertSee('PKR 4,800')
            ->assertSee('Rupees Four Thousand Eight Hundred Only')
            ->assertSee('10/10/2026')
            ->assertSee('النور گرامر اسکول', false);

        $this->assertSame(1, $challan->fresh()->print_count);

        $batch = ChallanBatch::query()->sole();
        $this->get($this->url("fees/print/batches/{$batch->id}"))->assertOk()->assertSee($challan->challan_no);
    }

    public function test_thermal_receipt_prints_at_58_and_80_mm(): void
    {
        $this->actingAsRole(UserRole::Clerk);
        $this->generateOctober();
        $payment = $this->payments()->collect($this->siblings, 3000);

        $this->get($this->url("fees/print/receipts/{$payment->id}?width=58"))->assertOk()
            ->assertSee('size: 58mm auto', false)
            ->assertSee($payment->receipt_no)
            ->assertSee('PKR 3,000')
            ->assertSee('PKR 1,800');

        $this->get($this->url("fees/print/receipts/{$payment->id}"))->assertOk()->assertSee('size: 80mm auto', false);
    }

    public function test_daily_collection_totals_by_method(): void
    {
        $this->actingAsRole(UserRole::Clerk);
        $this->generateOctober();
        $this->payments()->collect($this->siblings, 1000);
        $this->payments()->collect($this->siblings, 500, PaymentMethod::Easypaisa, ['reference_no' => 'EP123']);

        $this->get($this->url('fees/payments?date=2026-10-01'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('fees/payments/index')
                ->has('payments', 2)
                ->where('totals.amount', 1500)
                ->where('totals.count', 2));
    }

    public function test_sending_a_receipt_on_whatsapp_is_logged(): void
    {
        $this->actingAsRole(UserRole::Clerk);
        $this->generateOctober();
        $payment = $this->payments()->collect($this->siblings, 1000);

        $this->post($this->url("fees/payments/{$payment->id}/whatsapp"), ['locale' => 'ur'])->assertRedirect();

        $this->assertNotNull($payment->fresh()->receipt_sent_at);
        $this->assertSame('ur', WhatsappMessage::query()->sole()->locale);
    }

    public function test_other_schools_challans_and_receipts_are_not_reachable(): void
    {
        $this->actingAsRole(UserRole::Owner);
        $other = School::factory()->create();
        $foreignChallan = tenant()->runAs($other, fn () => FeeChallan::query()->create([
            'family_id' => Family::factory()->create()->id,
            'challan_no' => 'CH-X', 'type' => 'ad_hoc', 'status' => 'unpaid',
            'issue_date' => '2026-10-01', 'due_date' => '2026-10-10',
        ]));

        $this->get($this->url("fees/challans/{$foreignChallan->id}"))->assertNotFound();
        $this->get($this->url("fees/print/challans/{$foreignChallan->id}"))->assertNotFound();
        $this->post($this->url("fees/challans/{$foreignChallan->id}/cancel"), ['reason' => 'Because'])->assertNotFound();
    }
}
