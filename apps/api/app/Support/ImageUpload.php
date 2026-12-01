<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Prepara as imagens do restaurante em WebP leve para o site público:
 * - dish: corte ao centro em quadrado, até 960 px;
 * - logo: cabe em 512 × 512 sem cortar, mantém a transparência;
 * - cover: corte ao centro em 16:9, até 1600 px de largura.
 */
class ImageUpload
{
    public const MAX_PIXELS = 40_000_000;

    /** Tamanho máximo aceite em KB: o menor entre 8 MB e o limite do PHP (upload_max_filesize). */
    public static function maxKilobytes(): int
    {
        $ini = (string) ini_get('upload_max_filesize');
        $bytes = (int) $ini * match (strtoupper(substr($ini, -1))) { 'G' => 1024 ** 3, 'M' => 1024 ** 2, 'K' => 1024, default => 1 };

        return (int) min(8192, $bytes > 0 ? intdiv($bytes, 1024) : 8192);
    }

    public static function rules(): array
    {
        return ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.self::maxKilobytes()];
    }

    public static function sizeMessage(): string
    {
        return 'Escolha uma imagem JPG, PNG ou WebP até '.str_replace('.', ',', (string) round(self::maxKilobytes() / 1024, 1)).' MB.';
    }

    /** @return array{path: string, width: int, height: int} */
    public function store(UploadedFile $file, int $restaurantId, string $kind): array
    {
        // Mede antes de abrir: uma imagem enorme esgotaria a memória ao descodificar.
        $size = @getimagesize($file->getRealPath());
        if (! $size) {
            throw new ImageRejected('Não foi possível ler esta imagem. Experimente outra.');
        }
        if ($size[0] * $size[1] > self::MAX_PIXELS) {
            throw new ImageRejected("Esta imagem é demasiado grande ({$size[0]} × {$size[1]}). Use uma até 40 megapíxeis.");
        }
        $source = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if (! $source) {
            throw new RuntimeException('Não foi possível ler esta imagem.');
        }
        $w = imagesx($source);
        $h = imagesy($source);

        [$sx, $sy, $sw, $sh, $ow, $oh] = match ($kind) {
            'dish' => (function () use ($w, $h) {
                $side = min($w, $h);
                $size = min(960, $side);

                return [intdiv($w - $side, 2), intdiv($h - $side, 2), $side, $side, $size, $size];
            })(),
            'logo' => (function () use ($w, $h) {
                $scale = min(1, 512 / max($w, $h));

                return [0, 0, $w, $h, max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale))];
            })(),
            'cover' => (function () use ($w, $h) {
                $cw = min($w, (int) floor($h * 16 / 9));
                $ch = (int) floor($cw * 9 / 16);
                $ow = min(1600, $cw);

                return [intdiv($w - $cw, 2), intdiv($h - $ch, 2), $cw, $ch, $ow, (int) round($ow * 9 / 16)];
            })(),
        };

        $out = imagecreatetruecolor($ow, $oh);
        if ($kind === 'logo') {
            imagealphablending($out, false);
            imagesavealpha($out, true);
            imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
        }
        imagecopyresampled($out, $source, 0, 0, $sx, $sy, $ow, $oh, $sw, $sh);

        ob_start();
        imagewebp($out, null, 82);
        $bytes = (string) ob_get_clean();
        imagedestroy($source);
        imagedestroy($out);

        $folder = $kind === 'dish' ? 'dishes' : 'brand';
        $path = "restaurants/{$restaurantId}/{$folder}/".Str::ulid()->toBase32().'.webp';
        Storage::disk('public')->put($path, $bytes);

        return ['path' => $path, 'width' => $ow, 'height' => $oh];
    }

    public function delete(?string $path): void
    {
        if ($path && ! str_starts_with($path, 'demo/')) {
            Storage::disk('public')->delete($path);
        }
    }
}
