<?php

namespace App\Support;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;

final class Media
{
    /**
     * Nom du disque utilisé pour les fichiers utilisateurs.
     * "public" en local, "s3" en production (R2 / B2 / Supabase).
     */
    public static function diskName(): string
    {
        return config('filesystems.uploads_disk', 'public');
    }

    public static function disk(): FilesystemAdapter
    {
        return Storage::disk(self::diskName());
    }

    /**
     * Normalise une valeur stockée en base vers une clé de stockage.
     *
     * Les anciennes versions stockaient l'avatar sous la forme
     * "/storage/avatars/..." : on retire ce préfixe pour retrouver
     * la clé réelle ("avatars/...").
     */
    public static function path(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            $path = (string) parse_url($path, PHP_URL_PATH);
        }

        return ltrim(preg_replace('#^/storage/#', '', $path), '/');
    }

    /**
     * URL affichable dans le navigateur.
     *
     * - Disque local : URL publique /storage/...
     * - Disque S3 privé : URL signée temporaire.
     */
    public static function url(?string $path, int $minutes = 60): ?string
    {
        if (! $path) {
            return null;
        }

        // Une URL absolue déjà stockée (ancienne donnée) reste utilisable.
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        $path = self::path($path);

        if (config('filesystems.disks.' . self::diskName() . '.driver') === 's3') {
            return self::disk()->temporaryUrl($path, now()->addMinutes($minutes));
        }

        return self::disk()->url($path);
    }
}
