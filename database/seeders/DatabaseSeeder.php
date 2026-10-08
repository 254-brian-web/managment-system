<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $email = env('SACCO_ADMIN_EMAIL');
        $password = env('SACCO_ADMIN_PASSWORD');

        if (! $email || ! $password) {
            $this->command?->warn('Admin seed skipped. Set SACCO_ADMIN_EMAIL and SACCO_ADMIN_PASSWORD in .env, then run db:seed.');

            return;
        }

        $admin = User::firstOrNew(['email' => mb_strtolower($email)]);
        $admin->fill([
            'name' => env('SACCO_ADMIN_NAME', 'Unity SACCO Administrator'),
            'password' => $password,
        ]);
        $admin->forceFill(['role' => 'admin', 'status' => 'active', 'approved_at' => now()])->save();

        $this->command?->info('Unity SACCO administrator account is ready.');
    }
}
