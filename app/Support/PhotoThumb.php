<?php

namespace App\Support;

use App\Models\DocumentPhoto;
use Illuminate\Support\Facades\Storage;

/** A stored photo, scaled down and embedded in a PDF (a phone photo at full size would make the PDF huge). */
final class PhotoThumb
{
    /** Above this the picture is not decoded: it would need more memory than a web request has. */
    private const MAX_PIXELS = 16_000_000;

    public static function dataUri(DocumentPhoto $photo, int $maxSide = 640): ?string
    {
        $bytes = Storage::disk('local')->get($photo->path);
        $size = $bytes ? @getimagesizefromstring($bytes) : false;
        if (! $size || $size[0] * $size[1] > self::MAX_PIXELS) {
            return null;
        }
        $image = @imagecreatefromstring($bytes);
        if (! $image) {
            return null;
        }
        $scale = min(1, $maxSide / max($size[0], $size[1]));
        $w = max(1, (int) round($size[0] * $scale));
        $h = max(1, (int) round($size[1] * $scale));
        $small = imagecreatetruecolor($w, $h);
        imagefill($small, 0, 0, (int) imagecolorallocate($small, 255, 255, 255)); // transparent PNGs on white
        imagecopyresampled($small, $image, 0, 0, 0, 0, $w, $h, $size[0], $size[1]);
        imagedestroy($image);
        ob_start();
        imagejpeg($small, null, 75);
        $jpeg = (string) ob_get_clean();
        imagedestroy($small);

        return 'data:image/jpeg;base64,'.base64_encode($jpeg);
    }
}
