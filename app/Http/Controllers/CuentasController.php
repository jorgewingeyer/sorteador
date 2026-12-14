<?php

namespace App\Http\Controllers;

use App\Actions\Cuentas\CrearCuenta;
use App\Actions\Cuentas\DesactivarCuenta;
use App\Actions\Cuentas\ReactivarCuenta;
use App\Actions\Cuentas\RestablecerContrasena;
use App\Http\Requests\Cuentas\CrearCuentaRequest;
use App\Http\Requests\Cuentas\RestablecerContrasenaRequest;
use App\Http\Resources\CuentaResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Sección Cuentas, solo para el administrador (lo controla la ruta). Las contraseñas generadas viajan
 * únicamente en la respuesta JSON del alta o del restablecimiento, sin guardarse en la sesión ni en el
 * historial del navegador, y no se almacenan en caché.
 */
class CuentasController extends Controller
{
    public function index(): Response
    {
        $cuentas = User::query()->orderByDesc('es_administrador')->orderBy('name')->orderBy('id')->get();

        return Inertia::render('cuentas/index', [
            'cuentas' => CuentaResource::collection($cuentas)->resolve(),
        ]);
    }

    public function store(CrearCuentaRequest $request): JsonResponse
    {
        ['cuenta' => $cuenta, 'contrasena' => $contrasena] = CrearCuenta::execute(
            $request->validated('email'),
            $request->validated('nombre'),
            $request->user(),
        );

        return self::sinCache(response()->json([
            'message' => 'Cuenta creada. Entrega la contraseña por un medio seguro: no se vuelve a mostrar.',
            'contrasena' => $contrasena,
            'cuenta' => (new CuentaResource($cuenta))->resolve(),
        ], JsonResponse::HTTP_CREATED));
    }

    public function restablecer(RestablecerContrasenaRequest $request, User $cuenta): JsonResponse
    {
        $contrasena = RestablecerContrasena::execute($cuenta, $request->user(), $request->boolean('quitar_dos_pasos'));

        return self::sinCache(response()->json([
            'message' => 'Contraseña restablecida. Entrégala por un medio seguro: no se vuelve a mostrar.',
            'contrasena' => $contrasena,
        ]));
    }

    public function desactivar(Request $request, User $cuenta): RedirectResponse
    {
        DesactivarCuenta::execute($cuenta, $request->user());

        return back()->with('success', "Cuenta de {$cuenta->name} desactivada.");
    }

    public function reactivar(Request $request, User $cuenta): RedirectResponse
    {
        ReactivarCuenta::execute($cuenta, $request->user());

        return back()->with('success', "Cuenta de {$cuenta->name} reactivada.");
    }

    private static function sinCache(JsonResponse $respuesta): JsonResponse
    {
        return $respuesta->header('Cache-Control', 'no-store');
    }
}
