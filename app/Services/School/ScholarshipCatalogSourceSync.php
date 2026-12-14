<?php

namespace App\Services\School;

use App\Models\BasisDataBeasiswa;
use App\Services\Beasiswa\ScholarshipCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Internal, curated source synchronization; never writes to the source spreadsheet. */
class ScholarshipCatalogSourceSync
{
    public function preview(array $dataset, string $sourceHash): array
    {
        $items = $this->validateItems($dataset['items'] ?? []);
        $snapshot = $this->snapshot();
        $seen = $operations = [];
        foreach ($items as $item) {
            $aliases = array_unique(array_map($this->key(...), $item['aliases']));
            foreach ($aliases as $alias) {
                if (isset($seen[$alias])) {
                    throw ValidationException::withMessages(['aliases' => 'Alias muncul pada beberapa program.']);
                }
                $seen[$alias] = true;
            }
            $matches = array_values(array_filter($snapshot, fn ($row) => in_array($this->key($row['nama_beasiswa']), $aliases, true)));
            if (count($matches) > 1) {
                throw ValidationException::withMessages(['nama_beasiswa' => 'Pencocokan ambigu; periksa duplikat katalog.']);
            }
            $operations[] = ['action' => $matches ? 'preserve' : 'create', 'existing_id' => $matches[0]['id'] ?? null, 'item' => $item];
        }
        $plan = ['version' => $dataset['version'] ?? null, 'source_hash' => $sourceHash,
            'expires_at' => now()->addHours(24)->getTimestamp(), 'snapshot_hash' => $this->hash($snapshot), 'operations' => $operations];
        return ['plan' => $plan, 'digest' => $this->digest($plan)];
    }

    public function commit(array $plan, string $digest, string $sourceHash): array
    {
        if (! hash_equals($this->digest($plan), $digest) || ! hash_equals($plan['source_hash'] ?? '', $sourceHash)
            || ($plan['expires_at'] ?? 0) <= now()->getTimestamp()) {
            throw ValidationException::withMessages(['plan' => 'Pratinjau berubah, kedaluwarsa atau digest tidak cocok.']);
        }
        $this->validateItems(array_column($plan['operations'], 'item'));

        return DB::transaction(function () use ($plan) {
            // Serializes catalog syncs and rejects changes after preview; existing IDs and relations are preserved.
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('LOCK TABLE basis_data_beasiswa IN SHARE ROW EXCLUSIVE MODE');
                DB::statement('LOCK TABLE kriteria_kelayakan_beasiswa IN SHARE ROW EXCLUSIVE MODE');
            }
            if (! hash_equals($plan['snapshot_hash'], $this->hash($this->snapshot()))) {
                throw ValidationException::withMessages(['plan' => 'Katalog berubah setelah pratinjau. Buat pratinjau baru.']);
            }
            $receipt = ['created' => [], 'preserved' => []];
            foreach ($plan['operations'] as $operation) {
                if ($operation['action'] === 'preserve') {
                    $receipt['preserved'][] = $operation['existing_id'];
                    continue;
                }
                $item = $operation['item'];
                $criteria = $item['kriteria'];
                unset($item['aliases'], $item['kriteria']);
                $row = new BasisDataBeasiswa;
                $row->forceFill($item)->save();
                if ($criteria) {
                    $row->kriteriaKelayakanBeasiswa()->createMany($criteria);
                }
                $receipt['created'][] = ['id' => $row->id, 'nama_beasiswa' => $row->nama_beasiswa];
            }
            return $receipt;
        });
    }

    public function snapshot(): array
    {
        return BasisDataBeasiswa::with(['kriteriaKelayakanBeasiswa' => fn ($q) => $q->orderBy('id')])->orderBy('id')->get()
            ->map(fn ($row) => ['attributes' => $row->getAttributes(), 'id' => $row->id, 'nama_beasiswa' => $row->nama_beasiswa,
                'criteria' => $row->kriteriaKelayakanBeasiswa->map(fn ($criterion) => $criterion->getAttributes())->all()])->all();
    }

    private function validateItems(array $items): array
    {
        Validator::make(['items' => $items], ['items' => 'required|array|min:1|max:20'])->validate();
        $validated = [];
        foreach ($items as $item) {
            $policy = $item['official_policy'] ?? null;
            Validator::make(['policy' => $policy, 'aliases' => $item['aliases'] ?? null], [
                'policy' => 'required|array', 'policy.manual_requirements' => 'required|array|min:1',
                'policy.manual_requirements.*.code' => 'required|string|max:100',
                'policy.manual_requirements.*.label' => 'required|string|max:3000',
                'aliases' => 'required|array|min:1|max:10', 'aliases.*' => 'required|string|max:255',
            ])->validate();
            $input = $item;
            unset($input['official_policy'], $input['aliases']);
            $rules = app(ScholarshipCatalog::class)->rules($input);
            // The existing evaluator supports manual-only official policies. Never invent a numeric threshold.
            $rules['kriteria'] = 'present|array|max:30';
            $data = Validator::make($input, $rules)->validate();
            if ($data['kriteria']) {
                $data['kriteria'] = Criteria::validate($data['kriteria']);
            }
            if (preg_match('/CONTOH UJI|ganti sebelum disimpan/iu', $data['nama_beasiswa'])) {
                throw ValidationException::withMessages(['nama_beasiswa' => 'Baris contoh tidak boleh diimpor.']);
            }
            $validated[] = $data + ['aliases' => array_unique([$item['nama_beasiswa'], ...$item['aliases']]), 'official_policy' => $policy];
        }
        return $validated;
    }

    private function key(string $value): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $value)));
    }

    private function hash(array $value): string
    {
        return hash('sha256', json_encode($value, JSON_THROW_ON_ERROR));
    }

    private function digest(array $plan): string
    {
        return hash_hmac('sha256', json_encode($plan, JSON_THROW_ON_ERROR), config('app.key'));
    }
}
