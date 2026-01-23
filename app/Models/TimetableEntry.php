<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TimetableEntry extends Model
{
    use HasFactory;

    protected $fillable = [
        'class_id',
        'day',
        'period_number',
        'allocation_id',
    ];

    public function allocation()
    {
        return $this->belongsTo(Allocation::class);
    }
}
