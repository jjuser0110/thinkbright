<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\AccountMonth;
use App\Models\Bank;
use App\Models\BankAccount;
use App\Models\Branch;
use App\Models\DaycareTimetable;
use App\Models\ExtraReceived;
use App\Models\Food;
use App\Models\LeaveApplication;
use App\Models\OneToOneClass;
use App\Models\Payment;
use App\Models\PrintRecord;
use App\Models\RunningNo;
use App\Models\Salary;
use App\Models\School;
use App\Models\Student;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\LeaveApplied;
use App\Notifications\LeaveDecided;
use App\Notifications\OneToOneAssigned;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Realistic sample data for a local or demo database, so every page has rows to show.
 * Not part of DatabaseSeeder: run it on purpose with
 *     php artisan db:seed --class=DemoDataSeeder
 * It refuses to run in production and does nothing if the demo data is already there.
 * Demo teachers log in as teacher01 .. teacher20 with password "teacher123456";
 * TestLoginSeeder adds superadmin / superadmin123456 and teacher / teacher123456.
 * There are three branches (Kepong, Puchong, Cheras). Branch admins: admin (Kepong),
 * admin_puchong and admin_cheras, all with password "admin123456".
 */
class DemoDataSeeder extends Seeder
{
    /** First and last billing month of the demo history. */
    private const FIRST_MONTH = '2025-04';
    private const LAST_MONTH = '2026-12';

    private Carbon $today;

    /** @var Branch[] Kepong, Puchong, Cheras */
    private array $branches = [];

