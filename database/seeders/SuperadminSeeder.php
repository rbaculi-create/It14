<?php

namespace Database\Seeders;

use App\Models\Superadmin;
use Illuminate\Database\Seeder;
use RuntimeException;

class SuperadminSeeder extends Seeder
{
    public function run(): void
    {
        $username = config('accounts.superadmin.username');
        $password = config('accounts.superadmin.password');

        if (!$username && !$password) {
            return;
        }

        if (!$username || !$password) {
            throw new RuntimeException('Set both SUPERADMIN_USERNAME and SUPERADMIN_PASSWORD to seed the superadmin account.');
        }

        Superadmin::updateOrCreate(
            ['username' => $username],
            ['password' => $password]
        );
    }
}
