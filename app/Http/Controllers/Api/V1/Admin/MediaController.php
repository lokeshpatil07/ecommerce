<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Services\Security\AuditLogger;
use App\Support\ApiResponse;
use App\Support\MediaHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MediaController extends Controller
{
    public function upload(Request $request)
    {
        $request->validate([
            'file' => 'required|file|image|mimes:jpeg,png,jpg,webp|dimensions:max_width=4096,max_height=4096|max:5120',
            'folder' => 'nullable|string|in:products,heroes,categories',
        ]);

        $file = $request->file('file');
        $folder = $request->input('folder', 'products');

        $imageSize = @getimagesize($file->getRealPath());
        if ($imageSize === false || $imageSize[0] <= 0 || $imageSize[1] <= 0) {
            AuditLogger::log('media.upload_rejected', 'failure', $request->user(), 'media', null, [
                'reason' => 'invalid_image_signature',
            ], $request);
            return ApiResponse::error('INVALID_IMAGE', 'Uploaded file failed image signature verification.', 422);
        }

        $mime = $imageSize['mime'] ?? $file->getMimeType();
        $extension = match ($mime) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'jpg',
        };

        $filename = Str::uuid() . '.' . $extension;
        $relativePath = "media/{$folder}/{$filename}";

        // Re-encode raster image via GD when available to strip EXIF metadata & embedded payloads
        $reencoded = $this->reencodeImage($file->getRealPath(), $mime);
        if ($reencoded !== null) {
            Storage::disk('public')->put($relativePath, $reencoded);
        } else {
            $file->storeAs("media/{$folder}", $filename, 'public');
        }

        $url = MediaHelper::publicUrl($relativePath);

        AuditLogger::log('media.uploaded', 'success', $request->user(), 'media', $relativePath, [
            'folder' => $folder,
            'mime' => $mime,
        ], $request);

        return ApiResponse::success([
            'url' => $url,
            'path' => $relativePath,
            'width' => $imageSize[0],
            'height' => $imageSize[1],
            'mimeType' => $mime,
        ], 201);
    }

    private function reencodeImage(string $path, string $mime): ?string
    {
        if (!function_exists('imagecreatefromstring')) {
            return null;
        }

        $raw = @file_get_contents($path);
        if ($raw === false) {
            return null;
        }

        $img = @imagecreatefromstring($raw);
        if (!$img) {
            return null;
        }

        ob_start();
        $ok = match ($mime) {
            'image/png' => (function () use ($img) {
                imagesavealpha($img, true);
                return imagepng($img, null, 6);
            })(),
            'image/webp' => function_exists('imagewebp') ? imagewebp($img, null, 85) : imagejpeg($img, null, 85),
            default => imagejpeg($img, null, 88),
        };
        $output = ob_get_clean();
        imagedestroy($img);

        return ($ok && is_string($output) && $output !== '') ? $output : null;
    }
}
