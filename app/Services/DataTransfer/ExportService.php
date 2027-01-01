<?php

namespace App\Services\DataTransfer;

use App\Models\CashEntry;
use App\Models\DataExport;
use App\Models\ExamResult;
use App\Models\Family;
use App\Models\FeeChallan;
use App\Models\FeePayment;
use App\Models\PayrollItem;
use App\Models\Staff;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Support\Phone;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use RuntimeException;
use ZipArchive;

/**
 * One-click backup for school owners: a ZIP of UTF-8 CSV files (one per
 * area) that open directly in Excel, Urdu included. Nothing is kept on the
 * server; the file is built in a temp file and streamed.
 */
class ExportService
{
    /** @return string path to a temporary zip file (caller deletes it) */
    public function fullExport(int $userId): string
    {
        $export = DataExport::create(['type' => 'full', 'format' => 'csv', 'status' => 'processing', 'requested_by' => $userId]);
        $path = tempnam(sys_get_temp_dir(), 'export');
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the export file.');
        }

        foreach ($this->sheets() as $name => [$headers, $query, $map]) {
            $zip->addFromString("{$name}.csv", $this->csv($headers, $query, $map));
        }

        $zip->close();
        $export->update(['status' => 'completed', 'completed_at' => now()]);

        return $path;
    }

    /**
     * @return array<string, array{0: list<string>, 1: Builder, 2: Closure}>
     */
    private function sheets(): array
    {
        $d = fn ($date) => $date?->format('d/m/Y');

        return [
            'families' => [
                ['Family code', 'Father name', 'Father name (Urdu)', 'CNIC', 'WhatsApp', 'Other phone', 'Address', 'Area', 'Language', 'Active'],
                Family::query(),
                fn (Family $f) => [$f->family_code, $f->father_name, $f->father_name_ur, $f->father_cnic, Phone::display($f->primary_whatsapp_number), Phone::display($f->secondary_phone), $f->address, $f->area, $f->preferred_language, $f->is_active ? 'Yes' : 'No'],
            ],
            'students' => [
                ['Admission no', 'Name', 'Name (Urdu)', 'Family code', 'Gender', 'Date of birth', 'Class', 'Section', 'Roll no', 'Admission date', 'Status', 'B-Form'],
                Student::query()->with(['family', 'schoolClass', 'section']),
                fn (Student $s) => [$s->admission_no, $s->name, $s->name_ur, $s->family?->family_code, $s->gender, $d($s->date_of_birth), $s->schoolClass?->name, $s->section?->name, $s->roll_no, $d($s->admission_date), $s->status->value, $s->b_form_no],
            ],
            'fee_challans' => [
                ['Challan no', 'Family code', 'Type', 'Month', 'Issue date', 'Due date', 'Total', 'Paid', 'Balance', 'Status'],
                FeeChallan::query()->with('family'),
                fn (FeeChallan $c) => [$c->challan_no, $c->family?->family_code, $c->type->value, $c->billing_month?->format('m/Y'), $d($c->issue_date), $d($c->due_date), $c->total_amount, $c->paid_amount, $c->balance, $c->status->value],
            ],
            'fee_payments' => [
                ['Receipt no', 'Family code', 'Date', 'Amount', 'Method', 'Reference', 'Voided', 'Void reason'],
                FeePayment::query()->with('family'),
                fn (FeePayment $p) => [$p->receipt_no, $p->family?->family_code, $d($p->paid_on), $p->amount, $p->method->value, $p->reference_no, $p->voided_at ? 'Yes' : 'No', $p->void_reason],
            ],
            'cash_book' => [
                ['Date', 'In/Out', 'Category', 'Amount', 'Details', 'Party', 'Reference', 'Voided'],
                CashEntry::query()->with('category'),
                fn (CashEntry $e) => [$d($e->entry_date), $e->direction->value, $e->category?->name, $e->amount, $e->description, $e->party_name, $e->reference_no, $e->voided_at ? 'Yes' : 'No'],
            ],
            'attendance' => [
                ['Date', 'Admission no', 'Student', 'Status'],
                StudentAttendance::query()->with('student'),
                fn (StudentAttendance $a) => [$d($a->date), $a->student?->admission_no, $a->student?->name, $a->status->value],
            ],
            'exam_results' => [
                ['Exam', 'Admission no', 'Student', 'Obtained', 'Total', 'Percentage', 'Grade', 'Result', 'Class position'],
                ExamResult::query()->with(['exam', 'student']),
                fn (ExamResult $r) => [$r->exam?->name, $r->student?->admission_no, $r->student?->name, (float) $r->total_obtained, $r->total_marks, (float) $r->percentage, $r->grade, $r->is_pass ? 'Pass' : 'Fail', $r->class_position],
            ],
            'staff' => [
                ['Code', 'Name', 'Designation', 'Type', 'Phone', 'CNIC', 'Salary', 'Joined', 'Active'],
                Staff::query(),
                fn (Staff $s) => [$s->employee_code, $s->name, $s->designation, $s->staff_type, Phone::display($s->phone), $s->cnic, $s->base_salary, $d($s->joining_date), $s->is_active ? 'Yes' : 'No'],
            ],
            'payroll' => [
                ['Month', 'Staff', 'Basic', 'Unpaid days', 'Leave deduction', 'Advance', 'Allowances', 'Other deductions', 'Net', 'Paid on'],
                PayrollItem::query()->with(['run', 'staff']),
                fn (PayrollItem $i) => [$i->run?->month?->format('m/Y'), $i->staff?->name, $i->base_salary, (float) $i->unpaid_leave_days, $i->leave_deduction, $i->advance_deduction, $i->allowances, $i->other_deductions, $i->net_salary, $d($i->paid_on)],
            ],
        ];
    }

    private function csv(array $headers, Builder $query, Closure $map): string
    {
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, $headers, ',', '"', '');

        $query->chunkById(500, function ($models) use ($handle, $map) {
            foreach ($models as $model) {
                fputcsv($handle, array_map(fn ($v) => $this->safe($v), $map($model)), ',', '"', '');
            }
        });

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    /** Stop spreadsheet formula injection from names typed into the app. */
    private function safe(mixed $value): mixed
    {
        return is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@'], true) ? "'".$value : $value;
    }
}
