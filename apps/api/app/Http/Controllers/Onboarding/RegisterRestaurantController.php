<?php

namespace App\Http\Controllers\Onboarding;

use App\Actions\CreateRestaurant;
use App\Http\Controllers\Controller;
use App\Support\HoursRules;
use App\Support\Nif;
use App\Support\Subdomain;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Passos 2 e 3 do registo: dados do restaurante e horário. */
class RegisterRestaurantController extends Controller
{
    public function create(Request $request): Response
    {
        return Inertia::render('onboarding/Restaurant', [
            'root_domain' => config('qmenu.root_domain'),
            'first' => ! $request->user()->restaurants()->exists(),
        ]);
    }

    /** Verificação ao vivo do endereço (e sugestão a partir do nome). */
    public function checkAddress(Request $request): JsonResponse
    {
        $slug = (string) $request->query('slug', '');
        $name = (string) $request->query('name', '');

        return response()->json([
            'ok' => $slug !== '' && Subdomain::problem($slug) === null,
            'message' => $slug !== '' ? Subdomain::problem($slug) : null,
            'suggestion' => $name !== '' ? Subdomain::suggest($name) : null,
        ]);
    }

    public function store(Request $request, CreateRestaurant $create): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:80'],
            'service_mode' => ['required', 'in:mesa,balcao'],
            'slug' => ['required', 'string'],
            'address' => ['nullable', 'string', 'max:160'],
            'phone' => ['nullable', 'string', 'max:30'],
            'nif' => ['required', 'string'],
            'locales' => ['required', 'array', 'min:1'],
            'locales.*' => ['in:pt,en'],
            ...HoursRules::rules(),
        ], [
            'name.required' => 'Indique o nome do restaurante.',
            'service_mode.required' => 'Escolha se serve à mesa ou ao balcão.',
            'slug.required' => 'Escolha o endereço do seu menu.',
            'nif.required' => 'Indique o NIF (vai nas faturas da mensalidade).',
            ...HoursRules::messages(),
        ]);
        $validator->after(function ($v) use ($request) {
            if ($problem = Subdomain::problem((string) $request->input('slug'))) {
                $v->errors()->add('slug', $problem);
            }
            if ($request->filled('nif') && ! Nif::valid((string) $request->input('nif'))) {
                $v->errors()->add('nif', 'Este NIF não é válido. Confirme os 9 dígitos.');
            }
            HoursRules::after($v);
        });
        $data = $validator->validate();

        try {
            $create->handle($request->user(), $data);
        } catch (UniqueConstraintViolationException) {
            // Outra pessoa ficou com o mesmo endereço entre a verificação e o envio.
            throw ValidationException::withMessages(['slug' => 'Este endereço já está ocupado.']);
        }

        return redirect('/primeiros-passos');
    }
}
