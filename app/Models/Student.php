<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Student extends Model
{
    use HasFactory;

    protected $fillable = [
        'index_number',
        'full_name',
        'grade',
        'class',
        'parent_name',
        'parent_email',
        'contact_number',
        'address',
        'dob',
        'gender',
        'admission_date',
        'photo_path',
        'status',
        'leaving_date',
        'leaving_reason',
        'sync_source'
    ];
}
