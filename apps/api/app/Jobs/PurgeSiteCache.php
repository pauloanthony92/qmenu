<?php

namespace App\Jobs;

use App\Models\Restaurant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;

/**
 * Pede ao serviço Astro para esquecer o site em cache de um restaurante.
 * A CDN da Railway não purga por restaurante, por isso a cache dos menus vive no Astro.
 */
class PurgeSiteCache implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    /** Várias alterações seguidas ao mesmo menu geram uma só purga. */
    public int $uniqueFor = 5;

    public function __construct(public int $restaurantId) {}

    public function uniqueId(): string
    {
        return (string) $this->restaurantId;
    }

    public function backoff(): array
    {
        return [2, 10, 30, 60];
    }

    public function handle(): void
    {
        $url = config('qmenu.web_internal_url');
        $restaurant = Restaurant::find($this->restaurantId);

        if (! $url || ! $restaurant) {
            return;
        }

        Http::withToken((string) config('qmenu.web_purge_secret'))
            ->timeout(5)
            ->post(rtrim($url, '/').'/api/internal/cache-purge', ['hosts' => $restaurant->hosts()])
            ->throw();
    }
}
