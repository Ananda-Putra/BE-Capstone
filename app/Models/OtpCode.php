<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OtpCode extends Model
{
    protected $fillable = [
        'email',
        'kode_hash',
        'attempts',
        'expired_at',
        'used_at',
    ];

    protected $hidden = ['kode_hash'];

    protected function casts(): array
    {
        return [
            'expired_at' => 'datetime',
            'used_at'    => 'datetime',
        ];
    }
}
