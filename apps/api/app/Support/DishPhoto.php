<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;

/** Foto de um prato: quadrado, até 960 px, WebP (ver ImageUpload). */
class DishPhoto
{
    public const SIZE = 960;

    public function __construct(private ImageUpload $images) {}

    /** @return array{photo_path: string, photo_width: int, photo_height: int} */
    public function store(UploadedFile $file, int $restaurantId): array
    {
        $img = $this->images->store($file, $restaurantId, 'dish');

        return ['photo_path' => $img['path'], 'photo_width' => $img['width'], 'photo_height' => $img['height']];
    }

    public function delete(?string $path): void
    {
        $this->images->delete($path);
    }
}
