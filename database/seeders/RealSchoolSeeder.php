<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Grade;
use App\Models\SchoolClass;
use App\Models\Allocation;
use App\Models\ClassSubjectTeacher;
use App\Models\Student;
use Carbon\Carbon;

class RealSchoolSeeder extends Seeder
{
    public function run(): void
    {
        try {
            DB::table('timetable_entries')->delete();
            DB::table('class_subject_teachers')->delete();
            DB::table('allocations')->delete();
            DB::table('classes')->delete();
            DB::table('grade_subject')->delete();
            DB::table('teacher_subject')->delete();
            DB::table('grades')->delete();
            DB::table('teachers')->delete();
            DB::table('subjects')->delete();
            DB::table('students')->delete();

            // 1. Create Grades (6-13)
            $grades = [];
            for ($i = 6; $i <= 13; $i++) {
                $grades[$i] = Grade::firstOrCreate(
                    ['level' => $i],
                    ['name' => "Grade $i"]
                );
            }

            // 2. Create ALL Sri Lankan Subjects with basket categories
            $subjects = $this->createSubjects();

            // 3. Create Teachers
            $teachers = $this->createTeachers($subjects);

            // 4. Create Students
            $this->createStudents($grades);

            // 5. O/L Curriculum (Grades 6-11)
            for ($g = 6; $g <= 11; $g++) {
                $grade = $grades[$g];
                $classes = [];
                foreach (['A', 'B', 'C'] as $name) {
                    $classes[] = SchoolClass::firstOrCreate(
                        ['grade_id' => $grade->id, 'name' => "{$grade->level}-{$name}"]
                    );
                }
                $this->assignOlCurriculum($grade, $classes, $subjects, $teachers);
            }

            // 6. A/L Curriculum (Grades 12-13)
            foreach ([12, 13] as $g) {
                $grade = $grades[$g];
                $scienceClass = SchoolClass::firstOrCreate(
                    ['grade_id' => $grade->id, 'name' => "{$g}-Science-A"]
                );
                $artsClass = SchoolClass::firstOrCreate(
                    ['grade_id' => $grade->id, 'name' => "{$g}-Arts-A"]
                );
                $commerceClass = SchoolClass::firstOrCreate(
                    ['grade_id' => $grade->id, 'name' => "{$g}-Commerce-A"]
                );
                $this->assignAlCurriculum($grade, $scienceClass, $artsClass, $commerceClass, $subjects, $teachers);
            }

            echo "Seeding completed successfully!" . PHP_EOL;
        } catch (\Exception $e) {
            dd($e->getMessage(), $e->getFile(), $e->getLine());
        }
    }

