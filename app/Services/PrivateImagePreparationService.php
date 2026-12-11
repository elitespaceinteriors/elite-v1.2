<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

final class PrivateImagePreparationService
{
    /** Return a metadata-stripped JPEG no larger than 1600px on either side. */
    public function prepare(UploadedFile $image): string
    {
        if (! extension_loaded('gd')) {
            throw ValidationException::withMessages(['customImage' => 'Image processing is unavailable on this server. Contact the system administrator.']);
        }
        $bytes = file_get_contents($image->getRealPath());
        if ($bytes === false || strlen($bytes) > 5 * 1024 * 1024) {
            throw ValidationException::withMessages(['customImage' => 'The image could not be read or exceeds the 5 MB limit.']);
        }
        $metadata = @getimagesizefromstring($bytes);
        if ($metadata === false || ! in_array($metadata['mime'] ?? '', ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw ValidationException::withMessages(['customImage' => 'Upload a valid JPEG, PNG, or WebP image.']);
        }
        [$width, $height] = [$metadata[0], $metadata[1]];
        if ($width < 1 || $height < 1 || $width > 5000 || $height > 5000) {
            throw ValidationException::withMessages(['customImage' => 'Images must be no larger than 5000 by 5000 pixels.']);
        }

        $source = @imagecreatefromstring($bytes);
        if (! $source) throw ValidationException::withMessages(['customImage' => 'The image could not be decoded.']);
        $scale = min(1, 1600 / max($width, $height));
        $targetWidth = max(1, (int) floor($width * $scale));
        $targetHeight = max(1, (int) floor($height * $scale));
        $target = imagecreatetruecolor($targetWidth, $targetHeight);
        $white = imagecolorallocate($target, 255, 255, 255);
        imagefill($target, 0, 0, $white);
        imagecopyresampled($target, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

        ob_start();
        imagejpeg($target, null, 84);
        $result = ob_get_clean();
        imagedestroy($source);
        imagedestroy($target);
        if (! is_string($result) || $result === '') throw ValidationException::withMessages(['customImage' => 'The image could not be prepared for storage.']);
        return $result;
    }
}
