<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EventSpreadsheetIntegration extends Model
{
    use HasFactory;

    protected $fillable = [
        'event_id', 'spreadsheet_id', 'spreadsheet_url',
        'sheet_name', 'sync_direction', 'is_active',
        'last_synced_at', 'settings',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'last_synced_at' => 'datetime',
            'settings' => 'array',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function syncLogs(): HasMany
    {
        return $this->hasMany(SpreadsheetSyncLog::class);
    }
}
