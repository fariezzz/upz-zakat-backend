<?php

namespace Database\Seeders;

use App\Services\PegawaiImportService;
use Illuminate\Database\Seeder;

class PegawaiExcelSeeder extends Seeder
{
    // Impor sheet GABUNGAN pada pegawai.xlsx ke tabel pegawai tanpa menyentuh tabel muzakki
    public function run(): void
    {
        $filePath = $this->resolveExcelPath();

        if (!$filePath) {
            $this->command?->error('File Excel pegawai.xlsx tidak ditemukan.');
            return;
        }

        try {
            $summary = app(PegawaiImportService::class)->importFromPath($filePath, true);
            $this->command?->info(
                "Import tabel pegawai selesai: {$summary['imported']} pegawai diproses "
                . "({$summary['created']} baru, {$summary['updated']} diperbarui), {$summary['skipped']} baris dilewati."
            );
        } catch (\Throwable $e) {
            $this->command?->error($e->getMessage());
        }
    }

    private function resolveExcelPath(): ?string
    {
        $candidates = array_filter([
            env('PEGAWAI_EXCEL_PATH'),
            base_path('../upz-zakat-frontend/src/assets/data/pegawai.xlsx'),
            storage_path('app/pegawai.xlsx'),
        ]);

        foreach ($candidates as $path) {
            if (is_string($path) && is_file($path)) {
                return $path;
            }
        }

        return null;
    }
}
