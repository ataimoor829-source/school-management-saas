<?php

namespace Tests\Feature\Fees;

use App\Models\School;
use App\Services\NumberSequence;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class NumberSequenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_numbers_are_sequential_per_school(): void
    {
        $tenant = app(TenantContext::class);
        $numbers = app(NumberSequence::class);
        [$a, $b] = School::factory()->count(2)->create();

        $tenant->runAs($a, function () use ($numbers) {
            $this->assertSame('F-0001', $numbers->familyCode());
            $this->assertSame('F-0002', $numbers->familyCode());
            $this->assertSame('1001', $numbers->admissionNo());
        });

        $tenant->runAs($b, fn () => $this->assertSame('F-0001', $numbers->familyCode()));
    }

    public function test_rolled_back_transaction_leaves_no_gap(): void
    {
        $school = School::factory()->create();
        $numbers = app(NumberSequence::class);

        app(TenantContext::class)->runAs($school, function () use ($numbers) {
            try {
                DB::transaction(function () use ($numbers) {
                    $numbers->receiptNo(now());
                    throw new \RuntimeException('save failed');
                });
            } catch (\RuntimeException) {
            }

            $this->assertSame('RC-'.now()->format('y').'-000001', $numbers->receiptNo(now()));
        });
    }
}
