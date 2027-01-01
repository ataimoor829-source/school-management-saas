<?php

namespace Tests\Feature\Http;

use App\Enums\ChallanType;
use App\Enums\UserRole;
use App\Models\DataImport;
use App\Models\Family;
use App\Models\FeeChallan;
use App\Models\Section;
use App\Models\Staff;
use App\Models\Student;
use App\Models\StudentEnrollment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\ActsAsSchoolUser;
use Tests\Concerns\BuildsFeeSetup;
use Tests\TestCase;
use ZipArchive;

class DataTransferTest extends TestCase
{
    use ActsAsSchoolUser, BuildsFeeSetup, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        $this->withoutVite();
        $this->setUpFeeSchool();
        Section::factory()->create(['school_class_id' => $this->class5->id, 'name' => 'A']);
        $this->actingAsRole(UserRole::Owner);
    }

    private function upload(string $csv, string $type = 'families_students'): DataImport
    {
        $this->post($this->url('data/imports'), ['type' => $type, 'file' => UploadedFile::fake()->createWithContent('register.csv', $csv)]);

        return DataImport::query()->latest('id')->firstOrFail();
    }

    public function test_siblings_are_grouped_and_opening_balance_becomes_a_challan(): void
    {
        $class5 = $this->class5->name;
        $class2 = $this->class2->name;
        $csv = "\xEF\xBB\xBFFather Name,CNIC,WhatsApp,Student Name,Gender,DOB,Class,Section,Roll No,Opening Balance\n"
            ."Muhammad Aslam,35202-1234567-1,0300-1234567,Ali Aslam,M,14/03/2016,{$class5},a,12,\"7,500\"\n"
            ."Muhammad Aslam,35202-1234567-1,0300-1234567,Fatima Aslam,Girl,02/09/2019,{$class2},,5,\n"
            ."Tariq Mehmood,,0321-7654321,Hina Tariq,F,,{$class2},,,\n"
            .",,,,,,,,,\n";

        $import = $this->upload($csv);
        $this->assertSame('validated', $import->status, json_encode($import->errors));
        $this->assertSame(3, $import->total_rows);
        $this->assertSame(0, Student::query()->count());

        $this->post($this->url("data/imports/{$import->id}/run"))->assertSessionHas('success', '3 students imported into 2 new families, with 1 opening balances.');

        $aslam = Family::query()->where('father_cnic', '3520212345671')->sole();
        $this->assertSame('923001234567', $aslam->primary_whatsapp_number);
        $this->assertSame(2, $aslam->students()->count());
        $ali = Student::query()->where('name', 'Ali Aslam')->sole();
        $this->assertSame(['2016-03-14', 'A'], [$ali->date_of_birth->toDateString(), $ali->section->name]);
        $this->assertSame(3, StudentEnrollment::query()->count());

        $opening = FeeChallan::query()->sole();
        $this->assertSame([ChallanType::OpeningBalance, 7500, $aslam->id], [$opening->type, $opening->total_amount, $opening->family_id]);
        $this->assertSame('completed', $import->fresh()->status);
    }

    public function test_row_errors_are_reported_and_nothing_is_imported(): void
    {
        $csv = "father_name,phone,student_name,gender,class,section,date_of_birth,opening_balance\n"
            ."Aslam,12345,Ali,M,Class 99,,31/02/2016,abc\n"
            ."Aslam,0300-1234567,Sara,X,{$this->class5->name},Z,,\n";

        $import = $this->upload($csv);
        $this->assertSame('failed', $import->status);
        $this->assertSame(2, $import->failed_rows);

        $fields = collect($import->errors)->map(fn ($e) => $e['row'].':'.$e['field'])->all();
        foreach (['2:phone', '2:class', '2:date_of_birth', '2:opening_balance', '3:gender', '3:section'] as $expected) {
            $this->assertContains($expected, $fields);
        }

        $this->post($this->url("data/imports/{$import->id}/run"))->assertStatus(422);
        $this->assertSame(0, Student::query()->count());
    }

    public function test_missing_columns_fail_with_a_clear_message(): void
    {
        $import = $this->upload("name,phone\nAli,0300-1234567\n");

        $this->assertSame('failed', $import->status);
        $this->assertStringContainsString('Missing column(s): father_name', $import->errors[0]['message']);
    }

    public function test_existing_families_are_reused_by_whatsapp_number(): void
    {
        $existing = Family::factory()->create(['father_cnic' => null, 'primary_whatsapp_number' => '923001112223']);
        $import = $this->upload("father_name,phone,student_name,gender,class\nAslam,0300-1112223,Ali,M,{$this->class5->name}\n");

        $this->post($this->url("data/imports/{$import->id}/run"));
        $this->assertSame($existing->id, Student::query()->sole()->family_id);
        $this->assertSame(1, Family::query()->count());
    }

    public function test_staff_import(): void
    {
        $import = $this->upload("Name,Designation,Type,Phone,CNIC,Salary,Joining Date,Code\nSaima Bibi,Teacher,teaching,0300-1234567,35202-1234567-1,\"28,000\",01/04/2024,EMP-021\nAkram,Chowkidar,support,,,15000,,\n", 'staff');
        $this->assertSame('validated', $import->status, json_encode($import->errors));

        $this->post($this->url("data/imports/{$import->id}/run"))->assertSessionHas('success', '2 staff members imported.');
        $saima = Staff::query()->where('name', 'Saima Bibi')->sole();
        $this->assertSame([28000, '2024-04-01', 'EMP-021'], [$saima->base_salary, $saima->joining_date->toDateString(), $saima->employee_code]);
        $this->assertSame('non_teaching', Staff::query()->where('name', 'Akram')->value('staff_type'));
    }

    public function test_template_download_and_page(): void
    {
        $this->get($this->url('data/templates/families_students'))->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->get($this->url('data'))->assertInertia(fn (Assert $page) => $page->component('data/index')->has('columns.staff'));
    }

    public function test_full_export_is_a_zip_of_csvs_with_formula_protection(): void
    {
        $family = Family::factory()->create(['father_name' => '=HYPERLINK("x")']);
        $this->student($family, $this->class5, ['name' => 'علی']);

        $response = $this->get($this->url('data/export'))->assertOk();
        $path = $response->baseResponse->getFile()->getPathname();

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $this->assertNotFalse($zip->locateName('students.csv'));
        $this->assertNotFalse($zip->locateName('payroll.csv'));
        $this->assertStringContainsString('علی', $zip->getFromName('students.csv'));
        $this->assertStringContainsString("'=HYPERLINK", $zip->getFromName('families.csv'));
        $zip->close();
    }

    public function test_only_owners_can_import_or_export(): void
    {
        $this->actingAsRole(UserRole::Clerk);
        $this->get($this->url('data'))->assertForbidden();
        $this->get($this->url('data/export'))->assertForbidden();
    }
}
