<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kolom bidang tidak ada di semua database: migrasi pembuat
        // prestasi_murid yang disederhanakan (0946bb1) menghapusnya, dan
        // tidak ada migrasi yang menambahkannya kembali. Lewati saja.
        if (!Schema::hasColumn('prestasi_murid', 'bidang')) {
            return;
        }

        Schema::table('prestasi_murid', function (Blueprint $table) {
            $table->text('bidang')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('prestasi_murid', 'bidang')) {
            return;
        }

        Schema::table('prestasi_murid', function (Blueprint $table) {
            $table->string('bidang')->nullable()->change();
        });
    }
};