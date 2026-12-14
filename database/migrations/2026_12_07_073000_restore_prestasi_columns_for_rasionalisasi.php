<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prestasi_murid', function (Blueprint $table) {
            if (!Schema::hasColumn('prestasi_murid', 'status_verifikasi')) {
                $table->string('status_verifikasi')->nullable()->default('pending');
            }

            if (!Schema::hasColumn('prestasi_murid', 'bobot_persentase')) {
                $table->decimal('bobot_persentase', 5, 2)->nullable();
            }

            if (!Schema::hasColumn('prestasi_murid', 'peringkat')) {
                $table->string('peringkat')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('prestasi_murid', function (Blueprint $table) {
            $cols = array_intersect(
                ['status_verifikasi', 'bobot_persentase', 'peringkat'],
                Schema::getColumnListing('prestasi_murid')
            );

            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};