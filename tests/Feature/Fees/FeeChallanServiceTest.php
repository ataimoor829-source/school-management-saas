<?php

namespace Tests\Feature\Fees;

use App\Enums\ChallanLineType;
use App\Enums\ChallanStatus;
use App\Enums\FeeFrequency;
use App\Models\ChallanBatch;
use App\Models\FeeChallan;
use App\Models\FeeConcession;
use App\Models\FeeHead;
use App\Models\StudentFeeItem;
use App\Models\TransportRoute;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\Concerns\BuildsFeeSetup;
use Tests\TestCase;

class FeeChallanServiceTest extends TestCase
{
    use BuildsFeeSetup, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFeeSchool();
    }

    public function test_family_challan_combines_siblings_with_sibling_discount(): void
    {
        $family = $this->family();
        $this->student($family, $this->class5);   // eldest: full fee
        $younger = $this->student($family, $this->class2);

        $challan = $this->challans()->generateForFamily($family, $this->monthOptions('2026-10-01'))->sole();

        $this->assertSame(5000, $challan->current_charges);
        $this->assertSame(200, $challan->discount_amount);          // 10% of 2,000 for the 2nd child
        $this->assertSame(4800, $challan->total_amount);
        $this->assertSame(4800, $challan->balance);
        $this->assertSame(ChallanStatus::Unpaid, $challan->status);
        $this->assertSame('2026-10-10', $challan->due_date->toDateString());

        $discount = $challan->items()->where('line_type', ChallanLineType::Discount)->sole();
        $this->assertSame($younger->id, $discount->student_id);
        $this->assertSame(-200, $discount->amount);
    }

    public function test_generating_the_same_month_twice_is_skipped(): void
    {
        $family = $this->family();
        $this->student($family, $this->class5);

        $this->assertCount(1, $this->challans()->generateForFamily($family, $this->monthOptions('2026-10-01')));
        $this->assertCount(0, $this->challans()->generateForFamily($family, $this->monthOptions('2026-10-01')));
        $this->assertSame(1, FeeChallan::count());
    }

    public function test_override_transport_annual_one_time_and_student_items(): void
    {
        $this->heads['ANNUAL'] = FeeHead::factory()->code('ANNUAL', FeeFrequency::Annual, months: [10])->create();
        $this->heads['ADMISSION'] = FeeHead::factory()->code('ADMISSION', FeeFrequency::OneTime)->create();
        $this->heads['TRANSPORT'] = FeeHead::factory()->code('TRANSPORT')->create();
        $this->heads['LAB'] = FeeHead::factory()->code('LAB')->create();
        $this->structure($this->class5, 'ANNUAL', 3000);
        $this->structure($this->class5, 'ADMISSION', 5000);

        $route = TransportRoute::factory()->create(['monthly_fee' => 2500]);
        $family = $this->family();
        $old = $this->student($family, $this->class5, ['tuition_fee_override' => 1500, 'transport_route_id' => $route->id]);
        $new = $this->student($this->family(), $this->class5, ['admission_date' => '2026-10-03']);
        StudentFeeItem::create(['student_id' => $old->id, 'fee_head_id' => $this->heads['LAB']->id, 'amount' => 400]);

        $oct = $this->challans()->generateForFamily($family, $this->monthOptions('2026-10-01'))->sole();
        // 1,500 negotiated tuition + 3,000 annual (October) + 2,500 transport + 400 lab. No admission fee (old student).
        $this->assertSame(7400, $oct->current_charges);

        $newChallan = $this->challans()->generateForFamily($new->family, $this->monthOptions('2026-10-01'))->sole();
        $this->assertSame(3000 + 3000 + 5000, $newChallan->current_charges);

        // November: annual not due again, admission never billed twice.
        $this->travelTo(CarbonImmutable::parse('2026-11-01'));
        $nov = $this->challans()->generateForFamily($new->family, $this->monthOptions('2026-11-01'))->sole();
        $this->assertSame(3000, $nov->current_charges);
    }

    public function test_unpaid_balance_carries_forward_with_late_fee(): void
    {
        $family = $this->family();
        $this->student($family, $this->class5);
        $oct = $this->challans()->generateForFamily($family, $this->monthOptions('2026-10-01'))->sole();
        $this->payments()->collect($family, 1000);

        $this->travelTo(CarbonImmutable::parse('2026-11-01 09:00'));
        $nov = $this->challans()->generateForFamily($family, $this->monthOptions('2026-11-01'))->sole();
        $oct->refresh();

        $this->assertSame(ChallanStatus::CarriedForward, $oct->status);
        $this->assertSame(0, $oct->balance);
        $this->assertSame(2000, $oct->carried_forward_amount);
        $this->assertSame($nov->id, $oct->carried_forward_to_id);

        // 22 days late (10 Oct -> 1 Nov) x PKR 20 = 440, under the 500 cap.
        $this->assertSame(2000, $nov->arrears_amount);
        $this->assertSame(440, $nov->late_fee_amount);
        $this->assertSame(3000 + 2000 + 440, $nov->total_amount);
        $this->assertSame(1, FeeChallan::open()->count(), 'a family has exactly one open challan');
        $this->assertSame(5440, $family->outstandingBalance());
    }

    public function test_late_fee_is_capped_and_not_charged_on_opening_balances(): void
    {
        $family = $this->family();
        $this->student($family, $this->class5);
        $this->challans()->createOpeningBalance($family, 8000, CarbonImmutable::parse('2026-09-01'));

        $oct = $this->challans()->generateForFamily($family, $this->monthOptions('2026-10-01'))->sole();
        $this->assertSame(8000, $oct->arrears_amount);
        $this->assertSame(0, $oct->late_fee_amount);

        $this->travelTo(CarbonImmutable::parse('2026-12-01'));
        $this->challans()->markOverdue();
        $dec = $this->challans()->generateForFamily($family, $this->monthOptions('2026-12-01'))->sole();
        // Oct challan was 52 days late: 52 x 20 = 1,040, capped at 500.
        $this->assertSame(500, $dec->late_fee_amount);
    }

    public function test_concession_replaces_sibling_discount_and_family_fixed_concession_applies(): void
    {
        $family = $this->family();
        $this->student($family, $this->class5);
        $younger = $this->student($family, $this->class2);
        FeeConcession::create([
            'student_id' => $younger->id, 'reason' => 'staff_child', 'discount_type' => 'percentage',
            'value' => 50, 'valid_from' => '2026-04-01',
        ]);
        FeeConcession::create([
            'family_id' => $family->id, 'reason' => 'need', 'discount_type' => 'fixed',
            'value' => 300, 'valid_from' => '2026-04-01', 'replaces_sibling_discount' => false,
        ]);

        $challan = $this->challans()->generateForFamily($family, $this->monthOptions('2026-10-01'))->sole();

        // Eldest: 300 fixed. Younger: 50% of 2,000 = 1,000 + 300 fixed; no 10% sibling discount.
        $this->assertSame(1600, $challan->discount_amount);
        $this->assertSame(0, $challan->items()->where('description', 'like', 'Sibling%')->count());
    }

    public function test_discount_never_exceeds_the_charge(): void
    {
        $family = $this->family();
        $student = $this->student($family, $this->class2);
        FeeConcession::create(['student_id' => $student->id, 'reason' => 'orphan', 'discount_type' => 'percentage', 'value' => 100, 'valid_from' => '2026-04-01']);
        FeeConcession::create(['student_id' => $student->id, 'reason' => 'other', 'discount_type' => 'fixed', 'value' => 700, 'valid_from' => '2026-04-01']);

        $challan = $this->challans()->generateForFamily($family, $this->monthOptions('2026-10-01'))->sole();

        $this->assertSame(2000, $challan->discount_amount);
        $this->assertSame(0, $challan->total_amount);
        $this->assertSame(ChallanStatus::Paid, $challan->status);
    }

    public function test_cancel_reopens_carried_challans_and_allows_regeneration(): void
    {
        $family = $this->family();
        $this->student($family, $this->class5);
        $oct = $this->challans()->generateForFamily($family, $this->monthOptions('2026-10-01'))->sole();

        $this->travelTo(CarbonImmutable::parse('2026-11-01'));
        $nov = $this->challans()->generateForFamily($family, $this->monthOptions('2026-11-01'))->sole();
        $this->challans()->cancel($nov, 'Wrong month');

        $oct->refresh();
        $this->assertSame(ChallanStatus::Overdue, $oct->status);
        $this->assertSame(3000, $oct->balance);
        $this->assertNull($oct->carried_forward_to_id);
        $this->assertSame(ChallanStatus::Cancelled, $nov->refresh()->status);
        $this->assertDatabaseHas('activity_logs', ['event' => 'challan.cancelled']);

        $this->assertCount(1, $this->challans()->generateForFamily($family, $this->monthOptions('2026-11-01')));
    }

    public function test_cancel_is_refused_when_money_was_received_or_challan_was_carried(): void
    {
        $family = $this->family();
        $this->student($family, $this->class5);
        $oct = $this->challans()->generateForFamily($family, $this->monthOptions('2026-10-01'))->sole();
        $this->payments()->collect($family, 500);

        try {
            $this->challans()->cancel($oct, 'test');
            $this->fail('Cancelled a challan with payments');
        } catch (RuntimeException) {
        }

        $this->travelTo(CarbonImmutable::parse('2026-11-01'));
        $this->challans()->generateForFamily($family, $this->monthOptions('2026-11-01'));

        $this->expectException(RuntimeException::class);
        $this->challans()->cancel($oct->refresh(), 'test');
    }

    public function test_mark_overdue_flags_open_challans_past_due(): void
    {
        $family = $this->family();
        $this->student($family, $this->class5);
        $challan = $this->challans()->generateForFamily($family, $this->monthOptions('2026-10-01'))->sole();
        $this->payments()->collect($family, 1000);

        $this->assertSame(0, $this->challans()->markOverdue(CarbonImmutable::parse('2026-10-10')));
        $this->assertSame(1, $this->challans()->markOverdue(CarbonImmutable::parse('2026-10-11')));
        $this->assertSame(ChallanStatus::Overdue, $challan->refresh()->status);
    }

    public function test_class_batch_includes_siblings_from_other_classes_once(): void
    {
        $family = $this->family();
        $this->student($family, $this->class5);
        $this->student($family, $this->class2);
        $this->student($this->family(), $this->class2);

        $batch = $this->challans()->startBatch(CarbonImmutable::parse('2026-10-01'), classId: $this->class5->id);

        $batch->refresh();
        $this->assertSame(ChallanBatch::COMPLETED, $batch->status);
        $this->assertSame(1, $batch->generated_count);
        $this->assertSame(4800, $batch->total_amount);

        // Later Class 2 batch: the shared family is skipped, the other family billed.
        $second = $this->challans()->startBatch(CarbonImmutable::parse('2026-10-01'), classId: $this->class2->id)->refresh();
        $this->assertSame(1, $second->generated_count);
        $this->assertSame(1, $second->skipped_count);
        $this->assertSame(2, FeeChallan::count());
    }

    public function test_student_grouping_creates_one_challan_per_child(): void
    {
        $this->school->update(['challan_grouping' => 'student']);
        $family = $this->family();
        $a = $this->student($family, $this->class5);
        $b = $this->student($family, $this->class2);

        $challans = $this->challans()->generateForFamily($family, $this->monthOptions('2026-10-01'));

        $this->assertCount(2, $challans);
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $challans->pluck('student_id')->all());
        $this->assertSame(3000 + 1800, $challans->sum('total_amount'));   // sibling discount still applies
    }

    public function test_family_without_active_children_still_gets_arrears_challan(): void
    {
        $family = $this->family();
        $this->student($family, $this->class5, ['status' => 'left']);
        $this->challans()->createOpeningBalance($family, 4000, CarbonImmutable::parse('2026-09-15'));

        $challan = $this->challans()->generateForFamily($family, $this->monthOptions('2026-10-01'))->sole();

        $this->assertSame(0, $challan->current_charges);
        $this->assertSame(4000, $challan->total_amount);
    }
}
