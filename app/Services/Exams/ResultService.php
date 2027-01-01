<?php

namespace App\Services\Exams;

use App\Enums\AttendanceStatus;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\ExamResult;
use App\Models\GradingScale;
use App\Models\Student;
use App\Models\StudentAttendance;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Turns entered marks into results: totals, percentage, grade, pass/fail and
 * class/section positions (competition ranking: 1, 2, 2, 4).
 *
 * Pass rule: every paper at or above its passing marks (absent = fail) and
 * the overall percentage at or above the scale's pass percentage.
 */
class ResultService
{
    /** @return int number of results written */
    public function compute(Exam $exam): int
    {
        $exam->loadMissing(['subjects', 'academicSession']);
        $scale = $exam->grading_scale_id
            ? GradingScale::query()->with('bands')->find($exam->grading_scale_id)
            : GradingScale::query()->with('bands')->where('is_default', true)->first();

        $papersByClass = $exam->subjects->groupBy('school_class_id');
        $marks = ExamMark::query()->whereIn('exam_subject_id', $exam->subjects->pluck('id'))->get()->groupBy('student_id');
        $attendance = $this->attendance($exam);

        return DB::transaction(function () use ($exam, $scale, $papersByClass, $marks, $attendance) {
            $rows = collect();

            foreach ($papersByClass as $classId => $papers) {
                $students = Student::query()->active()->where('school_class_id', $classId)->get();

                foreach ($students as $student) {
                    $studentMarks = $marks->get($student->id, collect())->keyBy('exam_subject_id');
                    $obtained = 0.0;
                    $total = 0;
                    $failedPaper = false;

                    foreach ($papers as $paper) {
                        $mark = $studentMarks->get($paper->id);
                        $total += $paper->total_marks;
                        $score = ($mark && ! $mark->is_absent) ? (float) $mark->obtained_marks : 0.0;
                        $obtained += $score;

                        if (! $mark || $mark->is_absent || ($paper->passing_marks && $score < $paper->passing_marks)) {
                            $failedPaper = true;
                        }
                    }

                    $percentage = $total > 0 ? round($obtained / $total * 100, 2) : 0.0;
                    $band = $scale?->bandFor($percentage);

                    $rows->push([
                        'student' => $student,
                        'total_obtained' => $obtained,
                        'total_marks' => $total,
                        'percentage' => $percentage,
                        'grade' => $band?->grade,
                        'remarks_en' => $band?->remarks_en,
                        'remarks_ur' => $band?->remarks_ur,
                        'is_pass' => ! $failedPaper && $percentage >= ($scale?->pass_percentage ?? 33),
                    ]);
                }
            }

            $classPositions = $this->rank($rows, fn ($r) => $r['student']->school_class_id);
            $sectionPositions = $this->rank($rows, fn ($r) => $r['student']->school_class_id.'-'.$r['student']->section_id);

            $existing = ExamResult::query()->where('exam_id', $exam->id)->get()->keyBy('student_id');

            foreach ($rows as $row) {
                $student = $row['student'];
                $result = $existing->get($student->id) ?? new ExamResult(['exam_id' => $exam->id, 'student_id' => $student->id]);

                $result->fill([
                    'school_class_id' => $student->school_class_id,
                    'section_id' => $student->section_id,
                    'total_obtained' => $row['total_obtained'],
                    'total_marks' => $row['total_marks'],
                    'percentage' => $row['percentage'],
                    'grade' => $row['grade'],
                    'is_pass' => $row['is_pass'],
                    'class_position' => $classPositions[$student->id],
                    'section_position' => $sectionPositions[$student->id],
                    'days_present' => $attendance[$student->id]['present'] ?? null,
                    'days_total' => $attendance[$student->id]['total'] ?? null,
                    'computed_at' => now(),
                ]);

                // Default principal remarks from the grade band; teachers' own remarks are kept.
                $result->principal_remarks_en ??= $row['remarks_en'];
                $result->principal_remarks_ur ??= $row['remarks_ur'];
                $result->save();
            }

            // Students who have left since an earlier computation.
            ExamResult::query()->where('exam_id', $exam->id)->whereNotIn('student_id', $rows->map(fn ($r) => $r['student']->id))->delete();

            return $rows->count();
        });
    }

    /**
     * Competition ranking within each group; only passing students are ranked.
     *
     * @return array<int, int|null> student_id => position
     */
    private function rank(Collection $rows, callable $group): array
    {
        $positions = [];

        foreach ($rows->groupBy($group) as $members) {
            $ranked = $members->filter(fn ($r) => $r['is_pass'])->sortByDesc('percentage')->values();
            $previous = null;
            $position = 0;

            foreach ($ranked as $i => $row) {
                if ($previous === null || $row['percentage'] < $previous) {
                    $position = $i + 1;
                    $previous = $row['percentage'];
                }
                $positions[$row['student']->id] = $position;
            }

            foreach ($members as $row) {
                $positions[$row['student']->id] ??= null;
            }
        }

        return $positions;
    }

    /**
     * Attendance from the start of the academic session to the end of the exam.
     *
     * @return array<int, array{present: int, total: int}>
     */
    private function attendance(Exam $exam): array
    {
        $from = $exam->academicSession?->starts_on;
        $to = $exam->ends_on ?? $exam->result_date ?? today();

        if (! $from) {
            return [];
        }

        return StudentAttendance::query()
            ->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)
            ->selectRaw('student_id, COUNT(*) as total, SUM(CASE WHEN status IN (?, ?, ?) THEN 1 ELSE 0 END) as present', [
                AttendanceStatus::Present->value, AttendanceStatus::Late->value, AttendanceStatus::HalfDay->value,
            ])
            ->groupBy('student_id')
            ->get()
            ->mapWithKeys(fn ($r) => [$r->student_id => ['present' => (int) $r->present, 'total' => (int) $r->total]])
            ->all();
    }
}
