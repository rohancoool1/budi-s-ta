<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = (string) config('deployment.admin_email');
        $password = (string) config('deployment.admin_password');

        if ($email === '' || $password === '') {
            return;
        }

        $existing = DB::table('users')->where('email', $email)->first();

        if ($existing) {
            DB::table('users')->where('id', $existing->id)->update([
                'is_admin' => true,
                'updated_at' => now(),
            ]);

            return;
        }

        DB::table('users')->insert([
            'name' => config('deployment.admin_name', 'HOMCUTS Admin'),
            'email' => $email,
            'password' => Hash::make($password),
            'is_admin' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