    private function createSubjects()
    {
        $list = [
            // ===== මූලික විෂයන් (Core Subjects - Grades 6-11) =====
            'බුද්ධ ධර්මය' => ['code' => 'BUD', 'color' => '#fcd34d', 'category' => 'core', 'label' => 'මූලික විෂයන්', 'periods' => 2],
            'කතෝලික ධර්මය' => ['code' => 'RC', 'color' => '#fcd34d', 'category' => 'core', 'label' => 'මූලික විෂයන්', 'periods' => 2],
            'ඉස්ලාම් ධර්මය' => ['code' => 'ISL', 'color' => '#fcd34d', 'category' => 'core', 'label' => 'මූලික විෂයන්', 'periods' => 2],
            'හින්දු ධර්මය' => ['code' => 'HIN', 'color' => '#fcd34d', 'category' => 'core', 'label' => 'මූලික විෂයන්', 'periods' => 2],
            'සිංහල භාෂාව' => ['code' => 'SIN', 'color' => '#fca5a5', 'category' => 'core', 'label' => 'මූලික විෂයන්', 'periods' => 5],
            'ගණිතය' => ['code' => 'MATH', 'color' => '#93c5fd', 'category' => 'core', 'label' => 'මූලික විෂයන්', 'periods' => 6],
            'විද්‍යාව' => ['code' => 'SCI', 'color' => '#86efac', 'category' => 'core', 'label' => 'මූලික විෂයන්', 'periods' => 5],
            'ඉංග්‍රීසි භාෂාව' => ['code' => 'ENG', 'color' => '#cbd5e1', 'category' => 'core', 'label' => 'මූලික විෂයන්', 'periods' => 4],
            'ඉතිහාසය' => ['code' => 'HIS', 'color' => '#fdba74', 'category' => 'core', 'label' => 'මූලික විෂයන්', 'periods' => 2],

            // ===== පළමු කාණ්ඩය - I (Basket I - Social/Language) =====
            'භූගෝල විද්‍යාව' => ['code' => 'GEO', 'color' => '#d8b4fe', 'category' => 'basket_1', 'label' => 'පළමු කාණ්ඩය (I)', 'periods' => 3],
            'පුරවැසි අධ්‍යාපනය' => ['code' => 'CIV', 'color' => '#d8b4fe', 'category' => 'basket_1', 'label' => 'පළමු කාණ්ඩය (I)', 'periods' => 3],
            'දෙමළ භාෂාව' => ['code' => 'TAM', 'color' => '#d8b4fe', 'category' => 'basket_1', 'label' => 'පළමු කාණ්ඩය (I)', 'periods' => 3],
            'ව්‍යාපාර හා ගිණුම්කරණ අධ්‍යයනය' => ['code' => 'BAS', 'color' => '#d8b4fe', 'category' => 'basket_1', 'label' => 'පළමු කාණ්ඩය (I)', 'periods' => 3],

            // ===== දෙවන කාණ්ඩය - II (Basket II - Aesthetic) =====
            'නැගෙනහිර සංගීතය' => ['code' => 'MUS-E', 'color' => '#f9a8d4', 'category' => 'basket_2', 'label' => 'දෙවන කාණ්ඩය (II)', 'periods' => 3],
            'බටහිර සංගීතය' => ['code' => 'MUS-W', 'color' => '#f9a8d4', 'category' => 'basket_2', 'label' => 'දෙවන කාණ්ඩය (II)', 'periods' => 3],
            'චිත්‍ර' => ['code' => 'ART', 'color' => '#f9a8d4', 'category' => 'basket_2', 'label' => 'දෙවන කාණ්ඩය (II)', 'periods' => 3],
            'නර්තනය' => ['code' => 'DAN', 'color' => '#f9a8d4', 'category' => 'basket_2', 'label' => 'දෙවන කාණ්ඩය (II)', 'periods' => 3],
            'නාට්‍ය හා රංග කලාව' => ['code' => 'DRA', 'color' => '#f9a8d4', 'category' => 'basket_2', 'label' => 'දෙවන කාණ්ඩය (II)', 'periods' => 3],

            // ===== තෙවන කාණ්ඩය - III (Basket III - Technical/Practical) =====
            'තොරතුරු හා සන්නිවේදන තාක්ෂණය' => ['code' => 'ICT', 'color' => '#a5f3fc', 'category' => 'basket_3', 'label' => 'තෙවන කාණ්ඩය (III)', 'periods' => 3],
            'සෞඛ්‍ය හා ශාරීරික අධ්‍යාපනය' => ['code' => 'HPE', 'color' => '#bef264', 'category' => 'basket_3', 'label' => 'තෙවන කාණ්ඩය (III)', 'periods' => 3],
            'කෘෂි හා ආහාර තාක්ෂණය' => ['code' => 'AGRI', 'color' => '#bef264', 'category' => 'basket_3', 'label' => 'තෙවන කාණ්ඩය (III)', 'periods' => 3],
            'ගෘහ ආර්ථික විද්‍යාව' => ['code' => 'HOME', 'color' => '#bef264', 'category' => 'basket_3', 'label' => 'තෙවන කාණ්ඩය (III)', 'periods' => 3],
            'ශිල්ප කලා' => ['code' => 'CRAFT', 'color' => '#bef264', 'category' => 'basket_3', 'label' => 'තෙවන කාණ්ඩය (III)', 'periods' => 3],

            // ===== A/L Science =====
            'ජීව විද්‍යාව' => ['code' => 'BIO', 'color' => '#86efac', 'category' => 'al_science', 'label' => 'උසස් පෙළ - විද්‍යා', 'periods' => 8],
            'භෞතික විද්‍යාව' => ['code' => 'PHY', 'color' => '#60a5fa', 'category' => 'al_science', 'label' => 'උසස් පෙළ - විද්‍යා', 'periods' => 8],
            'රසායන විද්‍යාව' => ['code' => 'CHEM', 'color' => '#34d399', 'category' => 'al_science', 'label' => 'උසස් පෙළ - විද්‍යා', 'periods' => 8],
            'සංයුක්ත ගණිතය' => ['code' => 'CMATH', 'color' => '#93c5fd', 'category' => 'al_science', 'label' => 'උසස් පෙළ - විද්‍යා', 'periods' => 8],

            // ===== A/L Arts =====
            'සිංහල සාහිත්‍යය' => ['code' => 'SINLIT', 'color' => '#fca5a5', 'category' => 'al_arts', 'label' => 'උසස් පෙළ - කලා', 'periods' => 8],
            'දේශපාලන විද්‍යාව' => ['code' => 'POLS', 'color' => '#d8b4fe', 'category' => 'al_arts', 'label' => 'උසස් පෙළ - කලා', 'periods' => 8],
            'ආර්ථික විද්‍යාව' => ['code' => 'ECON', 'color' => '#fca5a5', 'category' => 'al_commerce', 'label' => 'උසස් පෙළ - වාණිජ', 'periods' => 8],
            'ව්‍යාපාර අධ්‍යයනය' => ['code' => 'BS', 'color' => '#fca5a5', 'category' => 'al_commerce', 'label' => 'උසස් පෙළ - වාණිජ', 'periods' => 8],
            'ගිණුම්කරණය' => ['code' => 'ACC', 'color' => '#fca5a5', 'category' => 'al_commerce', 'label' => 'උසස් පෙළ - වාණිජ', 'periods' => 8],
            'සාමාන්‍ය ඉංග්‍රීසි' => ['code' => 'GENG', 'color' => '#cbd5e1', 'category' => 'al_common', 'label' => 'උසස් පෙළ - පොදු', 'periods' => 4],
        ];

        $models = [];
        foreach ($list as $name => $data) {
            $models[$name] = Subject::firstOrCreate(
                ['name' => $name],
                [
                    'code' => $data['code'],
                    'color' => $data['color'],
                    'category' => $data['category'],
                    'category_label' => $data['label'],
                    'default_periods' => $data['periods'],
                ]
            );
        }
        return $models;
    }

