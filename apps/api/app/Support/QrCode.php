<?php

namespace App\Support;

use BaconQrCode\Renderer\Color\Rgb;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\Fill;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/** QR das mesas em SVG (vetorial: imprime nítido em qualquer tamanho). */
class QrCode
{
    public static function svg(string $url, int $size = 240): string
    {
        // Carvão sobre creme da marca; correção de erro média chega para cartões de mesa.
        $fill = Fill::uniformColor(new Rgb(251, 246, 239), new Rgb(36, 35, 31));
        $renderer = new ImageRenderer(new RendererStyle($size, 1, null, null, $fill), new SvgImageBackEnd);

        $svg = (new Writer($renderer))->writeString($url);

        // Remove a declaração XML para poder ser incluído diretamente no HTML.
        return trim(preg_replace('/^<\?xml[^>]*>\s*/', '', $svg));
    }

    /** Para usar num <img>: o browser escala a imagem sem cortar nem deslocar o código. */
    public static function dataUri(string $url, int $size = 240): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode(self::svg($url, $size));
    }
}
