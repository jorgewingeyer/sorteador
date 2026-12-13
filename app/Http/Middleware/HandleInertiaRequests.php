<?php

namespace App\Http\Middleware;

use App\Enums\DisenoPantalla;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Inertia\Middleware;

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
     * @return array{success: string|null, error: string|null}
     */
    private static function mensajesDeResultado(Request $request): array
    {
        if (! $request->hasSession()) {
            return ['success' => null, 'error' => null];
        }

        $session = $request->session();

        return [
            'success' => $session->get('status') ?? $session->get('success'),
            'error' => $session->get('error'),
        ];
    }
}
