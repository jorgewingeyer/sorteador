<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Fortify;

it('shares the result the controller leaves in the session', function (string $clave, ?string $exito, ?string $error) {
    $this->actingAs(User::factory()->create())
        ->withSession([$clave => 'Mensaje de prueba.'])
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('flash.success', $exito)
            ->where('flash.error', $error));
})->with([
    'status' => ['status', 'Mensaje de prueba.', null],
    'success' => ['success', 'Mensaje de prueba.', null],
    'error' => ['error', null, 'Mensaje de prueba.'],
]);

it('shares no result when the last action left none', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('flash.success', null)
            ->where('flash.error', null));
});

it('shows the success of deleting a daily on the sorteo page it goes back to', function () {
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-13');

    $this->actingAs(User::factory()->create())
        ->followingRedirects()
        ->delete(route('instancias.destroy', $diaria))
        ->assertInertia(fn (Assert $page) => $page
            ->component('sorteo/detalle')
            ->where('flash.success', 'Diaria eliminada correctamente.'));
});

it('shows a result only once', function () {
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-13');

    $this->actingAs(User::factory()->create())
        ->delete(route('instancias.destroy', $diaria))
        ->assertRedirect(route('sorteo.show', $sorteo));

    $this->get(route('sorteo.show', $sorteo))
        ->assertInertia(fn (Assert $page) => $page->where('flash.success', 'Diaria eliminada correctamente.'));

    $this->get(route('sorteo.show', $sorteo))
        ->assertInertia(fn (Assert $page) => $page->where('flash.success', null));
});

it('shows the notices of Fortify as text instead of their keys', function (string $clave, string $texto) {
    $this->actingAs(User::factory()->create())
        ->withSession(['status' => $clave])
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('flash.success', $texto)
            ->where('flash.error', null));
})->with([
    'two-factor enabled' => [Fortify::TWO_FACTOR_AUTHENTICATION_ENABLED, 'Escanea el código QR e ingresa el código de tu aplicación para terminar de activar la verificación en dos pasos.'],
    'two-factor confirmed' => [Fortify::TWO_FACTOR_AUTHENTICATION_CONFIRMED, 'Verificación en dos pasos activada.'],
    'two-factor disabled' => [Fortify::TWO_FACTOR_AUTHENTICATION_DISABLED, 'Verificación en dos pasos desactivada.'],
    'recovery codes' => [Fortify::RECOVERY_CODES_GENERATED, 'Se generaron nuevos códigos de recuperación.'],
    'verification link' => [Fortify::VERIFICATION_LINK_SENT, 'Te enviamos un nuevo enlace de verificación.'],
    'password updated' => [Fortify::PASSWORD_UPDATED, 'Contraseña actualizada.'],
]);

it('shows the notice of disabling two-factor after the real action', function () {
    $user = User::factory()->create();
    $user->forceFill([
        'two_factor_secret' => encrypt('secreto'),
        'two_factor_recovery_codes' => encrypt(json_encode(['codigo-1'])),
        'two_factor_confirmed_at' => now(),
    ])->save();

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->from(route('two-factor.show'))
        ->followingRedirects()
        ->delete(route('two-factor.disable'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/two-factor')
            ->where('flash.success', 'Verificación en dos pasos desactivada.'));
});

it('keeps the key of Fortify in the session for the pages that compare it', function () {
    $this->actingAs(User::factory()->create())
        ->withSession(['status' => Fortify::VERIFICATION_LINK_SENT])
        ->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('status', Fortify::VERIFICATION_LINK_SENT)
            ->where('flash.success', 'Te enviamos un nuevo enlace de verificación.'));
});
