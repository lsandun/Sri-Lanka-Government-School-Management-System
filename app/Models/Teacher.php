<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Teacher extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'employee_id',
        'full_name',
        'nic',
        'epf_no',
        'pension_no',
        'service_grade',
        'gender',
        'designation',
        'subject',
        'phone',
        'email',
        'dob',
        'address',
        'appointment_date',
        'date_joined_school',
        'photo_path',
        'status',
    ];

    protected $casts = [
        'subject' => 'array',
    ];

    public function allocations()
    {
        return $this->hasMany(Allocation::class);
    }
}
