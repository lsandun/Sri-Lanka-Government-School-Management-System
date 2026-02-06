<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    use HasFactory;

    // We don't need timestamps for simple key-value settings usually, but let's keep them ideally.
    // protected $timestamps = false; 

    protected $fillable = ['key', 'value'];

    protected $casts = [
        'value' => 'json', // Ensures JSON storage/retrieval (MUST match SystemSetting)
    ];
}
