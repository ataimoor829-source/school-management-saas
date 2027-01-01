<?php

namespace Tests\Feature\Http;

use App\Enums\UserRole;
use App\Models\Period;
use App\Models\ProxyAssignment;
use App\Models\Section;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\Subject;
use App\Models\TimetableEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\ActsAsSchoolUser;
use Tests\Concerns\BuildsFeeSetup;
use Tests\TestCase;

/** 2026-10-01 is a Thursday (ISO day 4). */
class StaffTest extends TestCase
{
    use ActsAsSchoolUser, BuildsFeeSetup, RefreshDatabase;

    private Staff $saima;

    private Staff $kashif;

    private Staff $farah;

    private Period $p1;

    private TimetableEntry $saimaP1;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->setUpFeeSchool();

        [$this->saima, $this->kashif, $this->farah] = collect(['Saima', 'Kashif', 'Farah'])
            ->map(fn ($n) => Staff::factory()->create(['name' => $n]))->all();

        $fiveA = Section::factory()->create(['school_class_id' => $this->class5->id, 'name' => 'A']);
        $twoA = Section::factory()->create(['school_class_id' => $this->class2->id, 'name' => 'A']);
        $maths = Subject::query()->create(['name' => 'Maths']);
        $this->p1 = Period::query()->create(['number' => 1, 'name' => 'Period 1', 'starts_at' => '08:00', 'ends_at' => '08:40']);

        $this->saimaP1 = TimetableEntry::query()->create(['section_id' => $fiveA->id, 'period_id' => $this->p1->id, 'day_of_week' => 4, 'subject_id' => $maths->id, 'staff_id' => $this->saima->id]);
        // Kashif teaches Class 2 in period 1, so he is not free then.
        TimetableEntry::query()->create(['section_id' => $twoA->id, 'period_id' => $this->p1->id, 'day_of_week' => 4, 'subject_id' => $maths->id, 'staff_id' => $this->kashif->id]);

        $this->actingAsRole(UserRole::Clerk);
    }

    private function markAbsent(Staff $member): void
    {
        $this->post($this->url('staff-attendance'), [
            'date' => '2026-10-01',
            'marks' => [['staff_id' => $member->id, 'status' => 'absent']],
        ]);
    }

    public function test_register_defaults_to_present_and_saves_marks(): void
    {
        $this->get($this->url('staff-attendance'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('staff/attendance')->has('staff', 3)->where('marked', false)->where('staff.0.status', 'present'));

        $this->post($this->url('staff-attendance'), [
            'date' => '2026-10-01',
            'marks' => [
                ['staff_id' => $this->saima->id, 'status' => 'leave', 'leave_type' => 'sick'],
                ['staff_id' => $this->kashif->id, 'status' => 'late', 'check_in_at' => '08:20'],
                ['staff_id' => $this->farah->id, 'status' => 'absent'],
            ],
        ])->assertRedirect($this->url('proxy?date=2026-10-01'));

        $this->assertSame('sick', StaffAttendance::query()->where('staff_id', $this->saima->id)->value('leave_type')->value);
        // Absence without leave counts as unpaid for payroll.
        $this->assertSame('unpaid', StaffAttendance::query()->where('staff_id', $this->farah->id)->value('leave_type')->value);
    }

    public function test_leave_requires_a_leave_type(): void
    {
        $this->post($this->url('staff-attendance'), [
            'date' => '2026-10-01',
            'marks' => [['staff_id' => $this->saima->id, 'status' => 'leave']],
        ])->assertSessionHasErrors('marks.0.leave_type');
    }

    public function test_proxy_board_lists_uncovered_periods_and_only_free_teachers(): void
    {
        $this->markAbsent($this->saima);

        $this->get($this->url('proxy'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('staff/proxy')
                ->has('slots', 1)
                ->where('slots.0.absent_teacher.name', 'Saima')
                ->where('slots.0.substitute', null)
                ->has('slots.0.free', 1)
                ->where('slots.0.free.0.name', 'Farah')
                ->where('absent', ['Saima']));
    }

    public function test_assigning_cover_and_refusing_clashes(): void
    {
        $this->markAbsent($this->saima);

        // Kashif is teaching in period 1.
        $this->post($this->url('proxy'), ['date' => '2026-10-01', 'timetable_entry_id' => $this->saimaP1->id, 'substitute_staff_id' => $this->kashif->id])
            ->assertSessionHasErrors('substitute_staff_id');

        $this->post($this->url('proxy'), ['date' => '2026-10-01', 'timetable_entry_id' => $this->saimaP1->id, 'substitute_staff_id' => $this->farah->id])
            ->assertSessionHas('success', 'Farah assigned.');

        $this->get($this->url('proxy'))->assertInertia(fn (Assert $page) => $page->where('slots.0.substitute.name', 'Farah'));

        $assignment = ProxyAssignment::query()->sole();
        $this->delete($this->url("proxy/{$assignment->id}"))->assertSessionHas('success');
        $this->assertSame(0, ProxyAssignment::query()->count());
    }

    public function test_cover_cannot_be_assigned_when_the_teacher_is_present(): void
    {
        $this->post($this->url('proxy'), ['date' => '2026-10-01', 'timetable_entry_id' => $this->saimaP1->id, 'substitute_staff_id' => $this->farah->id])
            ->assertSessionHasErrors('timetable_entry_id');
    }

    public function test_marking_the_teacher_present_again_removes_their_cover(): void
    {
        $this->markAbsent($this->saima);
        $this->post($this->url('proxy'), ['date' => '2026-10-01', 'timetable_entry_id' => $this->saimaP1->id, 'substitute_staff_id' => $this->farah->id]);

        $this->post($this->url('staff-attendance'), ['date' => '2026-10-01', 'marks' => [['staff_id' => $this->saima->id, 'status' => 'present']]]);
        $this->assertSame(0, ProxyAssignment::query()->count());
    }

    public function test_only_the_owner_can_set_salaries(): void
    {
        $this->post($this->url('staff'), ['name' => 'Nadia', 'staff_type' => 'teaching', 'base_salary' => 45000, 'phone' => '0300-1234567'])->assertRedirect();
        $nadia = Staff::query()->where('name', 'Nadia')->sole();
        $this->assertSame(0, $nadia->base_salary);
        $this->assertSame('923001234567', $nadia->phone);

        $this->actingAsRole(UserRole::Owner)->put($this->url("staff/{$nadia->id}"), ['name' => 'Nadia', 'staff_type' => 'teaching', 'base_salary' => 45000]);
        $this->assertSame(45000, $nadia->fresh()->base_salary);

        $this->get($this->url('staff'))->assertInertia(fn (Assert $page) => $page->component('staff/index')->where('staff.0.base_salary', fn ($v) => $v !== null));
    }

    public function test_teachers_cannot_manage_staff(): void
    {
        $this->actingAsRole(UserRole::Teacher);
        $this->get($this->url('staff'))->assertForbidden();
        $this->get($this->url('proxy'))->assertForbidden();
    }
}
