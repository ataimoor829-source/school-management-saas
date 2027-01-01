<?php

namespace Database\Seeders\Demo;

use App\Enums\FeeFrequency;
use App\Enums\SchoolStatus;
use App\Enums\StudentStatus;
use App\Enums\UserRole;
use App\Models\AcademicSession;
use App\Models\CashCategory;
use App\Models\ClassSubject;
use App\Models\Family;
use App\Models\FeeConcession;
use App\Models\FeeHead;
use App\Models\FeeStructure;
use App\Models\GradeBand;
use App\Models\GradingScale;
use App\Models\Holiday;
use App\Models\Period;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\SiblingDiscountRule;
use App\Models\Staff;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\TransportRoute;
use App\Models\User;
use App\Services\NumberSequence;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * A fictional budget private school in Johar Town, Lahore: Playgroup to Matric,
 * ~110 families / ~220 students, staff, fee structure (PKR 1,800–4,800/month),
 * sibling discounts, transport routes and a few concessions.
 */
class DemoSchoolSeeder extends Seeder
{
    public const SLUG = 'al-noor';

    private DemoRandom $rng;

    public function run(TenantContext $tenant, NumberSequence $numbers): void
    {
        $this->rng = new DemoRandom(2026);

        $school = School::query()->updateOrCreate(['slug' => self::SLUG], [
            'name' => 'Al-Noor Grammar School',
            'name_ur' => 'النور گرامر اسکول',
            'campus_name' => 'Johar Town Campus',
            'address' => '45-B, Block R-1, Johar Town',
            'city' => 'Lahore',
            'phone' => '042-35123456',
            'whatsapp_number' => '923001234567',
            'email' => 'info@alnoor.test',
            'principal_name' => 'Mrs. Rukhsana Perveen',
            'timezone' => 'Asia/Karachi',
            'default_locale' => 'en',
            'academic_year_start_month' => 4,
            'working_days' => [1, 2, 3, 4, 5, 6],
            'fee_due_day' => 10,
            'late_fee_per_day' => 20,
            'late_fee_fixed' => 0,
            'late_fee_cap' => 500,
            'challan_grouping' => 'family',
            'bank_name' => 'Bank Alfalah',
            'bank_branch' => 'Johar Town Branch, Lahore',
            'bank_account_title' => 'Al-Noor Grammar School',
            'bank_account_number' => '0123-1004567890',
            'status' => SchoolStatus::Active,
        ]);

        $tenant->runAs($school, function (School $school) use ($numbers) {
            $sessions = $this->academicSessions();
            $staff = $this->staff();
            $this->users($staff);
            [$classes, $sections] = $this->classesAndSections($staff);
            $this->subjects($classes);
            $heads = $this->feeSetup($sessions['current'], $classes);
            $routes = $this->transportRoutes();
            $this->familiesAndStudents($numbers, $sessions['current'], $classes, $sections, $routes, $heads, $staff);
            $this->gradingScale();
            $this->periodsAndHolidays();
            $this->cashCategories();
        });
    }

