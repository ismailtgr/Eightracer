<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ubah tipe kolom data sensitif ekonomi & kontak orang_tua menjadi TEXT agar mendukung ciphertext AES-256-CBC (UU PDP)
        Schema::table('orang_tua', function (Blueprint $table) {
            $table->text('penghasilan')->nullable()->change();
            $table->text('kontak_wa')->nullable()->change();
        });

        // Ubah tipe kolom data sensitif ekonomi & kontak wali menjadi TEXT agar mendukung ciphertext AES-256-CBC (UU PDP)
        Schema::table('wali', function (Blueprint $table) {
            $table->text('penghasilan')->nullable()->change();
            $table->text('kontak_wa')->nullable()->change();
        });

        // Enkripsi data plaintext yang sudah ada di tabel orang_tua
        $orangTuaRows = DB::table('orang_tua')->get();
        foreach ($orangTuaRows as $row) {
            $updates = [];
            if ($row->penghasilan !== null && $row->penghasilan !== '' && !str_starts_with((string) $row->penghasilan, 'eyJpdiI6')) {
                $updates['penghasilan'] = Crypt::encryptString((string) $row->penghasilan);
            }
            if ($row->alamat !== null && $row->alamat !== '' && !str_starts_with((string) $row->alamat, 'eyJpdiI6')) {
                $updates['alamat'] = Crypt::encryptString((string) $row->alamat);
            }
            if ($row->kontak_wa !== null && $row->kontak_wa !== '' && !str_starts_with((string) $row->kontak_wa, 'eyJpdiI6')) {
                $updates['kontak_wa'] = Crypt::encryptString((string) $row->kontak_wa);
            }
            if (!empty($updates)) {
                DB::table('orang_tua')->where('id', $row->id)->update($updates);
            }
        }

        // Enkripsi data plaintext yang sudah ada di tabel wali
        $waliRows = DB::table('wali')->get();
        foreach ($waliRows as $row) {
            $updates = [];
            if ($row->penghasilan !== null && $row->penghasilan !== '' && !str_starts_with((string) $row->penghasilan, 'eyJpdiI6')) {
                $updates['penghasilan'] = Crypt::encryptString((string) $row->penghasilan);
            }
            if ($row->alamat !== null && $row->alamat !== '' && !str_starts_with((string) $row->alamat, 'eyJpdiI6')) {
                $updates['alamat'] = Crypt::encryptString((string) $row->alamat);
            }
            if ($row->kontak_wa !== null && $row->kontak_wa !== '' && !str_starts_with((string) $row->kontak_wa, 'eyJpdiI6')) {
                $updates['kontak_wa'] = Crypt::encryptString((string) $row->kontak_wa);
            }
            if (!empty($updates)) {
                DB::table('wali')->where('id', $row->id)->update($updates);
            }
        }

        // Enkripsi alamat_rumah pada tabel siswa
        $siswaRows = DB::table('siswa')->whereNotNull('alamat_rumah')->get();
        foreach ($siswaRows as $row) {
            if ($row->alamat_rumah !== '' && !str_starts_with((string) $row->alamat_rumah, 'eyJpdiI6')) {
                DB::table('siswa')
                    ->where('id', $row->id)
                    ->update(['alamat_rumah' => Crypt::encryptString((string) $row->alamat_rumah)]);
            }
        }
    }

    public function down(): void
    {
        // Dekripsi kembali jika rollback
        $orangTuaRows = DB::table('orang_tua')->get();
        foreach ($orangTuaRows as $row) {
            $updates = [];
            foreach (['penghasilan', 'alamat', 'kontak_wa'] as $col) {
                if (!empty($row->{$col}) && str_starts_with((string) $row->{$col}, 'eyJpdiI6')) {
                    try {
                        $updates[$col] = Crypt::decryptString((string) $row->{$col});
                    } catch (\Throwable) {
                    }
                }
            }
            if (!empty($updates)) {
                DB::table('orang_tua')->where('id', $row->id)->update($updates);
            }
        }

        $waliRows = DB::table('wali')->get();
        foreach ($waliRows as $row) {
            $updates = [];
            foreach (['penghasilan', 'alamat', 'kontak_wa'] as $col) {
                if (!empty($row->{$col}) && str_starts_with((string) $row->{$col}, 'eyJpdiI6')) {
                    try {
                        $updates[$col] = Crypt::decryptString((string) $row->{$col});
                    } catch (\Throwable) {
                    }
                }
            }
            if (!empty($updates)) {
                DB::table('wali')->where('id', $row->id)->update($updates);
            }
        }
    }
};

