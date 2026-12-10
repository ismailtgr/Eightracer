<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('siswa', function (Blueprint $table) {
            if (!Schema::hasColumn('siswa', 'foto_profil')) {
                $table->string('foto_profil')->nullable()->after('nama_panggilan');
            }
            if (!Schema::hasColumn('siswa', 'email')) {
                $table->string('email')->nullable()->after('foto_profil');
            }
            if (!Schema::hasColumn('siswa', 'asal_smp')) {
                $table->string('asal_smp')->nullable()->after('email');
            }
            if (!Schema::hasColumn('siswa', 'tahun_lulus_smp')) {
                $table->string('tahun_lulus_smp')->nullable()->after('asal_smp');
            }
        });

        Schema::table('prestasi_murid', function (Blueprint $table) {
            if (!Schema::hasColumn('prestasi_murid', 'penyelenggara')) {
                $table->string('penyelenggara')->nullable()->after('tingkat');
            }
            if (!Schema::hasColumn('prestasi_murid', 'tahun')) {
                $table->string('tahun')->nullable()->after('penyelenggara');
            }
            if (!Schema::hasColumn('prestasi_murid', 'kategori')) {
                $table->string('kategori')->nullable()->default('Individu')->after('tahun');
            }
        });
    }

    public function down(): void
    {
        Schema::table('siswa', function (Blueprint $table) {
            $cols = array_intersect(
                ['foto_profil', 'email', 'asal_smp', 'tahun_lulus_smp'],
                Schema::getColumnListing('siswa')
            );
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('prestasi_murid', function (Blueprint $table) {
            $cols = array_intersect(
                ['penyelenggara', 'tahun', 'kategori'],
                Schema::getColumnListing('prestasi_murid')
            );
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};

