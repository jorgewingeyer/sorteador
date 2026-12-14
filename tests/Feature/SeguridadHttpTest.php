<?php

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

it('sends the security headers on the pages', function (Closure $pedir) {
    $respuesta = $pedir($this);

    $respuesta->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeaderMissing('Strict-Transport-Security');
})->with([
    'home' => fn ($prueba) => $prueba->get(route('home')),
    'login' => fn ($prueba) => $prueba->get(route('login')),
    'guest sent to login' => fn ($prueba) => $prueba->get(route('dashboard'))->assertRedirect(route('login')),
    'panel' => fn ($prueba) => $prueba->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk(),
]);

it('lets the screen preview open inside a frame of the same origin', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('pantalla.vista-previa', 'navidad-esferas'))
        ->assertOk()
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN');
});

it('trusts no proxy unless one is configured', function () {
    Route::get('/_prueba-proxy', fn (Request $request): string => $request->ip().' '.$request->getScheme());

    $pedir = fn () => $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])
        ->withHeaders(['X-Forwarded-For' => '203.0.113.9', 'X-Forwarded-Proto' => 'https'])
        ->get('http://localhost/_prueba-proxy');

    config(['trustedproxy.proxies' => null]);
    expect($pedir()->getContent())->toBe('10.0.0.5 http');

    config(['trustedproxy.proxies' => '10.0.0.1, 10.0.0.5']);
    expect($pedir()->getContent())->toBe('203.0.113.9 https');

    config(['trustedproxy.proxies' => '10.0.0.1']);
    expect($pedir()->getContent())->toBe('10.0.0.5 http');
});

it('reads the trusted proxies from the environment, empty meaning none', function (string $valor, ?string $proxies) {
    $anterior = $_SERVER['TRUSTED_PROXIES'] ?? null;
    $_SERVER['TRUSTED_PROXIES'] = $valor;

    try {
        expect((require config_path('trustedproxy.php'))['proxies'])->toBe($proxies);
    } finally {
        if ($anterior === null) {
            unset($_SERVER['TRUSTED_PROXIES']);
        } else {
            $_SERVER['TRUSTED_PROXIES'] = $anterior;
        }
    }
})->with([
    'empty' => ['', null],
    'one proxy' => ['10.0.0.1', '10.0.0.1'],
    'several' => ['10.0.0.1,10.0.0.2', '10.0.0.1,10.0.0.2'],
]);

it('does not serve the private disk through a route', function () {
    Storage::fake('local');
    Storage::disk('local')->put('evidencia_entregas/foto.jpg', 'contenido');

    expect(config('filesystems.disks.local.serve'))->toBeFalse()
        ->and(Route::has('storage.local'))->toBeFalse();

    $this->actingAs(User::factory()->create())
        ->get('/storage/evidencia_entregas/foto.jpg')
        ->assertNotFound();
});
