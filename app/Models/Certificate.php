<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Certificate extends Model
{
    use HasFactory;

    protected $fillable = [
        'registration_id', 'certificate_template_id',
        'certificate_number', 'file_path', 'issued_at', 'status',
    ];

    protected function casts(): array
    {
        return ['issued_at' => 'datetime'];
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(Registration::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(
            CertificateTemplate::class,
            'certificate_template_id'
        );
    }
}
