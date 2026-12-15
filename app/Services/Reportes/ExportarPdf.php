<?php

declare(strict_types=1);

namespace App\Services\Reportes;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use RuntimeException;

class ExportarPdf
{
    public function generar(string $html, string $destino): void
    {
        $navegadores = config('reportes.navegador') ? [config('reportes.navegador')] : [
            'C:/Program Files/Google/Chrome/Application/chrome.exe',
            'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
            '/usr/bin/chromium', '/usr/bin/google-chrome', '/usr/bin/chromium-browser',
        ];
        $navegador = collect($navegadores)->first(static fn (string $ruta): bool => is_file($ruta));
        if (! $navegador) {
            throw new RuntimeException('Configura REPORTS_BROWSER_PATH para generar PDF.');
        }
        $directorio = $destino.'.work';
        File::ensureDirectoryExists($directorio, 0700);
        try {
            $origen = $directorio.'/documento.html';
            if (file_put_contents($origen, $html) === false) {
                throw new RuntimeException('No se pudo crear el documento temporal.');
            }
            $url = 'file:///'.ltrim(str_replace(['\\', ' ', '#'], ['/', '%20', '%23'], $origen), '/');
            Process::timeout(90)->run([$navegador, '--headless', '--no-first-run', '--disable-extensions',
                '--disable-background-networking', '--no-pdf-header-footer', '--user-data-dir='.$directorio.'/perfil',
                '--print-to-pdf='.$destino, $url])->throw();
            if (! is_file($destino) || file_get_contents($destino, false, null, 0, 5) !== '%PDF-') {
                throw new RuntimeException('El navegador no produjo un PDF válido.');
            }
        } finally {
            File::deleteDirectory($directorio);
        }
    }
}
