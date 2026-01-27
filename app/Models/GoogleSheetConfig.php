<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GoogleSheetConfig extends Model
{
    protected $fillable = [
        'name', 'sheet_id', 'sheet_name', 'data_type',
        'column_mapping', 'last_synced_at', 'sync_status', 'sync_log',
    ];

    protected function casts(): array
    {
        return [
            'column_mapping' => 'array',
            'last_synced_at' => 'datetime',
        ];
    }
}
