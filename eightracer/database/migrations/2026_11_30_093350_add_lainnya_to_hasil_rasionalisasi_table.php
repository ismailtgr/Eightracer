<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
   public function up(): void
    {
        Schema::table('hasil_rasionalisasi', function (Blueprint $table) {
            // Prodi "Lainnya": nama bebas + snapshot daya tampung/peminat per hitung.
            $table->string('program_studi_nama_bebas')->nullable()->after('program_studi_id');
            $table->unsignedInteger('daya_tampung_snbp')->nullable()->after('program_studi_nama_bebas');
            $table->unsignedInteger('peminat_snbp')->nullable()->after('daya_tampung_snbp');
            $table->string('sumber_ambang', 30)->nullable()->after('kategori');
        });

        // program_studi_id jadi nullable (tanpa doctrine/dbal, pakai ALTER langsung).
        Schema::table('hasil_rasionalisasi', function (Blueprint $table) {
            $table->dropForeign(['program_studi_id']);
        });
        DB::statement('ALTER TABLE hasil_rasionalisasi MODIFY program_studi_id BIGINT UNSIGNED NULL');
        Schema::table('hasil_rasionalisasi', function (Blueprint $table) {
            $table->foreign('program_studi_id')->references('id')->on('program_studi')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('hasil_rasionalisasi', function (Blueprint $table) {
            $table->dropForeign(['program_studi_id']);
        });
        DB::statement('ALTER TABLE hasil_rasionalisasi MODIFY program_studi_id BIGINT UNSIGNED NOT NULL');
        Schema::table('hasil_rasionalisasi', function (Blueprint $table) {
            $table->foreign('program_studi_id')->references('id')->on('program_studi')->cascadeOnDelete();
            $table->dropColumn(['program_studi_nama_bebas', 'daya_tampung_snbp', 'peminat_snbp', 'sumber_ambang']);
        });
    }
};