    private function createTeachers($subjects)
    {
        $staff = [
            ['Ven. S. Thero', ['බුද්ධ ධර්මය', 'සිංහල භාෂාව'], 'Religious Instructor', '3-I'],
            ['Mr. A. Perera', ['ගණිතය', 'සංයුක්ත ගණිතය'], 'Teacher', '2-I'],
            ['Mrs. K. Silva', ['ගණිතය', 'විද්‍යාව'], 'Teacher', '2-II'],
            ['Mrs. C. Jayasuriya', ['සිංහල භාෂාව', 'ඉතිහාසය'], 'Teacher', '2-I'],
            ['Mr. M. Fernando', ['සිංහල භාෂාව', 'භූගෝල විද්‍යාව'], 'Teacher', '2-II'],
            ['Dr. A. Weerasinghe', ['විද්‍යාව', 'ජීව විද්‍යාව', 'රසායන විද්‍යාව'], 'Teacher', 'Class 1'],
            ['Mr. T. Bandara', ['විද්‍යාව', 'භෞතික විද්‍යාව'], 'Teacher', '2-I'],
            ['Ms. F. Azwer', ['ඉංග්‍රීසි භාෂාව', 'සාමාන්‍ය ඉංග්‍රීසි'], 'Teacher', '2-II'],
            ['Mr. David Colin', ['ඉංග්‍රීසි භාෂාව', 'සාමාන්‍ය ඉංග්‍රීසි'], 'Teacher', '3-I'],
            ['Mrs. P. Gamage', ['සෞඛ්‍ය හා ශාරීරික අධ්‍යාපනය', 'විද්‍යාව'], 'Teacher', '2-II'],
            ['Mr. D. Wickramasinghe', ['තොරතුරු හා සන්නිවේදන තාක්ෂණය', 'ගණිතය'], 'Teacher', '2-I'],
            ['Mrs. R. Kumari', ['ඉතිහාසය', 'පුරවැසි අධ්‍යාපනය'], 'Teacher', '2-II'],
            ['Mr. S. Raj', ['දෙමළ භාෂාව'], 'Teacher', '3-I'],
            ['Mrs. N. Perera', ['නැගෙනහිර සංගීතය', 'බටහිර සංගීතය'], 'Teacher', '3-I'],
            ['Mr. K. Dias', ['චිත්‍ර', 'නර්තනය'], 'Teacher', '3-I'],
            ['Ms. L. De Silva', ['පුරවැසි අධ්‍යාපනය', 'භූගෝල විද්‍යාව', 'ඉතිහාසය'], 'Teacher', '2-II'],
            ['Mr. J. Peiris', ['කතෝලික ධර්මය', 'ඉංග්‍රීසි භාෂාව'], 'Teacher', '3-I'],
            ['Mrs. W. Herath', ['කෘෂි හා ආහාර තාක්ෂණය', 'විද්‍යාව'], 'Teacher', '2-II'],
            ['Mrs. S. Wijesinghe', ['ගෘහ ආර්ථික විද්‍යාව'], 'Teacher', '3-I'],
            ['Mr. R. Rathnayake', ['ශිල්ප කලා', 'චිත්‍ර'], 'Teacher', '3-II'],
            ['Mrs. D. Karunaratne', ['නාට්‍ය හා රංග කලාව', 'නර්තනය'], 'Teacher', '3-I'],
            ['Mr. H. Samarasinghe', ['ව්‍යාපාර හා ගිණුම්කරණ අධ්‍යයනය', 'ව්‍යාපාර අධ්‍යයනය'], 'Teacher', '2-I'],
            ['Mrs. M. Jayawardena', ['ආර්ථික විද්‍යාව', 'ගිණුම්කරණය'], 'Teacher', '2-I'],
            ['Mr. P. Dissanayake', ['දේශපාලන විද්‍යාව', 'ඉතිහාසය'], 'Teacher', '2-II'],
            ['Mrs. A. Gunasekara', ['සිංහල සාහිත්‍යය', 'සිංහල භාෂාව'], 'Teacher', '2-I'],
        ];

        $teacherModels = [];
        foreach ($staff as $idx => $data) {
            $name = $data[0];
            $tSubjects = $data[1];
            $designation = $data[2];
            $serviceGrade = $data[3];

            $teacher = Teacher::firstOrCreate(
                ['full_name' => $name],
                [
                    'email' => strtolower(str_replace([' ', '.'], ['', ''], $name)) . '@school.local',
                    'subject' => $tSubjects,
                    'employee_id' => 'EMP-' . str_pad($idx + 1, 4, '0', STR_PAD_LEFT),
                    'nic' => rand(70, 99) . rand(1000000, 9999999) . 'V',
                    'gender' => str_starts_with($name, 'Mr.') || str_starts_with($name, 'Ven.') || str_starts_with($name, 'Dr.') ? 'Male' : 'Female',
                    'designation' => $designation,
                    'service_grade' => $serviceGrade,
                    'phone' => '07' . rand(10000000, 99999999),
                    'appointment_date' => Carbon::now()->subYears(rand(1, 20))->format('Y-m-d'),
                    'date_joined_school' => Carbon::now()->subYears(rand(1, 15))->format('Y-m-d'),
                    'address' => 'Ampara, Sri Lanka',
                ]
            );

            $subjectIds = [];
            foreach ($tSubjects as $sName) {
                if (isset($subjects[$sName])) {
                    $subjectIds[] = $subjects[$sName]->id;
                }
            }
            $teacher->subjects()->sync($subjectIds);
            $teacherModels[] = ['model' => $teacher, 'subjects' => $tSubjects];
        }

        return $teacherModels;
    }

