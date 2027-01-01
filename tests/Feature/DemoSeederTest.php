<?php

namespace Tests\Feature;

use App\Enums\ChallanStatus;
use App\Models\FeeChallan;
use App\Models\FeePayment;
use App\Models\School;
use App\Models\Student;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_school_seeds_with_consistent_fee_ledger(): void
    {
        $this->seed(DatabaseSeeder::class);

        $school = School::query()->where('slug', 'al-noor')->sole();
        app(TenantContext::class)->set($school);

        $this->assertGreaterThan(180, Student::count());
        $this->assertSame(3, FeeChallan::query()->whereNotNull('billing_month')->distinct()->count('billing_month'));

        foreach (FeeChallan::query()->withSum('items', 'amount')->get() as $c) {
            $this->assertSame($c->total_amount, max(0, (int) $c->items_sum_amount), "items != total on {$c->challan_no}");
            $this->assertSame($c->total_amount, max(0, $c->current_charges - $c->discount_amount + $c->arrears_amount + $c->late_fee_amount));

            if ($c->status === ChallanStatus::CarriedForward) {
                $this->assertSame(0, $c->balance);
                $this->assertSame($c->total_amount - $c->paid_amount, $c->carried_forward_amount);
            } else {
                $this->assertSame(max(0, $c->total_amount - $c->paid_amount), $c->balance);
            }
        }

        $perFamily = FeeChallan::open()->select('family_id', DB::raw('count(*) n'))->groupBy('family_id')->pluck('n');
        $this->assertTrue($perFamily->every(fn ($n) => (int) $n === 1), 'each family has at most one open challan');

        FeePayment::valid()->get()->each(fn (FeePayment $p) => $this->assertSame($p->amount, $p->allocated_amount + $p->unallocated_amount));
        $this->assertSame(1, FeePayment::whereNotNull('voided_at')->count());
    }
}
