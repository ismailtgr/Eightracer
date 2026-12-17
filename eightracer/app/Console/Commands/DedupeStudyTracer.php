<?php

namespace App\Console\Commands;

use App\Imports\AlumniImport;
use App\Models\StudyTracer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DedupeStudyTracer extends Command
{
    protected $signature = 'alumni:dedupe {--apply : Jalankan penggabungan (tanpa opsi ini hanya pratinjau)}';

    protected $description = 'Gabungkan data penerimaan alumni (study_tracer) ganda: siswa, PT, prodi, dan jalur yang sama';

    public function handle(): int
    {
        $groups = StudyTracer::with('perguruanTinggi')->orderBy('id')->get()->groupBy(fn ($t) => implode('|', [
            $t->siswa_id,
            AlumniImport::normalizeIdentity($t->perguruanTinggi?->nama_pt ?? (string) $t->perguruan_tinggi_id),
            AlumniImport::normalizeIdentity($t->program_studi),
            AlumniImport::normalizeIdentity($t->jalur_masuk),
        ]))->filter(fn ($g) => $g->count() > 1);

        if ($groups->isEmpty()) {
            $this->info('Tidak ada data ganda.');

            return self::SUCCESS;
        }

        $removed = 0;
        foreach ($groups as $key => $items) {
            $keep = $items->first();
            $dupes = $items->slice(1);
            $this->line("Ganda: siswa #{$keep->siswa_id} {$keep->perguruanTinggi?->nama_pt} / {$keep->program_studi} / {$keep->jalur_masuk} => simpan #{$keep->id}, hapus ".$dupes->pluck('id')->implode(', '));
            $removed += $dupes->count();
            if (! $this->option('apply')) {
                continue;
            }

            DB::transaction(function () use ($keep, $dupes) {
                foreach ($dupes as $dupe) {
                    // Lengkapi kolom kosong pada data yang dipertahankan.
                    foreach (['skor_utbk', 'nilai_rapor_pendaftaran', 'kontak_wa_terbaru', 'sub_jalur_mandiri', 'pilihan_ke', 'buku_alumni_id'] as $col) {
                        if ($keep->{$col} === null && $dupe->{$col} !== null) {
                            $keep->{$col} = $dupe->{$col};
                        }
                    }
                    if ($dupe->izinkan_tampil_di_buku) {
                        $keep->izinkan_tampil_di_buku = true;
                    }

                    // Pindahkan prestasi tanpa melanggar unique(study_tracer_id, prestasi_murid_id).
                    $existing = DB::table('study_tracer_prestasi')->where('study_tracer_id', $keep->id)->pluck('prestasi_murid_id')->all();
                    DB::table('study_tracer_prestasi')->where('study_tracer_id', $dupe->id)->whereIn('prestasi_murid_id', $existing)->delete();
                    DB::table('study_tracer_prestasi')->where('study_tracer_id', $dupe->id)->update(['study_tracer_id' => $keep->id]);

                    foreach (['alumni_progress', 'rekomendasi_prodi', 'school_scholarship_observations'] as $table) {
                        if (Schema::hasTable($table) && Schema::hasColumn($table, 'study_tracer_id')) {
                            DB::table($table)->where('study_tracer_id', $dupe->id)->update(['study_tracer_id' => $keep->id]);
                        }
                    }
                    $dupe->delete();
                }
                $keep->save();
            });
        }

        $this->info(($this->option('apply') ? 'Digabung: ' : 'Akan digabung (jalankan dengan --apply): ').$removed.' baris ganda.');

        return self::SUCCESS;
    }
}
