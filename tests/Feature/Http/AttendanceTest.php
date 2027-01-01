<?php

namespace Tests\Feature\Http;

use App\Enums\UserRole;
use App\Models\AttendanceSession;
use App\Models\Family;
use App\Models\Holiday;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Staff;
use App\Models\Student;
use App\Models\StudentAttendance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\ActsAsSchoolUser;
use Tests\Concerns\BuildsFeeSetup;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use ActsAsSchoolUser, BuildsFeeSetup, RefreshDatabase;

    private Section $fiveA;

    private Section $twoA;

    private Staff $teacher;

    /** @var array<int, Student> */
    private array $kids = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->setUpFeeSchool(['working_days' => [1, 2, 3, 4, 5, 6]]);

        $this->teacher = Staff::factory()->create(['name' => 'Saima Iqbal']);
        $this->fiveA = Section::factory()->create(['school_class_id' => $this->class5->id, 'name' => 'A', 'class_teacher_id' => $this->teacher->id]);
        $this->twoA = Section::factory()->create(['school_class_id' => $this->class2->id, 'name' => 'A']);

        foreach (['Ali', 'Sara', 'Hamza'] as $i => $name) {
            $this->kids[] = $this->student(Family::factory()->create(), $this->class5, ['name' => $name, 'section_id' => $this->fiveA->id, 'roll_no' => (string) ($i + 1)]);
        }
        $this->student(Family::factory()->create(), $this->class2, ['section_id' => $this->twoA->id]);
    }

    private function teacherUser()
    {
        return $this->userWithRole(UserRole::Teacher, ['staff_id' => $this->teacher->id]);
    }

    /** @param array<int, string> $marks */
    private function payload(array $marks = [], ?string $uuid = null, ?int $sectionId = null, string $date = '2026-10-01'): array
    {
        return ['sessions' => [[
            'client_uuid' => $uuid ?? (string) Str::uuid(),
            'section_id' => $sectionId ?? $this->fiveA->id,
            'date' => $date,
            'recorded_at' => '2026-10-01T08:05:00+05:00',
            'marks' => (object) $marks,
        ]]];
    }

    public function test_teacher_sees_only_their_own_sections_with_rosters(): void
    {
        $this->actingAs($this->teacherUser())->get($this->url('attendance'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('attendance/index')
                ->where('date', '2026-10-01')
                ->where('closed', null)
                ->has('sections', 1)
                ->where('sections.0.name', $this->class5->name.' A')
                ->has('sections.0.students', 3)
                ->where('sections.0.students.0.name', 'Ali')
                ->where('sections.0.taken', null));
    }

    public function test_office_staff_see_every_section(): void
    {
        $this->actingAsRole(UserRole::Clerk)->get($this->url('attendance'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('sections', 2));
    }

    public function test_roll_call_defaults_everyone_to_present_and_counts_marks(): void
    {
        $this->actingAs($this->teacherUser());

        $this->postJson($this->url('attendance/sync'), $this->payload([$this->kids[1]->id => 'absent', $this->kids[2]->id => 'late']))
            ->assertOk()
            ->assertJsonPath('results.0.ok', true)
            ->assertJsonPath('results.0.counts', ['present' => 1, 'absent' => 1, 'late' => 1, 'leave' => 0]);

        $this->assertSame('present', StudentAttendance::query()->where('student_id', $this->kids[0]->id)->value('status')->value);
        $this->assertSame(3, StudentAttendance::query()->count());

        $this->get($this->url('attendance'))->assertInertia(fn (Assert $page) => $page
            ->where('sections.0.taken.marks.'.$this->kids[1]->id, 'absent')
            ->missing('sections.0.taken.marks.'.$this->kids[0]->id));
    }

    public function test_resending_the_same_roll_call_is_saved_once(): void
    {
        $this->actingAs($this->teacherUser());
        $payload = $this->payload([$this->kids[0]->id => 'absent']);

        $this->postJson($this->url('attendance/sync'), $payload)->assertJsonPath('results.0.duplicate', false);
        $this->postJson($this->url('attendance/sync'), $payload)->assertJsonPath('results.0.ok', true)->assertJsonPath('results.0.duplicate', true);

        $this->assertSame(1, AttendanceSession::query()->count());
        $this->assertSame(3, StudentAttendance::query()->count());
    }

    public function test_a_correction_replaces_earlier_marks_and_resets_the_alert_flag(): void
    {
        $this->actingAs($this->teacherUser());
        $this->postJson($this->url('attendance/sync'), $this->payload([$this->kids[0]->id => 'absent']));
        StudentAttendance::query()->where('student_id', $this->kids[0]->id)->update(['alert_sent_at' => now()]);

        // Ali actually arrived late: the teacher re-marks.
        $this->postJson($this->url('attendance/sync'), $this->payload([$this->kids[0]->id => 'late']))->assertJsonPath('results.0.counts.absent', 0);

        $record = StudentAttendance::query()->where('student_id', $this->kids[0]->id)->sole();
        $this->assertSame('late', $record->status->value);
        $this->assertNull($record->alert_sent_at);
        $this->assertSame(1, AttendanceSession::query()->count());
    }

    public function test_teacher_cannot_mark_a_section_that_is_not_theirs(): void
    {
        $this->actingAs($this->teacherUser());

        $this->postJson($this->url('attendance/sync'), $this->payload([], null, $this->twoA->id))
            ->assertOk()
            ->assertJsonPath('results.0.ok', false);
        $this->assertSame(0, AttendanceSession::query()->count());
    }

    public function test_students_from_another_section_or_school_are_rejected(): void
    {
        $this->actingAsRole(UserRole::Clerk);
        $outsider = tenant()->runAs(School::factory()->create(), fn () => Student::factory()->for(Family::factory())->create(['school_class_id' => SchoolClass::factory()->create()->id]));

        $this->postJson($this->url('attendance/sync'), $this->payload([$outsider->id => 'absent']))
            ->assertJsonPath('results.0.ok', false);
        $this->assertSame(0, StudentAttendance::query()->count());
    }

    public function test_future_dates_are_refused_and_bad_statuses_fail_validation(): void
    {
        $this->actingAsRole(UserRole::Clerk);

        $this->postJson($this->url('attendance/sync'), $this->payload([], null, null, '2026-10-05'))->assertJsonPath('results.0.ok', false);
        $this->postJson($this->url('attendance/sync'), $this->payload([$this->kids[0]->id => 'sleeping']))->assertUnprocessable();
    }

    public function test_holidays_and_off_days_are_flagged(): void
    {
        Holiday::query()->create(['date' => '2026-10-01', 'name' => 'Founders Day']);
        $this->actingAsRole(UserRole::Clerk)->get($this->url('attendance'))
            ->assertInertia(fn (Assert $page) => $page->where('closed', 'Holiday: Founders Day'));

        $this->get($this->url('attendance?date=2026-09-27'))
            ->assertInertia(fn (Assert $page) => $page->where('closed', 'Sunday is not a school day'));
    }

    public function test_report_lists_unmarked_classes_and_absentees_for_the_office(): void
    {
        $this->actingAs($this->teacherUser());
        $this->postJson($this->url('attendance/sync'), $this->payload([$this->kids[1]->id => 'absent']));
        $this->get($this->url('attendance/report'))->assertForbidden();

        $this->actingAsRole(UserRole::Clerk)->get($this->url('attendance/report'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('attendance/report')
                ->has('sections', 2)
                ->where('sections.0.taken', false) // Class 2 first (lower level), not marked
                ->where('sections.1.absent', 1)
                ->has('absentees', 1)
                ->where('absentees.0.student', 'Sara')
                ->where('can_queue_alerts', true));
    }
}
