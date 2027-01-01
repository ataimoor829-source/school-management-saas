<?php

namespace Tests\Concerns;

use App\Enums\FeeFrequency;
use App\Models\AcademicSession;
use App\Models\Family;
use App\Models\FeeHead;
use App\Models\FeeStructure;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\SiblingDiscountRule;
use App\Models\Student;
use App\Services\Fees\Data\ChallanOptions;
use App\Services\Fees\FeeChallanService;
use App\Services\Fees\PaymentService;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;

/**
 * A small school: Class 5 tuition PKR 3,000, Class 2 tuition PKR 2,000,
 * 2nd sibling 10% off tuition, late fee PKR 20/day capped at 500, due on the 10th.
 */
trait BuildsFeeSetup
{
    protected School $school;

    protected AcademicSession $session;

    protected SchoolClass $class5;

    protected SchoolClass $class2;

    /** @var array<string, FeeHead> */
    protected array $heads = [];

    protected function setUpFeeSchool(array $schoolAttributes = []): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-01 09:00'));

        $this->school = School::factory()->create(array_merge([
            'fee_due_day' => 10,
            'late_fee_per_day' => 20,
            'late_fee_fixed' => 0,
            'late_fee_cap' => 500,
            'challan_grouping' => 'family',
        ], $schoolAttributes));

        app(TenantContext::class)->set($this->school);

        $this->session = AcademicSession::factory()->create();
        $this->class5 = SchoolClass::factory()->level(5)->create();
        $this->class2 = SchoolClass::factory()->level(2)->create();

        $this->heads['TUITION'] = FeeHead::factory()->create();
        $this->heads['LATE_FEE'] = FeeHead::factory()->code(FeeHead::LATE_FEE, FeeFrequency::AdHoc)->create();

        $this->structure($this->class5, 'TUITION', 3000);
        $this->structure($this->class2, 'TUITION', 2000);

        SiblingDiscountRule::create(['sibling_position' => 2, 'discount_type' => 'percentage', 'value' => 10]);
    }

    protected function structure(SchoolClass $class, string $head, int $amount): FeeStructure
    {
        return FeeStructure::create([
            'academic_session_id' => $this->session->id,
            'school_class_id' => $class->id,
            'fee_head_id' => $this->heads[$head]->id,
            'amount' => $amount,
        ]);
    }

    protected function family(): Family
    {
        return Family::factory()->create();
    }

    protected function student(Family $family, SchoolClass $class, array $attributes = []): Student
    {
        return Student::factory()->for($family)->create(array_merge(['school_class_id' => $class->id], $attributes));
    }

    protected function monthOptions(string $month, ?string $issue = null): ChallanOptions
    {
        $month = CarbonImmutable::parse($month);

        return ChallanOptions::forMonth($this->school, $month, CarbonImmutable::parse($issue ?? $month->toDateString()));
    }

    protected function challans(): FeeChallanService
    {
        return app(FeeChallanService::class);
    }

    protected function payments(): PaymentService
    {
        return app(PaymentService::class);
    }
}
