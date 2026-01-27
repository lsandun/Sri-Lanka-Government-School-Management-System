<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Exam extends Model
{
    protected $fillable = ['name', 'type', 'year', 'term', 'grade'];

    public function results()
    {
        return $this->hasMany(ExamResult::class);
    }
}