    /** @return array{previous: AcademicSession, current: AcademicSession} */
    private function academicSessions(): array
    {
        return [
            'previous' => AcademicSession::create(['name' => '2025-26', 'starts_on' => '2025-04-01', 'ends_on' => '2026-03-31', 'is_current' => false]),
            'current' => AcademicSession::create(['name' => '2026-27', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31', 'is_current' => true]),
        ];
    }

    /** @return array<string, Staff> keyed by employee code */
    private function staff(): array
    {
        $people = [
            // [name, designation, type, gender, salary, qualification]
            ['Rukhsana Perveen', 'Principal', 'teaching', 'female', 85000, 'M.A. Education'],
            ['Nabeela Tariq', 'Coordinator', 'teaching', 'female', 45000, 'M.Sc. Mathematics'],
            ['Saima Iqbal', 'Teacher', 'teaching', 'female', 28000, 'B.Ed.'],
            ['Farah Naz', 'Teacher', 'teaching', 'female', 26000, 'B.A.'],
            ['Ammara Shahid', 'Teacher', 'teaching', 'female', 27000, 'B.Ed.'],
            ['Hina Rasheed', 'Teacher', 'teaching', 'female', 25000, 'F.A.'],
            ['Maria Javed', 'Teacher', 'teaching', 'female', 30000, 'M.A. English'],
            ['Sadia Kanwal', 'Teacher', 'teaching', 'female', 29000, 'M.A. Urdu'],
            ['Mehwish Akram', 'Teacher', 'teaching', 'female', 27000, 'B.Sc.'],
            ['Kashif Mehmood', 'Teacher', 'teaching', 'male', 38000, 'M.Sc. Physics'],
            ['Usman Ghani', 'Teacher', 'teaching', 'male', 36000, 'M.Sc. Chemistry'],
            ['Faisal Nawaz', 'Teacher', 'teaching', 'male', 35000, 'M.Sc. Computer Science'],
            ['Qari Abdul Basit', 'Teacher', 'teaching', 'male', 24000, 'Dars-e-Nizami'],
            ['Tayyaba Noreen', 'Teacher', 'teaching', 'female', 32000, 'M.Sc. Biology'],
            ['Zeeshan Haider', 'Teacher', 'teaching', 'male', 34000, 'M.A. Islamiat, B.Ed.'],
            ['Shumaila Arif', 'Accountant / Front Desk', 'non_teaching', 'female', 30000, 'B.Com.'],
            ['Muhammad Riaz', 'Peon', 'non_teaching', 'male', 22000, null],
            ['Ghulam Rasool', 'Security Guard', 'non_teaching', 'male', 24000, null],
            ['Parveen Bibi', 'Aya', 'non_teaching', 'female', 18000, null],
        ];

        $staff = [];

        foreach ($people as $i => [$name, $designation, $type, $gender, $salary, $qualification]) {
            $code = 'EMP-'.str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT);
            $staff[$code] = Staff::create([
                'employee_code' => $code,
                'name' => $name,
                'gender' => $gender,
                'cnic' => $this->rng->cnic($gender === 'male'),
                'phone' => $mobile = $this->rng->mobile(),
                'whatsapp_number' => $mobile,
                'designation' => $designation,
                'staff_type' => $type,
                'qualification' => $qualification,
                'joining_date' => CarbonImmutable::create(2015 + $this->rng->int(0, 10), $this->rng->int(1, 12), 1),
                'base_salary' => $salary,
                'address' => $this->rng->pick(PakistaniNames::AREAS).', Lahore',
                'is_active' => true,
            ]);
        }

        return $staff;
    }

    /** @param array<string, Staff> $staff */
    private function users(array $staff): void
    {
        $user = fn (string $name, string $email, UserRole $role, ?Staff $member = null, ?string $phone = null) => User::query()->create([
            'school_id' => tenant()->id(),
            'name' => $name,
            'email' => $email,
            'phone' => $phone,
            'role' => $role,
            'staff_id' => $member?->id,
            'password' => 'password',
            'is_active' => true,
        ]);

        $user('Haji Abdul Majeed (Owner)', 'owner@alnoor.test', UserRole::Owner);
        $user('Rukhsana Perveen', 'principal@alnoor.test', UserRole::Owner, $staff['EMP-001']);
        $user('Shumaila Arif', 'clerk@alnoor.test', UserRole::Clerk, $staff['EMP-016'], '923214567890');

        foreach (['EMP-003', 'EMP-007', 'EMP-010'] as $code) {
            $member = $staff[$code];
            $user($member->name, strtolower(strtok($member->name, ' ')).'@alnoor.test', UserRole::Teacher, $member, $member->phone);
        }
    }

    /** @return array{0: array<int, SchoolClass>, 1: array<int, list<Section>>} keyed by level */
    private function classesAndSections(array $staff): array
    {
        $definitions = [
            [-2, 'Playgroup', 'پلے گروپ'], [-1, 'Nursery', 'نرسری'], [0, 'Prep', 'پریپ'],
            [1, 'Class 1', 'جماعت اول'], [2, 'Class 2', 'جماعت دوم'], [3, 'Class 3', 'جماعت سوم'],
            [4, 'Class 4', 'جماعت چہارم'], [5, 'Class 5', 'جماعت پنجم'], [6, 'Class 6', 'جماعت ششم'],
            [7, 'Class 7', 'جماعت ہفتم'], [8, 'Class 8', 'جماعت ہشتم'],
            [9, 'Class 9 (Matric Part I)', 'جماعت نہم'], [10, 'Class 10 (Matric Part II)', 'جماعت دہم'],
        ];

        $teachers = array_values(array_filter($staff, fn (Staff $s) => $s->designation === 'Teacher'));
        $classes = $sections = [];
        $t = 0;

        foreach ($definitions as [$level, $name, $nameUr]) {
            $class = SchoolClass::create(['name' => $name, 'name_ur' => $nameUr, 'level' => $level]);
            $classes[$level] = $class;

            foreach (in_array($level, [1, 2, 3, 4, 5], true) ? ['A', 'B'] : ['A'] as $sectionName) {
                $sections[$level][] = Section::create([
                    'school_class_id' => $class->id,
                    'name' => $sectionName,
                    'class_teacher_id' => $teachers[$t++ % count($teachers)]->id,
                    'room' => 'R-'.(100 + count($sections, COUNT_RECURSIVE)),
                    'capacity' => $level <= 0 ? 25 : 35,
                ]);
            }
        }

        return [$classes, $sections];
    }

    /** @param array<int, SchoolClass> $classes */
    private function subjects(array $classes): void
    {
        $catalog = [
            'English' => ['انگریزی', 'ENG', false], 'Urdu' => ['اردو', 'URD', true], 'Mathematics' => ['ریاضی', 'MTH', false],
            'Islamiat' => ['اسلامیات', 'ISL', true], 'General Science' => ['سائنس', 'SCI', false],
            'Social Studies' => ['معاشرتی علوم', 'SST', false], 'Computer' => ['کمپیوٹر', 'CMP', false],
            'Nazra Quran' => ['ناظرہ قرآن', 'QRN', true], 'Pakistan Studies' => ['مطالعہ پاکستان', 'PST', true],
            'Physics' => ['طبیعیات', 'PHY', false], 'Chemistry' => ['کیمیا', 'CHM', false], 'Biology' => ['حیاتیات', 'BIO', false],
            'Drawing' => ['ڈرائنگ', 'DRW', false],
        ];

        $subjects = [];

        foreach ($catalog as $name => [$ur, $code, $rtl]) {
            $subjects[$name] = Subject::create(['name' => $name, 'name_ur' => $ur, 'code' => $code, 'is_rtl' => $rtl]);
        }

        foreach ($classes as $level => $class) {
            $names = match (true) {
                $level <= 0 => ['English', 'Urdu', 'Mathematics', 'Nazra Quran', 'Drawing'],
                $level <= 5 => ['English', 'Urdu', 'Mathematics', 'Islamiat', 'General Science', 'Social Studies', 'Nazra Quran'],
                $level <= 8 => ['English', 'Urdu', 'Mathematics', 'Islamiat', 'General Science', 'Social Studies', 'Computer'],
                default => ['English', 'Urdu', 'Mathematics', 'Islamiat', 'Pakistan Studies', 'Physics', 'Chemistry', 'Biology'],
            };

            foreach ($names as $order => $name) {
                ClassSubject::create([
                    'school_class_id' => $class->id,
                    'subject_id' => $subjects[$name]->id,
                    'default_total_marks' => $level >= 9 ? 75 : ($level <= 0 ? 50 : 100),
                    'sort_order' => $order,
                ]);
            }
        }
    }

    /**
     * @param  array<int, SchoolClass>  $classes
     * @return array<string, FeeHead>
     */
    private function feeSetup(AcademicSession $session, array $classes): array
    {
        $heads = [];
        $defs = [
            // code, name, urdu, frequency, billing months, discountable, system, sort
            [FeeHead::TUITION, 'Tuition Fee', 'ٹیوشن فیس', FeeFrequency::Monthly, null, true, true, 1],
            [FeeHead::ADMISSION, 'Admission Fee', 'داخلہ فیس', FeeFrequency::OneTime, null, false, true, 2],
            [FeeHead::ANNUAL, 'Annual Charges', 'سالانہ چارجز', FeeFrequency::Annual, [4], false, true, 3],
            ['EXAM', 'Examination Fee', 'امتحانی فیس', FeeFrequency::Annual, [9, 2], false, false, 4],
            ['COMPUTER', 'Computer Lab Fee', 'کمپیوٹر لیب فیس', FeeFrequency::Monthly, null, false, false, 5],
            ['SCIENCE_LAB', 'Science Lab Fee', 'سائنس لیب فیس', FeeFrequency::Monthly, null, false, false, 6],
            [FeeHead::TRANSPORT, 'Transport Fee', 'ٹرانسپورٹ فیس', FeeFrequency::Monthly, null, false, true, 7],
            [FeeHead::LATE_FEE, 'Late Payment Fine', 'جرمانہ', FeeFrequency::AdHoc, null, false, true, 9],
        ];

        foreach ($defs as [$code, $name, $ur, $frequency, $months, $discountable, $system, $sort]) {
            $heads[$code] = FeeHead::create([
                'code' => $code, 'name' => $name, 'name_ur' => $ur, 'frequency' => $frequency,
                'billing_months' => $months, 'is_discountable' => $discountable, 'is_system' => $system, 'sort_order' => $sort,
            ]);
        }

        $tuition = [-2 => 1800, -1 => 1800, 0 => 2000, 1 => 2200, 2 => 2300, 3 => 2400, 4 => 2600, 5 => 2800,
            6 => 3200, 7 => 3400, 8 => 3600, 9 => 4500, 10 => 4800];

        foreach ($classes as $level => $class) {
            $amounts = [
                FeeHead::TUITION => $tuition[$level],
                FeeHead::ADMISSION => $level >= 9 ? 7000 : 5000,
                FeeHead::ANNUAL => $level >= 6 ? 3500 : 3000,
                'EXAM' => $level >= 1 ? ($level >= 9 ? 800 : 500) : 0,
                'COMPUTER' => $level >= 6 ? 300 : 0,
                'SCIENCE_LAB' => $level >= 9 ? 500 : 0,
            ];

            foreach (array_filter($amounts) as $code => $amount) {
                FeeStructure::create([
                    'academic_session_id' => $session->id,
                    'school_class_id' => $class->id,
                    'fee_head_id' => $heads[$code]->id,
                    'amount' => $amount,
                ]);
            }
        }

        SiblingDiscountRule::create(['sibling_position' => 2, 'discount_type' => 'percentage', 'value' => 10]);
        SiblingDiscountRule::create(['sibling_position' => 3, 'discount_type' => 'percentage', 'value' => 15]);

        return $heads;
    }

    /** @return list<TransportRoute> */
    private function transportRoutes(): array
    {
        return [
            TransportRoute::create(['name' => 'Route 1 - Township', 'monthly_fee' => 2500, 'vehicle_number' => 'LEA-4521', 'driver_name' => 'Muhammad Akbar', 'driver_phone' => '923004567123']),
            TransportRoute::create(['name' => 'Route 2 - Model Town', 'monthly_fee' => 3000, 'vehicle_number' => 'LEB-1187', 'driver_name' => 'Allah Ditta', 'driver_phone' => '923214561234']),
            TransportRoute::create(['name' => 'Route 3 - Wapda Town', 'monthly_fee' => 2800, 'vehicle_number' => 'LED-9034', 'driver_name' => 'Sharafat Ali', 'driver_phone' => '923334569876']),
        ];
    }

    private function familiesAndStudents(
        NumberSequence $numbers,
        AcademicSession $session,
        array $classes,
        array $sections,
        array $routes,
        array $heads,
        array $staff,
    ): void {
        $sectionFill = [];
        $familyCount = 110;

        for ($f = 1; $f <= $familyCount; $f++) {
            $surname = $this->rng->pick(PakistaniNames::SURNAMES);
            $father = $this->rng->pick(PakistaniNames::FATHER_FIRST).' '.$this->rng->pick(PakistaniNames::FATHER_GIVEN).' '.$surname;
            $area = $this->rng->pick(PakistaniNames::AREAS);

            $family = Family::create([
                'family_code' => $numbers->familyCode(),
                'father_name' => $father,
                'father_cnic' => $this->rng->cnic(),
                'father_occupation' => $this->rng->pick(PakistaniNames::OCCUPATIONS),
                'mother_name' => $this->rng->pick(PakistaniNames::MOTHERS).' '.$surname,
                'primary_whatsapp_number' => $this->rng->mobile(),
                'secondary_phone' => $this->rng->chance(0.5) ? $this->rng->mobile() : null,
                'address' => 'House '.$this->rng->int(1, 450).', Street '.$this->rng->int(1, 30).', '.$area.', Lahore',
                'area' => $area,
                'preferred_language' => $this->rng->chance(0.7) ? 'ur' : 'en',
            ]);

            $children = (int) $this->rng->weighted([1 => 45, 2 => 35, 3 => 15, 4 => 5]);
            $level = $this->rng->int(max(-2, -2 + ($children - 1) * 2), 10);
            $onTransport = $this->rng->chance(0.15) ? $this->rng->pick($routes) : null;

            for ($c = 0; $c < $children && $level >= -2; $c++) {
                $girl = $this->rng->chance(0.48);
                $levelSections = $sections[$level];
                usort($levelSections, fn ($a, $b) => ($sectionFill[$a->id] ?? 0) <=> ($sectionFill[$b->id] ?? 0));
                $section = $levelSections[0];
                $sectionFill[$section->id] = ($sectionFill[$section->id] ?? 0) + 1;

                // Mostly long-standing students; a few admitted this session, and a couple in Dec 2026.
                $admission = match (true) {
                    $f > $familyCount - 3 && $c === 0 => CarbonImmutable::create(2026, 12, $this->rng->int(1, 5)),
                    $this->rng->chance(0.12) => CarbonImmutable::create(2026, 4, $this->rng->int(1, 20)),
                    default => CarbonImmutable::create($this->rng->int(max(2016, 2026 - ($level + 3)), 2025), 4, $this->rng->int(1, 15)),
                };

                $student = Student::create([
                    'family_id' => $family->id,
                    'admission_no' => $numbers->admissionNo(),
                    'name' => $this->rng->pick($girl ? PakistaniNames::GIRLS : PakistaniNames::BOYS),
                    'gender' => $girl ? 'female' : 'male',
                    'date_of_birth' => CarbonImmutable::create(2026 - ($level + 5) - $this->rng->int(0, 1), $this->rng->int(1, 12), $this->rng->int(1, 28)),
                    'b_form_no' => $this->rng->cnic(! $girl),
                    'school_class_id' => $classes[$level]->id,
                    'section_id' => $section->id,
                    'admission_date' => $admission,
                    'status' => StudentStatus::Active,
                    'transport_route_id' => $onTransport?->id,
                    // A handful of negotiated fees (common in budget schools).
                    'tuition_fee_override' => $this->rng->chance(0.03) ? 1500 : null,
                    'previous_school' => $admission->year >= 2026 ? $this->rng->pick(['Govt. Primary School', 'Dar-e-Arqam School', 'The Educators']) : null,
                ]);

                StudentEnrollment::create([
                    'student_id' => $student->id,
                    'academic_session_id' => $session->id,
                    'school_class_id' => $classes[$level]->id,
                    'section_id' => $section->id,
                ]);

                $level -= $this->rng->int(1, 3);
            }
        }

        $this->rollNumbers();
        $this->concessions($staff);
    }

    private function rollNumbers(): void
    {
        Student::query()->orderBy('section_id')->orderBy('name')->get()->groupBy('section_id')
            ->each(fn ($students) => $students->values()->each(
                fn (Student $s, int $i) => $s->update(['roll_no' => (string) ($i + 1)])
            ));
    }

    private function concessions(array $staff): void
    {
        $families = Family::query()->with('activeStudents')->orderBy('id')->get();
        $principal = User::query()->where('school_id', tenant()->id())->where('email', 'principal@alnoor.test')->first();

        // Two families belong to teachers: staff children 50% off tuition (replaces sibling discount).
        foreach ($families->slice(4, 2) as $family) {
            foreach ($family->activeStudents as $student) {
                FeeConcession::create([
                    'student_id' => $student->id, 'reason' => 'staff_child', 'discount_type' => 'percentage', 'value' => 50,
                    'valid_from' => '2026-04-01', 'approved_by' => $principal?->id, 'notes' => 'Mother teaches at the school',
                ]);
            }
        }

        // One orphan: full tuition waiver. Two merit scholarships (25%) for position holders.
        $orphan = $families->get(20)?->activeStudents->first();
        $orphan && FeeConcession::create([
            'student_id' => $orphan->id, 'reason' => 'orphan', 'discount_type' => 'percentage', 'value' => 100,
            'valid_from' => '2026-04-01', 'approved_by' => $principal?->id,
        ]);

        foreach ([33, 57] as $index) {
            $student = $families->get($index)?->activeStudents->first();
            $student && FeeConcession::create([
                'student_id' => $student->id, 'reason' => 'merit', 'discount_type' => 'percentage', 'value' => 25,
                'valid_from' => '2026-04-01', 'valid_until' => '2027-03-31', 'approved_by' => $principal?->id,
                'replaces_sibling_discount' => false, 'notes' => '1st position, annual exam 2026',
            ]);
        }

        // A fixed PKR 500 need-based concession for a whole family.
        $needy = $families->get(70);
        $needy && FeeConcession::create([
            'family_id' => $needy->id, 'reason' => 'need', 'discount_type' => 'fixed', 'value' => 500,
            'valid_from' => '2026-10-01', 'approved_by' => $principal?->id, 'replaces_sibling_discount' => false,
        ]);
    }

    private function gradingScale(): void
    {
        $scale = GradingScale::create(['name' => 'Punjab Board (Default)', 'pass_percentage' => 33, 'is_default' => true]);

        foreach ([
            ['A+', 90, 100, 'Outstanding', 'شاندار'],
            ['A', 80, 89.99, 'Excellent', 'بہت عمدہ'],
            ['B', 70, 79.99, 'Very Good', 'بہت اچھا'],
            ['C', 60, 69.99, 'Good', 'اچھا'],
            ['D', 50, 59.99, 'Satisfactory', 'تسلی بخش'],
            ['E', 33, 49.99, 'Needs Improvement', 'محنت کی ضرورت ہے'],
            ['F', 0, 32.99, 'Fail', 'ناکام'],
        ] as [$grade, $min, $max, $en, $ur]) {
            GradeBand::create([
                'grading_scale_id' => $scale->id, 'grade' => $grade,
                'min_percentage' => $min, 'max_percentage' => $max, 'remarks_en' => $en, 'remarks_ur' => $ur,
            ]);
        }
    }

    private function periodsAndHolidays(): void
    {
        $times = [
            [1, 'Period 1', '08:00', '08:40'], [2, 'Period 2', '08:40', '09:20'], [3, 'Period 3', '09:20', '10:00'],
            [4, 'Period 4', '10:00', '10:40'], [0, 'Break', '10:40', '11:10'], [5, 'Period 5', '11:10', '11:50'],
            [6, 'Period 6', '11:50', '12:30'], [7, 'Period 7', '12:30', '13:10'],
        ];

        foreach ($times as [$number, $name, $start, $end]) {
            Period::create([
                'number' => $number, 'name' => $name, 'starts_at' => $start, 'ends_at' => $end, 'is_break' => $number === 0,
            ]);
        }

        foreach ([
            '2026-11-09' => 'Iqbal Day',
            '2026-12-25' => 'Quaid-e-Azam Day',
            '2027-02-05' => 'Kashmir Solidarity Day',
            '2027-03-23' => 'Pakistan Day',
        ] as $date => $name) {
            Holiday::create(['date' => $date, 'name' => $name]);
        }

        // Punjab winter vacation.
        foreach (CarbonImmutable::parse('2026-12-22')->daysUntil('2026-12-31') as $day) {
            if (! Holiday::query()->whereDate('date', $day)->exists()) {
                Holiday::create(['date' => $day->toDateString(), 'name' => 'Winter Vacation']);
            }
        }
    }

    private function cashCategories(): void
    {
        CashCategory::system(CashCategory::FEE_COLLECTION);
        CashCategory::system(CashCategory::SALARY);
        CashCategory::system(CashCategory::SALARY_ADVANCE);

        foreach ([
            ['Generator Fuel', 'جنریٹر ایندھن', 'out'], ['Stationery & Printing', 'سٹیشنری و پرنٹنگ', 'out'],
            ['Utility Bills', 'یوٹیلیٹی بلز', 'out'], ['Tea & Refreshments', 'چائے و ریفریشمنٹ', 'out'],
            ['Repair & Maintenance', 'مرمت', 'out'], ['Cleaning Supplies', 'صفائی کا سامان', 'out'],
            ['Miscellaneous Expense', 'متفرق اخراجات', 'out'],
            ['Uniform / Book Sales', 'یونیفارم و کتب فروخت', 'in'], ['Miscellaneous Income', 'متفرق آمدن', 'in'],
        ] as [$name, $ur, $direction]) {
            CashCategory::create(['name' => $name, 'name_ur' => $ur, 'direction' => $direction]);
        }
    }
}
