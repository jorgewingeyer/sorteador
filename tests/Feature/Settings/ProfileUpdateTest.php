<?php

use App\Models\User;

test('profile page is displayed', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->get(route('profile.edit'));

    $response->assertOk();
});

test('profile information can be updated', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'current_password' => 'password',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    $user->refresh();

    expect($user->name)->toBe('Test User');
    expect($user->email)->toBe('test@example.com');
    expect($user->email_verified_at)->toBeNull();
});

test('email verification status is unchanged when the email address is unchanged', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => $user->email,
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    expect($user->refresh()->email_verified_at)->not->toBeNull();
});

test('changing the email asks for the current password', function () {
    $user = User::factory()->create();
    $correo = $user->email;

    $this->actingAs($user)
        ->from(route('profile.edit'))
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => 'otro@example.com',
        ])
        ->assertSessionHasErrors(['current_password' => 'Ingresa tu contraseña actual para cambiar el correo.'])
        ->assertRedirect(route('profile.edit'));

    expect($user->refresh()->email)->toBe($correo)
        ->and($user->name)->not->toBe('Test User');
});

test('the email does not change with a wrong password', function () {
    $user = User::factory()->create();
    $correo = $user->email;

    $this->actingAs($user)
        ->from(route('profile.edit'))
        ->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => 'otro@example.com',
            'current_password' => 'no-es-la-contrasena',
        ])
        ->assertSessionHasErrors(['current_password' => 'La contraseña no es correcta.']);

    expect($user->refresh()->email)->toBe($correo);
});

test('the name changes without the password while the email stays', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Nombre Nuevo',
            'email' => $user->email,
            'current_password' => 'no-se-revisa',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    expect($user->refresh()->name)->toBe('Nombre Nuevo');
});

test('accounts cannot be deleted, so the draws keep who made them', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->delete('/settings/profile', ['password' => 'password'])
        ->assertMethodNotAllowed();

    $this->assertAuthenticated();
    expect($user->fresh())->not->toBeNull();
});
