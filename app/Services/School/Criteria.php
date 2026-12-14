<?php

namespace App\Services\School;

use App\Services\Beasiswa\EligibilityEvaluator;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Validates the structured criteria shared by eligibility and scholarship catalog. */
class Criteria
{
    /**
     * @param array<int, array<string, mixed>> $criteria
     * @return array<int, array{name_kriteria:string,tipe_kriteria:string,operator:string,nilai_kriteria:string,bobot?:float}>
     */
    public static function validate(array $criteria, bool $strict = false): array
    {
        if (count($criteria) > 30) {
            throw ValidationException::withMessages(['kriteria' => 'Maksimal 30 kriteria dapat disimpan.']);
        }

        $allowedKeys = ['nama_kriteria', 'tipe_kriteria', 'operator', 'nilai_kriteria', 'bobot'];
        $normalized = [];
        foreach (array_values($criteria) as $index => $item) {
            if (! is_array($item)) {
                throw ValidationException::withMessages(["kriteria.$index" => 'Setiap kriteria harus berupa objek.']);
            }
            if ($strict && array_diff(array_keys($item), $allowedKeys)) {
                throw ValidationException::withMessages(["kriteria.$index" => 'Kriteria memuat kolom yang tidak didukung.']);
            }

            $data = Validator::make($item, [
                'nama_kriteria' => 'required|string|max:255',
                'tipe_kriteria' => ['required', Rule::in(EligibilityEvaluator::FIELDS)],
                'operator' => 'required|in:=,!=,>=,<=,>,<',
                'nilai_kriteria' => 'required|string|max:255',
                'bobot' => 'sometimes|nullable|numeric|min:0.01|max:999.99',
            ])->validate();

            if ($data['tipe_kriteria'] === 'status_eligible' && ! in_array($data['operator'], ['=', '!='], true)) {
                throw ValidationException::withMessages(["kriteria.$index.operator" => 'Status kelayakan hanya mendukung operator = dan !=.']);
            }
            if ($data['tipe_kriteria'] !== 'status_eligible' && ! is_numeric($data['nilai_kriteria'])) {
                throw ValidationException::withMessages(["kriteria.$index.nilai_kriteria" => 'Nilai kriteria harus berupa angka.']);
            }
            if ($data['tipe_kriteria'] === 'status_eligible'
                && ! in_array(mb_strtolower(trim($data['nilai_kriteria'])), ['eligible', 'tidak eligible', 'belum dinilai'], true)) {
                throw ValidationException::withMessages(["kriteria.$index.nilai_kriteria" => 'Status harus Eligible, Tidak Eligible, atau Belum dinilai.']);
            }

            $data['nama_kriteria'] = trim($data['nama_kriteria']);
            $data['nilai_kriteria'] = trim($data['nilai_kriteria']);
            if ($data['tipe_kriteria'] === 'status_eligible') {
                $data['nilai_kriteria'] = match (mb_strtolower($data['nilai_kriteria'])) {
                    'eligible' => 'Eligible',
                    'tidak eligible' => 'Tidak eligible',
                    default => 'Belum dinilai',
                };
            }
            if (array_key_exists('bobot', $data) && $data['bobot'] !== null) {
                $data['bobot'] = (float) $data['bobot'];
            }
            $normalized[] = $data;
        }

        return $normalized;
    }
}
