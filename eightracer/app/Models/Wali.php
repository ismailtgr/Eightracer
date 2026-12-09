<?php

namespace App\Models;

use App\Casts\EncryptedSensitiveDecimal;
use App\Casts\EncryptedSensitiveString;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Wali extends Model
{
    protected $table = 'wali';

    public $timestamps = false;

    protected $fillable = [
        'siswa_id',
        'nama',
        'hubungan',
        'pekerjaan',
        'penghasilan',
        'alamat',
        'kontak_wa',
    ];

    protected function casts(): array
    {
        return [
            'penghasilan' => EncryptedSensitiveDecimal::class,
            'alamat'      => EncryptedSensitiveString::class,
            'kontak_wa'   => EncryptedSensitiveString::class,
        ];
    }

    public function getPenghasilanMaskedAttribute(): string
    {
        return 'Rp •••••••• (Terenkripsi UU PDP)';
    }

    public function siswa(): BelongsTo
    {
        return $this->belongsTo(Siswa::class, 'siswa_id');
    }
}
