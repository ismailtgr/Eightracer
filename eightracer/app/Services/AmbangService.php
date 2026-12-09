<?php

namespace App\Services;

use App\Models\NilaiRapor;
use App\Models\ProgramStudi;
use App\Models\SnbpProdiTahun;
use App\Models\StudyTracer;

class AmbangService
{
    /**
     * Hitung ulang rata-rata/min lolos tiap prodi dari alumni tracer
     * SNBP yang diterima. Satu baris snbp_prodi_tahun per (prodi, tahun).
     * Daya tampung/peminat yang sudah ada tidak disentuh.
     *
     * @return array{diperbarui: int, dilewati: int, total_alumni: int}
     */
    public function hitungUlang(): array
    {
        $tracers = StudyTracer::where('jalur_masuk', 'SNBP')
            ->where('status_penerimaan', 'diterima')
            ->get();

        $kelompok = []; // [prodi_id][tahun] => [rata-rata alumni]
        $dilewati = 0;

        foreach ($tracers as $tracer) {
            $prodiId = $this->resolveProdiId($tracer);

            if (! $prodiId || ! $tracer->tanggal_pengisian) {
                $dilewati++;
                continue;
            }

            $rataAlumni = NilaiRapor::where('siswa_id', $tracer->siswa_id)
                ->whereBetween('semester', [1, 5])
                ->avg('nilai_akhir');
            
            $rataAlumni ??= $tracer->nilai_rapor_pendaftaran;

            if ($rataAlumni === null) {
                $dilewati++;
                continue;
            }

            $tahun = (int) $tracer->tanggal_pengisian->format('Y');
            $kelompok[$prodiId][$tahun][] = (float) $rataAlumni;
        }

        $diperbarui = 0;

        foreach ($kelompok as $prodiId => $perTahun) {
            foreach ($perTahun as $tahun => $nilai) {
                $n = count($nilai);

                SnbpProdiTahun::updateOrCreate(
                    ['program_studi_id' => $prodiId, 'tahun' => $tahun],
                    [
                        'rata_rata_lolos' => round(array_sum($nilai) / $n, 2),
                        'min_lolos' => round(min($nilai), 2),
                        'jumlah_sampel_alumni' => $n,
                        'sumber_ambang' => $n >= 5 ? 'tracer' : 'tracer_sampel_kecil',
                    ],
                );

                $diperbarui++;
            }
        }

        return [
            'diperbarui' => $diperbarui,
            'dilewati' => $dilewati,
            'total_alumni' => $tracers->count(),
        ];
    }

    /**
     * Cari program_studi_id tracer: pakai FK kalau ada,
     * kalau tidak cocokkan nama prodi (UPPER + TRIM) di PT yang sama.
     */
    /**
     * Cari program_studi_id tracer: pakai FK kalau ada,
     * kalau tidak cocokkan nama prodi (UPPER + TRIM, tanpa awalan jenjang)
     * di PT yang sama.
     */
    private function resolveProdiId(StudyTracer $tracer): ?int
    {
        if ($tracer->program_studi_id) {
            return (int) $tracer->program_studi_id;
        }

        $nama = preg_replace('/^(S1|D3|D4|S2|S3)\s+/i', '', trim($tracer->program_studi));

        $prodi = ProgramStudi::where('perguruan_tinggi_id', $tracer->perguruan_tinggi_id)
            ->whereRaw('UPPER(TRIM(nama_prodi)) = ?', [mb_strtoupper($nama)])
            ->first();

        return $prodi?->id;
    }
}       