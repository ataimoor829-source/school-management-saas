<?php

namespace App\Http\Controllers\Tenant;

use App\Enums\AttendanceStatus;
use App\Enums\LeaveType;
use App\Http\Controllers\Controller;
use App\Models\ProxyAssignment;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Rules\TenantExists;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Daily staff register: present by default, mark absent / late / leave. */
class StaffAttendanceController extends Controller
{
    public function index(Request $request): Response
    {
        $date = CarbonImmutable::parse($request->validate(['date' => ['nullable', 'date', 'before_or_equal:today']])['date'] ?? today());
        $marks = StaffAttendance::query()->whereDate('date', $date)->get()->keyBy('staff_id');

        return Inertia::render('staff/attendance', [
            'date' => $date->toDateString(),
            'marked' => $marks->isNotEmpty(),
            'staff' => Staff::query()->active()->orderBy('staff_type')->orderBy('name')->get()->map(fn (Staff $s) => [
                'id' => $s->id,
                'name' => $s->name,
                'designation' => $s->designation,
                'staff_type' => $s->staff_type,
                'status' => $marks->get($s->id)?->status->value ?? 'present',
                'leave_type' => $marks->get($s->id)?->leave_type?->value,
                'check_in_at' => $marks->get($s->id)?->check_in_at ? substr($marks->get($s->id)->check_in_at, 0, 5) : null,
                'remarks' => $marks->get($s->id)?->remarks,
            ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date', 'before_or_equal:today'],
            'marks' => ['required', 'array'],
            'marks.*.staff_id' => ['required', 'integer', 'distinct', TenantExists::in('staff')],
            'marks.*.status' => ['required', Rule::enum(AttendanceStatus::class)],
            'marks.*.leave_type' => ['nullable', Rule::enum(LeaveType::class), 'required_if:marks.*.status,leave'],
            'marks.*.check_in_at' => ['nullable', 'date_format:H:i'],
            'marks.*.remarks' => ['nullable', 'string', 'max:150'],
        ], ['marks.*.leave_type.required_if' => 'Choose the type of leave.']);

        $date = CarbonImmutable::parse($data['date']);

        DB::transaction(function () use ($data, $date, $request) {
            foreach ($data['marks'] as $mark) {
                $record = StaffAttendance::query()->where('staff_id', $mark['staff_id'])->whereDate('date', $date)->first()
                    ?? new StaffAttendance(['staff_id' => $mark['staff_id'], 'date' => $date->toDateString()]);

                $record->fill([
                    'status' => $mark['status'],
                    'leave_type' => $mark['status'] === 'leave' ? $mark['leave_type'] : ($mark['status'] === 'absent' ? LeaveType::Unpaid : null),
                    'check_in_at' => $mark['check_in_at'] ?? null,
                    'remarks' => $mark['remarks'] ?? null,
                    'marked_by' => $request->user()->id,
                ])->save();

                // A teacher marked present again no longer needs their classes covered.
                if (in_array($mark['status'], ['present', 'late', 'half_day'], true)) {
                    ProxyAssignment::query()->whereDate('date', $date)->where('absent_staff_id', $mark['staff_id'])->delete();
                }
            }
        });

        $away = collect($data['marks'])->whereIn('status', ['absent', 'leave'])->count();

        return redirect()->route($away > 0 ? 'proxy.index' : 'staff-attendance.index', ['date' => $date->toDateString()])
            ->with('success', $away > 0 ? "Staff register saved. {$away} away today: assign cover below." : 'Staff register saved. Everyone is in.');
    }
}
