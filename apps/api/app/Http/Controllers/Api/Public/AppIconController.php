<?php

namespace App\Http\Controllers\Api\Public;

use App\Http\Controllers\Controller;
use App\Models\Restaurant;
use App\Support\TenantResolver;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * Ícone da app do restaurante (ecrã principal do telemóvel): o logotipo sobre a cor da marca,
 * ou a inicial do nome quando não há logotipo. PNG quadrado, guardado em cache por versão do site.
 */
class AppIconController extends Controller
{
    public const SIZES = [180, 192, 512];

    public function __invoke(TenantResolver $resolver, string $host, int $size): Response
    {
        abort_unless(in_array($size, self::SIZES, true), 404);
        $restaurant = $resolver->resolve($host);
        abort_if(! $restaurant, 404);

        $key = "app-icon:{$restaurant->id}:{$restaurant->menu_version}:{$size}";
        $png = Cache::remember($key, now()->addDays(7), fn () => base64_encode($this->render($restaurant, $size)));

        return response(base64_decode($png), 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    private function render(Restaurant $r, int $size): string
    {
        $img = imagecreatetruecolor($size, $size);
        [$red, $green, $blue] = sscanf($r->brand_primary ?: '#0F3340', '#%02x%02x%02x');
        imagefill($img, 0, 0, imagecolorallocate($img, $red, $green, $blue));

        $logo = $r->logo_path && Storage::disk('public')->exists($r->logo_path)
            ? @imagecreatefromstring((string) Storage::disk('public')->get($r->logo_path))
            : false;

        if ($logo) {
            // Logotipo dentro da zona segura (60%), para os ícones recortados em círculo no Android.
            imagealphablending($img, true);
            $box = (int) round($size * 0.6);
            $w = imagesx($logo);
            $h = imagesy($logo);
            $scale = min($box / $w, $box / $h);
            $dw = max(1, (int) round($w * $scale));
            $dh = max(1, (int) round($h * $scale));
            imagecopyresampled($img, $logo, intdiv($size - $dw, 2), intdiv($size - $dh, 2), 0, 0, $dw, $dh, $w, $h);
            imagedestroy($logo);
        } else {
            $letter = mb_strtoupper(mb_substr(trim($r->name) ?: 'Q', 0, 1));
            $font = resource_path('fonts/BricolageGrotesque.ttf');
            $white = imagecolorallocate($img, 255, 255, 255);
            $pt = $size * 0.42;
            $bbox = imagettfbbox($pt, 0, $font, $letter);
            $tw = $bbox[2] - $bbox[0];
            $th = $bbox[1] - $bbox[7];
            imagettftext($img, $pt, 0, (int) (($size - $tw) / 2 - $bbox[0]), (int) (($size + $th) / 2 - $bbox[1]), $white, $font, $letter);
        }

        ob_start();
        imagepng($img, null, 6);
        imagedestroy($img);

        return (string) ob_get_clean();
    }
}
