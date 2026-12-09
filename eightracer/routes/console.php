<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('data:truncate-import', function () {
    \Illuminate\Support\Facades\DB::statement('SET FOREIGN_KEY_CHECKS=0;');

    $tables = [
        'rekomendasi_mapel',
        'sk_rekomendasi_mapel',
        'catatan_bimbingan',
        'pilihan_mapel_siswa',
        'minat_prodi_siswa',
        'nilai_rapor',
        'asesmen_riasec',
        'asesmen_multiple_intelligence',
        'asesmen_karakteristik',
        'rekap_presensi',
        'catatan_karakter',
        'riwayat_organisasi',
        'prestasi_murid',
        'hasil_eligibilitas',
        'detail_skor_eligibilitas',
        'bantuan_siswa',
        'hobi_siswa',
        'cita_cita_siswa',
        'media_sosial',
        'saudara_tiri',
        'orang_tua',
        'wali',
        'riwayat_kelas',
        'siswa',
    ];

    foreach ($tables as $t) {
        \Illuminate\Support\Facades\DB::table($t)->truncate();
        $this->info("Berhasil dikosongkan: {$t}");
    }

    \Illuminate\Support\Facades\DB::statement('SET FOREIGN_KEY_CHECKS=1;');
    $this->info("Seluruh data import siswa dan hasil peminatan berhasil dihapus.");
})->purpose('Hapus dan kosongkan seluruh data import siswa & hasil peminatan');

Artisan::command('user:check', function () {
    $users = \App\Models\User::all();
    $this->info("Total users: " . $users->count());
    foreach ($users as $u) {
        $this->line("- ID: {$u->id} | Username: {$u->username} | Role: {$u->role}");
    }

    if ($users->isEmpty()) {
        $admin = \App\Models\User::create([
            'username' => 'admin',
            'password' => 'password123',
            'role'     => 'administrator',
        ]);
        \App\Models\Administrator::create([
            'user_id' => $admin->id,
            'nama'    => 'Administrator Smarihasta',
            'nip'     => '198001012005011001',
        ]);
        $this->info("Created default admin user (username: admin, password: password123)");
    }
})->purpose('Check or seed default users');
