<?php

namespace App\Http\Controllers\Api\Public;

use App\Support\PreviewToken;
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
        // Pré-visualização: um token válido abre o site ainda por publicar (sem pedidos e sem cache).
        $preview = $request->query('preview');
        $restaurant = $resolver->resolve($host, includeUnpublished: is_string($preview));
        if ($restaurant && is_string($preview) && ! PreviewToken::valid($restaurant, $preview)) {
            $restaurant = null;
        }

        if (! $restaurant) {
            return response()->json(['message' => 'Não existe nenhum restaurante ativo neste endereço.'], 404);
        }
        // Mensalidade por pagar há 30 dias: o site sai do ar (os dados ficam guardados).
        // Fora do ar pela QMenu: nem a pré-visualização abre (o conteúdo não fica acessível).
        if ($restaurant->admin_offline_at !== null || ($restaurant->offline_at !== null && ! is_string($preview))) {
            return response()->json(['message' => 'Este menu já não está disponível.'], 410);
        }

        // O estado "aberto agora" muda com a hora, por isso entra no ETag ao minuto.
        $etag = '"menu-'.$restaurant->menu_version.'-'.now()->format('YmdHi').'"';

        if (in_array($etag, $request->getETags(), true)) {
            return response()->noContent(304)->setEtag(trim($etag, '"'));
        }

        if (is_string($preview)) {
            $request->attributes->set('qmenu_preview', true);
            $restaurant->load(['openingHours', 'domains', 'categories.dishes.optionGroups.options']);

            return (new SiteResource($restaurant))->response()->header('Cache-Control', 'no-store');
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
