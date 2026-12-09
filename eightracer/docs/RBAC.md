# RBAC & Data Ownership — Ringkasan Rute

Middleware: `role:<daftar role>` ([CheckRole](../app/Http/Middleware/CheckRole.php)).
Alias role → nilai `users.role` di DB:

| Alias di route | users.role      |
|----------------|-----------------|
| `admin`        | `administrator` |
| `bk`           | `guru`          |
| `wali_kelas`   | `guru`          |
| `siswa`        | `siswa`         |

Respons: tanpa/invalid token → `401`; role tidak cocok → `403`
`{ "success": false, "message": "Akses ditolak. Peran Anda (...) tidak memiliki izin ..." }`

## Publik
- `POST /api/register`, `POST /api/login`, `POST /api/v1/auth/login` (alias)
- `GET /api/perguruan-tinggi`, `GET /api/alumni/statistik`

## Semua user terautentikasi
- `POST /api/logout`, `POST /api/v1/auth/logout`
- `GET /api/me`, `GET /api/v1/auth/me`
- `/api/alumni-form/*`, `GET /api/alumni`, `/alumni/filter-options`, `/alumni/{id}`

## `role:admin`
- `POST /api/alumni/import`
- `POST /api/v1/admin/import/excel`
- `apiResource /api/v1/admin/users`
- `PUT /api/v1/admin/bobot`
- `POST /api/v1/admin/engine/kalkulasi-eligibilitas`

## `role:admin,bk`
- `apiResource /api/v1/admin/siswa`, `/admin/alumni`, `/admin/prodi`
- `GET /api/v1/admin/bobot`
- `GET /api/v1/admin/ranking/{siswaId}/detail`
- `GET /api/v1/admin/ranking/export/pdf|excel`

## `role:admin,bk,siswa` (Data Akademik, Asesmen & Ranking)
- `GET /api/v1/ranking` (papan peringkat eligibilitas angkatan)
- `GET /api/v1/siswa/akademik`, `POST /api/v1/siswa/akademik/{rapor|prestasi|presensi-karakter}`
- `GET|POST /api/v1/siswa/asesmen`
  * Catatan: Admin dan Guru BK dapat menyertakan `siswa_id` untuk mengelola data siswa spesifik.
  * Siswa hanya dapat menginput prestasi mandiri (status dipaksa `menunggu`) dan dilarang mengubah nilai rapor atau presensi.

## `role:siswa` (Data murni milik akun siswa yang login)
- `GET|PUT /api/v1/siswa/profile`, `PUT /api/v1/siswa/password`
- `GET /api/v1/siswa/benchmark-alumni`
- `GET /api/v1/siswa/ranking/detail`, `GET /api/v1/siswa/eligibilitas` (alias)

## Data Ownership
- Untuk role `administrator` dan `guru` (BK), parameter `siswa_id` dari client diakomodasi untuk menargetkan siswa tertentu.
- Untuk role `siswa`, parameter `siswa_id` selalu diabaikan dan data selalu di-resolve dari akun login (`Siswa::where('user_id', $request->user()->id)`).
- Siswa tidak memiliki izin memanipulasi `nilai_tka`, `nisn`, `nilai_rapor`, dan `presensi`/`catatan_karakter`.

## Format login / me
`{ success, message, data: { token, user: { id, username, role, siswa: {...} } } }`.
Key lama (`user`, `token` di root; atribut user di root untuk `/me`) tetap ada demi kompatibilitas frontend.
