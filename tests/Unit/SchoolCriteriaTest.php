<?php

namespace Tests\Unit;

use App\Services\School\Criteria;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SchoolCriteriaTest extends TestCase
{
    public function test_it_normalizes_and_keeps_only_supported_criteria_fields(): void
    {
        $criteria = Criteria::validate([[
            'nama_kriteria' => '  Nilai rapor  ',
            'tipe_kriteria' => 'rata_rapor',
            'operator' => '>=',
            'nilai_kriteria' => '85',
            'bobot' => '2.5',
            'ignored_input' => 'not persisted',
        ]]);

        self::assertSame('Nilai rapor', $criteria[0]['nama_kriteria']);
        self::assertSame('85', $criteria[0]['nilai_kriteria']);
        self::assertSame(2.5, $criteria[0]['bobot']);
        self::assertArrayNotHasKey('ignored_input', $criteria[0]);
    }

    public function test_it_rejects_unknown_fields_invalid_operators_and_non_numeric_values(): void
    {
        foreach ([
            ['tipe_kriteria' => 'field_lain', 'operator' => '>=', 'nilai_kriteria' => '1'],
            ['tipe_kriteria' => 'nilai_tka', 'operator' => 'contains', 'nilai_kriteria' => '1'],
            ['tipe_kriteria' => 'nilai_tka', 'operator' => '>=', 'nilai_kriteria' => 'tinggi'],
        ] as $overrides) {
            try {
                Criteria::validate([array_merge([
                    'nama_kriteria' => 'Syarat', 'tipe_kriteria' => 'nilai_tka', 'operator' => '>=', 'nilai_kriteria' => '1',
                ], $overrides)]);
                self::fail('Invalid criterion should be rejected.');
            } catch (ValidationException) {
                self::assertTrue(true);
            }
        }
    }

    public function test_status_criteria_use_a_canonical_value_and_only_equality(): void
    {
        $criteria = Criteria::validate([[
            'nama_kriteria' => 'Status', 'tipe_kriteria' => 'status_eligible', 'operator' => '=', 'nilai_kriteria' => 'eligible',
        ]]);
        self::assertSame('Eligible', $criteria[0]['nilai_kriteria']);

        $this->expectException(ValidationException::class);
        Criteria::validate([[
            'nama_kriteria' => 'Status', 'tipe_kriteria' => 'status_eligible', 'operator' => '>=', 'nilai_kriteria' => 'Eligible',
        ]]);
    }
}
