<?php

namespace Tests\Feature\Http;

use App\Enums\UserRole;
use App\Models\Family;
use App\Models\School;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\ActsAsSchoolUser;
use Tests\Concerns\BuildsFeeSetup;
use Tests\TestCase;

class DirectoryTest extends TestCase
{
    use ActsAsSchoolUser, BuildsFeeSetup, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->setUpFeeSchool();
        $this->actingAsRole(UserRole::Clerk);
    }

    public function test_family_directory_lists_searches_and_shows_balances(): void
    {
        $aslam = Family::factory()->create(['father_name' => 'Muhammad Aslam', 'primary_whatsapp_number' => '923001234567']);
        $this->student($aslam, $this->class5, ['name' => 'Ayesha Aslam']);
        Family::factory()->create(['father_name' => 'Tariq Mehmood']);
        $this->challans()->generateForFamily($aslam, $this->monthOptions('2026-10-01'));

        $this->get($this->url('families'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('families/index')->has('families.data', 2));

        // Search by child's name and by phone typed the local way.
        foreach (['Ayesha', '0300-1234567'] as $term) {
            $this->get($this->url('families?search='.urlencode($term)))->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->has('families.data', 1)
                    ->where('families.data.0.father_name', 'Muhammad Aslam')
                    ->where('families.data.0.outstanding', 3000)
                    ->where('families.data.0.active_students_count', 1));
        }

        $this->get($this->url('families?balance=clear'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('families.data', 1)->where('families.data.0.father_name', 'Tariq Mehmood'));
    }

    public function test_family_page_shows_children_balance_and_a_whatsapp_reminder(): void
    {
        $family = $this->family();
        $this->student($family, $this->class5);
        $this->challans()->generateForFamily($family, $this->monthOptions('2026-10-01'));

        $this->get($this->url("families/{$family->id}"))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('families/show')
                ->has('family.students', 1)
                ->where('balance.outstanding', 3000)
                ->has('open_challans', 1)
                ->where('reminder.en', fn ($link) => str_starts_with($link, 'https://wa.me/'.$family->primary_whatsapp_number.'?text=')));
    }

    public function test_creating_a_family_normalises_phone_and_cnic_and_assigns_a_code(): void
    {
        $this->post($this->url('families'), [
            'father_name' => 'Khalid Javed',
            'primary_whatsapp_number' => '0321-7654321',
            'father_cnic' => '35202-1234567-1',
            'preferred_language' => 'ur',
        ])->assertRedirect();

        $family = Family::query()->where('father_name', 'Khalid Javed')->firstOrFail();
        $this->assertSame('923217654321', $family->primary_whatsapp_number);
        $this->assertSame('3520212345671', $family->father_cnic);
        $this->assertSame('F-0001', $family->family_code);
        $this->assertSame($this->school->id, $family->school_id);
    }

    public function test_family_validation_rejects_bad_phone_and_duplicate_cnic(): void
    {
        Family::factory()->create(['father_cnic' => '3520212345671']);

        $this->post($this->url('families'), [
            'father_name' => 'X',
            'primary_whatsapp_number' => '042-35123456',
            'father_cnic' => '35202-1234567-1',
            'preferred_language' => 'en',
        ])->assertSessionHasErrors(['primary_whatsapp_number', 'father_cnic']);
    }

    public function test_the_same_cnic_is_allowed_in_another_school(): void
    {
        $other = School::factory()->create();
        tenant()->runAs($other, fn () => Family::factory()->create(['father_cnic' => '3520212345671']));

        $this->post($this->url('families'), [
            'father_name' => 'Khalid Javed',
            'primary_whatsapp_number' => '03217654321',
            'father_cnic' => '3520212345671',
            'preferred_language' => 'en',
        ])->assertSessionHasNoErrors();
    }

    public function test_another_schools_family_is_not_found(): void
    {
        $other = School::factory()->create();
        $foreign = tenant()->runAs($other, fn () => Family::factory()->create());

        $this->get($this->url("families/{$foreign->id}"))->assertNotFound();
        $this->put($this->url("families/{$foreign->id}"), ['father_name' => 'Hacked'])->assertNotFound();
    }

    public function test_admitting_a_student_assigns_admission_number_and_enrolment(): void
    {
        $family = $this->family();
        $section = Section::factory()->create(['school_class_id' => $this->class5->id, 'name' => 'A']);

        $this->post($this->url('students'), [
            'family_id' => $family->id,
            'name' => 'Hamza Khalid',
            'gender' => 'male',
            'school_class_id' => $this->class5->id,
            'section_id' => $section->id,
            'admission_date' => '2026-10-01',
        ])->assertRedirect($this->url("families/{$family->id}"));

        $student = Student::query()->where('name', 'Hamza Khalid')->firstOrFail();
        $this->assertSame('1001', (string) $student->admission_no);
        $this->assertTrue(StudentEnrollment::query()->where('student_id', $student->id)->where('section_id', $section->id)->exists());
    }

    public function test_student_section_must_belong_to_the_chosen_class(): void
    {
        $family = $this->family();
        $wrong = Section::factory()->create(['school_class_id' => $this->class2->id]);

        $this->post($this->url('students'), [
            'family_id' => $family->id,
            'name' => 'Hamza',
            'gender' => 'male',
            'school_class_id' => $this->class5->id,
            'section_id' => $wrong->id,
            'admission_date' => '2026-10-01',
        ])->assertSessionHasErrors('section_id');
    }

    public function test_student_cannot_be_attached_to_another_schools_family(): void
    {
        $other = School::factory()->create();
        $foreign = tenant()->runAs($other, fn () => Family::factory()->create());

        $this->post($this->url('students'), [
            'family_id' => $foreign->id,
            'name' => 'Hamza',
            'gender' => 'male',
            'school_class_id' => $this->class5->id,
            'admission_date' => '2026-10-01',
        ])->assertSessionHasErrors('family_id');
    }

    public function test_marking_a_student_as_left_requires_a_date(): void
    {
        $student = $this->student($this->family(), $this->class5);

        $payload = [
            'family_id' => $student->family_id,
            'name' => $student->name,
            'gender' => $student->gender,
            'school_class_id' => $student->school_class_id,
            'admission_date' => $student->admission_date->toDateString(),
            'status' => 'left',
        ];

        $this->put($this->url("students/{$student->id}"), $payload)->assertSessionHasErrors('left_on');
        $this->put($this->url("students/{$student->id}"), [...$payload, 'left_on' => '2026-10-01'])->assertSessionHasNoErrors();
        $this->assertSame('left', $student->fresh()->status->value);
    }

    public function test_student_list_filters_by_class(): void
    {
        $family = $this->family();
        $this->student($family, $this->class5);
        $this->student($family, $this->class2);

        $this->get($this->url('students?class_id='.$this->class2->id))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('students/index')->has('students.data', 1)->has('classes', 2));
    }

    protected function tearDown(): void
    {
        app(TenantContext::class)->forget();
        parent::tearDown();
    }
}
