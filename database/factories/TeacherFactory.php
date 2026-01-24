<?php

namespace Database\Factories;

use App\Models\Teacher;
use Illuminate\Database\Eloquent\Factories\Factory;

class TeacherFactory extends Factory
{
    protected $model = Teacher::class;

    public function definition(): array
    {
        return [
            'title' => $this->faker->title,
            'full_name' => $this->faker->name,
            'nic' => $this->faker->unique()->regexify('[0-9]{9}V'),
            'gender' => $this->faker->randomElement(['Male', 'Female']),
            'dob' => $this->faker->date(),
            'address' => $this->faker->address,
            'phone' => $this->faker->regexify('07[0-9]{8}'),
            'email' => $this->faker->unique()->safeEmail,
            'employee_id' => $this->faker->unique()->regexify('EMP[0-9]{4}'),
            'designation' => 'Teacher',
            'service_grade' => 'Class 2-II',
            'appointment_date' => $this->faker->date(),
            'date_joined_school' => $this->faker->date(),
            'status' => 'Active',
            'max_periods_per_week' => 40,
        ];
    }
}
