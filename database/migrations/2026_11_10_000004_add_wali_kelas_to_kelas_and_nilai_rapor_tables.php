<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kelas', function (Blueprint $table) {
            if (!Schema::hasColumn('kelas', 'wali_kelas_id')) {
                $table->foreignId('wali_kelas_id')
                    ->nullable()
                    ->after('tahun_ajaran')
                    ->constrained('guru')
                    ->nullOnDelete();
            }
        });

        Schema::table('nilai_rapor', function (Blueprint $table) {
            if (!Schema::hasColumn('nilai_rapor', 'divalidasi_oleh')) {
                $table->foreignId('divalidasi_oleh')
                    ->nullable()
                    ->after('nama_wali_kelas')
                    ->constrained('guru')
                    ->nullOnDelete();
            }

            if (!Schema::hasColumn('nilai_rapor', 'divalidasi_pada')) {
                $table->timestamp('divalidasi_pada')
                    ->nullable()
                    ->after('divalidasi_oleh');
            }
        });
    }

    public function down(): void
    {
        Schema::table('nilai_rapor', function (Blueprint $table) {
            if (Schema::hasColumn('nilai_rapor', 'divalidasi_pada')) {
                $table->dropColumn('divalidasi_pada');
            }
            if (Schema::hasColumn('nilai_rapor', 'divalidasi_oleh')) {
                $table->dropConstrainedForeignId('divalidasi_oleh');
            }
        });

        Schema::table('kelas', function (Blueprint $table) {
            if (Schema::hasColumn('kelas', 'wali_kelas_id')) {
                $table->dropConstrainedForeignId('wali_kelas_id');
            }
        });
    }
};

