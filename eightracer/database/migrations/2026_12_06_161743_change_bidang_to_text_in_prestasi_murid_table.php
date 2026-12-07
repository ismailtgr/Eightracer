<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prestasi_murid', function (Blueprint $table) {
            $table->text('bidang')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('prestasi_murid', function (Blueprint $table) {
            $table->string('bidang')->nullable()->change();
        });
    }
};