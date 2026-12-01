<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\QrCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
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
        $this->guardAttempts($user->id);
        $ts = $user->two_factor_secret ? $this->google2fa->verifyKeyNewer($user->two_factor_secret, $code, $user->two_factor_last_ts ?? 0) : false;
        if ($ts === false) {
            $this->failed($user->id);
        }
        RateLimiter::clear($this->key($user->id));

        $codes = collect(range(1, 8))->map(fn () => Str::lower(Str::random(4).'-'.Str::random(4)))->all();
        $user->forceFill(['two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => $codes, 'two_factor_last_ts' => $ts])->save();
        $request->session()->regenerate();
        $request->session()->put(['admin_2fa_at' => now()->timestamp, 'admin_2fa_user' => $user->id]);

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
        $this->guardAttempts($user->id);

        $ok = false;
        if (preg_match('/^\d{6}$/', $code)) {
            $ts = $this->google2fa->verifyKeyNewer($user->two_factor_secret, $code, $user->two_factor_last_ts ?? 0);
            if ($ts !== false) {
                $user->forceFill(['two_factor_last_ts' => $ts])->save();
                $ok = true;
            }
        }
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
            $this->failed($user->id);
        }
        RateLimiter::clear($this->key($user->id));

        $request->session()->regenerate();
        $request->session()->put(['admin_2fa_at' => now()->timestamp, 'admin_2fa_user' => $user->id]);

        return redirect('/admin');
    }

    private function key(int $userId): string
    {
        return 'admin-2fa:'.$userId;
    }

    /** 5 tentativas erradas bloqueiam o código durante 15 minutos (o código tem só 6 dígitos). */
    private function guardAttempts(int $userId): void
    {
        if (RateLimiter::tooManyAttempts($this->key($userId), 5)) {
            throw ValidationException::withMessages(['code' => 'Demasiadas tentativas. Tente de novo dentro de 15 minutos.']);
        }
    }

    private function failed(int $userId): never
    {
        RateLimiter::hit($this->key($userId), 900);
        Log::warning('Admin QMenu: código do segundo fator errado.', ['user_id' => $userId, 'ip' => request()->ip()]);

        throw ValidationException::withMessages(['code' => 'Código inválido.']);
    }

    private function validCode(Request $request): string
    {
        return trim((string) $request->validate(['code' => ['required', 'string', 'max:20']], ['code.required' => 'Indique o código.'])['code']);
    }
}
