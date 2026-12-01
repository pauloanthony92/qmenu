<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\QrCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use PragmaRX\Google2FA\Google2FA;

/** Segundo fator (código de uma app de autenticação) para entrar na área /admin. */
class TwoFactorController extends Controller
{
    public function __construct(private Google2FA $google2fa) {}

    public function setup(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        if ($user->two_factor_confirmed_at) {
            return redirect('/admin/2fa');
        }
        if (! $user->two_factor_secret) {
            $user->forceFill(['two_factor_secret' => $this->google2fa->generateSecretKey(32)])->save();
        }
        $url = $this->google2fa->getQRCodeUrl('QMenu', $user->email, $user->two_factor_secret);

        return Inertia::render('admin/TwoFactorSetup', [
            'qr' => QrCode::dataUri($url, 220),
            'secret' => $user->two_factor_secret,
        ]);
    }

    public function confirm(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user->two_factor_confirmed_at !== null, 404);
        $code = $this->validCode($request);
        if (! $user->two_factor_secret || ! $this->google2fa->verifyKey($user->two_factor_secret, $code)) {
            throw ValidationException::withMessages(['code' => 'Código inválido.']);
        }

        $codes = collect(range(1, 8))->map(fn () => Str::lower(Str::random(4).'-'.Str::random(4)))->all();
        $user->forceFill(['two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => $codes])->save();
        $request->session()->put('admin_2fa_at', now()->timestamp);

        return redirect('/admin')->with('recovery_codes', $codes);
    }

    public function challenge(Request $request): Response|RedirectResponse
    {
        if (! $request->user()->two_factor_confirmed_at) {
            return redirect('/admin/2fa/configurar');
        }

        return Inertia::render('admin/TwoFactorChallenge');
    }

    public function verify(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->two_factor_confirmed_at !== null, 404);
        $code = $this->validCode($request);

        $ok = preg_match('/^\d{6}$/', $code) && $this->google2fa->verifyKey($user->two_factor_secret, $code);
        if (! $ok) {
            // Código de recuperação: uso único.
            $codes = $user->two_factor_recovery_codes ?? [];
            $i = array_search(Str::lower($code), $codes, true);
            if ($i !== false) {
                unset($codes[$i]);
                $user->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();
                $ok = true;
            }
        }
        if (! $ok) {
            throw ValidationException::withMessages(['code' => 'Código inválido.']);
        }

        $request->session()->regenerate();
        $request->session()->put('admin_2fa_at', now()->timestamp);

        return redirect('/admin');
    }

    private function validCode(Request $request): string
    {
        return trim((string) $request->validate(['code' => ['required', 'string', 'max:20']], ['code.required' => 'Indique o código.'])['code']);
    }
}
