<?php

namespace Database\Seeders;

use App\Models\ProgramStudi;
use App\Models\StudyTracer;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class ProgramStudiSeeder extends Seeder
{
    public function run(): void
    {
        // Master awal: 34 prodi yang benar-benar dimasuki alumni lewat SNBP.
        // Diambil dari study_tracer agar tidak ketik ulang dan tidak duplikat.
        // Jenjang S1 di sini placeholder, akreditasi kosong — keduanya
        // dikoreksi nanti oleh import PDDIKTI (Tahap 2a lanjutan).
        $prodi = StudyTracer::where('jalur_masuk', 'SNBP')
            ->where('status_penerimaan', 'diterima')
            ->selectRaw('perguruan_tinggi_id, UPPER(TRIM(program_studi)) as nama_prodi')
            ->groupBy('perguruan_tinggi_id', 'nama_prodi')
            ->orderBy('perguruan_tinggi_id')
            ->orderBy('nama_prodi')
            ->get();

        foreach ($prodi as $row) {
            $nama = preg_replace('/^S1\s+/i', '', $row->nama_prodi);

            ProgramStudi::firstOrCreate(
                [
                    'perguruan_tinggi_id' => $row->perguruan_tinggi_id,
                    'nama_prodi' => Str::title(Str::lower($nama)),
                    'jenjang' => 'S1',
                ],
                [
                    'akreditasi_prodi' => null,
                    'klaster_id' => null,
                ]
            );
        }
    }
}