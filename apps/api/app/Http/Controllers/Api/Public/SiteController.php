<?php

namespace App\Http\Controllers\Api\Public;

use App\Http\Controllers\Controller;
use App\Http\Resources\Public\SiteResource;
use App\Support\TenantResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SiteController extends Controller
{
    public function __invoke(Request $request, string $host, TenantResolver $resolver): JsonResponse|Response
    {
        $restaurant = $resolver->resolve($host);

        if (! $restaurant) {
            return response()->json(['message' => 'Não existe nenhum restaurante ativo neste endereço.'], 404);
        }

        // O estado "aberto agora" muda com a hora, por isso entra no ETag ao minuto.
        $etag = '"menu-'.$restaurant->menu_version.'-'.now()->format('YmdHi').'"';

        if (in_array($etag, $request->getETags(), true)) {
            return response()->noContent(304)->setEtag(trim($etag, '"'));
        }

        $restaurant->load([
            'openingHours',
            'domains',
            'categories.dishes.optionGroups.options',
        ]);

        return (new SiteResource($restaurant))
            ->response()
            ->setEtag(trim($etag, '"'))
            ->header('Cache-Control', 'public, max-age=0, must-revalidate');
    }
}
