<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nilai_rapor', function (Blueprint $table) {
            if (!Schema::hasColumn('nilai_rapor', 'nilai_input_siswa')) {
                $table->decimal('nilai_input_siswa', 5, 2)->nullable()->after('nilai_akhir');
            }
            if (!Schema::hasColumn('nilai_rapor', 'nilai_terverifikasi')) {
                $table->decimal('nilai_terverifikasi', 5, 2)->nullable()->after('nilai_input_siswa');
            }
            if (!Schema::hasColumn('nilai_rapor', 'status_validasi')) {
                $table->string('status_validasi', 40)->default('tervalidasi')->after('nilai_terverifikasi');
            }
            if (!Schema::hasColumn('nilai_rapor', 'catatan_wali_kelas')) {
                $table->text('catatan_wali_kelas')->nullable()->after('status_validasi');
            }
            if (!Schema::hasColumn('nilai_rapor', 'nama_wali_kelas')) {
                $table->string('nama_wali_kelas')->nullable()->after('catatan_wali_kelas');
            }
            if (!Schema::hasColumn('nilai_rapor', 'tenggat_revisi')) {
                $table->date('tenggat_revisi')->nullable()->after('nama_wali_kelas');
            }
            if (!Schema::hasColumn('nilai_rapor', 'bukti_rapor')) {
                $table->string('bukti_rapor')->nullable()->after('tenggat_revisi');
            }
            if (!Schema::hasColumn('nilai_rapor', 'diperbarui_pada')) {
                $table->timestamp('diperbarui_pada')->nullable()->after('bukti_rapor');
            }
        });
    }

    public function down(): void
    {
        Schema::table('nilai_rapor', function (Blueprint $table) {
            $cols = array_intersect(
                [
                    'nilai_input_siswa',
                    'nilai_terverifikasi',
                    'status_validasi',
                    'catatan_wali_kelas',
                    'nama_wali_kelas',
                    'tenggat_revisi',
                    'bukti_rapor',
                    'diperbarui_pada',
                ],
                Schema::getColumnListing('nilai_rapor')
            );
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};

