<?php

namespace Tests\Feature\Http;

use App\Enums\CashDirection;
use App\Enums\UserRole;
use App\Models\CashEntry;
use App\Models\Holiday;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\SalaryAdvance;
use App\Models\Staff;
use App\Models\StaffAttendance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\ActsAsSchoolUser;
use Tests\Concerns\BuildsFeeSetup;
use Tests\TestCase;

/** October 2026 has 27 working days (Mon–Sat), so PKR 27,000 = PKR 1,000 a day. */
class PayrollTest extends TestCase
{
    use ActsAsSchoolUser, BuildsFeeSetup, RefreshDatabase;

    private Staff $saima;

    private Staff $kashif;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->setUpFeeSchool();
        Carbon::setTestNow('2026-11-02 10:00:00');

        $this->saima = Staff::factory()->create(['name' => 'Saima', 'base_salary' => 27000, 'joining_date' => '2020-01-01']);
        $this->kashif = Staff::factory()->create(['name' => 'Kashif', 'base_salary' => 54000, 'joining_date' => '2020-01-01']);
        $this->actingAsRole(UserRole::Owner);
    }

    private function mark(Staff $staff, string $date, string $status, ?string $leave = null): void
    {
        StaffAttendance::query()->create(['staff_id' => $staff->id, 'date' => $date, 'status' => $status, 'leave_type' => $leave]);
    }

    private function item(Staff $staff): PayrollItem
    {
        return PayrollItem::query()->where('staff_id', $staff->id)->sole();
    }

    public function test_sheet_deducts_absences_unpaid_leave_and_half_days_only(): void
    {
        $this->mark($this->saima, '2026-10-05', 'absent', 'unpaid');
        $this->mark($this->saima, '2026-10-06', 'leave', 'unpaid');
        $this->mark($this->saima, '2026-10-07', 'leave', 'sick');     // paid leave: no cut
        $this->mark($this->saima, '2026-10-08', 'half_day');
        $this->mark($this->saima, '2026-10-11', 'absent', 'unpaid');  // Sunday: ignored

        $this->post($this->url('payroll/prepare'), ['month' => '2026-10'])->assertSessionHas('success');

        $item = $this->item($this->saima);
        $this->assertSame(27, $item->working_days);
        $this->assertSame('2.5', $item->unpaid_leave_days);
        $this->assertSame([2500, 24500], [$item->leave_deduction, $item->net_salary]);
        $this->assertSame(54000, $this->item($this->kashif)->net_salary);
        $this->assertSame(78500, PayrollRun::query()->sole()->total_net);
    }

    public function test_holidays_reduce_working_days_and_mid_month_joiners_are_prorated(): void
    {
        Holiday::query()->create(['date' => '2026-10-27', 'name' => 'Holiday']);
        $nadia = Staff::factory()->create(['name' => 'Nadia', 'base_salary' => 26000, 'joining_date' => '2026-10-15']);

        $this->post($this->url('payroll/prepare'), ['month' => '2026-10']);

        $item = $this->item($nadia);
        $this->assertSame(26, $item->working_days);
        // 1–14 Oct has 12 working days (Sundays 4th and 11th excluded).
        $this->assertSame('12.0', $item->unpaid_leave_days);
        $this->assertSame(14000, $item->net_salary);
    }

    public function test_advances_are_recovered_in_instalments_on_finalize(): void
    {
        $this->post($this->url('payroll/advances'), ['staff_id' => $this->saima->id, 'amount' => 10000, 'given_on' => '2026-10-10', 'monthly_installment' => 4000, 'method' => 'cash', 'reason' => 'Wedding'])
            ->assertSessionHas('success');
        $this->assertSame(10000, CashEntry::query()->where('direction', CashDirection::Out)->sole()->amount);

        $this->post($this->url('payroll/prepare'), ['month' => '2026-10']);
        $this->assertSame([4000, 23000], [$this->item($this->saima)->advance_deduction, $this->item($this->saima)->net_salary]);

        $run = PayrollRun::query()->sole();
        $this->post($this->url("payroll/{$run->id}/finalize"))->assertSessionHas('success');
        $advance = SalaryAdvance::query()->sole();
        $this->assertSame([4000, 'partially_recovered'], [$advance->recovered_amount, $advance->status]);

        // Reopen undoes the recovery.
        $this->post($this->url("payroll/{$run->id}/reopen"));
        $this->assertSame([0, 'outstanding'], [$advance->fresh()->recovered_amount, $advance->fresh()->status]);
    }

    public function test_manual_adjustments_survive_a_rebuild(): void
    {
        $this->post($this->url('payroll/prepare'), ['month' => '2026-10']);
        $item = $this->item($this->saima);

        $this->patch($this->url("payroll/items/{$item->id}"), ['unpaid_leave_days' => 1, 'allowances' => 2000, 'other_deductions' => 500, 'advance_deduction' => 0, 'notes' => 'Eid bonus'])->assertSessionHas('success');
        $this->assertSame(27000 - 1000 + 2000 - 500, $item->fresh()->net_salary);

        $this->post($this->url('payroll/prepare'), ['month' => '2026-10']);
        $this->assertSame([2000, 500, 'Eid bonus'], [$item->fresh()->allowances, $item->fresh()->other_deductions, $item->fresh()->notes]);
    }

    public function test_deductions_cannot_exceed_salary_or_the_advance(): void
    {
        $this->post($this->url('payroll/prepare'), ['month' => '2026-10']);
        $item = $this->item($this->saima);

        $this->patch($this->url("payroll/items/{$item->id}"), ['unpaid_leave_days' => 0, 'allowances' => 0, 'other_deductions' => 30000, 'advance_deduction' => 0])->assertSessionHasErrors('other_deductions');
        $this->patch($this->url("payroll/items/{$item->id}"), ['unpaid_leave_days' => 0, 'allowances' => 0, 'other_deductions' => 0, 'advance_deduction' => 100])->assertSessionHasErrors('advance_deduction');
    }

    public function test_paying_in_cash_posts_to_the_cash_book_and_completes_the_run(): void
    {
        $this->post($this->url('payroll/prepare'), ['month' => '2026-10']);
        $run = PayrollRun::query()->sole();

        $this->post($this->url("payroll/{$run->id}/pay"), ['item_ids' => [$this->item($this->saima)->id], 'method' => 'cash', 'paid_on' => '2026-11-02'])->assertSessionHasErrors('month');

        $this->post($this->url("payroll/{$run->id}/finalize"));
        $this->post($this->url("payroll/{$run->id}/pay"), ['item_ids' => [$this->item($this->saima)->id], 'method' => 'cash', 'paid_on' => '2026-11-02'])->assertSessionHas('success');
        $this->post($this->url("payroll/{$run->id}/pay"), ['item_ids' => [$this->item($this->kashif)->id], 'method' => 'bank_transfer', 'paid_on' => '2026-11-02']);

        $this->assertSame(27000, (int) CashEntry::query()->sum('amount'));
        $this->assertSame('paid', $run->fresh()->status);
        $this->post($this->url("payroll/{$run->id}/reopen"))->assertSessionHasErrors('month');

        $this->get($this->url("payroll/{$run->id}/slips"))->assertOk()->assertSee('SALARY SLIP')->assertSee('Twenty Seven Thousand', false);
        $this->get($this->url('payroll?month=2026-10'))->assertInertia(fn (Assert $page) => $page->component('payroll/index')->has('items', 2)->where('run.status', 'paid'));
    }

    public function test_clerks_cannot_reach_payroll(): void
    {
        $this->actingAsRole(UserRole::Clerk)->get($this->url('payroll'))->assertForbidden();
    }
}
