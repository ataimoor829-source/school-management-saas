<?php

namespace App\Services\Staff;

use App\Enums\AttendanceStatus;
use App\Models\ProxyAssignment;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\TimetableEntry;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Morning substitute ("proxy") planning: which periods are uncovered because
 * their teacher is absent, and which teachers are free to take them.
 */
class ProxyService
{
    /** Staff ids marked absent or on leave for the day. */
    public function absentStaffIds(CarbonInterface $date): Collection
    {
        return StaffAttendance::query()->whereDate('date', $date)
            ->whereIn('status', [AttendanceStatus::Absent, AttendanceStatus::Leave])
            ->pluck('staff_id');
    }

    /**
     * The day's board: every timetable slot of an absent teacher with its
     * current cover (if any) and the teachers free in that period.
     *
     * @return array{slots: Collection, load: array<int, int>}
     */
    public function board(CarbonInterface $date): array
    {
        $day = $date->isoWeekday();
        $absent = $this->absentStaffIds($date);

        $entries = TimetableEntry::query()
            ->where('day_of_week', $day)
            ->with(['period', 'section.schoolClass', 'subject', 'staff'])
            ->get();

        $assignments = ProxyAssignment::query()->whereDate('date', $date)->with('substituteStaff')->get();
        $byEntry = $assignments->keyBy('timetable_entry_id');
        $coveringPeriod = $assignments->groupBy('period_id')->map->pluck('substitute_staff_id');
        $busyPeriod = $entries->groupBy('period_id')->map->pluck('staff_id');

        $teachers = Staff::query()->active()->teaching()->orderBy('name')->get(['id', 'name', 'designation']);
        $load = $assignments->countBy('substitute_staff_id')->all();

        $slots = $entries->filter(fn (TimetableEntry $e) => $e->staff_id && $absent->contains($e->staff_id))
            ->sortBy(fn (TimetableEntry $e) => [$e->period->number, $e->section->schoolClass->level, $e->section->name])
            ->values()
            ->map(function (TimetableEntry $e) use ($absent, $byEntry, $coveringPeriod, $busyPeriod, $teachers, $load) {
                $assigned = $byEntry->get($e->id);
                $free = $teachers->reject(fn (Staff $t) => $absent->contains($t->id)
                    || $busyPeriod->get($e->period_id, collect())->contains($t->id)
                    || ($coveringPeriod->get($e->period_id, collect())->contains($t->id) && $assigned?->substitute_staff_id !== $t->id));

                return [
                    'timetable_entry_id' => $e->id,
                    'period' => ['id' => $e->period_id, 'number' => $e->period->number, 'name' => $e->period->name, 'starts_at' => substr($e->period->starts_at, 0, 5), 'ends_at' => substr($e->period->ends_at, 0, 5)],
                    'section' => trim($e->section->schoolClass->name.' '.$e->section->name),
                    'subject' => $e->subject?->name,
                    'absent_teacher' => ['id' => $e->staff_id, 'name' => $e->staff->name],
                    'substitute' => $assigned ? ['id' => $assigned->substitute_staff_id, 'name' => $assigned->substituteStaff->name, 'assignment_id' => $assigned->id] : null,
                    // Least-loaded free teachers first, so proxies are shared fairly.
                    'free' => $free->sortBy(fn (Staff $t) => [$load[$t->id] ?? 0, $t->name])->values()
                        ->map(fn (Staff $t) => ['id' => $t->id, 'name' => $t->name, 'load' => $load[$t->id] ?? 0]),
                ];
            });

        return ['slots' => $slots, 'load' => $load];
    }

    public function assign(CarbonInterface $date, TimetableEntry $entry, Staff $substitute, ?int $userId): ProxyAssignment
    {
        if ($entry->day_of_week !== $date->isoWeekday()) {
            throw ValidationException::withMessages(['timetable_entry_id' => 'That period is not on the timetable for this day.']);
        }

        if (! $this->absentStaffIds($date)->contains($entry->staff_id)) {
            throw ValidationException::withMessages(['timetable_entry_id' => "The class's teacher is not marked absent today."]);
        }

        if ($this->absentStaffIds($date)->contains($substitute->id) || ! $substitute->is_active) {
            throw ValidationException::withMessages(['substitute_staff_id' => "{$substitute->name} is not available today."]);
        }

        $teachesThen = TimetableEntry::query()->where('day_of_week', $entry->day_of_week)
            ->where('period_id', $entry->period_id)->where('staff_id', $substitute->id)->exists();
        $coversThen = ProxyAssignment::query()->whereDate('date', $date)->where('period_id', $entry->period_id)
            ->where('substitute_staff_id', $substitute->id)->where('timetable_entry_id', '!=', $entry->id)->exists();

        if ($teachesThen || $coversThen) {
            throw ValidationException::withMessages(['substitute_staff_id' => "{$substitute->name} already has a class in this period."]);
        }

        return DB::transaction(function () use ($date, $entry, $substitute, $userId) {
            $assignment = ProxyAssignment::query()->where('timetable_entry_id', $entry->id)->whereDate('date', $date)->lockForUpdate()->first()
                ?? new ProxyAssignment(['timetable_entry_id' => $entry->id, 'date' => $date->toDateString()]);

            $assignment->fill([
                'period_id' => $entry->period_id,
                'section_id' => $entry->section_id,
                'absent_staff_id' => $entry->staff_id,
                'substitute_staff_id' => $substitute->id,
                'assigned_by' => $userId,
            ])->save();

            return $assignment;
        });
    }
}
