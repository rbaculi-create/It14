<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('public registration endpoints are unavailable and cannot create admin users', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('Accounts are created by authorized administrators.')
        ->assertDontSee('Create account');

    $this->get('/register')->assertNotFound();

    $this->post('/register', [
        'first_name' => 'Public',
        'last_name' => 'Registrant',
        'email' => 'registrant@example.test',
        'password' => 'StrongPassword123!',
        'password_confirmation' => 'StrongPassword123!',
    ])->assertNotFound();

    $this->assertDatabaseCount('users', 0);
});
