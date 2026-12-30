<?php

namespace App\Services;

use InvalidArgumentException;
use RuntimeException;

class BillingPdfStylesheetManager
{
    private const STYLESHEETS = [
        'editor' => 'billing/documents/editor.css',
        'office' => 'billing/documents/office.css',
        'request' => 'billing/documents/request.css',
    ];

    public function dataUri(string $name): string
    {
        $relativePath = self::STYLESHEETS[$name] ?? throw new InvalidArgumentException('La hoja de estilos PDF solicitada no está permitida.');
        $path = resource_path('css/'.$relativePath);

        if (! is_file($path)) {
            throw new RuntimeException("No se encontró la hoja de estilos PDF {$relativePath}.");
        }

        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new RuntimeException("No se pudo leer la hoja de estilos PDF {$relativePath}.");
        }

        return 'data:text/css;base64,'.base64_encode($contents);
    }
}
