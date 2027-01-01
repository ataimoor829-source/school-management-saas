<?php

namespace Tests\Feature\Fees;

use App\Enums\ChallanLineType;
use App\Enums\ChallanStatus;
use App\Enums\PaymentMethod;
use App\Models\CashEntry;
use App\Models\Family;
use App\Models\FeeChallan;
use App\Services\Fees\Data\ChallanLine;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\Concerns\BuildsFeeSetup;
use Tests\TestCase;

class PaymentServiceTest extends TestCase
{
    use BuildsFeeSetup, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFeeSchool();
    }

    public function test_partial_then_full_payment_updates_status_and_balance(): void
    {
        [$family, $challan] = $this->octoberChallan();

        $first = $this->payments()->collect($family, 1200);
        $challan->refresh();
        $this->assertSame(ChallanStatus::Partial, $challan->status);
        $this->assertSame(1200, $challan->paid_amount);
        $this->assertSame(1800, $challan->balance);
        $this->assertSame('RC-26-000001', $first->receipt_no);

        $this->payments()->collect($family, 1800);
        $challan->refresh();
        $this->assertSame(ChallanStatus::Paid, $challan->status);
        $this->assertSame(0, $challan->balance);
        $this->assertNotNull($challan->paid_at);
    }

    public function test_overpayment_becomes_advance_and_is_applied_to_next_challan(): void
    {
        [$family] = $this->octoberChallan();

        $payment = $this->payments()->collect($family, 4000);
        $this->assertSame(3000, $payment->allocated_amount);
        $this->assertSame(1000, $payment->unallocated_amount);
        $this->assertSame(-1000, $family->netBalance());

        $this->travelTo(CarbonImmutable::parse('2026-11-01'));
        $nov = $this->challans()->generateForFamily($family, $this->monthOptions('2026-11-01'))->sole();

        $this->assertSame(1000, $nov->paid_amount);
        $this->assertSame(2000, $nov->balance);
        $this->assertSame(ChallanStatus::Partial, $nov->status);
        $this->assertSame(0, $payment->refresh()->unallocated_amount);
        $this->assertSame(2, $payment->allocations()->count());
    }

    public function test_payment_goes_to_chosen_challan_first_then_oldest(): void
    {
        [$family, $monthly] = $this->octoberChallan();
        $adHoc = $this->challans()->createAdHoc(
            $family,
            [new ChallanLine(ChallanLineType::Charge, 'Study trip to Lahore Museum', 800)],
            CarbonImmutable::parse('2026-10-20'),
        );

        $this->payments()->collect($family, 1000, attributes: ['challan_id' => $adHoc->id]);

        $this->assertSame(ChallanStatus::Paid, $adHoc->refresh()->status);
        $this->assertSame(200, $monthly->refresh()->paid_amount);
    }

    public function test_offline_sync_with_same_client_uuid_is_stored_once(): void
    {
        [$family] = $this->octoberChallan();
        $uuid = (string) Str::uuid();

        $a = $this->payments()->collect($family, 1000, attributes: ['client_uuid' => $uuid]);
        $b = $this->payments()->collect($family, 1000, attributes: ['client_uuid' => $uuid]);

        $this->assertSame($a->id, $b->id);
        $this->assertSame(2000, $family->outstandingBalance());
    }

    public function test_only_cash_posts_to_the_cash_register(): void
    {
        [$family] = $this->octoberChallan();

        $cash = $this->payments()->collect($family, 1000, PaymentMethod::Cash);
        $this->payments()->collect($family, 1000, PaymentMethod::JazzCash, ['reference_no' => 'JC12345678']);

        $this->assertSame(1, CashEntry::count());
        $this->assertSame($cash->id, CashEntry::sole()->fee_payment_id);
        $this->assertSame(1000, CashEntry::sole()->amount);
    }

    public function test_void_reverses_allocation_and_cash_entry(): void
    {
        [$family, $challan] = $this->octoberChallan();
        $payment = $this->payments()->collect($family, 3000);

        $this->payments()->void($payment, 'Cheque bounced');

        $challan->refresh();
        $this->assertSame(0, $challan->paid_amount);
        $this->assertSame(3000, $challan->balance);
        $this->assertSame(ChallanStatus::Unpaid, $challan->status);
        $this->assertNotNull(CashEntry::sole()->voided_at);
        $this->assertDatabaseHas('activity_logs', ['event' => 'payment.voided']);

        $this->expectException(RuntimeException::class);
        $this->payments()->void($payment->refresh(), 'again');
    }

    public function test_voiding_a_payment_on_a_carried_challan_adjusts_the_current_challan(): void
    {
        [$family, $oct] = $this->octoberChallan();
        $payment = $this->payments()->collect($family, 1000);

        $this->travelTo(CarbonImmutable::parse('2026-11-01'));
        $nov = $this->challans()->generateForFamily($family, $this->monthOptions('2026-11-01'))->sole();
        $before = $nov->total_amount;   // 3,000 + 2,000 arrears + 440 late fee

        $this->payments()->void($payment, 'Entered against wrong family');

        $nov->refresh();
        $oct->refresh();
        $this->assertSame($before + 1000, $nov->total_amount);
        $this->assertSame($before + 1000, $nov->balance);
        $this->assertSame(3000, $oct->carried_forward_amount);
        $this->assertSame(0, $oct->paid_amount);
        $this->assertSame(1, $nov->items()->where('line_type', ChallanLineType::Adjustment)->count());
        $this->assertSame($nov->total_amount, (int) $nov->items()->sum('amount'));
        $this->assertSame((int) FeeChallan::open()->sum('balance'), $family->outstandingBalance());
    }

    public function test_amount_must_be_positive(): void
    {
        [$family] = $this->octoberChallan();

        $this->expectException(ValidationException::class);
        $this->payments()->collect($family, 0);
    }

    /** @return array{0: Family, 1: FeeChallan} */
    private function octoberChallan(): array
    {
        $family = $this->family();
        $this->student($family, $this->class5);

        return [$family, $this->challans()->generateForFamily($family, $this->monthOptions('2026-10-01'))->sole()];
    }
}
