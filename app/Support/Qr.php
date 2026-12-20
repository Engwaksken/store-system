<?php

namespace App\Support;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/** QR codes as inline SVG (sign-in setup, item labels). */
final class Qr
{
    public static function svg(string $text, int $size = 192): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle($size, 1), new SvgImageBackEnd)))->writeString($text);

        // Drop the XML declaration so the SVG can sit inside HTML.
        return trim(preg_replace('/^<\?xml[^>]*\?>/', '', $svg) ?? $svg);
    }
}
