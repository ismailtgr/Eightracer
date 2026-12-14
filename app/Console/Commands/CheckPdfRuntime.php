<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

class CheckPdfRuntime extends Command
{
    protected $signature = 'b4:pdf-check';

    protected $description = 'Verify the configured Python and ReportLab can render a sample analytics PDF';

    public function handle(): int
    {
        try {
            $python = (string) config('b4.python_binary');
            if ($python === '') {
                throw new \RuntimeException('Python executable is not configured.');
            }

            $probe = new Process([$python, '-c', 'import platform, reportlab; print(platform.python_version() + " / ReportLab " + reportlab.Version)']);
            $probe->setTimeout(10)->mustRun();

            $sample = [
                'as_of' => now()->toIso8601String(),
                'summary' => ['alumni' => 0, 'admitted_alumni' => 0, 'admissions' => 0, 'kip' => 0, 'scholarship_non_kip' => 0, 'all_aid' => 0],
                'financial' => [
                    'measured_alumni' => 0,
                    'ukt' => ['known' => 0, 'unknown' => 0, 'minimum' => null, 'maximum' => null, 'mean' => null],
                    'ipk' => ['known' => 0, 'unknown' => 0, 'minimum' => null, 'maximum' => null, 'mean' => null],
                    'ranges' => [], 'ipk_trend' => [],
                ],
                'filters' => ['scholarships' => []], 'applied_filters' => [],
                'scholarships' => [], 'kip_by_cohort' => [], 'periods' => [], 'notes' => [],
            ];

            $renderer = new Process([$python, base_path('tools/render_school_analytics.py')]);
            $renderer->setTimeout(30)->setInput(json_encode($sample, JSON_THROW_ON_ERROR))->mustRun();
            $pdf = $renderer->getOutput();
            if (! str_starts_with($pdf, '%PDF-') || strlen($pdf) > 10 * 1024 * 1024) {
                throw new \RuntimeException('Renderer returned an invalid PDF.');
            }

            $version = trim($probe->getOutput());
            $this->info('PDF siap digunakan. Runtime: '.$version.'.');

            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('PDF belum siap. Pastikan B4_PYTHON_BINARY menunjuk ke Python yang memiliki ReportLab, lalu jalankan ulang pemeriksaan ini.');

            return self::FAILURE;
        }
    }
}
