<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NilaiRapor extends Model
{
    protected $table = 'nilai_rapor';

    public $timestamps = false;

    protected $fillable = [
        'siswa_id',
        'mata_pelajaran_id',
        'semester',
        'nilai_akhir',
        'nilai_input_siswa',
        'nilai_terverifikasi',
        'status_validasi',
        'catatan_wali_kelas',
        'nama_wali_kelas',
        'divalidasi_oleh',
        'divalidasi_pada',
        'tenggat_revisi',
        'bukti_rapor',
        'diperbarui_pada',
    ];

    protected function casts(): array
    {
        return [
            'nilai_akhir'         => 'decimal:2',
            'nilai_input_siswa'   => 'decimal:2',
            'nilai_terverifikasi' => 'decimal:2',
            'tenggat_revisi'      => 'date:Y-m-d',
            'divalidasi_pada'     => 'datetime',
            'diperbarui_pada'     => 'datetime',
        ];
    }

    public function siswa(): BelongsTo
    {
        return $this->belongsTo(Siswa::class, 'siswa_id');
    }

    public function mataPelajaran(): BelongsTo
    {
        return $this->belongsTo(MataPelajaran::class, 'mata_pelajaran_id');
    }

    public function validatorWaliKelas(): BelongsTo
    {
        return $this->belongsTo(Guru::class, 'divalidasi_oleh');
    }
}
