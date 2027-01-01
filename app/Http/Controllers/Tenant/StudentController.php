<?php

namespace App\Http\Controllers\Tenant;

use App\Enums\StudentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StudentRequest;
use App\Http\Resources\FamilyResource;
use App\Http\Resources\StudentResource;
use App\Models\AcademicSession;
use App\Models\Family;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\TransportRoute;
use App\Services\NumberSequence;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class StudentController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'class_id' => ['nullable', 'integer'],
            'section_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::enum(StudentStatus::class)],
        ]);
        $filters['status'] ??= StudentStatus::Active->value;

        $search = trim((string) ($filters['search'] ?? ''));

        $students = Student::query()
            ->with(['family', 'schoolClass', 'section'])
            ->where('students.status', $filters['status'])
            ->when($filters['class_id'] ?? null, fn (Builder $q, $id) => $q->where('students.school_class_id', $id))
            ->when($filters['section_id'] ?? null, fn (Builder $q, $id) => $q->where('students.section_id', $id))
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('students.name', 'like', "%{$search}%")
                ->orWhere('students.admission_no', $search)
                ->orWhereHas('family', fn (Builder $f) => $f->where('father_name', 'like', "%{$search}%")->orWhere('family_code', $search))))
            ->join('school_classes', 'school_classes.id', '=', 'students.school_class_id')
            ->orderBy('school_classes.level')->orderBy('students.section_id')->orderBy('students.name')
            ->select('students.*')
            ->paginate(30)
            ->withQueryString();

        return Inertia::render('students/index', [
            'students' => StudentResource::collection($students),
            'filters' => $filters,
            'classes' => $this->classOptions(),
        ]);
    }

    public function create(Request $request): Response
    {
        $family = $request->integer('family_id') ? Family::query()->find($request->integer('family_id')) : null;

        return Inertia::render('students/form', [
            'student' => null,
            'family' => $family ? FamilyResource::make($family) : null,
            ...$this->formOptions(),
        ]);
    }

    public function store(StudentRequest $request, NumberSequence $numbers): RedirectResponse
    {
        $student = DB::transaction(function () use ($request, $numbers) {
            $student = Student::create([
                ...$request->validated(),
                'status' => $request->validated('status', StudentStatus::Active->value),
                'admission_no' => $numbers->admissionNo(),
            ]);

            if ($session = AcademicSession::current()) {
                StudentEnrollment::create([
                    'student_id' => $student->id,
                    'academic_session_id' => $session->id,
                    'school_class_id' => $student->school_class_id,
                    'section_id' => $student->section_id,
                    'roll_no' => $student->roll_no,
                ]);
            }

            return $student;
        });

        return redirect()->route('families.show', $student->family_id)
            ->with('success', "{$student->name} admitted (Admission No. {$student->admission_no}).");
    }

    public function edit(Student $student): Response
    {
        $student->load('family');

        return Inertia::render('students/form', [
            'student' => StudentResource::make($student),
            'family' => FamilyResource::make($student->family),
            ...$this->formOptions(),
        ]);
    }

    public function update(StudentRequest $request, Student $student): RedirectResponse
    {
        DB::transaction(function () use ($request, $student) {
            $student->update($request->validated());

            if ($session = AcademicSession::current()) {
                StudentEnrollment::query()->updateOrCreate(
                    ['student_id' => $student->id, 'academic_session_id' => $session->id],
                    ['school_class_id' => $student->school_class_id, 'section_id' => $student->section_id, 'roll_no' => $student->roll_no],
                );
            }
        });

        return redirect()->route('families.show', $student->family_id)->with('success', "{$student->name}'s record updated.");
    }

    /** @return array<string, mixed> */
    private function formOptions(): array
    {
        return [
            'classes' => $this->classOptions(),
            'routes' => TransportRoute::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'monthly_fee']),
        ];
    }

    private function classOptions()
    {
        return SchoolClass::query()->where('is_active', true)->orderBy('level')
            ->with(['sections' => fn ($q) => $q->where('is_active', true)->orderBy('name')])
            ->get()
            ->map(fn (SchoolClass $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'sections' => $c->sections->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])->values(),
            ]);
    }
}
