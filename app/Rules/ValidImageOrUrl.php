<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

class ValidImageOrUrl implements ValidationRule
{
    private const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    private const ALLOWED_MIMES = [
        'image/jpeg',
        'image/png',
        'image/webp',
    ];

    /**
     * Run the validation rule.
     *
     * @param  \Closure(string, ?string=): \Illuminate\Translation\PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (empty($value)) {
            return;
        }

        // 1. Uploaded Raster Image File (.png, .jpg, .jpeg, .webp) — SVG excluded to prevent stored XSS
        if ($value instanceof UploadedFile) {
            $extension = strtolower($value->getClientOriginalExtension());
            $mime = strtolower((string) $value->getMimeType());
            $guessed = strtolower((string) ($value->guessExtension() ?? ''));

            if (
                !in_array($extension, self::ALLOWED_EXTENSIONS, true)
                || !in_array($mime, self::ALLOWED_MIMES, true)
                || ($guessed !== '' && !in_array($guessed, self::ALLOWED_EXTENSIONS, true))
            ) {
                $fail("The {$attribute} must be a valid raster image file (.jpg, .jpeg, .png, or .webp).");
                return;
            }

            if ($value->getSize() > 5120 * 1024) {
                $fail("The {$attribute} must not exceed 5MB.");
                return;
            }

            $imageInfo = @getimagesize($value->getRealPath());
            if ($imageInfo === false || $imageInfo[0] <= 0 || $imageInfo[1] <= 0 || $imageInfo[0] > 4096 || $imageInfo[1] > 4096) {
                $fail("The {$attribute} must be a valid image with dimensions up to 4096x4096.");
                return;
            }

            return;
        }

        // 2. String representation: http(s) URL, safe storage path, or image filename
        if (is_string($value)) {
            $trimmed = trim($value);

            if (filter_var($trimmed, FILTER_VALIDATE_URL) !== false) {
                $scheme = strtolower((string) parse_url($trimmed, PHP_URL_SCHEME));
                if (in_array($scheme, ['http', 'https'], true)) {
                    return;
                }
                $fail("The {$attribute} URL must use http or https.");
                return;
            }

            if (
                !str_contains($trimmed, '..') && (
                    str_starts_with($trimmed, '/storage/') ||
                    str_starts_with($trimmed, 'storage/') ||
                    str_starts_with($trimmed, 'media/')
                )
            ) {
                return;
            }

            if (preg_match('/^[A-Za-z0-9_\-\/]+\.(jpg|jpeg|png|webp)(\?.*)?$/i', $trimmed)) {
                return;
            }
        }

        $fail("The {$attribute} must be a valid http(s) image URL, storage path, or uploaded raster image (.jpg, .png, .webp).");
    }
}
