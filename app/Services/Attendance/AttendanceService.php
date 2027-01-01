<?php

namespace App\Services\Attendance;

use App\Enums\AttendanceStatus;
use App\Enums\UserRole;
use App\Models\AttendanceSession;
use App\Models\Holiday;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\TimetableEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Student roll call. Designed for offline devices: every submission carries a
 * client UUID, so re-sending the same roll call (retry after a dropped
 * connection) is a no-op, and a later correction for the same section/day
 * simply replaces the earlier marks.
 */
class AttendanceService
{
    /** Sections this user may take attendance for. */
    public function sectionsFor(User $user): Builder
    {
        $query = Section::query()->where('is_active', true);

        if ($user->hasRole(UserRole::Teacher)) {
            $staffId = $user->staff_id ?? 0;
            $query->where(fn (Builder $q) => $q
                ->where('class_teacher_id', $staffId)
                ->orWhereIn('id', TimetableEntry::query()->where('staff_id', $staffId)->select('section_id')));
        }

        return $query;
    }

    public function canTake(User $user, Section $section): bool
    {
        return $this->sectionsFor($user)->whereKey($section->id)->exists();
    }

    /** Why a date is not a school day, or null when it is. */
    public function closedReason(CarbonInterface $date): ?string
    {
        $workingDays = tenant()->schoolOrFail()->working_days ?: [1, 2, 3, 4, 5, 6];

        if (! in_array($date->isoWeekday(), array_map('intval', $workingDays), true)) {
            return $date->format('l').' is not a school day';
        }

        $holiday = Holiday::query()->whereDate('date', $date)->value('name');

        return $holiday ? "Holiday: {$holiday}" : null;
    }

    /**
     * Save a roll call. Students not listed are Present.
     *
     * @param  array<int, string>  $marks  student_id => status (absent|late|leave|half_day|present)
     * @return array{session: AttendanceSession, duplicate: bool}
     */
    public function record(Section $section, CarbonInterface $date, array $marks, User $user, ?string $clientUuid = null, ?CarbonInterface $recordedAt = null): array
    {
        $date = CarbonImmutable::parse($date->toDateString());

        if ($date->isAfter(today())) {
            throw ValidationException::withMessages(['date' => 'Attendance cannot be marked for a future date.']);
        }

        if ($clientUuid && ($existing = AttendanceSession::query()->where('client_uuid', $clientUuid)->first())) {
            return ['session' => $existing, 'duplicate' => true];
        }

        return DB::transaction(function () use ($section, $date, $marks, $user, $clientUuid, $recordedAt) {
            $students = Student::query()->active()->where('section_id', $section->id)->pluck('id');
            $unknown = array_diff(array_map('intval', array_keys($marks)), $students->all());

            if ($unknown !== []) {
                throw ValidationException::withMessages(['records' => 'Some students are not in this section any more. Refresh the class list and try again.']);
            }

            $session = AttendanceSession::query()->lockForUpdate()
                ->where('section_id', $section->id)->whereDate('date', $date)->first()
                ?? new AttendanceSession(['section_id' => $section->id, 'date' => $date->toDateString()]);

            $session->fill([
                'taken_by' => $user->id,
                'client_uuid' => $clientUuid ?? $session->client_uuid,
                'recorded_at' => $recordedAt ?? now(),
                'synced_at' => now(),
            ])->save();

            $counts = ['present' => 0, 'absent' => 0, 'late' => 0, 'leave' => 0];
            $existing = $session->records()->get()->keyBy('student_id');

            foreach ($students as $studentId) {
                $status = AttendanceStatus::tryFrom($marks[$studentId] ?? 'present') ?? AttendanceStatus::Present;
                $record = $existing->get($studentId) ?? new StudentAttendance([
                    'attendance_session_id' => $session->id,
                    'student_id' => $studentId,
                    'date' => $date->toDateString(),
                ]);

                // A changed mark resets the alert flag so a wrong alert isn't treated as sent.
                if ($record->exists && $record->status !== $status) {
                    $record->alert_sent_at = null;
                }

                $record->status = $status;
                $record->save();

                $key = match ($status) {
                    AttendanceStatus::Absent => 'absent',
                    AttendanceStatus::Late => 'late',
                    AttendanceStatus::Leave => 'leave',
                    default => 'present',
                };
                $counts[$key]++;
            }

            // Students who left the section since an earlier roll call.
            $session->records()->whereNotIn('student_id', $students)->delete();

            $session->update([
                'present_count' => $counts['present'],
                'absent_count' => $counts['absent'],
                'late_count' => $counts['late'],
                'leave_count' => $counts['leave'],
            ]);

            return ['session' => $session, 'duplicate' => false];
        });
    }

    /**
     * Per-section summary for a day (for the office's attendance report).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function daySummary(CarbonInterface $date): Collection
    {
        $sessions = AttendanceSession::query()->whereDate('date', $date)->with('taker')->get()->keyBy('section_id');

        return Section::query()->where('is_active', true)
            ->with(['schoolClass', 'classTeacher'])
            ->withCount(['students as strength' => fn (Builder $q) => $q->active()])
            ->get()
            ->sortBy(fn (Section $s) => [$s->schoolClass->level, $s->name])
            ->values()
            ->map(fn (Section $s) => [
                'section_id' => $s->id,
                'name' => trim($s->schoolClass->name.' '.$s->name),
                'class_teacher' => $s->classTeacher?->name,
                'strength' => $s->strength,
                'taken' => $sessions->has($s->id),
                'taken_by' => $sessions->get($s->id)?->taker?->name,
                'present' => $sessions->get($s->id)?->present_count,
                'absent' => $sessions->get($s->id)?->absent_count,
                'late' => $sessions->get($s->id)?->late_count,
                'leave' => $sessions->get($s->id)?->leave_count,
            ]);
    }
}