    private function createStudents($grades)
    {
        $sinhalaNames = [
            'කමල් පෙරේරා', 'නිමල් සිල්වා', 'සුනිල් බණ්ඩාර', 'අනුරා ජයවර්ධන',
            'සමන්ති විජේසිංහ', 'කුමාරි ගුණවර්ධන', 'නදීශා රත්නායක', 'සඳුනි ද සිල්වා',
            'හිරුනි ප්‍රනාන්දු', 'පවිත්‍රා ගමගේ', 'දිනේෂ් වීරසිංහ', 'චමින්ද ඒකනායක',
            'ප්‍රසන්න හේරත්', 'රුවන් කරුණාරත්න', 'ලක්මාල් දිසානායක',
        ];

        $classMap = ['A', 'B', 'C'];
        $studentIdx = 0;

        foreach ($grades as $level => $grade) {
            if ($level > 13) continue;
            $studentsPerClass = ($level <= 11) ? 12 : 8;

            $classes = SchoolClass::where('grade_id', $grade->id)->get();
            foreach ($classes as $cls) {
                for ($s = 1; $s <= $studentsPerClass; $s++) {
                    $studentIdx++;
                    $nameIdx = ($studentIdx - 1) % count($sinhalaNames);
                    $gender = $s % 2 === 0 ? 'Female' : 'Male';

                    Student::firstOrCreate(
                        ['index_number' => 'STU-' . str_pad($studentIdx, 5, '0', STR_PAD_LEFT)],
                        [
                            'full_name' => $sinhalaNames[$nameIdx] . ' ' . chr(64 + ($s % 26 + 1)),
                            'gender' => $gender,
                            'date_of_birth' => Carbon::now()->subYears($level + 4)->subMonths(rand(0, 11))->format('Y-m-d'),
                            'admission_date' => Carbon::now()->subYears($level - 5)->format('Y-m-d'),
                            'grade' => (string)$level,
                            'class' => $cls->name,
                            'parent_name' => $sinhalaNames[($nameIdx + 1) % count($sinhalaNames)],
                            'contact_number' => '07' . rand(10000000, 99999999),
                            'address' => 'Ampara, Sri Lanka',
                            'status' => 'active',
                        ]
                    );
                }
            }
        }
    }

