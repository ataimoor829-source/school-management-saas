<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Middleware;
use Throwable;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function __construct(private readonly TenantContext $tenant) {}

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'app' => ['name' => config('app.name')],
            'school' => fn () => $this->school(),
            'auth' => fn () => $this->auth($request),
            'flash' => fn () => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
            ],
        ];
    }

    /** @return array<string, mixed>|null */
    private function school(): ?array
    {
        $school = $this->tenant->school();

        if ($school === null) {
            return null;
        }

        $logo = null;

        if ($school->logo_path) {
            try {
                $logo = Storage::url($school->logo_path);
            } catch (Throwable) {
                $logo = null;
            }
        }

        return [
            'slug' => $school->slug,
            'name' => $school->name,
            'name_ur' => $school->name_ur,
            'campus_name' => $school->campus_name,
            'logo_url' => $logo,
            'challan_grouping' => $school->challan_grouping,
        ];
    }

    /** @return array<string, mixed> */
    private function auth(Request $request): array
    {
        $user = $request->user();

        return [
            'user' => $user ? [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role->value,
                'role_label' => $user->role->label(),
            ] : null,
            'can' => $user ? [
                'manage_fees' => Gate::allows('manage-fees'),
                'manage_students' => Gate::allows('manage-students'),
                'cancel_challans' => Gate::allows('cancel-challans'),
                'void_payments' => Gate::allows('void-payments'),
                'take_attendance' => Gate::allows('take-attendance'),
                'manage_staff' => Gate::allows('manage-staff'),
                'manage_exams' => Gate::allows('manage-exams'),
                'enter_marks' => Gate::allows('enter-marks'),
                'manage_cash' => Gate::allows('manage-cash'),
                'manage_payroll' => Gate::allows('manage-payroll'),
                'manage_data' => Gate::allows('manage-data'),
            ] : [],
        ];
    }
}
