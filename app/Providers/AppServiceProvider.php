<?php

namespace App\Providers;

use App\Enums\UserRole;
use App\Models\CashEntry;
use App\Models\ChallanBatch;
use App\Models\Family;
use App\Models\FeeChallan;
use App\Models\FeeConcession;
use App\Models\FeePayment;
use App\Models\PayrollItem;
use App\Models\SalaryAdvance;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\User;
use App\Models\WhatsappMessage;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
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
        // Inertia props: a single resource is the object itself, not {data: {...}}.
        // Paginated collections still carry data/links/meta.
        JsonResource::withoutWrapping();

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

        $this->defineGates();

        // 5 login attempts per minute per school+login+IP.
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)->by(
            tenant()->id().'|'.strtolower((string) $request->input('login')).'|'.$request->ip()
        ));

        // Route-model binding names that differ from the model name.
        Route::model('challan', FeeChallan::class);
        Route::model('batch', ChallanBatch::class);
        Route::model('payment', FeePayment::class);
        Route::model('message', WhatsappMessage::class);

        Model::preventLazyLoading(! $this->app->isProduction());
    }

    /**
     * Role-based abilities. Super admins pass everything.
     * Owner = principal/owner; clerk = front desk; teacher = classroom only.
     */
    private function defineGates(): void
    {
        Gate::before(fn (User $user) => $user->isSuperAdmin() ? true : null);

        Gate::define('manage-fees', fn (User $user) => $user->hasRole(UserRole::Owner, UserRole::Clerk));
        Gate::define('manage-students', fn (User $user) => $user->hasRole(UserRole::Owner, UserRole::Clerk));
        Gate::define('cancel-challans', fn (User $user) => $user->hasRole(UserRole::Owner));
        Gate::define('void-payments', fn (User $user) => $user->hasRole(UserRole::Owner));
    }
}
