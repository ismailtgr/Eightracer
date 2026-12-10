<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
   public function up(): void
    {
        Schema::table('perguruan_tinggi', function (Blueprint $table) {
            $table->boolean('is_peserta_snpmb')->default(false)->after('lokasi');
            $table->unsignedInteger('snpmb_total_prodi')->nullable()->after('is_peserta_snpmb');
            $table->unsignedInteger('snpmb_total_quota')->nullable()->after('snpmb_total_prodi');
            $table->unsignedInteger('snpmb_total_applicants')->nullable()->after('snpmb_total_quota');
            $table->unsignedSmallInteger('snpmb_tahun_data')->nullable()->after('snpmb_total_applicants');
        });
    }

    public function down(): void
    {
        Schema::table('perguruan_tinggi', function (Blueprint $table) {
            $table->dropColumn([
                'is_peserta_snpmb',
                'snpmb_total_prodi',
                'snpmb_total_quota',
                'snpmb_total_applicants',
                'snpmb_tahun_data',
            ]);
        });
    }
};
