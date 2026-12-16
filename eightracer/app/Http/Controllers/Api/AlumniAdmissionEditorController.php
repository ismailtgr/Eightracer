<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\StudyTracer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AlumniAdmissionEditorController extends Controller
{
    public function update(Request $request, int $id)
    {
        $data = $request->validate([
            'siswa_id' => 'prohibited',
            'status_penerimaan' => 'prohibited',
            'izinkan_tampil_di_buku' => 'prohibited',
            'consent_reference' => 'prohibited',
            'consent_at' => 'prohibited',
            'consent_by' => 'prohibited',
            'perguruan_tinggi_id' => 'required|integer|exists:perguruan_tinggi,id',
            'strata_pendidikan' => 'required|string|max:50',
            'program_studi' => 'required|string|max:255',
            'jalur_masuk' => 'required|string|max:50',
            'sub_jalur_mandiri' => 'nullable|in:Rapor,Skor UTBK,Tes Kampus,Konsorsium',
            'pilihan_ke' => 'nullable|integer|between:1,20',
            'tahun_masuk_pt' => 'nullable|integer|between:1900,2100',
            'tanggal_masuk_pt' => 'nullable|date',
            'nilai_rapor_pendaftaran' => 'nullable|numeric|between:0,100',
            'skor_utbk' => 'nullable|numeric|between:0,1000',
            'is_pelamar_kipk' => 'nullable|boolean',
        ]);

        if ($data['jalur_masuk'] !== 'Mandiri' && filled($data['sub_jalur_mandiri'] ?? null)) {
            throw ValidationException::withMessages(['sub_jalur_mandiri' => 'Subjalur hanya dapat diisi untuk jalur Mandiri.']);
        }

        $admission = DB::transaction(function () use ($data, $id) {
            $record = StudyTracer::where('status_penerimaan', 'diterima')
                ->with('siswa')
                ->lockForUpdate()
                ->findOrFail($id);

            $validDegrees = ['D3', 'D4', 'S1', 'S2', 'S3'];
            $validPaths = ['SNBP', 'SNBT', 'PMDP', 'SIMAMA', 'SIMAMI', 'Mandiri', 'Tes Kedinasan', 'Reguler', 'Undangan', 'Lainnya'];
            if (! in_array($data['strata_pendidikan'], $validDegrees, true) && $data['strata_pendidikan'] !== $record->strata_pendidikan) {
                throw ValidationException::withMessages(['strata_pendidikan' => 'Jenjang pendidikan tidak valid. Nilai lama di luar pilihan standar hanya dapat dipertahankan.']);
            }
            if (! in_array($data['jalur_masuk'], $validPaths, true) && $data['jalur_masuk'] !== $record->jalur_masuk) {
                throw ValidationException::withMessages(['jalur_masuk' => 'Jalur masuk tidak valid. Nilai lama di luar pilihan standar hanya dapat dipertahankan.']);
            }

            $graduationYear = $record->siswa?->tahun_lulus ? (int) $record->siswa->tahun_lulus : null;
            $entryYear = isset($data['tahun_masuk_pt']) ? (int) $data['tahun_masuk_pt'] : null;
            $entryDate = $data['tanggal_masuk_pt'] ?? null;

            if ($entryDate && $entryYear && (int) substr($entryDate, 0, 4) !== $entryYear) {
                throw ValidationException::withMessages(['tanggal_masuk_pt' => 'Tahun pada tanggal masuk harus sama dengan tahun masuk PT.']);
            }
            if ($entryDate && ! $entryYear) {
                $entryYear = (int) substr($entryDate, 0, 4);
                $data['tahun_masuk_pt'] = $entryYear;
            }
            if ($entryYear && $graduationYear && $entryYear < $graduationYear) {
                throw ValidationException::withMessages(['tahun_masuk_pt' => 'Tahun masuk PT tidak boleh mendahului tahun lulus SMA.']);
            }

            $graduationDate = $record->siswa?->tanggal_lulus?->toDateString();
            if ($entryDate && $graduationDate && $entryDate < $graduationDate) {
                throw ValidationException::withMessages(['tanggal_masuk_pt' => 'Tanggal masuk PT tidak boleh mendahului tanggal lulus SMA.']);
            }

            $data['sub_jalur_mandiri'] = $data['jalur_masuk'] === 'Mandiri' ? ($data['sub_jalur_mandiri'] ?? null) : null;
            if (($data['is_pelamar_kipk'] ?? null) === null) unset($data['is_pelamar_kipk']);
            $record->forceFill([...$data, 'izinkan_tampil_di_buku' => true,
                'consent_reference' => null, 'consent_at' => null, 'consent_by' => null])->save();

            return $record->fresh(['perguruanTinggi']);
        });

        return response()->json(['data' => [
            'id' => $admission->id,
            'perguruan_tinggi_id' => $admission->perguruan_tinggi_id,
            'strata_pendidikan' => $admission->strata_pendidikan,
            'program_studi' => $admission->program_studi,
            'jalur_masuk' => $admission->jalur_masuk,
            'sub_jalur_mandiri' => $admission->sub_jalur_mandiri,
            'pilihan_ke' => $admission->pilihan_ke,
            'tahun_masuk_pt' => $admission->tahun_masuk_pt,
            'tanggal_masuk_pt' => $admission->tanggal_masuk_pt?->toDateString(),
            'nilai_rapor_pendaftaran' => $admission->nilai_rapor_pendaftaran,
            'skor_utbk' => $admission->skor_utbk,
            'is_pelamar_kipk' => (bool) $admission->is_pelamar_kipk,
        ]]);
    }
}
