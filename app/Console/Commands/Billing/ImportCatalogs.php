<?php

namespace App\Console\Commands\Billing;

use App\Services\BillingImportService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;

#[Signature('billing:import-catalogs {file : Ruta del archivo Excel XLSX o XLSM}')]
#[Description('Importa únicamente los catálogos de facturación desde un libro de Excel')]
class ImportCatalogs extends Command
{
    public function handle(BillingImportService $imports): int
    {
        $fileArgument = $this->argument('file');
        $sourcePath = is_string($fileArgument) ? realpath($fileArgument) : false;

        if ($sourcePath === false || ! is_file($sourcePath) || ! is_readable($sourcePath)) {
            $this->components->error('No se encontró un archivo Excel legible en la ruta indicada.');

            return self::FAILURE;
        }

        try {
            $result = $imports->importCatalogsFromFile($sourcePath);
        } catch (RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $catalogNames = [
            'CC' => 'Centros de costos',
            'T' => 'Talleres',
            'REVISORES' => 'Revisores',
            'AFECTA' => 'Afectación presupuestal',
            'BZ' => 'Catálogo BZ',
            'P' => 'Padron vehicular',
        ];
        $rows = [];
        foreach ($result['catalogs'] as $catalogKey => $stats) {
            $rows[] = [
                $catalogNames[$catalogKey] ?? $catalogKey,
                $stats['processed'],
                $stats['imported'],
                $stats['skipped'],
            ];
        }

        $this->table(
            ['Catálogo', 'Filas válidas', 'Nuevas', 'Duplicadas omitidas'],
            $rows,
        );
        $this->info("Importación #{$result['import_id']} completada. No se procesaron órdenes de trabajo.");

        return self::SUCCESS;
    }
}
