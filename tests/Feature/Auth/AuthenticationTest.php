<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia;
use Laravel\Fortify\Features;
use Symfony\Component\HttpFoundation\Cookie;

test('login screen can be rendered', function () {
    $response = $this->get(route('login'));

    $response->assertStatus(200);
});

test('the home page is the login screen', function () {
    $this->get(route('home'))->assertInertia(fn (AssertableInertia $page) => $page->component('auth/login'));
});

test('signed-in users opening the home page or the login go to the panel', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('home'))->assertRedirect(route('sorteo', absolute: false));
    $this->get(route('login'))->assertRedirect(route('sorteo', absolute: false));
});

test('users can authenticate using the login screen', function () {
    $user = User::factory()->withoutTwoFactor()->create();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('sorteo', absolute: false));
});

test('users with two factor enabled are redirected to two factor challenge', function () {
    if (! Features::canManageTwoFactorAuthentication()) {
        $this->markTestSkipped('Two-factor authentication is not enabled.');
    }

    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]);

    $user = User::factory()->create();

    $user->forceFill([
        'two_factor_secret' => encrypt('test-secret'),
        'two_factor_recovery_codes' => encrypt(json_encode(['code1', 'code2'])),
        'two_factor_confirmed_at' => now(),
    ])->save();

    $response = $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response->assertRedirect(route('two-factor.login'));
    $response->assertSessionHas('login.id', $user->id);
    $this->assertGuest();
});

test('users can not authenticate with invalid password', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $this->assertGuest();
});

test('users can logout', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('logout'));

    $this->assertGuest();
    $response->assertRedirect(route('home'));
});

test('users are rate limited', function () {
    $user = User::factory()->create();

    RateLimiter::increment(md5('login'.implode('|', [$user->email, '127.0.0.1'])), amount: 5);

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $response->assertTooManyRequests();
});

test('the remember cookie lasts no longer than the session', function () {
    $this->freezeTime();
    $user = User::factory()->withoutTwoFactor()->create();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
        'remember' => 'on',
    ]);

    $this->assertAuthenticatedAs($user);

    $recordarme = collect($response->headers->getCookies())
        ->first(fn (Cookie $cookie): bool => $cookie->getName() === Auth::guard('web')->getRecallerName());

    expect(config('auth.guards.web.remember'))->toBe(config('session.lifetime'))
        ->and($recordarme)->not->toBeNull()
        ->and($recordarme->getExpiresTime())->toBeGreaterThan(now()->getTimestamp())
        ->and($recordarme->getExpiresTime())->toBeLessThanOrEqual(now()->addMinutes(120)->getTimestamp());
});

test('a remember cookie issued before the change no longer signs in', function () {
    $user = User::factory()->withoutTwoFactor()->create();
    $user->forceFill(['remember_token' => 'token-de-400-dias'])->save();

    $migracion = require database_path('migrations/2026_12_14_072925_invalidate_remember_tokens.php');
    $migracion->up();

    expect($user->refresh()->remember_token)->toBeNull()
        ->and(Auth::guard('web')->getProvider()->retrieveByToken($user->id, 'token-de-400-dias'))->toBeNull();
});
