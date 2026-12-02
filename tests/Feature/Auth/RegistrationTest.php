<?php

use App\Models\User;

test('registration is closed', function () {
    $this->get('/register')->assertNotFound();
});

test('a visitor cannot create an account', function () {
    $this->post('/register', [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertNotFound();

    $this->assertGuest();
    expect(User::count())->toBe(0);
});