    private function assignOlCurriculum($grade, $classes, $subjects, $teachers)
    {
        // Core subjects for all O/L grades
        $curriculum = [
            'බුද්ධ ධර්මය' => 2,
            'සිංහල භාෂාව' => 5,
            'ගණිතය' => 6,
            'විද්‍යාව' => 5,
            'ඉංග්‍රීසි භාෂාව' => 4,
            'ඉතිහාසය' => 2,
            // Basket I - one subject assigned per class
            'භූගෝල විද්‍යාව' => 3,
            // Basket II
            'චිත්‍ර' => 3,
            // Basket III
            'තොරතුරු හා සන්නිවේදන තාක්ෂණය' => 3,
            'සෞඛ්‍ය හා ශාරීරික අධ්‍යාපනය' => 3,
        ];

        foreach ($curriculum as $subName => $periods) {
            $subject = $subjects[$subName] ?? null;
            if (!$subject) continue;

            $grade->subjects()->syncWithoutDetaching([
                $subject->id => ['periods_per_week' => $periods, 'is_mandatory' => true]
            ]);

            foreach ($classes as $cls) {
                $teacher = $this->findQualifiedTeacher($subName, $teachers);
                if ($teacher) {
                    $this->createAllocation($cls, $subject, $teacher['model'], $grade);
                }
            }
        }
    }

    private function assignAlCurriculum($grade, $sciClass, $artsClass, $commerceClass, $subjects, $teachers)
    {
        $sciSubs = ['ජීව විද්‍යාව' => 8, 'රසායන විද්‍යාව' => 8, 'භෞතික විද්‍යාව' => 8, 'සාමාන්‍ය ඉංග්‍රීසි' => 4];
        foreach ($sciSubs as $subName => $periods) {
            if (!isset($subjects[$subName])) continue;
            $sub = $subjects[$subName];
            $grade->subjects()->syncWithoutDetaching([$sub->id => ['periods_per_week' => $periods]]);
            $teacher = $this->findQualifiedTeacher($subName, $teachers);
            if ($teacher) $this->createAllocation($sciClass, $sub, $teacher['model'], $grade);
        }

        $artsSubs = ['සිංහල සාහිත්‍යය' => 8, 'ඉතිහාසය' => 8, 'භූගෝල විද්‍යාව' => 8, 'සාමාන්‍ය ඉංග්‍රීසි' => 4];
        foreach ($artsSubs as $subName => $periods) {
            if (!isset($subjects[$subName])) continue;
            $sub = $subjects[$subName];
            $grade->subjects()->syncWithoutDetaching([$sub->id => ['periods_per_week' => $periods]]);
            $teacher = $this->findQualifiedTeacher($subName, $teachers);
            if ($teacher) $this->createAllocation($artsClass, $sub, $teacher['model'], $grade);
        }

        $commSubs = ['ව්‍යාපාර අධ්‍යයනය' => 8, 'ආර්ථික විද්‍යාව' => 8, 'ගිණුම්කරණය' => 8, 'සාමාන්‍ය ඉංග්‍රීසි' => 4];
        foreach ($commSubs as $subName => $periods) {
            if (!isset($subjects[$subName])) continue;
            $sub = $subjects[$subName];
            $grade->subjects()->syncWithoutDetaching([$sub->id => ['periods_per_week' => $periods]]);
            $teacher = $this->findQualifiedTeacher($subName, $teachers);
            if ($teacher) $this->createAllocation($commerceClass, $sub, $teacher['model'], $grade);
        }
    }

    private function findQualifiedTeacher($subjectName, $teachersList)
    {
        $shuffled = $teachersList;
        shuffle($shuffled);
        foreach ($shuffled as $t) {
            if (in_array($subjectName, $t['subjects'])) {
                return $t;
            }
        }
        return null;
    }

    private function createAllocation($class, $subject, $teacherModel, $grade)
    {
        ClassSubjectTeacher::updateOrCreate(
            ['class_id' => $class->id, 'subject_id' => $subject->id],
            ['teacher_id' => $teacherModel->id]
        );

        Allocation::updateOrCreate(
            [
                'grade' => (string)$grade->level,
                'class_name' => $class->name,
                'subject_name' => $subject->name
            ],
            ['teacher_id' => $teacherModel->id]
        );
    }
}
