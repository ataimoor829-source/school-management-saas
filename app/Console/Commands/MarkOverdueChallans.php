<?php

namespace App\Console\Commands;

use App\Models\School;
use App\Services\Fees\FeeChallanService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('fees:mark-overdue {--school= : Only this school slug}')]
#[Description('Flag unpaid/partial challans past their due date as overdue, school by school')]
class MarkOverdueChallans extends Command
{
    public function handle(TenantContext $tenant, FeeChallanService $service): int
    {
        $schools = School::query()
            ->whereIn('status', ['trial', 'active'])
            ->when($this->option('school'), fn ($q, $slug) => $q->where('slug', $slug))
            ->get();

        foreach ($schools as $school) {
            $count = $tenant->runAs($school, function (School $school) use ($service) {
                return $service->markOverdue(now($school->timezone));
            });

            $this->line("{$school->slug}: {$count} challan(s) marked overdue");
        }

        return self::SUCCESS;
    }
}
