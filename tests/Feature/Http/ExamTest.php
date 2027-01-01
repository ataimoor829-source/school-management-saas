<?php

namespace Tests\Feature\Http;

use App\Enums\UserRole;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\ExamResult;
use App\Models\ExamSubject;
use App\Models\GradeBand;
use App\Models\GradingScale;
use App\Models\Section;
use App\Models\Staff;
use App\Models\Student;
use App\Models\Subject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\ActsAsSchoolUser;
use Tests\Concerns\BuildsFeeSetup;
use Tests\TestCase;

class ExamTest extends TestCase
{
    use ActsAsSchoolUser, BuildsFeeSetup, RefreshDatabase;

    private Section $fiveA;

    private Exam $exam;

    /** @var array<string, Student> */
    private array $kids = [];

    private ExamSubject $english;

    private ExamSubject $maths;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->setUpFeeSchool();

        $scale = GradingScale::query()->create(['name' => 'Default', 'pass_percentage' => 33, 'is_default' => true]);
        foreach ([['A+', 80, 'Excellent', 'شاندار'], ['A', 70, 'Very good', 'بہت اچھا'], ['B', 60, 'Good', 'اچھا'], ['C', 50, 'Fair', 'مناسب'], ['D', 33, 'Needs effort', 'محنت کی ضرورت'], ['F', 0, 'Fail', 'ناکام']] as [$g, $min, $en, $ur]) {
            GradeBand::query()->create(['grading_scale_id' => $scale->id, 'grade' => $g, 'min_percentage' => $min, 'max_percentage' => 100, 'remarks_en' => $en, 'remarks_ur' => $ur]);
        }

        $this->fiveA = Section::factory()->create(['school_class_id' => $this->class5->id, 'name' => 'A']);
        $family = $this->family();
        foreach (['Ali', 'Sara', 'Hamza', 'Zoya'] as $i => $name) {
            $this->kids[$name] = $this->student($family, $this->class5, ['name' => $name, 'section_id' => $this->fiveA->id, 'roll_no' => (string) ($i + 1)]);
        }

        $english = Subject::query()->create(['name' => 'English']);
        $maths = Subject::query()->create(['name' => 'Maths']);
        $this->class5->subjects()->attach($english->id, ['school_id' => $this->school->id, 'default_total_marks' => 100, 'sort_order' => 1]);
        $this->class5->subjects()->attach($maths->id, ['school_id' => $this->school->id, 'default_total_marks' => 100, 'sort_order' => 2]);

