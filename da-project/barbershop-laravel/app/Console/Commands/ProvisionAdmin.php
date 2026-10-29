<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class ProvisionAdmin extends Command
{
    protected $signature = 'homcuts:admin';
    protected $description = 'Create the configured production administrator without resetting existing accounts';

    public function handle(): int
    {
        $email = (string) config('deployment.admin_email');
        $password = (string) config('deployment.admin_password');
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('ADMIN_EMAIL tidak valid.');
            return self::FAILURE;
        }
        $existing = User::where('email', $email)->first();
        if ($existing) {
            if (! $existing->is_admin) {
                $this->error('Email sudah dimiliki akun non-admin. Gunakan email lain; hak akses tidak diubah.');
                return self::FAILURE;
            }
            $this->info('Admin sudah ada; password tidak diubah.');
            return self::SUCCESS;
        }
        if (strlen($password) < 12) {
            $this->error('ADMIN_PASSWORD minimal 12 karakter.');
            return self::FAILURE;
        }
        $user = new User;
        $user->forceFill([
            'name' => config('deployment.admin_name', 'HOMCUTS Admin'),
            'email' => $email,
            'password' => Hash::make($password),
            'is_admin' => true,
        ])->save();
        $this->info('Admin berhasil dibuat.');
        return self::SUCCESS;
    }
}
