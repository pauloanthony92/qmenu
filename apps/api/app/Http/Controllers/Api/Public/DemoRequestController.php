<?php

namespace App\Http\Controllers\Api\Public;

use App\Http\Controllers\Controller;
use App\Mail\DemoRequestReceived;
use App\Models\DemoRequest;
use App\Support\ClientIp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

/** Formulário "Pedir apresentação" da página pública. Chega pelo Astro, com o segredo interno. */
class DemoRequestController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        // Campo escondido: só robôs o preenchem. Fingimos sucesso para não lhes dar pistas.
        if (filled($request->input('website'))) {
            return response()->json(['ok' => true], 201);
        }

        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'restaurant' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^[+\d\s()-]{9,}$/'],
            'city' => ['required', 'string', 'max:120'],
            'tables' => ['required', Rule::in(array_keys(DemoRequest::TABLES))],
            'message' => ['nullable', 'string', 'max:2000'],
        ], [
            'name.required' => 'Indique o seu nome.',
            'restaurant.required' => 'Indique o nome do restaurante.',
            'email.required' => 'Indique o seu email.',
            'email.email' => 'Indique um email válido.',
            'phone.required' => 'Indique o seu telemóvel.',
            'phone.regex' => 'Indique um telemóvel válido.',
            'city.required' => 'Indique a cidade.',
            'tables.required' => 'Escolha o número de mesas.',
            'tables.in' => 'Escolha o número de mesas.',
            'message.max' => 'A mensagem é demasiado longa.',
            '*.max' => 'Este campo é demasiado longo.',
        ]);

        $demo = DemoRequest::create($data + ['ip' => ClientIp::from($request)]);

        Mail::to(config('qmenu.support_email'))->queue(new DemoRequestReceived($demo));

        return response()->json(['ok' => true], 201);
    }
}
