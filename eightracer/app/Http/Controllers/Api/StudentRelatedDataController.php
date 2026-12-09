<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Siswa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class StudentRelatedDataController extends Controller
{
    public function index(Request $request, Siswa $siswa, string $relation): JsonResponse
    {
        $relationName = $this->relationName($relation);
        $data = $relationName === 'wali'
            ? $siswa->wali
            : $siswa->{$relationName}()->with($relationName === 'bantuanSiswa' ? 'jenisBantuan' : [])->get();

        return response()->json(['data' => $data]);
    }

    public function store(Request $request, Siswa $siswa, string $relation): JsonResponse
    {
        $rules = match ($relation) {
            'orang-tua' => [
                'siswa_id' => ['prohibited'], 'jenis_orang_tua' => ['required', 'in:ayah,ibu'],
                'nama' => ['required', 'string', 'max:150'], 'kondisi' => ['nullable', 'in:hidup,meninggal,bercerai'],
                'pekerjaan' => ['nullable', 'string', 'max:100'], 'penghasilan' => ['nullable', 'numeric', 'between:0,9999999999999'],
                'alamat' => ['nullable', 'string', 'max:2000'], 'kontak_wa' => ['nullable', 'string', 'max:30'],
            ],
            'wali' => [
                'siswa_id' => ['prohibited'], 'nama' => ['required', 'string', 'max:150'],
                'hubungan' => ['nullable', 'string', 'max:60'], 'pekerjaan' => ['nullable', 'string', 'max:100'],
                'penghasilan' => ['nullable', 'numeric', 'between:0,9999999999999'], 'alamat' => ['nullable', 'string', 'max:2000'],
                'kontak_wa' => ['nullable', 'string', 'max:30'],
            ],
            'media-sosial' => [
                'siswa_id' => ['prohibited'], 'jenis_media' => ['required', 'string', 'max:50'],
                'username' => ['nullable', 'string', 'max:100'], 'nomor_wa' => ['nullable', 'string', 'max:30'],
            ],
            'bantuan' => [
                'siswa_id' => ['prohibited'], 'jenis_bantuan_id' => ['required', 'integer', 'exists:jenis_bantuan,id'],
                'nomor_penerima' => ['nullable', 'string', 'max:100'], 'tanggal_mulai' => ['nullable', 'date'],
                'tanggal_selesai' => ['nullable', 'date', 'after_or_equal:tanggal_mulai'], 'aktif' => ['sometimes', 'boolean'],
            ],
            default => abort(404),
        };
        $data = Validator::make($request->all(), $rules)->validate();

        $record = match ($relation) {
            'orang-tua' => $siswa->orangTua()->updateOrCreate(['jenis_orang_tua' => $data['jenis_orang_tua']], $data),
            'wali' => $siswa->wali()->updateOrCreate([], $data),
            'media-sosial' => $siswa->mediaSosial()->create($data),
            'bantuan' => $siswa->bantuanSiswa()->create($data),
        };

        return response()->json(['message' => 'Data pendukung siswa berhasil disimpan.', 'data' => $record], 201);
    }

    private function relationName(string $relation): string
    {
        return match ($relation) {
            'orang-tua' => 'orangTua',
            'wali' => 'wali',
            'media-sosial' => 'mediaSosial',
            'bantuan' => 'bantuanSiswa',
            default => abort(404),
        };
    }
}
