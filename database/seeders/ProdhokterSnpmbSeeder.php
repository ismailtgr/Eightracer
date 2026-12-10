<?php

namespace Database\Seeders;

use App\Models\PerguruanTinggi;
use App\Models\ProgramStudi;
use App\Models\SnbpProdiTahun;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class ProdhokterSnpmbSeeder extends Seeder
{
    // Nama dataset -> nama di master lokal (hanya yang sudah terverifikasi).
    // Sisanya yang tidak cocok dicatat di log, tidak dibuat baris baru sembarangan.
    private array $aliasPt = [
        'UNIVERSITAS PADJAJARAN' => 'Universitas Padjadjaran',
        'UNIVERSITAS PALANGKARAYA' => 'Universitas Palangka Raya',
        'UNIVERSITAS TRUNOJOYO MADURA' => 'Universitas Trunojoyo',
    ];

    private array $jenjangMap = [
        'Sarjana' => 'S1',
        'Sarjana Terapan' => 'D4',
        'Diploma Tiga' => 'D3',
    ];

    public function run(): void
    {
        $ptPath = base_path('../../dataset-perguruan-tinggi-indonesia/perguruan-tinggi-indonesia.csv');
        $prodiPath = base_path('../../dataset-program-studi-indonesia/program-studi-indonesia.csv');

        $this->importPt($ptPath);
        $this->importProdi($prodiPath);
    }

    private function readCsv(string $path): array
    {
        $rows = [];
        $handle = fopen($path, 'r');
        $header = fgetcsv($handle, 0, ';');
        // Buang BOM di kolom pertama bila ada.
        $header[0] = ltrim($header[0], "\xEF\xBB\xBF");

        while (($data = fgetcsv($handle, 0, ';')) !== false) {
            if (count($data) < count($header)) {
                continue;
            }
            $rows[] = array_combine($header, $data);
        }
        fclose($handle);

        return $rows;
    }

    private function findPt(string $name, string $code): ?PerguruanTinggi
    {
        $name = trim($name);

        // 1. Cocok lewat nama_singkat = kode dataset (misal UB).
        $pt = PerguruanTinggi::whereRaw('UPPER(nama_singkat) = ?', [strtoupper($code)])->first();
        if ($pt) {
            return $pt;
        }

        // 2. Cocok lewat nama persis (huruf besar).
        $pt = PerguruanTinggi::whereRaw('UPPER(TRIM(nama_pt)) = ?', [strtoupper($name)])->first();
        if ($pt) {
            return $pt;
        }

        // 3. Cocok lewat tabel alias.
        $alias = $this->aliasPt[strtoupper($name)] ?? null;
        if ($alias) {
            return PerguruanTinggi::whereRaw('UPPER(TRIM(nama_pt)) = ?', [strtoupper($alias)])->first();
        }

        return null;
    }

    private function importPt(string $path): void
    {
        $matched = 0;
        $unmatched = [];

        foreach ($this->readCsv($path) as $row) {
            $pt = $this->findPt($row['name'], $row['code']);

            if (! $pt) {
                $unmatched[] = $row['name'];
                continue;
            }

            $pt->update([
                'is_peserta_snpmb' => true,
                'snpmb_total_prodi' => (int) $row['total_majors'],
                'snpmb_total_quota' => (int) $row['total_quota'],
                'snpmb_total_applicants' => (int) $row['total_applicants'],
                'snpmb_tahun_data' => 2024,
            ]);
            $matched++;
        }

        $this->command->info("PT: {$matched} diperkaya, " . count($unmatched) . ' tidak cocok.');
        foreach ($unmatched as $name) {
            $this->command->warn("PT tidak cocok: {$name}");
        }
    }

    private function importProdi(string $path): void
    {
        $created = 0;
        $updated = 0;
        $skipped = 0;

        foreach ($this->readCsv($path) as $row) {
            $pt = $this->findPt($row['university_name'], $row['university_code']);

            if (! $pt) {
                $skipped++;
                continue;
            }

            $namaProdi = Str::title(Str::lower(trim($row['name'])));
            $jenjang = $this->jenjangMap[trim($row['degree'])] ?? trim($row['degree']);

            $prodi = ProgramStudi::firstOrCreate(
                [
                    'perguruan_tinggi_id' => $pt->id,
                    'nama_prodi' => $namaProdi,
                    'jenjang' => $jenjang,
                ],
                [
                    'akreditasi_prodi' => null,
                    'klaster_id' => null,
                ]
            );

            $wasNew = $prodi->wasRecentlyCreated;

            $prodi->update([
                'kode_prodi' => $row['code'],
                'daya_tampung_total' => $row['quota'] !== '' ? (int) $row['quota'] : null,
                'tahun_data' => 2024,
            ]);

            // Peminat + daya tampung 2024 masuk ke tabel tahunan, bukan master prodi.
            SnbpProdiTahun::updateOrCreate(
                ['program_studi_id' => $prodi->id, 'tahun' => 2024],
                [
                    'daya_tampung_snbp' => $row['quota'] !== '' ? (int) $row['quota'] : null,
                    'peminat_snbp' => $row['applicants'] !== '' ? (int) $row['applicants'] : null,
                ]
            );

            $wasNew ? $created++ : $updated++;
        }

        $this->command->info("Prodi: {$created} baru, {$updated} diperbarui, {$skipped} dilewati (PT tidak cocok).");
    }
}