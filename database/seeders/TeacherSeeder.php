<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use App\Models\Teacher;

class TeacherSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $faker = \Faker\Factory::create();
        
        // Sri Lankan Names
        $firstNames = ['Kamal', 'Nimal', 'Sunil', 'Ajith', 'Priyatha', 'Ruwan', 'Lakmal', 'Chaminda', 'Sanjeewa', 'Dilshan', 'Kasun', 'Nuwan', 'Amila', 'Chathura', 'Mahesh'];
        $lastNames = ['Perera', 'Silva', 'Fernando', 'Bandara', 'Herath', 'Dissanayake', 'Jayasinghe', 'Gunaratne', 'Karunaratne', 'Ranasinghe', 'Wijekoon', 'Rathnayake', 'Gamage', 'Rajapaksa'];
        
        $subjects = ['Mathematics', 'Science', 'English', 'Sinhala', 'History', 'Religion', 'Information Technology', 'Geography', 'Civics', 'Health Science', 'Agriculture', 'Art', 'Music', 'Dancing'];
        
        $teachers = [];

        for ($i = 0; $i < 30; $i++) {
            $firstName = $faker->randomElement($firstNames);
            $lastName = $faker->randomElement($lastNames);
            
            // Generate Random Subjects (1 to 3)
            $teacherSubjects = $faker->randomElements($subjects, $faker->numberBetween(1, 3));
            
            // Valid NIC Generation (9 digits + V or 12 digits)
            $nic = $faker->boolean(70) 
                ? $faker->numerify('#########') . 'V' 
                : $faker->numerify('############');

            $teachers[] = [
                'employee_id' => 'EMP' . str_pad($i + 1001, 4, '0', STR_PAD_LEFT),
                'full_name' => "$firstName $lastName",
                'nic' => $nic,
                'gender' => $faker->randomElement(['Male', 'Female']),
                'designation' => $faker->randomElement(['Teacher', 'Teacher', 'Teacher', 'Sectional Head']),
                'subject' => json_encode($teacherSubjects),
                'phone' => '07' . $faker->numerify('########'),
                'email' => strtolower($firstName . '.' . $lastName . $i . '@school.lk'),
                'appointment_date' => $faker->date(),
                'status' => 'Active',
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        Teacher::insert($teachers);
    }
}
