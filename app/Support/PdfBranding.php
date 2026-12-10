<?php

namespace App\Support;

use App\Models\Company;

final class PdfBranding
{
    private const FALLBACK_LOGO = 'images/logo.png';

    public static function logo(?Company $company): ?string
    {
        return self::publicImage($company?->logo_path) ?? self::publicImage(self::FALLBACK_LOGO);
    }

    private static function publicImage(?string $relativePath): ?string
    {
        if (! $relativePath || str_contains($relativePath, "\0")) {
            return null;
        }

        $publicRoot = realpath(public_path());
        $imagePath = realpath(public_path(ltrim(str_replace('\\', '/', $relativePath), '/')));

        if (! $publicRoot || ! $imagePath || ! is_file($imagePath)
            || ! str_starts_with($imagePath, $publicRoot . DIRECTORY_SEPARATOR)) {
            return null;
        }

        $mimeType = mime_content_type($imagePath);
        if (! in_array($mimeType, ['image/jpeg', 'image/png'], true)) {
            return null;
        }

        $contents = file_get_contents($imagePath);
        if ($contents === false) {
            throw new \RuntimeException('Unable to read the company logo for PDF generation.');
        }

        return 'data:' . $mimeType . ';base64,' . base64_encode($contents);
    }
}
