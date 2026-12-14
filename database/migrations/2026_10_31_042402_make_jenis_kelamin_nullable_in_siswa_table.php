<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            // Postgres menyimpan enum sebagai varchar + CHECK constraint.
            // change() mencoba menaruh CHECK inline di ALTER COLUMN TYPE,
            // yang tidak valid di Postgres — cukup lepas NOT NULL-nya saja.
            DB::statement('ALTER TABLE siswa ALTER COLUMN jenis_kelamin DROP NOT NULL');

            return;
        }

        Schema::table('siswa', function (Blueprint $table) {
            $table->enum('jenis_kelamin', ['L', 'P'])->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE siswa ALTER COLUMN jenis_kelamin SET NOT NULL');

            return;
        }

        Schema::table('siswa', function (Blueprint $table) {
            $table->enum('jenis_kelamin', ['L', 'P'])->nullable(false)->change();
        });
    }
};