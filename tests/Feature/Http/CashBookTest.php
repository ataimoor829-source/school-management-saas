<?php

namespace Tests\Feature\Http;

use App\Enums\CashDirection;
use App\Enums\PaymentMethod;
use App\Enums\UserRole;
use App\Models\CashCategory;
use App\Models\CashEntry;
use App\Models\CashRegisterDay;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\ActsAsSchoolUser;
use Tests\Concerns\BuildsFeeSetup;
use Tests\TestCase;

class CashBookTest extends TestCase
{
    use ActsAsSchoolUser, BuildsFeeSetup, RefreshDatabase;

    private CashCategory $fuel;

    private CashCategory $sale;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->setUpFeeSchool();
        Carbon::setTestNow('2026-10-05 13:00:00');

        $this->fuel = CashCategory::query()->create(['name' => 'Generator Fuel', 'direction' => CashDirection::Out]);
        $this->sale = CashCategory::query()->create(['name' => 'Uniform Sale', 'direction' => CashDirection::In]);
        $this->actingAsRole(UserRole::Clerk);
    }

    private function spend(string $date, int $amount, ?CashCategory $category = null): TestResponse
    {
        return $this->post($this->url('cash/entries'), ['entry_date' => $date, 'cash_category_id' => ($category ?? $this->fuel)->id, 'amount' => $amount, 'description' => 'Diesel']);
    }

    public function test_day_totals_include_fee_collections_and_expenses(): void
    {
        $family = $this->family();
        $this->student($family, $this->class5);
        $this->payments()->collect($family, 3000, PaymentMethod::Cash, ['paid_on' => '2026-10-05']);
        $this->payments()->collect($family, 1000, PaymentMethod::BankTransfer, ['paid_on' => '2026-10-05']);
        $this->spend('2026-10-05', 1200)->assertSessionHas('success');
        $this->spend('2026-10-05', 500, $this->sale);

        $this->get($this->url('cash?date=2026-10-05'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('cash/index')
                ->where('summary', ['opening' => 0, 'total_in' => 3500, 'total_out' => 1200, 'expected' => 2300])
                ->has('entries', 3)
                ->where('month_expenses.0', ['name' => 'Generator Fuel', 'total' => 1200]));
    }

    public function test_closing_records_variance_and_carries_the_balance_forward(): void
    {
        $this->spend('2026-10-03', 200, $this->sale);
        $this->spend('2026-10-03', 5000, $this->sale);
        $this->spend('2026-10-03', 1000);

        $this->post($this->url('cash/close'), ['date' => '2026-10-03', 'counted_cash' => 4150, 'handed_to_owner' => 3000])->assertSessionHas('success', fn ($m) => str_contains($m, 'short by PKR 50'));

        $day = CashRegisterDay::query()->sole();
        $this->assertSame([4200, -50, 1150], [$day->expected_closing, $day->variance, $day->closing_balance]);

        $this->get($this->url('cash?date=2026-10-05'))->assertInertia(fn (Assert $page) => $page->where('summary.opening', 1150));
    }

    public function test_a_closed_day_is_frozen(): void
    {
        $this->spend('2026-10-03', 1000, $this->sale);
        $entry = CashEntry::query()->sole();
        $this->post($this->url('cash/close'), ['date' => '2026-10-03', 'counted_cash' => 1000]);

        $this->spend('2026-10-03', 100)->assertSessionHasErrors('entry_date');
        $this->post($this->url("cash/entries/{$entry->id}/void"), ['reason' => 'x'])->assertSessionHasErrors('entry_date');
        $this->post($this->url('cash/close'), ['date' => '2026-10-03', 'counted_cash' => 1000])->assertSessionHasErrors('counted_cash');
    }

    public function test_earlier_open_days_with_entries_must_be_closed_first(): void
    {
        $this->spend('2026-10-02', 1000, $this->sale);
        $this->post($this->url('cash/close'), ['date' => '2026-10-05', 'counted_cash' => 1000])->assertSessionHasErrors('counted_cash');

        // Unclosed days still count towards the opening balance.
        $this->get($this->url('cash?date=2026-10-05'))->assertInertia(fn (Assert $page) => $page->where('summary.opening', 1000));
    }

    public function test_backdated_and_voided_receipts_on_a_closed_day_post_to_today(): void
    {
        $family = $this->family();
        $this->student($family, $this->class5);
        $this->post($this->url('cash/close'), ['date' => '2026-10-03', 'counted_cash' => 0]);

        // Receipt dated the closed day: cash lands in today's register.
        $payment = $this->payments()->collect($family, 2000, PaymentMethod::Cash, ['paid_on' => '2026-10-03']);
        $this->assertSame('2026-10-05', CashEntry::query()->sole()->entry_date->toDateString());

        // A receipt from a closed day voided later: a reversing cash-out today, closed totals untouched.
        $this->post($this->url('cash/close'), ['date' => '2026-10-04', 'counted_cash' => 0]);
        CashEntry::query()->update(['entry_date' => '2026-10-02']);
        CashRegisterDay::query()->delete();
        $this->post($this->url('cash/close'), ['date' => '2026-10-02', 'counted_cash' => 2000]);

        $this->payments()->void($payment, 'Wrong family', auth()->id());
        $reversal = CashEntry::query()->where('direction', CashDirection::Out)->sole();
        $this->assertSame([2000, '2026-10-05'], [$reversal->amount, $reversal->entry_date->toDateString()]);
        $this->assertNull(CashEntry::query()->where('direction', CashDirection::In)->value('voided_at'));
        $this->assertSame(2000, CashRegisterDay::query()->sole()->total_in);
    }

    public function test_only_the_owner_can_reopen_and_only_the_latest_day(): void
    {
        $this->post($this->url('cash/close'), ['date' => '2026-10-03', 'counted_cash' => 0]);
        $this->post($this->url('cash/close'), ['date' => '2026-10-04', 'counted_cash' => 0]);

        $this->post($this->url('cash/reopen'), ['date' => '2026-10-04'])->assertForbidden();

        $this->actingAsRole(UserRole::Owner);
        $this->post($this->url('cash/reopen'), ['date' => '2026-10-03'])->assertSessionHasErrors('date');
        $this->post($this->url('cash/reopen'), ['date' => '2026-10-04'])->assertSessionHas('success');
        $this->assertSame(1, CashRegisterDay::query()->whereNotNull('closed_at')->count());
    }

    public function test_system_categories_cannot_be_posted_by_hand(): void
    {
        $this->spend('2026-10-05', 100, CashCategory::system(CashCategory::FEE_COLLECTION))->assertSessionHasErrors('cash_category_id');
    }

    public function test_teachers_cannot_open_the_cash_book(): void
    {
        $this->actingAsRole(UserRole::Teacher)->get($this->url('cash'))->assertForbidden();
    }
}