    /** Admin of each branch, by branch id. */
    private array $admins = [];

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('DemoDataSeeder will not run in production.');
            return;
        }
        if (User::where('username', 'teacher01')->exists()) {
            $this->command?->warn('Demo data already present (teacher01 exists); nothing done.');
            return;
        }

        mt_srand(2026);
        $this->today = Carbon::create(2026, 12, 3, 10);

        DB::transaction(function () {
            $this->call(BankSeeder::class);
            $this->call(SettingSeeder::class);
            $this->call(TestLoginSeeder::class);
            $this->moreBanks();
            $admin = $this->fillAdmin();
            $this->branches($admin);
            $schools = $this->schools();
            $teachers = $this->teachers();
            $students = $this->students($schools);
            $this->timetable($teachers);
            $this->oneToOneClasses($students, $teachers);
            $this->attendance();
            $this->siblings($students);
            $this->daycareAttendance($students);
            $this->accounts($students);
            $this->expenses();
            $this->food();
            $this->salaries($teachers);
            $this->bankAccounts();
            $this->leave($teachers);
            $this->call(TransportDemoSeeder::class);
        });

        $this->command?->info('Demo data created. Teachers: teacher01..teacher20 / teacher123456');
    }

    // ---------------------------------------------------------------- helpers

    private function pick(array $items)
    {
        return $items[mt_rand(0, count($items) - 1)];
    }

    private function chance(int $percent): bool
    {
        return mt_rand(1, 100) <= $percent;
    }

    private function phone(): string
    {
        return $this->pick(['012', '016', '017', '019', '011', '018']).'-'.mt_rand(200, 999).' '.mt_rand(1000, 9999);
    }

    private function ic(Carbon $dob, bool $male): string
    {
        $last = mt_rand(100, 999) * 10 + ($male ? $this->pick([1, 3, 5, 7, 9]) : $this->pick([0, 2, 4, 6, 8]));

        return $dob->format('ymd').'-'.$this->pick(['10', '14', '08', '07']).'-'.sprintf('%04d', $last);
    }

    /** Every billing month of the demo history as Carbon (1st of month). */
    private function months(): array
    {
        $months = [];
        for ($m = Carbon::parse(self::FIRST_MONTH.'-01'); $m->lte(Carbon::parse(self::LAST_MONTH.'-01')); $m->addMonth()) {
            $months[] = $m->copy();
        }

        return $months;
    }

    /** Save a new model into the given branch (branch_id is not mass-assignable). */
    private function make(string $class, array $attributes, int $branchId)
    {
        $model = new $class($attributes);
        $model->branch_id = $branchId;
        $model->save();

        return $model;
    }

    /** Branch of the n-th teacher (0-19): 10 in Kepong, 6 in Puchong, 4 in Cheras. */
    private function teacherBranch(int $i): Branch
    {
        return $this->branches[$i < 10 ? 0 : ($i < 16 ? 1 : 2)];
    }

    /** Branch of the n-th student (0-39): 20 in Kepong, 12 in Puchong, 8 in Cheras. */
    private function studentBranch(int $i): Branch
    {
        return $this->branches[$i < 20 ? 0 : ($i < 32 ? 1 : 2)];
    }

    // ---------------------------------------------------------------- data

    private function branches(User $admin): void
    {
        // The migration made "Main Branch"; in the demo it is the Kepong head office.
        $main = Branch::orderBy('id')->first();
        if ($main->name === 'Main Branch') {
            $main->update(['name' => 'Kepong', 'code' => 'KPG', 'display_name' => 'Pusat Tuisyen Think Bright (Kepong)',
                'address' => implode(PHP_EOL, ['12, Jalan Metro Prima,', '52100 Kepong,', 'Kuala Lumpur']), 'phone' => '03-6250 1188']);
        }
        $this->branches = [
            $main,
            Branch::firstOrCreate(['name' => 'Puchong'], ['code' => 'PCG', 'display_name' => 'Think Bright Learning Centre Puchong', 'address' => implode(PHP_EOL, ['8, Jalan Kenari 5,', 'Bandar Puchong Jaya,', '47100 Puchong, Selangor']), 'phone' => '03-8070 2266', 'is_active' => true]),
            Branch::firstOrCreate(['name' => 'Cheras'], ['code' => 'CHR', 'display_name' => 'Pusat Tuisyen Cerdik Cheras', 'address' => implode(PHP_EOL, ['27, Jalan Cerdas,', 'Taman Connaught,', '56000 Cheras, Kuala Lumpur']), 'phone' => '03-9130 3344', 'is_active' => true]),
        ];

        $admin->branch_id = $main->id;
        $admin->save();
        $this->admins[$main->id] = $admin;

        $password = Hash::make('admin123456');
        foreach ([1 => ['admin_puchong', 'Wong Siew Mei', 'Mdm Wong'], 2 => ['admin_cheras', 'Rajesh a/l Kumar', 'Mr Rajesh']] as $k => [$username, $name, $short]) {
            $user = User::where('username', $username)->first() ?? $this->make(User::class, [
                'name' => $name, 'email' => "{$username}@thinkbright.test", 'password' => $password, 'role' => 'admin',
                'ic' => $this->ic(Carbon::create(1984 + $k, 3 * $k, 10 + $k), $k === 2), 'contact' => $this->phone(),
                'username' => $username, 'is_active' => 1, 'shortname' => $short,
                'bank_id' => Bank::where('name', 'Maybank')->value('id'), 'bank_account' => '51426310'.mt_rand(1000, 9999),
                'no_of_annual_leave' => 16, 'no_of_sick_leave' => 14, 'basic_salary' => 4000,
            ], $this->branches[$k]->id);
            $user->forceFill(['email_verified_at' => now(), 'remember_token' => Str::random(10)])->save();
            $this->admins[$this->branches[$k]->id] = $user;
        }
    }

    private function moreBanks(): void
    {
        foreach (['Bank Muamalat', 'MBSB Bank', 'Al Rajhi Bank', 'Kuwait Finance House', 'Citibank'] as $name) {
            Bank::withTrashed()->firstOrCreate(['name' => $name]);
        }
    }

    private function fillAdmin(): User
    {
        $admin = User::where('username', 'admin')->first() ?? User::where('role', 'admin')->first();
        if (! $admin) {
            $this->call(AdminUserSeeder::class);
            $admin = User::where('username', 'admin')->first();
        }

        // Only fill empty columns; never overwrite what the user entered.
        $defaults = [
            'ic' => '850612-14-5528', 'contact' => '012-388 6120', 'shortname' => 'Admin',
            'bank_id' => Bank::where('name', 'Maybank')->value('id'), 'bank_account' => '514263109877',
            'no_of_annual_leave' => 16, 'no_of_sick_leave' => 14, 'basic_salary' => 4500,
            'email' => 'admin@thinkbright.test',
        ];
        foreach ($defaults as $key => $value) {
            if (is_null($admin->{$key})) {
                $admin->{$key} = $value;
            }
        }
        $admin->email_verified_at ??= now();
        $admin->remember_token ??= Str::random(10);
        $admin->save();

        return $admin;
    }

    private function schools(): array
    {
        $names = [
            'SJK(C) Chung Hwa', 'SJK(C) Kuen Cheng', 'SJK(C) Puay Chai', 'SJK(C) Lick Hung', 'SJK(C) Yuk Chai',
            'SJK(C) Chee Wen', 'SJK(C) Damansara', 'SJK(C) Kepong 1', 'SJK(C) Mun Choong', 'SJK(C) Jalan Davidson',
            'SJK(C) Tsun Jin', 'SJK(C) Taman Connaught', 'SJK(C) Lai Chee', 'SJK(C) Chong Hwa', 'SJK(C) Hin Hua',
            'SK Taman Megah', 'SK Seksyen 9', 'SK Bandar Utama', 'SK Taman Desa', 'SJK(C) Sin Ming',
        ];
        $schools = [];
        foreach ($names as $i => $name) {
            $school = School::create(['name' => $name, 'transport_fee' => $this->pick([120, 130, 150, 160, 180, 200])]);
            $school->forceFill(['created_at' => Carbon::parse('2025-03-01')->addDays($i), 'updated_at' => Carbon::parse('2025-03-01')->addDays($i)])->save();
            $schools[] = $school;
        }

        return $schools;
    }

    private function teachers(): array
    {
        $people = [
            ['Lim Siew Ling', 'Ms Lim', false], ['Tan Mei Fong', 'Ms Tan', false], ['Wong Kah Yee', 'Ms Wong', false],
            ['Chong Wai Kit', 'Mr Chong', true], ['Nurul Aisyah binti Rahman', 'Cikgu Aisyah', false], ['Lee Pei Shan', 'Ms Lee', false],
            ['Ng Hui Wen', 'Ms Ng', false], ['Kavitha a/p Raman', 'Ms Kavitha', false], ['Ong Jia Hao', 'Mr Ong', true],
            ['Teh Li Ying', 'Ms Teh', false], ['Yap Sook Fun', 'Ms Yap', false], ['Siti Nur Hidayah', 'Cikgu Siti', false],
            ['Goh Chee Keong', 'Mr Goh', true], ['Low Wai Mun', 'Ms Low', false], ['Khoo Ai Lin', 'Ms Khoo', false],
            ['Priya a/p Subramaniam', 'Ms Priya', false], ['Chua Yee Ling', 'Ms Chua', false], ['Leong Kok Wai', 'Mr Leong', true],
            ['Ho Mei Yan', 'Ms Ho', false], ['Liew Shu Ting', 'Ms Liew', false],
        ];
        $bankIds = Bank::pluck('id')->all();
        $password = Hash::make('teacher123456');
        $teachers = [];

        foreach ($people as $i => [$name, $short, $male]) {
            $n = sprintf('%02d', $i + 1);
            $dob = Carbon::create(mt_rand(1978, 2000), mt_rand(1, 12), mt_rand(1, 28));
            $joined = Carbon::parse('2025-03-01')->addDays($i * 2);
            $user = $this->make(User::class, [
                'name' => $name,
                'email' => "teacher{$n}@thinkbright.test",
                'password' => $password,
                'role' => 'teacher',
                'ic' => $this->ic($dob, $male),
                'contact' => $this->phone(),
                'username' => "teacher{$n}",
                'is_active' => $i === 19 ? 0 : 1,
                'shortname' => $short,
                'bank_id' => $this->pick($bankIds),
                'bank_account' => (string) mt_rand(1000, 9999).mt_rand(100000, 999999).mt_rand(10, 99),
                'no_of_annual_leave' => $this->pick([12, 12, 14, 16]),
                'no_of_sick_leave' => 14,
                'basic_salary' => $this->pick([2200, 2400, 2500, 2600, 2800, 3000, 3200, 3500]),
            ], $this->teacherBranch($i)->id);
            $user->forceFill([
                'email_verified_at' => $joined, 'remember_token' => Str::random(10),
                'created_at' => $joined, 'updated_at' => $joined,
            ])->save();
            $teachers[] = $user;
        }

        return $teachers;
    }

    private function students(array $schools): array
    {
        $surnames = [['Tan', '陈'], ['Lim', '林'], ['Lee', '李'], ['Wong', '黄'], ['Ng', '吴'], ['Chong', '张'], ['Ong', '王'], ['Teh', '郑'],
            ['Yap', '叶'], ['Low', '刘'], ['Khoo', '邱'], ['Chua', '蔡'], ['Leong', '梁'], ['Ho', '何'], ['Liew', '廖'], ['Goh', '吴']];
        $given = [['Jia Hui', '佳慧', false], ['Zi Xuan', '梓轩', true], ['Yi Xin', '怡欣', false], ['Jun Hao', '俊豪', true],
            ['Wei Jie', '伟杰', true], ['Xin Yi', '欣怡', false], ['Kai Xuan', '凯轩', true], ['Yu Xuan', '宇轩', true],
            ['Hui Min', '慧敏', false], ['Zhi Hao', '志豪', true], ['Jia Le', '嘉乐', true], ['Rui En', '睿恩', false],
            ['Kah Yan', '嘉欣', false], ['Shu Ting', '淑婷', false], ['Jun Kai', '俊凯', true], ['En Qi', '恩琪', false],
            ['Yi Ling', '怡玲', false], ['Wen Xuan', '文轩', true], ['Zhen Yu', '振宇', true], ['Le Xuan', '乐萱', false]];
        $fathers = ['Kok Wai', 'Chee Keong', 'Wei Ming', 'Seng Hock', 'Kah Leong', 'Boon Huat', 'Teck Soon', 'Yew Chong', 'Chin Fatt', 'Kian Seng'];
        $mothers = ['Mei Ling', 'Siew Yen', 'Pei Shan', 'Li Ying', 'Hui Ling', 'Ai Lin', 'Sook Fun', 'Wai Mun', 'Swee Lan', 'Poh Choo'];
        $classes = ['Bestari', 'Cemerlang', 'Dinamik', 'Gemilang', 'Harmoni', 'Jaya', 'Kreatif', 'Mesra'];

        $students = [];
        for ($i = 0; $i < 40; $i++) {
            [$sur, $cSur] = $surnames[$i % 16];
            [$name, $cName, $male] = $given[($i * 7) % 20];
            $level = ($i % 6) + 1;
            $dob = Carbon::create(2026 - 6 - $level, mt_rand(1, 12), mt_rand(1, 28));
            // Students 0-29 have been with us since the first demo month; the rest joined later.
            $joinIndex = $i < 30 ? 0 : ($i - 29) * 2;
            $joined = Carbon::parse(self::FIRST_MONTH.'-01')->addMonths($joinIndex)->subDays(mt_rand(3, 10));
            $school = $schools[$i % 20];
            $daycare = $i % 5 !== 4;           // most take daycare
            $bath = $daycare && $i % 3 !== 2;  // many take bath & lunch
            $transport = $i % 2 === 0;
            $momSur = $surnames[($i + 5) % 16][0];

            $student = $this->make(Student::class, [
                'name' => "{$sur} {$name}",
                'c_name' => $cSur.$cName,
                'dob' => $dob->toDateString(),
                'ic' => $this->ic($dob, $male),
                'level' => $level,
                'class' => $level.' '.$classes[$i % 8],
                'school_id' => $school->id,
                'deposit' => $this->pick([300, 350, 350, 400]),
                'parent_name' => $i % 4 === 1 ? "{$momSur} {$this->pick($mothers)}" : "{$sur} {$this->pick($fathers)}",
                'parent_contact' => $this->phone(),
                'parent_relation' => $i % 4 === 1 ? 'Mother' : 'Father',
                'parent_name_2' => $i % 4 === 1 ? "{$sur} {$this->pick($fathers)}" : ($i % 7 === 3 ? "{$sur} Ah Kow" : "{$momSur} {$this->pick($mothers)}"),
                'parent_contact_2' => $this->phone(),
                'parent_relation_2' => $i % 4 === 1 ? 'Father' : ($i % 7 === 3 ? 'Grandfather' : 'Mother'),
                'is_active' => $i >= 37 ? 0 : 1, // three students have left
                'daycare' => $daycare,
                'daycare_fee' => $daycare ? $this->pick([350, 350, 350, 320]) : 0,
                'bath_lunch' => $bath,
                'bath_lunch_fee' => $bath ? 160 : 0,
                'transport' => $transport,
                'transport_fee' => $transport ? (float) $school->transport_fee : 0,
            ], $this->studentBranch($i)->id);
            $student->forceFill(['created_at' => $joined, 'updated_at' => $joined])->save();
            $student->joinIndex = $joinIndex;
            $student->leftIndex = $i >= 37 ? 15 + ($i - 37) : null; // last billed month index
            $students[] = $student;
        }

        return $students;
    }

    private function timetable(array $teachers): void
    {
        $subjects = [1 => 'Bahasa Melayu', 2 => 'English', 3 => 'Mathematics', 4 => 'Science', 5 => 'Chinese'];
        foreach ($this->branches as $branch) {
        $staff = array_values(array_filter($teachers, fn ($t) => $t->branch_id === $branch->id && $t->is_active));
        foreach (DaycareTimetable::DAYS as $day => $dayName) {
            $slots = [
                ['12:30', '13:15', 'Lunch', 'Pick-up from school, then lunch'],
                ['13:15', '14:00', 'Bath & rest', 'Quiet time after bath'],
                ['14:00', '15:30', 'Homework guidance', 'Finish school homework'],
                ['15:30', '16:00', 'Tea break', 'Biscuits and milk'],
                ['16:00', '17:00', "Tuition: {$subjects[$day]}", 'Levels 1-6, grouped by level'],
                ['17:00', '18:30', 'Reading & free play', 'Parents pick up from 17:30'],
            ];
            foreach ($slots as $k => [$start, $end, $activity, $remarks]) {
                $this->make(DaycareTimetable::class, [
                    'day' => $day, 'start_time' => $start, 'end_time' => $end, 'activity' => $activity,
                    'teacher_id' => $staff[($day * 3 + $k) % count($staff)]->id, 'remarks' => $remarks,
                ], $branch->id);
            }
        }
        }
    }

    private function oneToOneClasses(array $students, array $teachers): void
    {
        $subjects = ['Maths', 'BI', 'BM', 'Science', 'BC', 'Sejarah', 'Maths'];
        $times = [['18:30', '19:30'], ['19:30', '20:30'], ['17:00', '18:00']];
        $notes = ['Focus on exam preparation', 'Weak in spelling, extra practice', 'Parent requests weekly progress report',
            'Preparing for UASA', 'Bring own workbook', 'Needs help with comprehension', 'Advanced syllabus'];

        for ($i = 0; $i < 25; $i++) {
            $student = $students[($i * 3) % 37];
            $staff = array_values(array_filter($teachers, fn ($t) => $t->branch_id === $student->branch_id && $t->is_active));
            $teacher = $staff[$i % count($staff)];
            [$start, $end] = $this->pick($times);
            $startDate = Carbon::parse(self::FIRST_MONTH.'-01')->addMonths(max($student->joinIndex, mt_rand(0, 16)));
            $ended = $i % 5 === 4; // a few classes have finished
            $class = OneToOneClass::create([
                'student_id' => $student->id,
                'teacher_id' => $teacher->id,
                'subject' => $subjects[$i % count($subjects)],
                'day' => $i % 6 + 1,
                'start_time' => $i % 6 + 1 === 6 ? '10:00' : $start,
                'end_time' => $i % 6 + 1 === 6 ? '11:00' : $end,
                'monthly_fee' => $this->pick([120, 150, 160, 180, 200, 250]),
                'commission_percent' => $this->pick([30, 40, 40, 50]),
                'start_date' => $startDate->toDateString(),
                'end_date' => $ended ? $startDate->copy()->addMonths(mt_rand(2, 5))->endOfMonth()->toDateString() : '2026-12-31',
                'is_active' => $ended ? false : true,
                'remarks' => $notes[$i % count($notes)],
            ]);
            $class->forceFill(['created_at' => $startDate->copy()->subDays(5), 'updated_at' => $startDate->copy()->subDays(5)])->save();
            $teacher->notify(new OneToOneAssigned($class));
        }
    }

    /**
     * Attendance for the last eight weeks of 1-to-1 classes. The last two days
     * of some classes are left unmarked, so "Not marked" has something to show.
     */
    private function attendance(): void
    {
        $classes = OneToOneClass::allBranches()->with('student')->where('is_active', true)->get();
        $sessions = \App\Support\ClassSessions::between($classes, $this->today->copy()->subWeeks(8), $this->today->copy()->subDay());
        $statuses = array_merge(array_fill(0, 85, 'present'), array_fill(0, 6, 'late'), array_fill(0, 6, 'absent'), array_fill(0, 3, 'leave'));
        $notes = ['absent' => ['Sick', 'No reason given', 'Family trip'], 'leave' => ['Parent informed', 'School event'], 'late' => ['Traffic', 'School ended late']];
        $rows = [];

        foreach ($sessions as $s) {
            $class = $s['class'];
            if ($s['date']->gte($this->today->copy()->subDays(2)) && $class->id % 2 === 0) {
                continue;
            }
            foreach (\App\Support\ClassSessions::students($class, $s['date']) as $student) {
                $status = $this->pick($statuses);
                // Now and then a 1-to-1 lesson is called off; it is not charged.
                if ($class instanceof OneToOneClass && $this->chance(5)) {
                    $status = 'cancelled';
                }
                $at = $s['date']->copy()->setTimeFromTimeString($class->end_time);
                $rows[] = [
                    'branch_id' => $class->branch_id,
                    'attendable_type' => get_class($class),
                    'attendable_id' => $class->id,
                    'date' => $s['date']->toDateString(),
                    'student_id' => $student->id,
                    'status' => $status,
                    'note' => isset($notes[$status]) && $this->chance(60) ? $this->pick($notes[$status]) : null,
                    'marked_by' => $class->teacher_id,
                    'created_at' => $at,
                    'updated_at' => $at,
                ];
            }
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            \App\Models\ClassAttendance::insert($chunk);
        }
    }

    /** A few brothers and sisters: same surname and parent phone, so they get one bill message. */
    private function siblings(array $students): void
    {
        $byBranch = collect($students)->filter(fn ($s) => $s->leftIndex === null)->groupBy('branch_id');
        foreach ($byBranch as $list) {
            foreach ($list->values()->chunk(2)->take(2) as $pair) {
                if ($pair->count() < 2) {
                    continue;
                }
                [$older, $younger] = $pair->values()->all();
                $surname = strtok($older->name, ' ');
                $same = [
                    'name' => $surname.' '.implode(' ', array_slice(explode(' ', $younger->name), 1)),
                    'parent_name' => $older->parent_name,
                    'parent_contact' => $older->parent_contact,
                ];
                // Saved by query: the student object also carries joinIndex / leftIndex, which are not columns.
                Student::allBranches()->whereKey($younger->id)->update($same);
                $younger->forceFill($same)->syncOriginalAttributes(array_keys($same));
            }
        }
    }

    /**
     * Daily daycare attendance for the last three months and this month so far
     * (older months have none, so their bills use the full monthly fee).
     */
    private function daycareAttendance(array $students): void
    {
        $months = $this->months();
        $from = $this->today->copy()->startOfMonth()->subMonths(3);
        $statuses = array_merge(array_fill(0, 90, 'present'), array_fill(0, 6, 'absent'), array_fill(0, 4, 'leave'));
        $notes = ['absent' => ['Sick', 'Fever', 'Family trip'], 'leave' => ['Parent informed', 'School event']];
        $rows = [];

        for ($date = $from->copy(); $date->lt($this->today->copy()->startOfDay()); $date->addDay()) {
            if ($date->isWeekend()) {
                continue;
            }
            $index = array_search($date->format('Y-m'), array_map(fn ($m) => $m->format('Y-m'), $months), true);
            foreach ($students as $s) {
                if (! $s->daycare || $index < $s->joinIndex || ($s->leftIndex !== null && $index > $s->leftIndex)) {
                    continue;
                }
                $status = $this->pick($statuses);
                $at = $date->copy()->setTime(9, mt_rand(0, 30));
                $rows[] = [
                    'branch_id' => $s->branch_id,
                    'student_id' => $s->id,
                    'date' => $date->toDateString(),
                    'status' => $status,
                    'note' => isset($notes[$status]) && $this->chance(60) ? $this->pick($notes[$status]) : null,
                    'marked_by' => null,
                    'created_at' => $at,
                    'updated_at' => $at,
                ];
            }
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            \App\Models\DaycareAttendance::insert($chunk);
        }
    }

    private function accounts(array $students): void
    {
        $labels = [
            'tuition' => 'Tuition Fees', 'tuition_extra' => 'Additional Tuition Fees', 'one_to_one' => '1-to-1 Class',
            'food' => 'Bath & Lunch', 'transport' => 'Transport', 'transport_extra' => 'Additional Transport',
            'deposit' => 'Deposit', 'material' => 'Material', 'registration' => 'Registration', 'extra' => 'Extra', 'extra_2' => 'Extra 2',
        ];
        $remarks = ['Paid by online transfer', 'Paid in cash', 'Paid by DuitNow QR', 'Paid by cheque', 'Paid by online transfer'];

        foreach ($this->months() as $index => $month) {
            $isCurrent = $month->format('Y-m') === $this->today->format('Y-m');
            $paidRows = [];
            // Each branch bills its own students in its own billing month.
            $branchMonths = [];
            foreach ($this->branches as $branch) {
                $am = $this->make(AccountMonth::class, ['month' => $month->format('m'), 'year' => $month->format('Y'), 'is_active' => 1], $branch->id);
                $am->forceFill(['created_at' => $month->copy()->subDays(2), 'updated_at' => $month->copy()->subDays(2)])->save();
                $branchMonths[$branch->id] = $am;
            }

            foreach ($students as $s) {
                $am = $branchMonths[$s->branch_id];
                if ($index < $s->joinIndex || ($s->leftIndex !== null && $index > $s->leftIndex)) {
                    continue;
                }
                $charges = $s->monthlyCharges((int) $month->year, (int) $month->month);
                $first = $index === $s->joinIndex && $s->joinIndex > 0;
                $m = (int) $month->month;
                $row = [
                    'tuition' => $charges['daycare'],
                    'tuition_extra' => in_array($m, [6, 11, 12]) && $this->chance(40) ? 80 : 0, // holiday camp
                    'one_to_one' => $charges['one_to_one'],
                    'food' => $charges['bath_lunch'],
                    'transport' => $charges['transport'],
                    'transport_extra' => $this->chance(10) ? 30 : 0,
                    'deposit' => $first ? (float) $s->deposit : 0,
                    'material' => $m === 1 || $first ? 120 : 0,
                    'registration' => $first || $m === 1 ? 100 : 0,
                    'extra' => in_array($m, [3, 8]) && $this->chance(60) ? 35 : 0,   // excursion
                    'extra_2' => $m === 12 || $m === 9 ? 20 : 0,                       // year-end / mooncake party
                ];
                $total = array_sum($row);
                $sent = $month->copy()->setTime(9, mt_rand(0, 59));
                $paid = null;
                if (! $isCurrent ? ($index < 19 || $this->chance(85)) : $this->chance(40)) {
                    $paid = $month->copy()->addDays(mt_rand(1, $isCurrent ? 2 : 14))->setTime(mt_rand(9, 18), mt_rand(0, 59));
                }

                $account = Account::create($row + [
                    'student_id' => $s->id, 'account_month_id' => $am->id, 'total' => $total,
                    'sent' => $sent, 'paid' => $paid,
                    'remarks' => $paid ? $this->pick($remarks) : 'Reminder sent via WhatsApp',
                ]);
                $account->forceFill(['created_at' => $am->created_at, 'updated_at' => $paid ?? $sent])->save();
                if ($paid) {
                    $paidRows[] = [$account, $row];
                }
            }

            // Receipt numbers in order of payment, as ReceiptController would issue them.
            usort($paidRows, fn ($a, $b) => $a[0]->paid <=> $b[0]->paid);
            $no = 1;
            foreach ($paidRows as [$account, $row]) {
                $account->forceFill(['receipt_no' => $month->format('Ym').sprintf('%04d', $no++)])->save();
                $content = '';
                foreach ($row as $col => $amount) {
                    if ($amount > 0) {
                        $content .= $labels[$col].',';
                    }
                }
                $print = PrintRecord::create(['account_id' => $account->id, 'content' => $content]);
                $print->forceFill(['created_at' => $account->paid, 'updated_at' => $account->paid])->save();
            }
            $running = RunningNo::create(['year' => (int) $month->year, 'month' => (int) $month->month, 'increment_no' => $no]);
            $running->forceFill(['created_at' => $month, 'updated_at' => $this->today->min($month->copy()->endOfMonth())])->save();
        }
    }

    private function expenses(): void
    {
        $rent = [2800, 2200, 1900]; // Kepong, Puchong, Cheras
        foreach ($this->branches as $b => $branch) {
        foreach ($this->months() as $month) {
            $m = $month->format('m');
            $y = $month->format('Y');
            $bills = [
                ['Shop rent', 'Monthly rent for the centre premises', $rent[$b]],
                ['Electricity (TNB)', 'TNB bill for '.$month->format('M Y'), mt_rand(320, 520)],
                ['Water (Air Selangor)', 'Water bill for '.$month->format('M Y'), mt_rand(55, 95)],
                ['Internet (Unifi)', 'Unifi 300Mbps monthly plan', 139],
            ];
            if ($this->chance(70)) {
                $bills[] = $this->pick([
                    ['Stationery', 'Exercise books, pencils and art supplies', mt_rand(120, 380)],
                    ['Cleaning supplies', 'Detergent, tissue, hand soap', mt_rand(80, 180)],
                    ['Air-cond service', 'Servicing 4 units of air-cond', 360],
                    ['Van maintenance', 'Service and tyre change for school van', mt_rand(350, 900)],
                ]);
            }
            foreach ($bills as [$title, $desc, $amount]) {
                $this->make(Payment::class, ['month' => $m, 'year' => $y, 'title' => $title, 'description' => $desc, 'amount' => $amount], $branch->id);
            }

            $income = $this->pick([
                ['Workbook sales', 'Sold revision workbooks to parents', mt_rand(150, 450)],
                ['Holiday programme', 'Walk-in students for holiday programme', mt_rand(300, 900)],
                ['Uniform sales', 'Centre T-shirts sold', mt_rand(100, 300)],
                ['Late pick-up charges', 'Late pick-up after 18:30', mt_rand(30, 120)],
            ]);
            $this->make(ExtraReceived::class, ['month' => $m, 'year' => $y, 'title' => $income[0], 'description' => $income[1], 'amount' => $income[2]], $branch->id);
        }
        }
    }

    private function food(): void
    {
        // [what was bought, usual unit price, unit]; the price changes a little every time.
        $items = [
            ['Rice', 38.90, '10kg bag'], ['Chicken', 11.50, 'kg'], ['Eggs', 14.20, 'tray'], ['Fish', 18.00, 'kg'],
            ['Green vegetables', 6.50, 'kg'], ['Cabbage', 4.20, 'kg'], ['Carrots', 5.00, 'kg'], ['Tofu', 2.80, 'pack'],
            ['Cooking oil', 31.50, '5kg bottle'], ['Noodles', 6.90, 'pack'], ['Bee hoon', 5.60, 'pack'], ['Soy sauce', 7.80, 'bottle'],
            ['Fresh milk', 7.50, 'litre'], ['Bread', 4.30, 'loaf'], ['Biscuits', 16.90, 'tin'], ['Bananas', 8.00, 'comb'],
            ['Apples', 12.00, 'bag'], ['Oranges', 11.00, 'bag'], ['Milo', 32.90, '1.5kg pack'], ['Sugar', 2.85, 'kg'],
        ];

        foreach ($this->branches as $b => $branch) {
        foreach ($this->months() as $month) {
            $lastDay = $month->format('Y-m') === $this->today->format('Y-m') ? $this->today->day : $month->daysInMonth;
            for ($k = 0; $k < [6, 4, 3][$b]; $k++) {
                [$name, $price, $unit] = $this->pick($items);
                $qty = mt_rand(1, 10);
                $price *= mt_rand(90, 115) / 100;
                // Lunch shopping is a Lunch expense.
                $this->make(\App\Models\Payment::class, [
                    'month' => $month->format('m'), 'year' => $month->format('Y'), 'category' => 'lunch',
                    'title' => 'Lunch: '."{$name} {$qty} x {$unit}".' ('.$month->copy()->day(mt_rand(1, $lastDay))->format('d/m/Y').')',
                    'amount' => round($price * $qty, 2),
                ], $branch->id);
            }
        }
        }
    }

    private function salaries(array $teachers): void
    {
        foreach ($this->months() as $month) {
            if ($month->format('Y-m') === $this->today->format('Y-m')) {
                continue; // this month's payroll is not done yet
            }
            foreach ($teachers as $i => $t) {
                if ($i === 19 && $month->gte(Carbon::parse('2026-07-01'))) {
                    continue; // the inactive teacher left in June 2026
                }
                $basic = (float) $t->basic_salary;
                $overtime = $this->chance(30) ? $this->pick([50, 80, 120, 150]) : 0;
                $commission = $t->oneToOneCommission((int) $month->year, (int) $month->month);
                $allowances = $this->pick([100, 150, 200]);
                $extra = $month->month === 12 ? $basic : 0; // year-end bonus
                $reimbursement = $this->chance(20) ? $this->pick([25, 40, 60]) : 0;
                $gross = $basic + $overtime + $commission + $allowances;
                $wage = $gross + $extra;

                $epf = ceil($wage * 0.11);
                $socso = round($wage * 0.005, 2);
                $eis = round($wage * 0.002, 2);
                $advance = $this->chance(8) ? 300 : 0;
                $tax = $wage > 4000 ? round(($wage - 4000) * 0.03, 2) : 0;
                $deduction = $epf + $socso + $eis + $advance + $tax;
                $additions = $reimbursement + $extra;

                $erEpf = ceil($wage * ($wage <= 5000 ? 0.13 : 0.12));
                $erSocso = round($wage * 0.0175, 2);
                $erEis = round($wage * 0.002, 2);
                $contribution = $erEpf + $erSocso + $erEis;
                $payDate = $month->copy()->endOfMonth()->startOfDay();

                $salary = Salary::create([
                    'user_id' => (string) $t->id,
                    'payment_date' => $payDate->toDateString(),
                    'basic' => $basic, 'overtime' => $overtime, 'commission' => $commission,
                    'allowances' => $allowances, 'extra' => $extra, 'gross_pay' => round($gross, 2),
                    'epf' => $epf, 'socso' => $socso, 'employee_s_p' => $eis, 'advance' => $advance,
                    'income_tax' => $tax, 'total_deduction' => round($deduction, 2),
                    'reimbursement' => $reimbursement, 'total_additions' => round($additions, 2),
                    'net_pay' => round($gross - $deduction + $additions, 2),
                    'employer_epf' => $erEpf, 'employer_socso' => $erSocso, 'employer_s_p' => $erEis,
                    'total_contribution' => round($contribution, 2),
                    'employer_total_paid' => round($gross + $contribution, 2),
                    'remarks' => $extra > 0 ? 'Includes year-end bonus' : ($advance > 0 ? 'Salary advance deducted' : 'Paid by bank transfer'),
                    'month' => $month->format('m'), 'year' => $month->format('Y'), 'year_month' => $month->format('Y-m'),
                ]);
                $salary->forceFill(['created_at' => $payDate, 'updated_at' => $payDate])->save();
            }
        }
    }

    private function bankAccounts(): void
    {
        $owners = ['Thinkbright Daycare Centre', 'Thinkbright Education Sdn Bhd'];
        // Bank accounts are shared out over the branches (i % 3).
        $banks = Bank::orderBy('id')->get();

        for ($i = 0; $i < 20; $i++) {
            $capital = $this->pick([5000, 10000, 15000, 20000, 30000]);
            $opened = Carbon::parse('2025-03-15')->addDays($i * 3);
            $account = $this->make(BankAccount::class, [
                'bank_id' => $banks[$i % $banks->count()]->id,
                'account_name' => $owners[$i % 2].($i >= 2 ? ' - '.$this->pick(['Operations', 'Fees Collection', 'Payroll', 'Savings', 'Fixed Deposit']) : ''),
                'account_no' => (string) mt_rand(1000, 9999).mt_rand(100000, 999999).mt_rand(10, 99),
                'capital' => $capital,
                'amount' => 0,
            ], $this->branches[$i % 3]->id);
            $account->forceFill(['created_at' => $opened, 'updated_at' => $opened])->save();

            $rows = [['date' => $opened, 'type' => 'capital', 'description' => 'Opening capital', 'amount' => $capital, 'remarks' => 'Initial deposit when account opened']];
            $date = $opened->copy();
            for ($k = 0; $k < 4; $k++) {
                $date = $date->copy()->addDays(mt_rand(20, 70))->min($this->today);
                if ($this->chance(60)) {
                    $rows[] = ['date' => $date, 'type' => 'deposit', 'description' => $this->pick(['Fees collected', 'Cash deposit', 'Holiday programme income', 'Transfer in']),
                        'amount' => mt_rand(8, 60) * 100, 'remarks' => 'Bank-in slip #'.mt_rand(10000, 99999)];
                } else {
                    $rows[] = ['date' => $date, 'type' => 'withdraw', 'description' => $this->pick(['Rent payment', 'Salary payment', 'Utilities', 'Purchase of supplies']),
                        'amount' => -mt_rand(5, 30) * 100, 'remarks' => 'Ref '.strtoupper(Str::random(8))];
                }
            }
            foreach ($rows as $row) {
                $t = Transaction::create(['bank_account_id' => $account->id] + $row + ['date' => $row['date']->toDateString()]);
                $t->forceFill(['created_at' => $row['date'], 'updated_at' => $row['date']])->save();
            }
            $account->update(['amount' => $account->transactions()->sum('amount')]);
        }
    }

    private function leave(array $teachers): void
    {
        $reasons = [
            'annual' => ['Family trip to Penang', 'Balik kampung for festival', 'Attending sister\'s wedding', 'Personal matters', 'Renewing passport', 'Child\'s school event'],
            'sick' => ['Fever and flu', 'Dental appointment', 'Food poisoning', 'Migraine', 'Medical check-up', 'Back pain, MC attached'],
        ];

        for ($i = 0; $i < 30; $i++) {
            $teacher = $teachers[$i % 19];
            $admin = $this->admins[$teacher->branch_id]; // the teacher's own branch admin decides
            $type = $i % 3 === 0 ? 'sick' : 'annual';
            $start = Carbon::parse('2026-01-05')->addDays(mt_rand(0, 360));
            while ($start->isWeekend()) {
                $start->addDay();
            }
            $end = $start->copy()->addDays($type === 'sick' ? mt_rand(0, 1) : mt_rand(0, 3));
            while ($end->isWeekend()) {
                $end->addDay();
            }
            $days = LeaveApplication::workingDays($start, $end);
            $appliedAt = $type === 'sick' ? $start->copy()->setTime(8, 10) : $start->copy()->subDays(mt_rand(7, 21))->setTime(mt_rand(9, 17), mt_rand(0, 59));

            $future = $start->gt($this->today);
            $status = $future ? $this->pick(['pending', 'pending', 'approved']) : $this->pick(['approved', 'approved', 'approved', 'rejected', 'cancelled']);
            $decided = $status === 'pending' ? $appliedAt->copy()->addHours(3) : $appliedAt->copy()->addDays(1)->setTime(10, 30);

            $leave = LeaveApplication::create([
                'user_id' => $teacher->id, 'type' => $type, 'start_date' => $start->toDateString(), 'end_date' => $end->toDateString(),
                'days' => $days, 'reason' => $this->pick($reasons[$type]), 'status' => $status,
                'approved_by' => $status === 'pending' ? null : $admin->id,
                'approved_at' => $status === 'pending' ? null : $decided,
                'admin_remarks' => match ($status) {
                    'approved' => 'Approved. Please arrange cover for your class.',
                    'rejected' => 'Not enough teachers on that day, please choose another date.',
                    'cancelled' => 'Cancelled at staff request.',
                    default => 'Waiting for replacement teacher confirmation.',
                },
            ]);
            $leave->forceFill(['created_at' => $appliedAt, 'updated_at' => $decided])->save();

            $admin->notify(new LeaveApplied($leave));
            if (in_array($status, ['approved', 'rejected'])) {
                $teacher->notify(new LeaveDecided($leave));
            }
        }

        // Older notifications have been read already.
        DB::table('notifications')->orderBy('created_at')->get()->each(function ($n, $k) {
            DB::table('notifications')->where('id', $n->id)->update(['read_at' => $k % 3 === 2 ? null : now()]);
        });
    }
}
