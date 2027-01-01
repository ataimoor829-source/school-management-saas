<?php

namespace Database\Seeders\Demo;

use App\Enums\AttendanceStatus;
use App\Enums\CashDirection;
use App\Enums\ExamType;
use App\Enums\LeaveType;
use App\Models\AcademicSession;
use App\Models\AttendanceSession;
use App\Models\CashCategory;
use App\Models\CashEntry;
use App\Models\CashRegisterDay;
use App\Models\ClassSubject;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\ExamSubject;
use App\Models\GradingScale;
use App\Models\Holiday;
use App\Models\Period;
use App\Models\SalaryAdvance;
use App\Models\School;
use App\Models\Section;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\TimetableEntry;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Day-to-day demo data for the Phase 4 screens: December roll calls, staff
 * attendance, a clash-free timetable, a marked mid-term exam, the petty-cash
 * ledger with daily closings, and salary advances.
 */
class DemoOperationsSeeder extends Seeder
{
    private DemoRandom $rng;

    public function run(TenantContext $tenant): void
    {
        $this->rng = new DemoRandom(1965);
        $school = School::query()->where('slug', DemoSchoolSeeder::SLUG)->firstOrFail();

        $tenant->runAs($school, function () {
            $clerk = User::query()->where('school_id', tenant()->id())->where('email', 'clerk@alnoor.test')->firstOrFail();
            $days = $this->schoolDays('2026-12-01', '2026-12-21');

            $this->timetable();
            $this->attendance($days->slice(-6), $clerk);
            $this->midTermExam($clerk);
            $this->pettyCash($days, $clerk);
            $this->salaryAdvances($clerk);
        });
    }

    /** Mon–Sat, excluding holidays. */
    private function schoolDays(string $from, string $to)
    {
        $holidays = Holiday::query()->pluck('date')->map->toDateString()->all();

        return collect(CarbonImmutable::parse($from)->daysUntil($to))
            ->map(fn ($d) => CarbonImmutable::instance($d))
            ->reject(fn (CarbonImmutable $d) => $d->isSunday() || in_array($d->toDateString(), $holidays, true))
            ->values();
    }

    /** Greedy, clash-free timetable: no teacher in two sections in the same slot. */
    private function timetable(): void
    {
        $periods = Period::query()->where('is_break', false)->orderBy('number')->get();
        $teachers = Staff::query()->where('designation', 'Teacher')->orderBy('id')->get();
        $sections = Section::query()->with('schoolClass')->get()->sortBy(fn ($s) => [$s->schoolClass->level, $s->name]);
        $subjectsByClass = ClassSubject::query()->orderBy('sort_order')->get()->groupBy('school_class_id');
        $busy = [];

        foreach (range(1, 6) as $day) {
            foreach ($sections as $section) {
                $subjects = $subjectsByClass->get($section->school_class_id)->pluck('subject_id')->values();

                foreach ($periods as $i => $period) {
                    $teacher = $teachers->first(fn (Staff $t) => ! isset($busy[$day][$period->id][$t->id])
                        && ($t->id + $i + $section->id) % 3 !== 0)   // spread load so some teachers stay free for proxies
                        ?? $teachers->first(fn (Staff $t) => ! isset($busy[$day][$period->id][$t->id]));

                    if ($teacher === null) {
                        continue;
                    }

                    $busy[$day][$period->id][$teacher->id] = true;
                    TimetableEntry::create([
                        'section_id' => $section->id,
                        'period_id' => $period->id,
                        'day_of_week' => $day,
                        'subject_id' => $subjects[($i + $day) % $subjects->count()],
                        'staff_id' => $teacher->id,
                    ]);
                }
            }
        }
    }

