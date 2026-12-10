<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prestasi_murid', function (Blueprint $table) {
            if (!Schema::hasColumn('prestasi_murid', 'bulan')) {
                $table->string('bulan', 30)->nullable()->after('penyelenggara');
            }
            if (!Schema::hasColumn('prestasi_murid', 'deskripsi')) {
                $table->string('deskripsi', 250)->nullable()->after('kategori');
            }
        });
    }

    public function down(): void
    {
        Schema::table('prestasi_murid', function (Blueprint $table) {
            $cols = array_intersect(
                ['bulan', 'deskripsi'],
                Schema::getColumnListing('prestasi_murid')
            );
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};

