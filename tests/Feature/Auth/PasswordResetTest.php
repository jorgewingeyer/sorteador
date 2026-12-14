<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

test('password recovery by email is not offered', function () {
    expect(Route::has('password.request'))->toBeFalse()
        ->and(Route::has('password.email'))->toBeFalse()
        ->and(Route::has('password.reset'))->toBeFalse()
        ->and(Route::has('password.update'))->toBeFalse();
});

test('the reset password link screen does not exist', function () {
    $this->get('/forgot-password')->assertNotFound();
});

test('a reset password link cannot be requested', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post('/forgot-password', ['email' => $user->email])->assertNotFound();

    Notification::assertNothingSent();
    $this->assertDatabaseCount('password_reset_tokens', 0);
});

test('the reset password screen does not exist', function () {
    $this->get('/reset-password/un-token')->assertNotFound();
});

test('a password cannot be reset with a token', function () {
    Notification::fake();

    $user = User::factory()->create();
    $token = app('auth.password.broker')->createToken($user);

    $this->post('/reset-password', [
        'token' => $token,
        'email' => $user->email,
        'password' => 'otra-contrasena',
        'password_confirmation' => 'otra-contrasena',
    ])->assertNotFound();

    expect(Hash::check('password', $user->refresh()->password))->toBeTrue();
    Notification::assertNotSentTo($user, ResetPassword::class);
});

test('the login screen does not offer to recover the password', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/login')
            ->missing('canResetPassword'));
});
