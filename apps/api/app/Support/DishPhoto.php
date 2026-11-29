<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Prepara a foto de um prato: corta ao centro em quadrado, reduz para 960 px
 * e grava em WebP. O site público usa sempre esta versão leve.
 */
class DishPhoto
{
    public const SIZE = 960;

    /** @return array{photo_path: string, photo_width: int, photo_height: int} */
    public function store(UploadedFile $file, int $restaurantId): array
    {
        $source = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if (! $source) {
            throw new RuntimeException('Não foi possível ler esta imagem.');
        }

        $w = imagesx($source);
        $h = imagesy($source);
        $side = min($w, $h);
        $size = min(self::SIZE, $side);

        $out = imagecreatetruecolor($size, $size);
        imagecopyresampled($out, $source, 0, 0, intdiv($w - $side, 2), intdiv($h - $side, 2), $size, $size, $side, $side);

        ob_start();
        imagewebp($out, null, 80);
        $bytes = (string) ob_get_clean();
        imagedestroy($source);
        imagedestroy($out);

        $path = "restaurants/{$restaurantId}/dishes/".Str::ulid()->toBase32().'.webp';
        Storage::disk('public')->put($path, $bytes);

        return ['photo_path' => $path, 'photo_width' => $size, 'photo_height' => $size];
    }

    public function delete(?string $path): void
    {
        if ($path && ! str_starts_with($path, 'demo/')) {
            Storage::disk('public')->delete($path);
        }
    }
}
