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
            if ($user->id === $target->id) {
                return true; // boleh melihat gaji sendiri
            }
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
}