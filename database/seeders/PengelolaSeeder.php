<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Enums\StatusUser;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Akun Pengelola Kost awal.
 *
 * Ketentuan:
 * - Password di-hash (SRS §5.1.2.3b).
 * - Tidak ada password permanen di source code: nilai diambil dari
 *   NESTORA_PENGELOLA_PASSWORD. Bila tidak diset, password acak dibuat dan
 *   ditampilkan sekali saat seeding.
 * - Idempoten: memakai firstOrCreate, sehingga aman dijalankan berulang kali
 *   dan tidak membuat akun duplikat.
 */
class PengelolaSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('nestora.pengelola.email');
        $password = config('nestora.pengelola.password');
        $generated = false;

        if (blank($password)) {
            $password = Str::password(16);
            $generated = true;
        }

        $user = User::firstOrCreate(
            ['email' => $email],
            [
                'name' => config('nestora.pengelola.name'),
                'no_hp' => config('nestora.pengelola.no_hp'),
                'password' => Hash::make($password),
                'role' => Role::Pengelola,
                'status' => StatusUser::Aktif,
            ],
        );

        if (! $user->wasRecentlyCreated) {
            $this->command?->warn("Akun pengelola {$email} sudah ada, tidak diubah.");

            return;
        }

        $this->command?->info("Akun pengelola dibuat: {$email}");

        if ($generated) {
            $this->command?->warn("Password sementara: {$password}");
            $this->command?->warn('Simpan password ini, lalu ubah setelah masuk pertama kali.');
        }
    }
}
