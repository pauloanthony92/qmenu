<?php

namespace App\Support;

use App\Models\Domain;
use App\Models\Restaurant;
use Illuminate\Support\Str;

/** Encontra o restaurante a partir do domínio pedido pelo cliente. */
class TenantResolver
{
    /** Só restaurantes publicados, exceto com $includeUnpublished (pré-visualização). */
    public function resolve(string $host, bool $includeUnpublished = false): ?Restaurant
    {
        $host = $this->normalize($host);
        $root = Str::lower((string) config('qmenu.root_domain'));

        // Subdomínio da QMenu: taberna.qmenu.pt → slug "taberna" (só um nível).
        if ($root !== '' && Str::endsWith($host, '.'.$root)) {
            $slug = Str::beforeLast($host, '.'.$root);

            return str_contains($slug, '.')
                ? null
                : Restaurant::where('slug', $slug)->when(! $includeUnpublished, fn ($q) => $q->where('is_active', true))->first();
        }

        // Domínio próprio do restaurante.
        return Domain::where('host', $host)
            ->first()?->restaurant()
            ->when(! $includeUnpublished, fn ($q) => $q->where('is_active', true))
            ->first();
    }

    public function normalize(string $host): string
    {
        $host = Str::lower(trim($host));
        $host = Str::before($host, ':');

        return Str::startsWith($host, 'www.') ? Str::after($host, 'www.') : $host;
    }
}