    private function attendance($days, User $clerk): void
    {
        $sections = Section::query()->with(['students' => fn ($q) => $q->active()])->get();
        $staff = Staff::query()->active()->get();

        foreach ($days as $day) {
            foreach ($sections as $section) {
                $session = AttendanceSession::create([
                    'section_id' => $section->id,
                    'date' => $day,
                    'taken_by' => $clerk->id,
                    'recorded_at' => $day->setTime(8, $this->rng->int(5, 25)),
                    'synced_at' => $day->setTime(8, 30),
                ]);

                $counts = ['present' => 0, 'absent' => 0, 'late' => 0, 'leave' => 0];

                foreach ($section->students as $student) {
                    $status = (string) $this->rng->weighted(['present' => 900, 'absent' => 55, 'late' => 35, 'leave' => 10]);
                    $counts[$status]++;

                    StudentAttendance::create([
                        'attendance_session_id' => $session->id,
                        'student_id' => $student->id,
                        'date' => $day,
                        'status' => AttendanceStatus::from($status),
                    ]);
                }

                $session->update([
                    'present_count' => $counts['present'],
                    'absent_count' => $counts['absent'],
                    'late_count' => $counts['late'],
                    'leave_count' => $counts['leave'],
                ]);
            }

            foreach ($staff as $member) {
                $status = (string) $this->rng->weighted(['present' => 92, 'late' => 4, 'leave' => 4]);

                StaffAttendance::create([
                    'staff_id' => $member->id,
                    'date' => $day,
                    'status' => AttendanceStatus::from($status),
                    'leave_type' => $status === 'leave' ? $this->rng->pick([LeaveType::Casual, LeaveType::Sick, LeaveType::Unpaid]) : null,
                    'check_in_at' => $status === 'leave' ? null : ($status === 'late' ? '08:'.$this->rng->int(15, 45) : '07:'.$this->rng->int(40, 59)),
                    'check_out_at' => $status === 'leave' ? null : '13:'.str_pad((string) $this->rng->int(15, 40), 2, '0', STR_PAD_LEFT),
                    'marked_by' => $clerk->id,
                ]);
            }
        }
    }

    /** Mid-term (October) with marks entered; results are computed by the Phase 4 result calculator. */
    private function midTermExam(User $clerk): void
    {
        $exam = Exam::create([
            'academic_session_id' => AcademicSession::current()->id,
            'grading_scale_id' => GradingScale::query()->where('is_default', true)->value('id'),
            'name' => 'Mid-Term Examination 2026',
            'name_ur' => 'ششماہی امتحان ۲۰۲۶',
            'type' => ExamType::MidTerm,
            'starts_on' => '2026-10-12',
            'ends_on' => '2026-10-22',
            'status' => 'marks_entry',
        ]);

        $students = Student::query()->active()->get()->groupBy('school_class_id');

        foreach (ClassSubject::query()->orderBy('sort_order')->get() as $i => $classSubject) {
            $paper = ExamSubject::create([
                'exam_id' => $exam->id,
                'school_class_id' => $classSubject->school_class_id,
                'subject_id' => $classSubject->subject_id,
                'total_marks' => $classSubject->default_total_marks,
                'passing_marks' => (int) ceil($classSubject->default_total_marks * 0.33),
                'paper_date' => CarbonImmutable::parse('2026-10-12')->addWeekdays($classSubject->sort_order),
                'sort_order' => $classSubject->sort_order,
            ]);

            foreach ($students->get($classSubject->school_class_id, collect()) as $student) {
                $absent = $this->rng->chance(0.02);
                // Each student has a stable ability (by id) plus per-paper noise.
                $ability = 45 + ($student->id * 37 % 45);
                $percent = max(15, min(100, $ability + $this->rng->int(-15, 15)));

                ExamMark::create([
                    'exam_subject_id' => $paper->id,
                    'student_id' => $student->id,
                    'obtained_marks' => $absent ? null : round($paper->total_marks * $percent / 100 * 2) / 2,
                    'is_absent' => $absent,
                    'entered_by' => $clerk->id,
                ]);
            }
        }
    }

