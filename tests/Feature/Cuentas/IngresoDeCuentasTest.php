<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

const CUENTA_DESACTIVADA = 'La cuenta está desactivada. Consulta con el administrador.';

const CAMBIO_PENDIENTE = 'Antes de continuar tienes que cambiar tu contraseña.';

it('does not let a deactivated account sign in', function () {
    $cuenta = User::factory()->withoutTwoFactor()->desactivada()->create();

    $this->post(route('login.store'), ['email' => $cuenta->email, 'password' => 'password'])
        ->assertSessionHasErrors(['email' => CUENTA_DESACTIVADA]);

    $this->assertGuest();
});

it('does not reveal that an account is deactivated without the right password', function () {
    $cuenta = User::factory()->withoutTwoFactor()->desactivada()->create();

    $this->post(route('login.store'), ['email' => $cuenta->email, 'password' => 'otra-contrasena'])
        ->assertSessionHasErrors(['email' => 'El correo o la contraseña no son correctos.']);

    $this->assertGuest();
});

it('stops a deactivated account before the two-factor challenge', function () {
    $cuenta = User::factory()->desactivada()->create();

    $this->post(route('login.store'), ['email' => $cuenta->email, 'password' => 'password'])
        ->assertSessionHasErrors(['email' => CUENTA_DESACTIVADA])
        ->assertSessionMissing('login.id');
});

it('signs out an open session of a deactivated account at its next request', function () {
    $cuenta = User::factory()->create();

    $this->actingAs($cuenta)->get(route('sorteo'))->assertOk();

    $cuenta->forceFill(['desactivada_en' => now()])->save();

    $this->get(route('sorteo'))
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors(['email' => CUENTA_DESACTIVADA]);

    $this->assertGuest();
});

it('answers a JSON request of a deactivated account with 401', function () {
    $cuenta = User::factory()->desactivada()->create();

    $this->actingAs($cuenta)
        ->postJson(route('api.sorteo.iniciar'), ['instancia_sorteo_id' => 1])
        ->assertUnauthorized()
        ->assertJson(['status' => 'error', 'message' => CUENTA_DESACTIVADA]);

    $this->assertGuest();
});

it('sends an account with a pending change to the change page', function (string $ruta) {
    $cuenta = User::factory()->debeCambiarContrasena()->create();

    $this->actingAs($cuenta)->get(route($ruta))->assertRedirect(route('contrasena.cambiar'));
})->with(['sorteo', 'premios', 'participantes', 'pantalla.edit', 'profile.edit', 'user-password.edit']);

it('refuses to start a draw while the password change is pending', function () {
    $cuenta = User::factory()->debeCambiarContrasena()->create();

    $this->actingAs($cuenta)
        ->postJson(route('api.sorteo.iniciar'), ['instancia_sorteo_id' => 1])
        ->assertConflict()
        ->assertJson(['status' => 'error', 'message' => CAMBIO_PENDIENTE]);
});

it('keeps the public screen state available', function () {
    $cuenta = User::factory()->debeCambiarContrasena()->create();

    $this->actingAs($cuenta)->getJson(route('api.pantalla'))->assertOk();
});

it('shows the change page to an account with a pending change', function () {
    $cuenta = User::factory()->debeCambiarContrasena()->create();

    $this->actingAs($cuenta)
        ->get(route('contrasena.cambiar'))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina->component('auth/cambiar-contrasena'));
});

it('lets an account with a pending change sign out', function () {
    $cuenta = User::factory()->debeCambiarContrasena()->create();

    $this->actingAs($cuenta)->post(route('logout'))->assertRedirect(route('home'));

    $this->assertGuest();
});

it('changes the password and lets the account continue', function () {
    $cuenta = User::factory()->debeCambiarContrasena()->create();

    $this->actingAs($cuenta)
        ->put(route('contrasena.actualizar'), [
            'current_password' => 'password',
            'password' => 'una-contrasena-nueva',
            'password_confirmation' => 'una-contrasena-nueva',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('sorteo'));

    $cuenta->refresh();

    expect($cuenta->debe_cambiar_contrasena)->toBeFalse()
        ->and(Hash::check('una-contrasena-nueva', $cuenta->password))->toBeTrue();

    $this->get(route('sorteo'))->assertOk();
});

it('requires the current password to change it', function () {
    $cuenta = User::factory()->debeCambiarContrasena()->create();

    $this->actingAs($cuenta)
        ->put(route('contrasena.actualizar'), [
            'current_password' => 'equivocada',
            'password' => 'una-contrasena-nueva',
            'password_confirmation' => 'una-contrasena-nueva',
        ])
        ->assertSessionHasErrors('current_password');

    expect($cuenta->refresh()->debe_cambiar_contrasena)->toBeTrue();
});

it('refuses to keep the generated password', function () {
    $cuenta = User::factory()->debeCambiarContrasena()->create();

    $this->actingAs($cuenta)
        ->put(route('contrasena.actualizar'), [
            'current_password' => 'password',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])
        ->assertSessionHasErrors(['password' => 'La nueva contraseña tiene que ser distinta de la actual.']);

    expect($cuenta->refresh()->debe_cambiar_contrasena)->toBeTrue();
});

it('sends an account without a pending change away from the change page', function () {
    $cuenta = User::factory()->create();

    $this->actingAs($cuenta)->get(route('contrasena.cambiar'))->assertRedirect(route('sorteo'));
});

it('sends a guest from the change page to the login', function () {
    $this->get(route('contrasena.cambiar'))->assertRedirect(route('login'));
});
