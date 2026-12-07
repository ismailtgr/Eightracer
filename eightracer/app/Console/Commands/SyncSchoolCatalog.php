<?php

namespace App\Console\Commands;

use App\Services\School\ScholarshipCatalogSourceSync;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class SyncSchoolCatalog extends Command
{
    protected $signature = 'scholarships:sync-school-catalog {--commit= : ID pratinjau} {--digest= : Digest pratinjau}';
    protected $description = 'Pratinjau dan impor katalog sumber sekolah; tidak mengubah Google Sheets atau data alumni';

    public function handle(ScholarshipCatalogSourceSync $sync): int
    {
        try {
            $file = database_path('data/scholarships/reconciled-20261207.json');
            $rawFile = database_path('data/scholarships/school-source-20261207.json');
            $sourceHash = hash('sha256', file_get_contents($file).file_get_contents($rawFile));
            $dataset = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            $raw = json_decode(file_get_contents($rawFile), true, 512, JSON_THROW_ON_ERROR);
            foreach ($dataset['items'] as &$item) {
                $item['official_policy']['reconciliation']['source_sha256'] = hash_file('sha256', $rawFile);
                $item['official_policy']['reconciliation']['source_sheet'] = $raw['source_sheet'];
                // Preserve all 15 original columns and raw criterion types separately from evaluated criteria.
                $sourceRows = [];
                $current = null;
                foreach (array_slice($raw['rows'], 1) as $index => $row) {
                    if (filled($row[0] ?? null)) $current = mb_strtolower(trim($row[0]));
                    $aliases = array_map(fn ($name) => mb_strtolower(trim($name)), $item['aliases']);
                    if (in_array($current, $aliases, true) && array_filter($row, fn ($v) => $v !== null && $v !== '')) {
                        $sourceRows[] = ['row' => $index + 2, 'values' => array_slice($row, 0, 15)];
                    }
                }
                $item['official_policy']['reconciliation']['source_rows'] = $sourceRows;
            }
            unset($item);
            $directory = storage_path('app/private/catalog-source-sync');
            if (! is_dir($directory) && ! mkdir($directory, 0700, true)) throw new \RuntimeException('Direktori pratinjau tidak tersedia.');
            $id = $this->option('commit');
            if (! $id) {
                if ($this->option('digest')) throw new \RuntimeException('Digest harus disertai ID pratinjau.');
                $preview = $sync->preview($dataset, $sourceHash);
                $id = (string) Str::uuid();
                $this->write($directory.'/'.$id.'.json', $preview);
                $operations = array_map(fn ($op) => ['action' => $op['action'], 'existing_id' => $op['existing_id'],
                    'nama_beasiswa' => $op['item']['nama_beasiswa'], 'kriteria_otomatis' => count($op['item']['kriteria'])], $preview['plan']['operations']);
                $this->line(json_encode(['status' => 'preview', 'id' => $id, 'digest' => $preview['digest'],
                    'expires_at' => $preview['plan']['expires_at'], 'operations' => $operations], JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
            } else {
                if (! Str::isUuid($id)) throw new \RuntimeException('ID pratinjau tidak valid.');
                $path = $directory.'/'.$id.'.json';
                $preview = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
                if (isset($preview['receipt'])) throw new \RuntimeException('Pratinjau sudah diterapkan.');
                if (! hash_equals($preview['digest'], (string) $this->option('digest'))) throw new \RuntimeException('Digest tidak cocok.');
                $this->write($directory.'/'.$id.'-backup.json', ['catalog' => $sync->snapshot()]);
                $receipt = $sync->commit($preview['plan'], (string) $this->option('digest'), $sourceHash);
                $this->write($path, $preview + ['receipt' => $receipt]);
                $this->line(json_encode(['status' => 'applied', 'receipt' => $receipt], JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
            }
            return self::SUCCESS;
        } catch (\Throwable $error) {
            // Connection exceptions may contain database credentials; report only the type.
            $this->error('Sinkronisasi dihentikan: '.get_class($error));
            if ($error instanceof \Illuminate\Validation\ValidationException) $this->line(json_encode($error->errors(), JSON_UNESCAPED_UNICODE));
            return self::FAILURE;
        }
    }

    private function write(string $file, array $data): void
    {
        if (file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR), LOCK_EX) === false) {
            throw new \RuntimeException('Penyimpanan pratinjau/cadangan gagal.');
        }
    }
}