    private function pettyCash($days, User $clerk): void
    {
        $out = CashCategory::query()->where('direction', CashDirection::Out)->whereNull('code')->get()->keyBy('name');
        $in = CashCategory::query()->where('direction', CashDirection::In)->whereNull('code')->get()->keyBy('name');

        foreach ($days as $day) {
            $entries = [
                ['Tea & Refreshments', $this->rng->int(3, 8) * 50, 'Staff tea, biscuits', 'Cafe Ramzan'],
            ];

            if ($this->rng->chance(0.55)) {
                $entries[] = ['Generator Fuel', $this->rng->int(4, 10) * 290, 'Diesel for generator (load shedding)', 'PSO, Johar Town'];
            }
            if ($this->rng->chance(0.3)) {
                $entries[] = ['Stationery & Printing', $this->rng->int(2, 12) * 100, 'Chalk, markers, photocopies', 'Ilmi Stationers'];
            }
            if ($this->rng->chance(0.15)) {
                $entries[] = ['Repair & Maintenance', $this->rng->int(5, 30) * 100, 'Fan / plumbing repair', 'Local electrician'];
            }
            if ($day->day === 7) {
                $entries[] = ['Utility Bills', 18450, 'LESCO electricity bill (Nov)', 'LESCO'];
                $entries[] = ['Utility Bills', 3120, 'SNGPL gas bill', 'SNGPL'];
            }
            if ($this->rng->chance(0.2)) {
                $entries[] = ['Cleaning Supplies', $this->rng->int(3, 9) * 100, 'Phenyl, brooms', 'Bismillah General Store'];
            }

            foreach ($entries as [$category, $amount, $description, $party]) {
                CashEntry::create([
                    'entry_date' => $day, 'direction' => CashDirection::Out, 'cash_category_id' => $out[$category]->id,
                    'amount' => $amount, 'description' => $description, 'party_name' => $party, 'recorded_by' => $clerk->id,
                ]);
            }

            if ($this->rng->chance(0.25)) {
                CashEntry::create([
                    'entry_date' => $day, 'direction' => CashDirection::In, 'cash_category_id' => $in['Uniform / Book Sales']->id,
                    'amount' => $this->rng->int(2, 8) * 450, 'description' => 'Uniform / book sale', 'recorded_by' => $clerk->id,
                ]);
            }
        }

        // Daily closings. Owner collects most of the cash on Saturdays.
        $opening = 15000;

        foreach ($days as $day) {
            $totals = CashEntry::query()->valid()->whereDate('entry_date', $day)
                ->selectRaw('direction, SUM(amount) as total')->groupBy('direction')->pluck('total', 'direction');
            $totalIn = (int) ($totals['in'] ?? 0);
            $totalOut = (int) ($totals['out'] ?? 0);
            $expected = $opening + $totalIn - $totalOut;
            $variance = $this->rng->chance(0.1) ? -$this->rng->int(1, 4) * 50 : 0;
            $counted = $expected + $variance;
            $handed = $day->isSaturday() ? max(0, $counted - 10000) : 0;

            CashRegisterDay::create([
                'date' => $day, 'opening_balance' => $opening, 'total_in' => $totalIn, 'total_out' => $totalOut,
                'expected_closing' => $expected, 'counted_cash' => $counted, 'variance' => $variance,
                'handed_to_owner' => $handed, 'closing_balance' => $counted - $handed,
                'notes' => $variance ? 'Short by '.abs($variance).', change given to parent' : null,
                'closed_by' => $clerk->id, 'closed_at' => $day->setTime(14, 30),
            ]);

            $opening = $counted - $handed;
        }
    }

    private function salaryAdvances(User $clerk): void
    {
        $staff = Staff::query()->orderBy('id')->get();

        foreach ([[16, 10000, 2500, 'Daughter\'s wedding'], [17, 5000, null, 'Medical'], [3, 8000, 2000, 'Rent']] as [$index, $amount, $installment, $reason]) {
            $member = $staff->get($index);

            if ($member) {
                SalaryAdvance::create([
                    'staff_id' => $member->id, 'amount' => $amount, 'given_on' => '2026-12-05',
                    'monthly_installment' => $installment, 'reason' => $reason, 'approved_by' => $clerk->id,
                ]);
            }
        }
    }
}
