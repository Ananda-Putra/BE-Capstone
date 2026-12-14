<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class EventRegistration extends Model
{
    protected $fillable = [
        'kode',
        'user_id',
        'event_id',
        'nama_lengkap',
        'asal_sekolah',
        'nama_orang_tua',
        'jenjang',
        'no_whatsapp',
        'status',
        'expired_at',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'expired_at' => 'datetime',
            'paid_at'    => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function nilai(): HasOne
    {
        return $this->hasOne(Nilai::class, 'registration_id');
    }

    public function certificate(): HasOne
    {
        return $this->hasOne(Certificate::class, 'registration_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'registration_id');
    }

    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class, 'registration_id')->latestOfMany();
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }
}