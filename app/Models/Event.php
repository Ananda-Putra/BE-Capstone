<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Event extends Model
{
    protected $fillable = [
        'judul',
        'slug',
        'deskripsi',
        'poster',
        'harga',
        'pendaftaran_mulai',
        'pendaftaran_selesai',
        'tanggal_event',
        'lokasi',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'pendaftaran_mulai'   => 'datetime',
            'pendaftaran_selesai' => 'datetime',
            'tanggal_event'       => 'datetime',
        ];
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(EventRegistration::class);
    }

    public function certificateTemplate(): HasOne
    {
        return $this->hasOne(CertificateTemplate::class);
    }

    /** Event yang bisa didaftar sekarang (status buka + dalam rentang waktu). */
    public function scopeBukaPendaftaran(Builder $query): Builder
    {
        return $query->where('status', 'buka')
            ->where('pendaftaran_mulai', '<=', now())
            ->where('pendaftaran_selesai', '>=', now());
    }

    public function subjects(): HasMany
    {
        return $this->hasMany(Subject::class);
    }
}
