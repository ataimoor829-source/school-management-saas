<?php

namespace Database\Seeders\Demo;

use App\Enums\PaymentMethod;
use App\Models\Family;
use App\Models\FeeChallan;
use App\Models\School;
use App\Models\User;
use App\Services\Fees\FeeChallanService;
use App\Services\Fees\PaymentService;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Replays Oct–Dec 2026 through the real services so the demo has genuine
 * history: opening arrears from onboarding, monthly challans, full/partial/late
 * payments, defaulters whose arrears carry forward, advances and one voided receipt.
 * The clock is moved with Carbon::setTestNow so statuses and dates are realistic.
 */
class DemoFeeHistorySeeder extends Seeder
{
    private DemoRandom $rng;

    public function run(TenantContext $tenant, FeeChallanService $challans, PaymentService $payments): void
    {
        $this->rng = new DemoRandom(1947);
        $school = School::query()->where('slug', DemoSchoolSeeder::SLUG)->firstOrFail();

        try {
            $tenant->runAs($school, fn () => $this->replay($challans, $payments));
        } finally {
            Carbon::setTestNow();
            CarbonImmutable::setTestNow();
        }
    }

    private function replay(FeeChallanService $challans, PaymentService $payments): void
    {
        $clerk = User::query()->where('school_id', tenant()->id())->where('email', 'clerk@alnoor.test')->firstOrFail();
        $families = Family::query()->orderBy('id')->get();

        // Each family gets a payment habit for the whole demo.
        $habits = $families->mapWithKeys(fn (Family $f) => [$f->id => $this->rng->weighted([
            'on_time' => 62, 'late' => 16, 'partial' => 13, 'defaulter' => 9,
        ])]);

        // Onboarding on 30 Sep 2026: imported arrears from the old paper register.
        $this->at('2026-09-30 11:00');
        foreach ($families->filter(fn () => $this->rng->chance(0.18)) as $family) {
            $challans->createOpeningBalance($family, $this->rng->int(3, 24) * 500, now(), 'Opening balance (paper register, up to Sep 2026)', $clerk->id);
        }

        foreach (['2026-10', '2026-11', '2026-12'] as $month) {
            $first = CarbonImmutable::parse("{$month}-01");
            $this->at($first->format('Y-m-d').' 09:00');

            $challans->markOverdue(now());
            $challans->startBatch($first, issueDate: $first, dueDate: $first->setDay(10), userId: $clerk->id, queue: false);

            $this->collectMonth($first, $families, $habits->all(), $payments, $clerk);
            $this->at($first->endOfMonth()->format('Y-m-d').' 23:00');
            $challans->markOverdue(now());
        }

        $this->demoEdgeCases($families, $payments, $clerk);
    }

    private function collectMonth(CarbonImmutable $month, $families, array $habits, PaymentService $payments, User $clerk): void
    {
        $isDecember = $month->month === 12;
        $events = [];

        foreach ($families as $family) {
            $habit = $habits[$family->id];

            // December is interrupted by winter vacation: some families haven't paid yet.
            if ($isDecember && $habit !== 'on_time' && $this->rng->chance(0.6)) {
                continue;
            }
            if ($isDecember && $this->rng->chance(0.15)) {
                continue;
            }

            [$day, $share] = match ($habit) {
                'on_time' => [$this->rng->int(2, 10), 1.0],
                'late' => [$this->rng->int(12, 25), 1.0],
                'partial' => [$this->rng->int(4, 18), $this->rng->int(40, 70) / 100],
                'defaulter' => $this->rng->chance(0.25) ? [$this->rng->int(10, 25), 0.3] : [0, 0],
            };

            if ($day === 0 || ($isDecember && $day > 21)) {
                continue;
            }

            $events[] = [$month->setDay($day)->setTime($this->rng->int(8, 13), $this->rng->int(0, 59)), $family, $share];
        }

        usort($events, fn ($a, $b) => $a[0] <=> $b[0]);

        foreach ($events as [$when, $family, $share]) {
            $this->at($when->toDateTimeString());
            $due = $family->outstandingBalance();

            if ($due <= 0) {
                continue;
            }

            // Parents round to the nearest hundred when paying part.
            $amount = $share >= 1.0 ? $due : max(500, (int) (round($due * $share / 100) * 100));
            $method = PaymentMethod::from((string) $this->rng->weighted([
                'cash' => 70, 'bank_deposit' => 15, 'jazzcash' => 8, 'easypaisa' => 7,
            ]));

            $payments->collect($family, min($amount, $due), $method, [
                'paid_on' => $when,
                'received_by' => $clerk->id,
                'reference_no' => $method === PaymentMethod::Cash ? null : strtoupper(substr($method->value, 0, 2)).$this->rng->digits(8),
                'payer_name' => $this->rng->chance(0.2) ? 'Mother' : null,
            ]);
        }
    }

    private function demoEdgeCases($families, PaymentService $payments, User $clerk): void
    {
        // A parent pays PKR 1,000 extra as advance; it is auto-applied to the next challan.
        $family = $families->get(2);
        $this->at('2026-12-18 10:30');
        $payments->collect($family, max(0, $family->outstandingBalance()) + 1000, PaymentMethod::Cash, [
            'paid_on' => now(), 'received_by' => $clerk->id, 'notes' => 'Includes PKR 1,000 advance for January',
        ]);

        // The clerk entered a receipt twice; the duplicate is voided (audit-logged).
        $family = $families->get(9);
        $open = FeeChallan::query()->where('family_id', $family->id)->open()->where('balance', '>', 0)->first();

        if ($open) {
            $this->at('2026-12-19 12:05');
            $payments->collect($family, min(1000, $open->balance), PaymentMethod::Cash, ['paid_on' => now(), 'received_by' => $clerk->id]);
            $duplicate = $payments->collect($family, min(1000, $family->outstandingBalance() ?: 1000), PaymentMethod::Cash, ['paid_on' => now(), 'received_by' => $clerk->id]);
            $this->at('2026-12-19 12:20');
            $payments->void($duplicate, 'Entered twice by mistake', $clerk->id);
        }
    }

    private function at(string $datetime): void
    {
        $time = Carbon::parse($datetime, 'Asia/Karachi');
        Carbon::setTestNow($time);
        CarbonImmutable::setTestNow($time->toImmutable());
    }
}
