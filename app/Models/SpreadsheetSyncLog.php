<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SpreadsheetSyncLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'event_spreadsheet_integration_id', 'direction',
        'status', 'rows_processed', 'message',
        'started_at', 'finished_at', 'details',
    ];

    protected function casts(): array
    {
        return [
            'rows_processed' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'details' => 'array',
        ];
    }

    public function integration(): BelongsTo
    {
        return $this->belongsTo(
            EventSpreadsheetIntegration::class,
            'event_spreadsheet_integration_id'
        );
    }
}
