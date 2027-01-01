<?php

namespace App\Services\DataTransfer;

use App\Enums\StudentStatus;
use App\Models\AcademicSession;
use App\Models\DataImport;
use App\Models\Family;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Staff;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Services\ActivityLogger;
use App\Services\Fees\FeeChallanService;
use App\Services\NumberSequence;
use App\Support\Phone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Onboarding importer for spreadsheets saved as CSV.
 *
 * Two passes: validate() checks every row and reports errors by row number
 * without writing anything; run() imports only a file that validated clean,
 * all rows in one transaction, so a school never ends up half-imported.
 *
 * families_students: one row per child. Siblings are grouped into one family
 * by family code, then father CNIC, then WhatsApp number; an existing family
 * with the same CNIC or number is reused. An optional opening_balance column
 * (the family's unpaid dues before joining) becomes an opening-balance challan.
 */
class ImportService
{
    public const TYPES = ['families_students', 'staff'];

    /** @var array<string, list<string>> column => accepted header spellings */
    private const ALIASES = [
        'family_code' => ['family_code', 'family_no', 'family_id'],
        'father_name' => ['father_name', 'father', 'guardian_name', 'parent_name'],
        'father_cnic' => ['father_cnic', 'cnic', 'guardian_cnic'],
        'phone' => ['phone', 'whatsapp', 'whatsapp_number', 'mobile', 'contact', 'father_phone', 'primary_whatsapp_number'],
        'secondary_phone' => ['secondary_phone', 'other_phone', 'phone_2'],
        'address' => ['address'],
        'area' => ['area', 'locality'],
        'student_name' => ['student_name', 'student', 'name'],
        'gender' => ['gender', 'sex'],
        'date_of_birth' => ['date_of_birth', 'dob', 'birth_date'],
        'class' => ['class', 'class_name', 'grade'],
        'section' => ['section'],
        'roll_no' => ['roll_no', 'roll', 'roll_number'],
        'admission_no' => ['admission_no', 'adm_no', 'gr_no'],
        'admission_date' => ['admission_date', 'date_of_admission'],
        'opening_balance' => ['opening_balance', 'arrears', 'previous_dues', 'balance'],
        'designation' => ['designation', 'post'],
        'staff_type' => ['staff_type', 'type'],
        'base_salary' => ['base_salary', 'salary', 'monthly_salary'],
        'joining_date' => ['joining_date', 'date_of_joining'],
        'employee_code' => ['employee_code', 'emp_code', 'code'],
    ];

    public function __construct(
        private readonly NumberSequence $numbers,
        private readonly FeeChallanService $challans,
        private readonly ActivityLogger $activity,
    ) {}

    /** @return list<string> */
    public static function columns(string $type): array
    {
        return $type === 'staff'
            ? ['name', 'designation', 'staff_type', 'phone', 'cnic', 'base_salary', 'joining_date', 'employee_code']
            : ['family_code', 'father_name', 'father_cnic', 'phone', 'secondary_phone', 'address', 'area', 'student_name', 'gender', 'date_of_birth', 'class', 'section', 'roll_no', 'admission_no', 'admission_date', 'opening_balance'];
    }

    /** Example CSV for the download-template button. */
    public static function template(string $type): string
    {
        $rows = $type === 'staff'
            ? [['Saima Bibi', 'Teacher', 'teaching', '0300-1234567', '35202-1234567-1', '28000', '01/04/2024', 'EMP-021']]
            : [
                ['', 'Muhammad Aslam', '35202-1234567-1', '0300-1234567', '', 'House 12, Street 4', 'Samanabad', 'Ali Aslam', 'M', '14/03/2016', 'Class 4', 'A', '12', '', '01/04/2022', '7500'],
                ['', 'Muhammad Aslam', '35202-1234567-1', '0300-1234567', '', 'House 12, Street 4', 'Samanabad', 'Fatima Aslam', 'F', '02/09/2019', 'Class 1', 'A', '5', '', '01/04/2025', ''],
            ];

        return self::toCsv(array_merge([self::columns($type)], $rows));
    }

    /** Check every row; updates the import's status, counts and errors. */
    public function validate(DataImport $import): DataImport
    {
        $import->update(['status' => 'validating']);

        try {
            [$rows, $errors] = $this->parse($import);
        } catch (Throwable $e) {
            $import->update(['status' => 'failed', 'errors' => [['row' => 0, 'field' => 'file', 'message' => $e->getMessage()]]]);

            return $import;
        }

        $failedRows = collect($errors)->pluck('row')->unique()->count();
        $import->update([
            'status' => $errors ? 'failed' : 'validated',
            'total_rows' => count($rows),
            'failed_rows' => $failedRows,
            'errors' => array_slice($errors, 0, 500),
        ]);

        return $import;
    }

    /** @return array{families: int, students: int, staff: int, opening_balances: int} */
    public function run(DataImport $import, int $userId): array
    {
        [$rows, $errors] = $this->parse($import);
        if ($errors) {
            $this->validate($import);

            return ['families' => 0, 'students' => 0, 'staff' => 0, 'opening_balances' => 0];
        }

        $import->update(['status' => 'importing', 'started_at' => now()]);

        try {
            $counts = DB::transaction(fn () => $import->type === 'staff' ? $this->importStaff($rows) : $this->importStudents($rows, $userId));
        } catch (Throwable $e) {
            $import->update(['status' => 'failed', 'errors' => [['row' => 0, 'field' => 'import', 'message' => $e->getMessage()]]]);
            report($e);

            return ['families' => 0, 'students' => 0, 'staff' => 0, 'opening_balances' => 0];
        }

        $import->update(['status' => 'completed', 'imported_rows' => count($rows), 'completed_at' => now()]);
        $this->activity->log('data.imported', $import, $counts);

        return $counts;
    }

    /**
     * @return array{0: list<array<string, mixed>>, 1: list<array{row: int, field: string, message: string}>}
     */
    private function parse(DataImport $import): array
    {
        $raw = Storage::get($import->file_path) ?? throw new \RuntimeException('The uploaded file is missing.');
        $csv = $this->readCsv($raw);

        if (count($csv) < 2) {
            throw new \RuntimeException('The file has no data rows. Keep the header row and add one row per '.($import->type === 'staff' ? 'staff member' : 'student').'.');
        }

        $map = $this->mapHeaders(array_shift($csv), $import->type);
        $rows = [];
        foreach ($csv as $i => $cells) {
            if (collect($cells)->filter(fn ($c) => trim((string) $c) !== '')->isEmpty()) {
                continue;
            }
            $row = ['_row' => $i + 2];
            foreach ($map as $index => $field) {
                $row[$field] = trim((string) ($cells[$index] ?? ''));
            }
            $rows[] = $row;
        }

        $errors = $import->type === 'staff' ? $this->checkStaff($rows) : $this->checkStudents($rows);

        return [$rows, $errors];
    }

    /** @param list<array<string, mixed>> $rows */
    private function checkStudents(array &$rows): array
    {
        $errors = [];
        $classes = SchoolClass::query()->get()->keyBy(fn ($c) => $this->key($c->name));
        $sections = Section::query()->get()->groupBy('school_class_id');
        $admissionNos = Student::withTrashed()->pluck('admission_no')->map(fn ($n) => Str::lower($n))->flip();
        $seenAdmission = [];
        $balances = [];

        foreach ($rows as &$row) {
            $n = $row['_row'];
            $err = function (string $field, string $message) use (&$errors, $n) {
                $errors[] = ['row' => $n, 'field' => $field, 'message' => $message];
            };

            foreach (['father_name' => 'Father name', 'student_name' => 'Student name', 'class' => 'Class', 'phone' => 'Phone'] as $field => $label) {
                if (($row[$field] ?? '') === '') {
                    $err($field, "{$label} is required.");
                }
            }

            $row['phone'] = Phone::normalize($row['phone'] ?? null);
            if ($row['phone'] && ! Phone::isValidMobile($row['phone'])) {
                $err('phone', 'Not a Pakistani mobile number (e.g. 0300-1234567).');
            }
            $row['secondary_phone'] = Phone::normalize($row['secondary_phone'] ?? null);

            $row['father_cnic'] = preg_replace('/\D/', '', (string) ($row['father_cnic'] ?? '')) ?: null;
            if ($row['father_cnic'] && strlen($row['father_cnic']) !== 13) {
                $err('father_cnic', 'CNIC must have 13 digits.');
            }

            $gender = Str::lower($row['gender'] ?? '');
            $row['gender'] = match (true) {
                in_array($gender, ['m', 'male', 'boy', 'b'], true) => 'male',
                in_array($gender, ['f', 'female', 'girl', 'g'], true) => 'female',
                default => null,
            };
            if (! $row['gender']) {
                $err('gender', 'Gender must be M or F.');
            }

            $class = $classes->get($this->key($row['class'] ?? ''));
            $row['school_class_id'] = $class?->id;
            if (($row['class'] ?? '') !== '' && ! $class) {
                $err('class', "No class called \"{$row['class']}\". Use one of: ".$classes->pluck('name')->implode(', ').'.');
            }

            $row['section_id'] = null;
            if ($class && ($row['section'] ?? '') !== '') {
                $section = $sections->get($class->id, collect())->first(fn ($s) => $this->key($s->name) === $this->key($row['section']));
                $section ? $row['section_id'] = $section->id : $err('section', "{$class->name} has no section \"{$row['section']}\".");
            }

            foreach (['date_of_birth', 'admission_date'] as $field) {
                $value = $row[$field] ?? '';
                $row[$field] = $value === '' ? null : $this->date($value);
                if ($value !== '' && ! $row[$field]) {
                    $err($field, "\"{$value}\" is not a date. Use DD/MM/YYYY.");
                }
            }

            $adm = $row['admission_no'] ?? '';
            if ($adm !== '') {
                if ($admissionNos->has(Str::lower($adm)) || isset($seenAdmission[Str::lower($adm)])) {
                    $err('admission_no', "Admission no. {$adm} is already used.");
                }
                $seenAdmission[Str::lower($adm)] = true;
            }

            $balance = str_replace([',', ' ', 'PKR', 'Rs', 'Rs.'], '', (string) ($row['opening_balance'] ?? ''));
            $row['opening_balance'] = null;
            if ($balance !== '') {
                if (! ctype_digit($balance)) {
                    $err('opening_balance', 'Opening balance must be a whole number of rupees.');
                } else {
                    $row['opening_balance'] = (int) $balance;
                }
            }

            $row['_family'] = ($row['family_code'] ?? '') !== '' ? 'code:'.Str::lower($row['family_code']) : ($row['father_cnic'] ? 'cnic:'.$row['father_cnic'] : 'phone:'.$row['phone']);

            if ($row['opening_balance'] !== null) {
                $previous = $balances[$row['_family']] ?? null;
                if ($previous !== null && $previous !== $row['opening_balance']) {
                    $err('opening_balance', 'Siblings have different opening balances. Put the family total on one child only.');
                }
                $balances[$row['_family']] = $row['opening_balance'];
            }
        }

        return $errors;
    }

    /** @param list<array<string, mixed>> $rows */
    private function checkStaff(array &$rows): array
    {
        $errors = [];
        $codes = Staff::query()->whereNotNull('employee_code')->pluck('employee_code')->map(fn ($c) => Str::lower($c))->flip();

        foreach ($rows as &$row) {
            $n = $row['_row'];
            $err = function (string $field, string $message) use (&$errors, $n) {
                $errors[] = ['row' => $n, 'field' => $field, 'message' => $message];
            };

            $row['name'] = $row['student_name'] ?? $row['name'] ?? '';
            if ($row['name'] === '') {
                $err('name', 'Name is required.');
            }
            $row['phone'] = Phone::normalize($row['phone'] ?? null);
            if ($row['phone'] && ! preg_match('/^92\d{9,10}$/', $row['phone'])) {
                $err('phone', 'Not a valid phone number.');
            }
            $row['cnic'] = preg_replace('/\D/', '', (string) ($row['father_cnic'] ?? '')) ?: null;
            if ($row['cnic'] && strlen($row['cnic']) !== 13) {
                $err('cnic', 'CNIC must have 13 digits.');
            }
            $type = Str::lower($row['staff_type'] ?? '');
            $row['staff_type'] = in_array($type, ['non_teaching', 'non-teaching', 'support', 'admin'], true) ? 'non_teaching' : 'teaching';
            $salary = str_replace([',', ' '], '', (string) ($row['base_salary'] ?? ''));
            if ($salary !== '' && ! ctype_digit($salary)) {
                $err('base_salary', 'Salary must be a whole number.');
            }
            $row['base_salary'] = (int) $salary;
            $value = $row['joining_date'] ?? '';
            $row['joining_date'] = $value === '' ? null : $this->date($value);
            if ($value !== '' && ! $row['joining_date']) {
                $err('joining_date', "\"{$value}\" is not a date. Use DD/MM/YYYY.");
            }
            $code = $row['employee_code'] ?? '';
            if ($code !== '' && $codes->has(Str::lower($code))) {
                $err('employee_code', "Employee code {$code} is already used.");
            }
            $codes[Str::lower($code)] = true;
        }

        return $errors;
    }

    /** @param list<array<string, mixed>> $rows */
    private function importStudents(array $rows, int $userId): array
    {
        $session = AcademicSession::current();
        $families = [];
        $created = 0;
        $balances = 0;

        foreach (collect($rows)->groupBy('_family') as $group) {
            $first = $group->first();
            $family = match (true) {
                ($first['family_code'] ?? '') !== '' => Family::query()->where('family_code', $first['family_code'])->first(),
                $first['father_cnic'] !== null => Family::query()->where('father_cnic', $first['father_cnic'])->first(),
                default => Family::query()->where('primary_whatsapp_number', $first['phone'])->first(),
            };

            if (! $family) {
                $family = Family::create([
                    'family_code' => ($first['family_code'] ?? '') ?: $this->numbers->familyCode(),
                    'father_name' => $first['father_name'],
                    'father_cnic' => $first['father_cnic'],
                    'primary_whatsapp_number' => $first['phone'],
                    'secondary_phone' => $first['secondary_phone'],
                    'address' => ($first['address'] ?? '') ?: null,
                    'area' => ($first['area'] ?? '') ?: null,
                    'preferred_language' => 'ur',
                ]);
                $created++;
            }
            $families[$family->id] = true;

            foreach ($group as $row) {
                $student = Student::create([
                    'family_id' => $family->id,
                    'admission_no' => ($row['admission_no'] ?? '') ?: $this->numbers->admissionNo(),
                    'name' => $row['student_name'],
                    'gender' => $row['gender'],
                    'date_of_birth' => $row['date_of_birth'],
                    'school_class_id' => $row['school_class_id'],
                    'section_id' => $row['section_id'],
                    'roll_no' => ($row['roll_no'] ?? '') ?: null,
                    'admission_date' => $row['admission_date'] ?? today()->toDateString(),
                    'status' => StudentStatus::Active,
                ]);

                if ($session) {
                    StudentEnrollment::create([
                        'student_id' => $student->id, 'academic_session_id' => $session->id,
                        'school_class_id' => $student->school_class_id, 'section_id' => $student->section_id, 'roll_no' => $student->roll_no,
                    ]);
                }
            }

            $balance = $group->pluck('opening_balance')->filter()->first();
            if ($balance) {
                $this->challans->createOpeningBalance($family, $balance, CarbonImmutable::today(), null, $userId);
                $balances++;
            }
        }

        return ['families' => $created, 'students' => count($rows), 'staff' => 0, 'opening_balances' => $balances];
    }

    /** @param list<array<string, mixed>> $rows */
    private function importStaff(array $rows): array
    {
        foreach ($rows as $row) {
            Staff::create([
                'name' => $row['name'],
                'employee_code' => ($row['employee_code'] ?? '') ?: null,
                'designation' => ($row['designation'] ?? '') ?: null,
                'staff_type' => $row['staff_type'],
                'phone' => $row['phone'],
                'cnic' => $row['cnic'],
                'base_salary' => $row['base_salary'],
                'joining_date' => $row['joining_date'],
                'is_active' => true,
            ]);
        }

        return ['families' => 0, 'students' => 0, 'staff' => count($rows), 'opening_balances' => 0];
    }

    /** @return array<int, string> column index => field */
    private function mapHeaders(array $headers, string $type): array
    {
        $map = [];
        foreach ($headers as $index => $header) {
            $key = $this->key((string) $header);
            foreach (self::ALIASES as $field => $aliases) {
                if (in_array($key, $aliases, true)) {
                    // Staff sheets use "name" and "cnic" for the person themselves.
                    $map[$index] = $type === 'staff' && $field === 'student_name' ? 'name' : $field;
                    break;
                }
            }
        }

        $required = $type === 'staff' ? ['name'] : ['father_name', 'student_name', 'class', 'phone'];
        $missing = array_diff($required, $map);
        if ($missing) {
            throw new \RuntimeException('Missing column(s): '.implode(', ', $missing).'. Download the template to see the expected headings.');
        }

        return $map;
    }

    /** @return list<list<string>> */
    private function readCsv(string $raw): array
    {
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
        if (! mb_check_encoding($raw, 'UTF-8')) {
            $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
        }
        $firstLine = strtok($raw, "\n") ?: '';
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $raw);
        rewind($handle);
        $rows = [];
        while (($cells = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
            $rows[] = $cells;
        }
        fclose($handle);

        return $rows;
    }

    /** Accepts DD/MM/YYYY (also with - or .), YYYY-MM-DD and DD/MM/YY. */
    private function date(string $value): ?string
    {
        foreach (['d/m/Y', 'd-m-Y', 'd.m.Y', 'Y-m-d', 'd/m/y'] as $format) {
            $date = \DateTimeImmutable::createFromFormat('!'.$format, $value);
            $problems = \DateTimeImmutable::getLastErrors();

            if ($date && ! ($problems && ($problems['warning_count'] || $problems['error_count'])) && (int) $date->format('Y') >= 1950 && (int) $date->format('Y') < 2100) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }

    private function key(string $value): string
    {
        return Str::of($value)->lower()->trim()->replaceMatches('/[^a-z0-9]+/', '_')->trim('_')->toString();
    }

    /** @param list<list<scalar|null>> $rows */
    public static function toCsv(array $rows): string
    {
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF"); // Excel opens UTF-8 (Urdu) correctly with a BOM
        foreach ($rows as $row) {
            fputcsv($handle, $row, ',', '"', '');
        }
        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }
}