        $this->actingAsRole(UserRole::Clerk);
        $this->post($this->url('exams'), ['name' => 'Mid-Term', 'type' => 'mid_term', 'default_total_marks' => 100])->assertRedirect();
        $this->exam = Exam::query()->sole();
        [$this->english, $this->maths] = ExamSubject::query()->orderBy('sort_order')->get()->all();
    }

    /** @param array<string, array{0: string, 1: string}> $grid name => [english, maths] */
    private function enter(array $grid): TestResponse
    {
        $marks = [];
        foreach ($grid as $name => [$en, $ma]) {
            $marks[] = ['student_id' => $this->kids[$name]->id, 'paper_id' => $this->english->id, 'value' => $en];
            $marks[] = ['student_id' => $this->kids[$name]->id, 'paper_id' => $this->maths->id, 'value' => $ma];
        }

        return $this->post($this->url("exams/{$this->exam->id}/marks"), ['section_id' => $this->fiveA->id, 'marks' => $marks]);
    }

    public function test_creating_an_exam_creates_papers_from_class_subjects(): void
    {
        $this->assertSame(2, ExamSubject::query()->count());
        $this->assertSame(33, $this->english->passing_marks);

        $this->get($this->url("exams/{$this->exam->id}"))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('exams/show')->has('classes', 1)->where('classes.0.strength', 4)->has('classes.0.papers', 2));
    }

    public function test_marks_grid_saves_numbers_halves_and_absent(): void
    {
        $this->enter(['Ali' => ['85', '90.5'], 'Sara' => ['a', '']])->assertSessionHasNoErrors();

        $this->assertSame('90.50', ExamMark::query()->where('student_id', $this->kids['Ali']->id)->where('exam_subject_id', $this->maths->id)->value('obtained_marks'));
        $sara = ExamMark::query()->where('student_id', $this->kids['Sara']->id)->where('exam_subject_id', $this->english->id)->sole();
        $this->assertTrue($sara->is_absent);

        $this->get($this->url("exams/{$this->exam->id}/marks?section_id={$this->fiveA->id}"))
            ->assertInertia(fn (Assert $page) => $page->component('exams/marks')->has('students', 4)->has('papers', 2)
                ->where('marks', fn ($marks) => collect($marks)->contains(fn ($m) => $m['value'] === '90.5') && collect($marks)->contains(fn ($m) => $m['value'] === 'A')));
    }

    public function test_marks_above_the_total_or_odd_fractions_are_rejected(): void
    {
        $this->enter(['Ali' => ['101', '50']])->assertSessionHasErrors('marks.0.value');
        $this->enter(['Ali' => ['50', '40.3']])->assertSessionHasErrors('marks.1.value');
        $this->assertSame(0, ExamMark::query()->count());
    }

    public function test_results_compute_grades_pass_fail_and_tied_positions(): void
    {
        $this->enter([
            'Ali' => ['80', '90'],    // 85%  A+
            'Sara' => ['90', '80'],   // 85%  A+ (tied first)
            'Hamza' => ['60', '50'],  // 55%  C
            'Zoya' => ['90', '20'],   // 55% overall but failed maths (pass 33)
        ]);

        $this->post($this->url("exams/{$this->exam->id}/compute"))->assertRedirect();

        $r = ExamResult::query()->with('student')->get()->keyBy(fn ($r) => $r->student->name);
        $this->assertSame([1, 1, 3, null], [$r['Ali']->class_position, $r['Sara']->class_position, $r['Hamza']->class_position, $r['Zoya']->class_position]);
        $this->assertSame('A+', $r['Ali']->grade);
        $this->assertSame('C', $r['Hamza']->grade);
        $this->assertFalse($r['Zoya']->is_pass);
        $this->assertSame('85.00', $r['Ali']->percentage);
        $this->assertSame('Excellent', $r['Ali']->principal_remarks_en);
    }

    public function test_absent_paper_fails_the_student(): void
    {
        $this->enter(['Ali' => ['A', '100'], 'Sara' => ['50', '50'], 'Hamza' => ['50', '50'], 'Zoya' => ['50', '50']]);
        $this->post($this->url("exams/{$this->exam->id}/compute"));

        $this->assertFalse(ExamResult::query()->where('student_id', $this->kids['Ali']->id)->value('is_pass'));
    }

    public function test_publishing_locks_marks_and_report_cards_print(): void
    {
        $this->enter(['Ali' => ['80', '90'], 'Sara' => ['70', '60'], 'Hamza' => ['60', '50'], 'Zoya' => ['40', '40']]);

        $this->actingAsRole(UserRole::Owner);
        $this->post($this->url("exams/{$this->exam->id}/publish"), ['publish' => true])->assertSessionHas('success');
        $this->assertSame('published', $this->exam->fresh()->status);
        $this->assertSame(4, ExamResult::query()->count());

        $this->enter(['Ali' => ['10', '10']])->assertSessionHasErrors('marks');

        $result = ExamResult::query()->where('student_id', $this->kids['Ali']->id)->sole();
        $this->patch($this->url("exams/{$this->exam->id}/results/{$result->id}"), ['teacher_remarks_ur' => 'بہت محنتی طالب علم'])->assertSessionHas('success');

        $this->get($this->url("exams/{$this->exam->id}/report-cards?section_id={$this->fiveA->id}"))->assertOk()
            ->assertSee('Progress Report')->assertSee('بہت محنتی طالب علم')->assertSee('1st')->assertSee('PASS');
    }

    public function test_teachers_only_reach_their_own_sections(): void
    {
        $other = Section::factory()->create(['school_class_id' => $this->class5->id, 'name' => 'B']);
        $staff = Staff::factory()->create();
        $this->fiveA->update(['class_teacher_id' => $staff->id]);
        $this->actingAs($this->userWithRole(UserRole::Teacher, ['staff_id' => $staff->id]));

        $this->get($this->url("exams/{$this->exam->id}/marks?section_id={$this->fiveA->id}"))->assertOk();
        $this->get($this->url("exams/{$this->exam->id}/marks?section_id={$other->id}"))->assertForbidden();
        $this->enter(['Ali' => ['50', '50']])->assertSessionHasNoErrors();

        // Teachers can't publish or create exams.
        $this->post($this->url("exams/{$this->exam->id}/publish"))->assertForbidden();
        $this->post($this->url('exams'), ['name' => 'X', 'type' => 'final', 'default_total_marks' => 100])->assertForbidden();
    }
}
