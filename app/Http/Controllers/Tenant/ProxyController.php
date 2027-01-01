<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\ProxyAssignment;
use App\Models\Staff;
use App\Models\TimetableEntry;
use App\Rules\TenantExists;
use App\Services\Staff\ProxyService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProxyController extends Controller
{
    public function __construct(private readonly ProxyService $proxies) {}

    public function index(Request $request): Response
    {
        $date = CarbonImmutable::parse($request->validate(['date' => ['nullable', 'date']])['date'] ?? today());
        $board = $this->proxies->board($date);

        return Inertia::render('staff/proxy', [
            'date' => $date->toDateString(),
            'slots' => $board['slots'],
            'absent' => Staff::query()->whereIn('id', $this->proxies->absentStaffIds($date))->orderBy('name')->pluck('name'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date'],
            'timetable_entry_id' => ['required', 'integer', TenantExists::in('timetable_entries')],
            'substitute_staff_id' => ['required', 'integer', TenantExists::in('staff')],
        ]);

        $assignment = $this->proxies->assign(
            CarbonImmutable::parse($data['date']),
            TimetableEntry::query()->findOrFail($data['timetable_entry_id']),
            Staff::query()->findOrFail($data['substitute_staff_id']),
            $request->user()->id,
        );

        return back()->with('success', "{$assignment->substituteStaff->name} assigned.");
    }

    public function destroy(ProxyAssignment $proxy): RedirectResponse
    {
        $proxy->delete();

        return back()->with('success', 'Cover removed.');
    }
}
