<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Deskripsi prestasi bisa lebih dari 250 karakter (varchar saat ini),
        // sedangkan importer menyimpan deskripsi lengkap. Ubah ke text.
        if (!Schema::hasColumn('prestasi_murid', 'deskripsi')) {
            return;
        }

        Schema::table('prestasi_murid', function (Blueprint $table) {
            $table->text('deskripsi')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('prestasi_murid', 'deskripsi')) {
            return;
        }

        Schema::table('prestasi_murid', function (Blueprint $table) {
            $table->string('deskripsi', 250)->nullable()->change();
        });
    }
};