<?php

namespace App\Providers;

use App\Models\CashEntry;
use App\Models\Family;
use App\Models\FeeChallan;
use App\Models\FeeConcession;
use App\Models\FeePayment;
use App\Models\PayrollItem;
use App\Models\SalaryAdvance;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Short, stable names in *_type columns instead of PHP class names.
        Relation::enforceMorphMap([
            'user' => User::class,
            'family' => Family::class,
            'student' => Student::class,
            'fee_challan' => FeeChallan::class,
            'fee_payment' => FeePayment::class,
            'fee_concession' => FeeConcession::class,
            'cash_entry' => CashEntry::class,
            'student_attendance' => StudentAttendance::class,
            'payroll_item' => PayrollItem::class,
            'salary_advance' => SalaryAdvance::class,
        ]);

        Model::preventLazyLoading(! $this->app->isProduction());
    }
}
