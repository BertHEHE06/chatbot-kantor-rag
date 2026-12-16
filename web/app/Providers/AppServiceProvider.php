<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Data penjualan dan Excel: hanya Tim Sales (staff dan manager)
        Gate::define('view-sales', function (User $user) {
            return $user->team === 'sales';
        });

        // Gaji: $user = yang bertanya, $target = pemilik gaji
        Gate::define('view-salary', function (User $user, User $target) {
            if ($user->role === 'hr') {
                return true; // HR boleh semua
            }

            if ($user->role === 'manager') {
                // manager hanya boleh melihat staff di timnya sendiri
                return $target->role === 'staff'
                    && $target->team === $user->team;
            }

            return false; // staff, admin, dan lainnya: tidak boleh
        });

        Gate::define('use-chat', function (User $user) {
            return $user->role !== 'admin';
        });

        
    }
        private function jalurGaji($user, string $pertanyaan, string $namaOrang)
    {
        $pesanTolak = 'Maaf, Anda tidak memiliki akses ke informasi gaji yang diminta.';

        // Bisa satu orang (dari nama) atau satu kelompok (dari jabatan/team).
        $targets = $this->cariTarget($namaOrang);

        // Ditolak jika target tidak ketemu, atau ada SATU saja target yang tidak boleh dilihat.
        // Pesan sengaja sama supaya tidak membocorkan siapa saja yang ada di sistem.
        if ($targets->isEmpty() || $targets->contains(fn ($t) => Gate::denies('view-salary', $t))) {
            return $this->tampil($pertanyaan, jawaban: $pesanTolak);
        }

        // TODO: ambil gaji $targets dari MySQL (tanpa melibatkan model)
        return $this->tampil($pertanyaan, jawaban: 'Fitur gaji segera tersedia.');
    }

    private function cariTarget(string $nama): Collection
    {
        $n = mb_strtolower(trim($nama));
        if ($n === '') {
            return collect();
        }

        // 1. Kelompok: "manager sales", "staff it", "hr", "tim sales"
        $role = null;
        $team = null;
        if (preg_match('/\b(manager|manajer|mgr)\b/', $n)) {
            $role = 'manager';
        } elseif (preg_match('/\b(staff|staf)\b/', $n)) {
            $role = 'staff';
        } elseif (preg_match('/\bhr\b/', $n)) {
            $role = 'hr';
        }
        if (preg_match('/\bsales\b/', $n)) {
            $team = 'sales';
        } elseif (preg_match('/\bit\b/', $n)) {
            $team = 'it';
        }

        if ($role || $team) {
            $q = User::query();
            if ($role) {
                $q->where('role', $role);
            }
            if ($team) {
                $q->where('team', $team);
            }

            return $q->limit(50)->get();
        }

        // 2. Satu orang dari nama: "pak Joko" -> "joko"
        $n = trim(preg_replace('/^(pak|bapak|bu|ibu|mas|mbak)\s+/i', '', $n));
        if ($n === '') {
            return collect();
        }
        $hasil = User::where('name', 'like', '%' . $n . '%')->limit(2)->get();

        return $hasil->count() === 1 ? $hasil : collect();
    }
}
