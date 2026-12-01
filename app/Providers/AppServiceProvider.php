<?php

namespace App\Providers;

use App\Actions\DeletePasskeyUnlessLast;
use App\Models\User;
use Laravel\Passkeys\Actions\DeletePasskey;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(DeletePasskey::class, DeletePasskeyUnlessLast::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('admin', fn (User $user): bool => (bool) $user->is_admin);
    }
}
