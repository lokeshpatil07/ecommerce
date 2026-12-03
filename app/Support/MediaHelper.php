<?php

namespace App\Support;

class MediaHelper
{
    /**
     * Convert any stored image path, filename, or relative URL into a publicly accessible absolute URL.
     */
    public static function publicUrl(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        // 1. Absolute URL (http://, https://, or protocol-relative //)
        if (preg_match('#^(https?:)?//#i', $trimmed)) {
            return $trimmed;
        }

        // 2. Base64 Data URI
        if (str_starts_with($trimmed, 'data:image/')) {
            return $trimmed;
        }

        // 3. Normalize relative paths
        $clean = ltrim($trimmed, '/');

        // If path explicitly starts with 'storage/'
        if (str_starts_with($clean, 'storage/')) {
            $clean = substr($clean, 8); // remove 'storage/'
            return asset('storage/' . ltrim($clean, '/'));
        }

        // If path starts with 'media/' (Sonaraa standard upload directory)
        if (str_starts_with($clean, 'media/')) {
            return asset('storage/' . $clean);
        }

        // If file exists directly in public/ (e.g. public/favicon.ico, public/brand/...)
        if (file_exists(public_path($clean))) {
            return asset($clean);
        }

        // Default: treat as file stored in public storage
        return asset('storage/' . $clean);
    }

    /**
     * Convert an array of image paths/URLs into fully-qualified public URLs.
     */
    public static function publicUrls(?array $images): array
    {
        if (!$images) {
            return [];
        }

        $result = [];
        foreach ($images as $img) {
            if (is_string($img)) {
                $url = static::publicUrl($img);
                if ($url !== null) {
                    $result[] = $url;
                }
            }
        }

        return array_values($result);
    }
}
