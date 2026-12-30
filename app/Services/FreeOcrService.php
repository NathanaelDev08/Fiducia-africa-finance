<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

class FreeOcrService
{
    /**
     * Liste les moteurs OCR gratuits disponibles dans l'environnement courant.
     *
     * @return array<int, string>
     */
    public function availableEngines(): array
    {
        $finder = new ExecutableFinder();
        $engines = [];

        if ($finder->find('pdftotext')) {
            $engines[] = 'pdftotext';
        }
        if ($finder->find('tesseract')) {
            $engines[] = 'tesseract';
        }
        if (filled(config('services.ocr.space_api_key'))) {
            $engines[] = 'ocr.space';
        }

        return $engines;
    }

    /**
     * Extrait gratuitement le texte d'un fichier texte, PDF (natif ou scanné) ou image.
     *
     * @return array{text:string,engine:string}
     */
    public function extract(string $absolutePath, string $extension): array
    {
        $ext = strtolower(ltrim($extension, '.'));

        if (! is_file($absolutePath) || ! is_readable($absolutePath)) {
            return ['text' => '', 'engine' => 'none'];
        }

        if ($ext === 'txt') {
            return ['text' => trim((string) file_get_contents($absolutePath)), 'engine' => 'plain-text'];
        }

        $finder = new ExecutableFinder();
        $pdftotext = $finder->find('pdftotext');
        $pdftoppm = $finder->find('pdftoppm');
        $tesseract = $finder->find('tesseract');

        // 1. Couche texte PDF native via pdftotext (instantané & gratuit)
        if ($ext === 'pdf' && $pdftotext) {
            $text = $this->runProcess([$pdftotext, '-layout', $absolutePath, '-']);
            if (mb_strlen(trim($text)) >= 20) {
                return ['text' => trim($text), 'engine' => 'pdftotext'];
            }
        }

        // 2. OCR local gratuit via Tesseract (images & PDF scannés)
        if ($tesseract) {
            if ($ext === 'pdf' && $pdftoppm) {
                $text = $this->ocrScannedPdf($absolutePath, $pdftoppm, $tesseract);
                if (mb_strlen(trim($text)) >= 10) {
                    return ['text' => trim($text), 'engine' => 'tesseract'];
                }
            } elseif (in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'tiff', 'bmp'], true)) {
                $text = $this->ocrImage($absolutePath, $tesseract);
                if (mb_strlen(trim($text)) >= 5) {
                    return ['text' => trim($text), 'engine' => 'tesseract'];
                }
            }
        }

        // 3. Repli API OCR.space (palier gratuit, 25 000 req/mois si clé configurée)
        $apiKey = (string) config('services.ocr.space_api_key');
        if ($apiKey !== '') {
            $remoteText = $this->ocrViaOcrSpace($absolutePath, $ext, $apiKey);
            if ($remoteText !== '') {
                return ['text' => $remoteText, 'engine' => 'ocr.space'];
            }
        }

        return ['text' => '', 'engine' => 'heuristic-only'];
    }

    private function ocrScannedPdf(string $pdfPath, string $pdftoppm, string $tesseract): string
    {
        $tmpDir = sys_get_temp_dir() . '/fiducia-ocr-' . bin2hex(random_bytes(6));
        if (! @mkdir($tmpDir, 0700, true) && ! is_dir($tmpDir)) {
            return '';
        }

        try {
            $prefix = $tmpDir . '/page';
            $this->runProcess([$pdftoppm, '-png', '-r', '200', '-f', '1', '-l', '3', $pdfPath, $prefix]);

            $pages = glob($tmpDir . '/page-*.png') ?: [];
            sort($pages);

            $chunks = [];
            foreach ($pages as $pagePath) {
                $pageText = $this->ocrImage($pagePath, $tesseract);
                if ($pageText !== '') {
                    $chunks[] = $pageText;
                }
            }

            return implode("\n\n", $chunks);
        } finally {
            foreach (glob($tmpDir . '/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($tmpDir);
        }
    }

    private function ocrImage(string $imagePath, string $tesseract): string
    {
        // Utilise fra+eng si le pack français est installé, sinon eng par défaut
        $langs = 'eng';
        $langCheck = $this->runProcess([$tesseract, '--list-langs']);
        if (str_contains($langCheck, 'fra')) {
            $langs = 'fra+eng';
        }

        return trim($this->runProcess([$tesseract, $imagePath, 'stdout', '-l', $langs, '--psm', '6']));
    }

    private function ocrViaOcrSpace(string $absolutePath, string $ext, string $apiKey): string
    {
        try {
            $endpoint = (string) config('services.ocr.space_url', 'https://api.ocr.space/parse/image');
            $stream = fopen($absolutePath, 'r');
            if ($stream === false) {
                return '';
            }

            try {
                $response = Http::timeout((int) config('services.ocr.timeout', 25))
                    ->attach('file', $stream, 'document.' . ($ext ?: 'pdf'))
                    ->post($endpoint, [
                        'apikey' => $apiKey,
                        'language' => 'fre',
                        'isOverlayRequired' => 'false',
                        'OCREngine' => '2',
                    ]);
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }

            if (! $response->successful()) {
                return '';
            }

            $parsedResults = $response->json('ParsedResults');
            if (! is_array($parsedResults)) {
                return '';
            }

            $texts = array_map(
                static fn ($item): string => is_array($item) ? (string) ($item['ParsedText'] ?? '') : '',
                $parsedResults,
            );

            return trim(implode("\n", $texts));
        } catch (\Throwable $e) {
            Log::warning('OCR.space request failed', ['exception' => $e::class]);

            return '';
        }
    }

    /**
     * @param  array<int, string>  $command
     */
    private function runProcess(array $command): string
    {
        try {
            $process = new Process($command);
            $process->setTimeout(25);
            $process->run();

            return $process->isSuccessful() ? $process->getOutput() : '';
        } catch (\Throwable $e) {
            Log::warning('Local OCR process failed', ['binary' => $command[0] ?? 'unknown', 'exception' => $e::class]);

            return '';
        }
    }
}
