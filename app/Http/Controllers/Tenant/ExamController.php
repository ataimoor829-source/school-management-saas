<?php

namespace App\Http\Controllers\Tenant;

use App\Enums\ExamType;
use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\ExamResult;
use App\Models\ExamSubject;
use App\Models\GradingScale;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Rules\TenantExists;
use App\Services\Attendance\AttendanceService;
use App\Services\Exams\ResultService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;

class ExamController extends Controller
{
    public function __construct(private readonly AttendanceService $access) {}

    public function index(): Response
    {
        $exams = Exam::query()->with('academicSession')->withCount(['subjects', 'results'])
            ->latest('starts_on')->latest('id')->get();

        return Inertia::render('exams/index', [
            'exams' => $exams->map(fn (Exam $e) => $this->summary($e)),
            'types' => collect(ExamType::cases())->map(fn ($t) => ['value' => $t->value, 'label' => $this->typeLabel($t)]),
            'scales' => GradingScale::query()->orderByDesc('is_default')->get(['id', 'name', 'is_default']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'name_ur' => ['nullable', 'string', 'max:60'],
            'type' => ['required', Rule::enum(ExamType::class)],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'grading_scale_id' => ['nullable', 'integer', TenantExists::in('grading_scales')],
            'default_total_marks' => ['required', 'integer', 'min:1', 'max:1000'],
        ]);

        $session = AcademicSession::current() ?? throw ValidationException::withMessages(['name' => 'Set up the current academic session first.']);

        $exam = DB::transaction(function () use ($data, $session) {
            $exam = Exam::create([
                ...collect($data)->except('default_total_marks')->all(),
                'academic_session_id' => $session->id,
                'status' => 'marks_entry',
            ]);

            // Start with every class's subjects; the office can adjust papers afterwards.
            foreach (SchoolClass::query()->where('is_active', true)->with('subjects')->get() as $class) {
                foreach ($class->subjects as $subject) {
                    $total = $data['type'] === ExamType::MonthlyTest->value ? $data['default_total_marks'] : ($subject->pivot->default_total_marks ?: $data['default_total_marks']);
                    ExamSubject::create([
                        'exam_id' => $exam->id,
                        'school_class_id' => $class->id,
                        'subject_id' => $subject->id,
                        'total_marks' => $total,
                        'passing_marks' => (int) ceil($total * 0.33),
                        'sort_order' => $subject->pivot->sort_order,
                    ]);
                }
            }

            return $exam;
        });

        return redirect()->route('exams.show', $exam)->with('success', "{$exam->name} created with papers for every class. Adjust marks below if needed.");
    }

    public function show(Request $request, Exam $exam): Response
    {
        $sections = $this->access->sectionsFor($request->user())->with('schoolClass')->get()
            ->sortBy(fn (Section $s) => [$s->schoolClass->level, $s->name])->values();

        $papers = $exam->subjects()->with('subject')->withCount(['marks as entered_count' => fn ($q) => $q->where(fn ($q) => $q->whereNotNull('obtained_marks')->orWhere('is_absent', true))])
            ->orderBy('sort_order')->get()->groupBy('school_class_id');
        $strength = Student::query()->active()->selectRaw('school_class_id, COUNT(*) as n')->groupBy('school_class_id')->pluck('n', 'school_class_id');

        return Inertia::render('exams/show', [
            'exam' => $this->summary($exam->loadCount(['subjects', 'results'])->load('academicSession')),
            'can_manage' => Gate::allows('manage-exams'),
            'classes' => SchoolClass::query()->whereIn('id', $sections->pluck('school_class_id')->unique())->orderBy('level')->get()
                ->map(fn (SchoolClass $c) => [
                    'id' => $c->id,
                    'name' => $c->name,
                    'strength' => (int) ($strength[$c->id] ?? 0),
                    'sections' => $sections->where('school_class_id', $c->id)->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])->values(),
                    'papers' => $papers->get($c->id, collect())->map(fn (ExamSubject $p) => [
                        'id' => $p->id,
                        'subject' => $p->subject->name,
                        'total_marks' => $p->total_marks,
                        'passing_marks' => $p->passing_marks,
                        'entered' => (int) $p->entered_count,
                    ])->values(),
                ]),
        ]);
    }

    public function updatePaper(Request $request, Exam $exam, ExamSubject $paper): RedirectResponse
    {
        abort_unless($paper->exam_id === $exam->id, 404);
        $this->ensureOpen($exam);

        $data = $request->validate([
            'total_marks' => ['required', 'integer', 'min:1', 'max:1000'],
            'passing_marks' => ['nullable', 'integer', 'min:0', 'lte:total_marks'],
        ]);

        if (ExamMark::query()->where('exam_subject_id', $paper->id)->where('obtained_marks', '>', $data['total_marks'])->exists()) {
            throw ValidationException::withMessages(['total_marks' => 'Some students already have more marks than this.']);
        }

        $paper->update($data);

        return back()->with('success', 'Paper updated.');
    }

    /** Spreadsheet-style entry: students down, papers across. */
    public function marks(Request $request, Exam $exam): Response
    {
        $section = $this->sectionFor($request, $request->integer('section_id'));
        $papers = $exam->subjects()->where('school_class_id', $section->school_class_id)->with('subject')->orderBy('sort_order')->get();
        $students = Student::query()->active()->where('section_id', $section->id)->orderBy('name')->get()
            ->sortBy(fn (Student $s) => [$s->roll_no === null ? 1 : 0, (int) $s->roll_no, $s->name])->values();
        $marks = ExamMark::query()->whereIn('exam_subject_id', $papers->pluck('id'))->whereIn('student_id', $students->pluck('id'))->get();

        return Inertia::render('exams/marks', [
            'exam' => ['id' => $exam->id, 'name' => $exam->name, 'status' => $exam->status],
            'section' => ['id' => $section->id, 'name' => trim($section->schoolClass->name.' '.$section->name)],
            'papers' => $papers->map(fn (ExamSubject $p) => ['id' => $p->id, 'subject' => $p->subject->name, 'total_marks' => $p->total_marks, 'passing_marks' => $p->passing_marks])->values(),
            'students' => $students->map(fn (Student $s) => ['id' => $s->id, 'name' => $s->name, 'roll_no' => $s->roll_no])->values(),
            'marks' => $marks->map(fn (ExamMark $m) => [
                'student_id' => $m->student_id,
                'paper_id' => $m->exam_subject_id,
                'value' => $m->is_absent ? 'A' : ($m->obtained_marks === null ? '' : rtrim(rtrim((string) $m->obtained_marks, '0'), '.')),
            ])->values(),
        ]);
    }

    public function saveMarks(Request $request, Exam $exam): RedirectResponse
    {
        $this->ensureOpen($exam);
        $data = $request->validate([
            'section_id' => ['required', 'integer'],
            'marks' => ['required', 'array', 'max:5000'],
            'marks.*.student_id' => ['required', 'integer'],
            'marks.*.paper_id' => ['required', 'integer'],
            'marks.*.value' => ['nullable', 'string', 'max:6'],
        ]);

        $section = $this->sectionFor($request, (int) $data['section_id']);
        $papers = $exam->subjects()->where('school_class_id', $section->school_class_id)->get()->keyBy('id');
        $students = Student::query()->active()->where('section_id', $section->id)->pluck('id')->flip();
        $errors = [];

        foreach ($data['marks'] as $i => $cell) {
            $paper = $papers->get($cell['paper_id']);
            if (! $paper || ! $students->has($cell['student_id'])) {
                $errors["marks.{$i}.value"] = 'This cell does not belong to the class.';

                continue;
            }
            $value = strtoupper(trim((string) ($cell['value'] ?? '')));
            if ($value !== '' && $value !== 'A' && (! is_numeric($value) || $value < 0 || $value > $paper->total_marks || fmod((float) $value * 2, 1.0) !== 0.0)) {
                $errors["marks.{$i}.value"] = "Marks must be between 0 and {$paper->total_marks} (halves allowed), or A for absent.";
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($data, $request) {
            $existing = ExamMark::query()->whereIn('exam_subject_id', collect($data['marks'])->pluck('paper_id')->unique())
                ->whereIn('student_id', collect($data['marks'])->pluck('student_id')->unique())->get()
                ->keyBy(fn ($m) => $m->exam_subject_id.'-'.$m->student_id);

            foreach ($data['marks'] as $cell) {
                $value = strtoupper(trim((string) ($cell['value'] ?? '')));
                $mark = $existing->get($cell['paper_id'].'-'.$cell['student_id'])
                    ?? new ExamMark(['exam_subject_id' => $cell['paper_id'], 'student_id' => $cell['student_id']]);

                $mark->fill([
                    'obtained_marks' => is_numeric($value) ? $value : null,
                    'is_absent' => $value === 'A',
                    'entered_by' => $request->user()->id,
                ]);

                if ($mark->isDirty() || ! $mark->exists) {
                    $mark->save();
                }
            }
        });

        return back()->with('success', 'Marks saved.');
    }

    public function compute(Exam $exam, ResultService $results): RedirectResponse
    {
        $count = $results->compute($exam);

        return redirect()->route('exams.results', $exam)->with('success', "Results calculated for {$count} students.");
    }

    public function publish(Request $request, Exam $exam, ResultService $results): RedirectResponse
    {
        $publish = $request->boolean('publish', true);

        if ($publish) {
            $results->compute($exam);
        }

        $exam->update(['status' => $publish ? 'published' : 'marks_entry', 'published_at' => $publish ? now() : null, 'result_date' => $publish ? ($exam->result_date ?? today()) : $exam->result_date]);

        return back()->with('success', $publish ? 'Result published. Marks are now locked.' : 'Result unlocked for corrections.');
    }

    public function results(Request $request, Exam $exam): Response
    {
        $sections = $this->access->sectionsFor($request->user())->with('schoolClass')->get()
            ->sortBy(fn (Section $s) => [$s->schoolClass->level, $s->name])->values();
        $sectionId = $request->integer('section_id') ?: $sections->first()?->id;
        $section = $sections->firstWhere('id', $sectionId);

        $results = $section ? ExamResult::query()->where('exam_id', $exam->id)->where('section_id', $section->id)
            ->with('student')->orderByRaw('class_position IS NULL')->orderBy('class_position')->orderByDesc('percentage')->get() : collect();

        return Inertia::render('exams/results', [
            'exam' => $this->summary($exam->loadCount(['subjects', 'results'])->load('academicSession')),
            'can_manage' => Gate::allows('manage-exams'),
            'sections' => $sections->map(fn ($s) => ['id' => $s->id, 'name' => trim($s->schoolClass->name.' '.$s->name)]),
            'section_id' => $section?->id,
            'results' => $results->map(fn (ExamResult $r) => [
                'id' => $r->id,
                'student_id' => $r->student_id,
                'student' => $r->student->name,
                'roll_no' => $r->student->roll_no,
                'total_obtained' => (float) $r->total_obtained,
                'total_marks' => $r->total_marks,
                'percentage' => (float) $r->percentage,
                'grade' => $r->grade,
                'is_pass' => $r->is_pass,
                'class_position' => $r->class_position,
                'section_position' => $r->section_position,
                'teacher_remarks_en' => $r->teacher_remarks_en,
                'teacher_remarks_ur' => $r->teacher_remarks_ur,
            ]),
        ]);
    }

    public function remarks(Request $request, Exam $exam, ExamResult $result): RedirectResponse
    {
        abort_unless($result->exam_id === $exam->id, 404);
        $this->sectionFor($request, (int) $result->section_id);

        $result->update($request->validate([
            'teacher_remarks_en' => ['nullable', 'string', 'max:500'],
            'teacher_remarks_ur' => ['nullable', 'string', 'max:500'],
        ]));

        return back()->with('success', 'Remarks saved.');
    }

    /** Printable bilingual report cards for a section (or one student). */
    public function reportCards(Request $request, Exam $exam): View
    {
        $section = $this->sectionFor($request, $request->integer('section_id'));
        $results = ExamResult::query()->where('exam_id', $exam->id)->where('section_id', $section->id)
            ->when($request->integer('student_id'), fn ($q, $id) => $q->where('student_id', $id))
            ->with(['student.family', 'student.schoolClass', 'student.section'])
            ->get()->sortBy(fn ($r) => [$r->student->roll_no === null ? 1 : 0, (int) $r->student->roll_no, $r->student->name])->values();

        abort_if($results->isEmpty(), 404, 'Calculate the results first.');

        $papers = $exam->subjects()->where('school_class_id', $section->school_class_id)->with('subject')->orderBy('sort_order')->get();
        $marks = ExamMark::query()->whereIn('exam_subject_id', $papers->pluck('id'))->whereIn('student_id', $results->pluck('student_id'))->get()
            ->groupBy('student_id');
        $highest = $marks->flatten()->groupBy('exam_subject_id')->map(fn ($m) => $m->max(fn ($x) => (float) $x->obtained_marks));
        $scale = GradingScale::query()->with('bands')->find($exam->grading_scale_id) ?? GradingScale::query()->with('bands')->where('is_default', true)->first();

        return view('print.report-card', [
            'school' => tenant()->schoolOrFail(),
            'exam' => $exam->load('academicSession'),
            'results' => $results,
            'papers' => $papers,
            'marks' => $marks,
            'highest' => $highest,
            'scale' => $scale,
            'classSize' => ExamResult::query()->where('exam_id', $exam->id)->where('school_class_id', $section->school_class_id)->count(),
            'autoprint' => $request->boolean('autoprint'),
        ]);
    }

    private function sectionFor(Request $request, int $sectionId): Section
    {
        $section = $this->access->sectionsFor($request->user())->with('schoolClass')->find($sectionId);
        abort_if($section === null, 403, 'You cannot open this class.');

        return $section;
    }

    private function ensureOpen(Exam $exam): void
    {
        if ($exam->status === 'published') {
            throw ValidationException::withMessages(['marks' => 'This result is published. Unlock it before changing marks.']);
        }
    }

    /** @return array<string, mixed> */
    private function summary(Exam $e): array
    {
        return [
            'id' => $e->id,
            'name' => $e->name,
            'name_ur' => $e->name_ur,
            'type' => $e->type->value,
            'type_label' => $this->typeLabel($e->type),
            'session' => $e->academicSession?->name,
            'starts_on' => $e->starts_on?->toDateString(),
            'ends_on' => $e->ends_on?->toDateString(),
            'status' => $e->status,
            'published_at' => $e->published_at?->toIso8601String(),
            'papers' => $e->subjects_count ?? null,
            'results' => $e->results_count ?? null,
        ];
    }

    private function typeLabel(ExamType $type): string
    {
        return match ($type) {
            ExamType::MonthlyTest => 'Monthly test',
            ExamType::MidTerm => 'Mid-term',
            ExamType::Final => 'Final',
            ExamType::Other => 'Other',
        };
    }
}
