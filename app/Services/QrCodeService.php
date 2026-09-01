<?php

namespace App\Services;

use BaconQrCode\Renderer\Color\Rgb;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\Fill;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

class QrCodeService
{
    /**
     * Generate an inline SVG string for the given QR code content.
     */
    public function generateSvg(string $content, int $size = 256, int $margin = 1): string
    {
        $renderer = new ImageRenderer(
            new RendererStyle(
                $size,
                $margin,
                null,
                null,
                Fill::uniformColor(new Rgb(255, 255, 255), new Rgb(30, 41, 59))
            ),
            new SvgImageBackEnd
        );

        $writer = new Writer($renderer);
        $svg = $writer->writeString($content);

        return trim(substr($svg, strpos($svg, "\n") + 1));
    }
}
