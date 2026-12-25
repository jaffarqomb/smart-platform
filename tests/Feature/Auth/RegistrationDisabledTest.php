<?php

it('does not show the registration page to a guest', function () {
    $this->get('/register')->assertNotFound();
});

it('does not accept a registration from a guest', function () {
    $response = $this->post('/register', [
        'name' => 'John Doe',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    expect($response->status())->toBeIn([404, 405]);
    $this->assertGuest();
    $this->assertDatabaseMissing('users', ['email' => 'test@example.com']);
});
