<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Requests\StaffRequest;
use App\Models\Staff;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StaffController extends Controller
{
    public function index(Request $request): Response
    {
        $showInactive = $request->boolean('inactive');
        $canSeePay = Gate::allows('manage-payroll');

        return Inertia::render('staff/index', [
            'show_inactive' => $showInactive,
            'staff' => Staff::query()->where('is_active', ! $showInactive)
                ->withCount('sections')->orderBy('staff_type')->orderBy('name')->get()
                ->map(fn (Staff $s) => [
                    ...$this->present($s, $canSeePay),
                    'sections_count' => $s->sections_count,
                ]),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('staff/form', ['member' => null]);
    }

    public function store(StaffRequest $request): RedirectResponse
    {
        $member = Staff::create($request->safeData());

        return redirect()->route('staff.index')->with('success', "{$member->name} added.");
    }

    public function edit(Staff $staff): Response
    {
        return Inertia::render('staff/form', ['member' => $this->present($staff, Gate::allows('manage-payroll'))]);
    }

    public function update(StaffRequest $request, Staff $staff): RedirectResponse
    {
        $staff->update($request->safeData());

        return redirect()->route('staff.index')->with('success', "{$staff->name} updated.");
    }

    /** @return array<string, mixed> */
    private function present(Staff $s, bool $withPay): array
    {
        return [
            'id' => $s->id,
            'employee_code' => $s->employee_code,
            'name' => $s->name,
            'name_ur' => $s->name_ur,
            'father_or_husband_name' => $s->father_or_husband_name,
            'cnic' => $s->cnic,
            'gender' => $s->gender,
            'phone' => $s->phone,
            'phone_display' => Phone::display($s->phone),
            'designation' => $s->designation,
            'staff_type' => $s->staff_type,
            'qualification' => $s->qualification,
            'joining_date' => $s->joining_date?->toDateString(),
            'address' => $s->address,
            'is_active' => $s->is_active,
            'base_salary' => $withPay ? $s->base_salary : null,
            'bank_account_number' => $withPay ? $s->bank_account_number : null,
        ];
    }
}
