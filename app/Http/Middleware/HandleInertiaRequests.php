<?php

namespace App\Http\Middleware;

use App\Enums\DisenoPantalla;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Inertia\Middleware;
use Laravel\Fortify\Fortify;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Los avisos de Fortify llegan a la sesión como claves; el aviso verde muestra su texto.
     *
     * @var array<string, string>
     */
    private const AVISOS_DE_FORTIFY = [
        Fortify::TWO_FACTOR_AUTHENTICATION_ENABLED => 'Escanea el código QR e ingresa el código de tu aplicación para terminar de activar la verificación en dos pasos.',
        Fortify::TWO_FACTOR_AUTHENTICATION_CONFIRMED => 'Verificación en dos pasos activada.',
        Fortify::TWO_FACTOR_AUTHENTICATION_DISABLED => 'Verificación en dos pasos desactivada.',
        Fortify::RECOVERY_CODES_GENERATED => 'Se generaron nuevos códigos de recuperación.',
        Fortify::VERIFICATION_LINK_SENT => 'Te enviamos un nuevo enlace de verificación.',
        Fortify::PASSWORD_UPDATED => 'Contraseña actualizada.',
        Fortify::PROFILE_INFORMATION_UPDATED => 'Perfil actualizado.',
    ];

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        [$message, $author] = str(Inspiring::quotes()->random())->explode('-');

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'quote' => ['message' => trim($message), 'author' => trim($author)],
            'auth' => [
                'user' => $request->user(),
            ],
            'disenosPantalla' => fn (): array => $request->user() ? DisenoPantalla::opciones() : [],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'flash' => fn (): array => self::mensajesDeResultado($request),
        ];
    }

    /**
     * El resultado de la última acción, guardado en la sesión por el controlador con `with('status')`
     * (o `with('success')`) si salió bien, o con `with('error')` si no se pudo completar.
     *
     * Las claves de Fortify se traducen solo acá: la sesión las conserva para las páginas que las comparan.
     *
     * @return array{success: string|null, error: string|null}
     */
    private static function mensajesDeResultado(Request $request): array
    {
        if (! $request->hasSession()) {
            return ['success' => null, 'error' => null];
        }

        $session = $request->session();
        $exito = $session->get('status') ?? $session->get('success');

        return [
            'success' => is_string($exito) ? (self::AVISOS_DE_FORTIFY[$exito] ?? $exito) : $exito,
            'error' => $session->get('error'),
        ];
    }
}
