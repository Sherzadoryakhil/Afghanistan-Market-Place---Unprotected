<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Turns an uploaded picture into a clean, brand-new picture (REQ-30).
 *
 * Why not just save the uploaded file? Because an attacker controls every
 * byte of it: the name, the declared type, and the content. A file can be a
 * valid JPEG AND carry hidden PHP or script code at its end (a "polyglot").
 * We decode the picture into raw pixels and encode a new file from those
 * pixels. Anything that is not pixels (extra code, EXIF/GPS data, comments)
 * is lost on the way.
 */
class ImageSanitizer
{
    /** Pixel limit per side; a huge image can exhaust server memory when decoded. */
    public const MAX_SIDE = 4000;

    /**
     * @return array{bytes: string, extension: string}
     */
    public function clean(UploadedFile $file): array
    {
        $path = $file->getRealPath();

        // Read the REAL type from the content. The client's file name and
        // Content-Type header are never trusted.
        $info = @getimagesize($path);

        if ($info === false || $info[0] > self::MAX_SIDE || $info[1] > self::MAX_SIDE) {
            $this->fail();
        }

        $source = @imagecreatefromstring((string) file_get_contents($path));

        if ($source === false) {
            $this->fail();
        }

        ob_start();

        try {
            switch ($info[2]) {
                case IMAGETYPE_JPEG:
                    imagejpeg($source, null, 85);
                    $extension = 'jpg';
                    break;

                case IMAGETYPE_PNG:
                    imagealphablending($source, false);
                    imagesavealpha($source, true);
                    imagepng($source, null, 6);
                    $extension = 'png';
                    break;

                case IMAGETYPE_WEBP:
                    imagewebp($source, null, 85);
                    $extension = 'webp';
                    break;

                default:
                    ob_end_clean();
                    $this->fail();
            }

            $bytes = (string) ob_get_clean();
        } finally {
            imagedestroy($source);
        }

        if ($bytes === '') {
            $this->fail();
        }

        return ['bytes' => $bytes, 'extension' => $extension];
    }

    private function fail(): never
    {
        throw ValidationException::withMessages([
            'images' => ['One of the files is not a valid image.'],
        ]);
    }
}
