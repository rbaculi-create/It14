<?php

use App\Models\Superadmin;
use Database\Seeders\SuperadminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

test('superadmin seeder creates an account using configured credentials', function () {
    config([
        'accounts.superadmin.username' => 'root-admin',
        'accounts.superadmin.password' => 'UniqueProductionSecret!42',
    ]);

    $this->seed(SuperadminSeeder::class);

    $superadmin = Superadmin::where('username', 'root-admin')->firstOrFail();

    expect(Hash::check('UniqueProductionSecret!42', $superadmin->password))->toBeTrue();
});
