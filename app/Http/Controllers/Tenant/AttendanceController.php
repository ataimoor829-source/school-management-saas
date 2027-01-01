<?php

namespace App\Http\Controllers\Tenant;

use App\Enums\AttendanceStatus;
use App\Http\Controllers\Controller;
use App\Models\AttendanceSession;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Services\Attendance\AttendanceService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AttendanceController extends Controller
{
    public function __construct(private readonly AttendanceService $attendance) {}

    /**
     * The roll-call screen. It receives every section the user may take with
     * its roster, so it keeps working offline (the page is cached by the
     * service worker and rosters are mirrored into IndexedDB).
     */
    public function index(Request $request): Response
    {
        $date = CarbonImmutable::parse($request->validate(['date' => ['nullable', 'date', 'before_or_equal:today']])['date'] ?? today());

        $sections = $this->attendance->sectionsFor($request->user())
            ->with(['schoolClass', 'students' => fn ($q) => $q->active()->orderBy('name')])
            ->get()
            ->sortBy(fn (Section $s) => [$s->schoolClass->level, $s->name])
            ->values();

        $sessions = AttendanceSession::query()->whereDate('date', $date)->whereIn('section_id', $sections->pluck('id'))
            ->with(['records' => fn ($q) => $q->where('status', '!=', AttendanceStatus::Present)])
            ->get()->keyBy('section_id');

        return Inertia::render('attendance/index', [
            'date' => $date->toDateString(),
            'closed' => $this->attendance->closedReason($date),
            'sections' => $sections->map(fn (Section $s) => [
                'id' => $s->id,
                'name' => trim($s->schoolClass->name.' '.$s->name),
                'students' => $s->students->sortBy([
                    fn (Student $a, Student $b) => strnatcmp((string) $a->roll_no ?: 'zzz', (string) $b->roll_no ?: 'zzz'),
                    fn (Student $a, Student $b) => strcmp($a->name, $b->name),
                ])->map(fn (Student $st) => [
                    'id' => $st->id,
                    'name' => $st->name,
                    'roll_no' => $st->roll_no,
                    'gender' => $st->gender,
                ])->values(),
                'taken' => $sessions->get($s->id) ? [
                    'at' => $sessions->get($s->id)->synced_at?->toIso8601String(),
                    'marks' => $sessions->get($s->id)->records->mapWithKeys(fn ($r) => [$r->student_id => $r->status->value]),
                ] : null,
            ]),
        ]);
    }

    /**
     * Receive one or more roll calls (from the outbox of an offline device).
     * Each is saved independently so one bad record doesn't block the rest.
     */
    public function sync(Request $request): JsonResponse
    {
        $data = $request->validate([
            'sessions' => ['required', 'array', 'max:50'],
            'sessions.*.client_uuid' => ['required', 'uuid'],
            'sessions.*.section_id' => ['required', 'integer'],
            'sessions.*.date' => ['required', 'date_format:Y-m-d'],
            'sessions.*.recorded_at' => ['nullable', 'date'],
            'sessions.*.marks' => ['present', 'array'],
            'sessions.*.marks.*' => [Rule::enum(AttendanceStatus::class)],
        ]);

        $results = [];

        foreach ($data['sessions'] as $payload) {
            $section = Section::query()->find($payload['section_id']);

            if (! $section || ! $this->attendance->canTake($request->user(), $section)) {
                $results[] = ['client_uuid' => $payload['client_uuid'], 'ok' => false, 'error' => 'You cannot take attendance for this class.'];

                continue;
            }

            try {
                $saved = $this->attendance->record(
                    $section,
                    CarbonImmutable::parse($payload['date']),
                    $payload['marks'],
                    $request->user(),
                    $payload['client_uuid'],
                    isset($payload['recorded_at']) ? CarbonImmutable::parse($payload['recorded_at']) : null,
                );
                $session = $saved['session'];
                $results[] = [
                    'client_uuid' => $payload['client_uuid'],
                    'ok' => true,
                    'duplicate' => $saved['duplicate'],
                    'counts' => [
                        'present' => $session->present_count,
                        'absent' => $session->absent_count,
                        'late' => $session->late_count,
                        'leave' => $session->leave_count,
                    ],
                ];
            } catch (ValidationException $e) {
                $results[] = ['client_uuid' => $payload['client_uuid'], 'ok' => false, 'error' => collect($e->errors())->flatten()->first()];
            }
        }

        return response()->json(['results' => $results]);
    }

    /** Office view: which classes have been marked today, and who is absent. */
    public function report(Request $request): Response
    {
        $date = CarbonImmutable::parse($request->validate(['date' => ['nullable', 'date']])['date'] ?? today());

        $absentees = StudentAttendance::query()->whereDate('date', $date)
            ->whereIn('status', [AttendanceStatus::Absent, AttendanceStatus::Late, AttendanceStatus::Leave])
            ->with(['student.family', 'student.schoolClass', 'student.section'])
            ->get()
            ->sortBy(fn ($a) => [$a->student->schoolClass->level, $a->student->section?->name, $a->student->name])
            ->values()
            ->map(fn (StudentAttendance $a) => [
                'id' => $a->id,
                'status' => $a->status->value,
                'student' => $a->student->name,
                'class' => trim($a->student->schoolClass->name.' '.($a->student->section?->name ?? '')),
                'family_id' => $a->student->family_id,
                'father_name' => $a->student->family->father_name,
                'phone' => $a->student->family->primary_whatsapp_number,
                'alert_sent' => $a->alert_sent_at !== null,
            ]);

        return Inertia::render('attendance/report', [
            'date' => $date->toDateString(),
            'closed' => $this->attendance->closedReason($date),
            'sections' => $this->attendance->daySummary($date),
            'absentees' => $absentees,
            'can_queue_alerts' => Gate::allows('manage-fees'),
        ]);
    }
}
