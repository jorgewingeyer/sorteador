<?php

namespace App\Providers;

use App\Actions\Cuentas\DesactivarCuenta;
use App\Actions\Fortify\CreateNewUser;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::createUsersUsing(CreateNewUser::class);

        Fortify::authenticateUsing(self::cuentaQueIngresa(...));
    }

    /**
     * La cuenta con ese correo y esa contraseña, o null. Una cuenta desactivada no ingresa: se le avisa solo
     * si la contraseña es correcta, para no revelar a cualquiera qué cuentas existen. Vale también para las
     * cuentas con verificación en dos pasos, antes de pedir el código.
     *
     * @throws ValidationException Si la cuenta está desactivada.
     */
    private static function cuentaQueIngresa(Request $request): ?User
    {
        $cuenta = User::query()->where('email', Str::lower(trim((string) $request->input(Fortify::username()))))->first();

        if ($cuenta === null || ! Hash::check((string) $request->input('password'), $cuenta->password)) {
            return null;
        }

        if ($cuenta->estaDesactivada()) {
            throw ValidationException::withMessages([Fortify::username() => [DesactivarCuenta::AVISO_AL_INGRESAR]]);
        }

        return $cuenta;
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/login', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/verify-email', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/two-factor-challenge'));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/confirm-password'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });
    }
}
