<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventWinner extends Model
{
    use HasFactory;

    protected $fillable = [
        'registration_id', 'rank', 'category',
        'prize', 'announced_at',
    ];

    protected function casts(): array
    {
        return [
            'rank' => 'integer',
            'announced_at' => 'datetime',
        ];
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(Registration::class);
    }
}
