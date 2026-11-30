<?php

namespace App\Providers;

use App\Enums\UserRole;
use App\Models\HeroSlide;
use App\Models\OfferTile;
use App\Models\User;
use App\Policies\HomepageContentPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Vite;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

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
        $this->configureDefaults();

        if (config('app.use_built_assets')) {
            $this->app->make(Vite::class)->useHotFile(storage_path('framework/vite-hot-disabled'));
        }

        Gate::policy(OfferTile::class, HomepageContentPolicy::class);
        Gate::policy(HeroSlide::class, HomepageContentPolicy::class);

        Gate::define('access-admin-panel', fn (User $user): bool => ! $user->isSuspended() && $user->role === UserRole::Admin);
        Gate::define('access-staff-panel', fn (User $user): bool => ! $user->isSuspended() && in_array($user->role, [UserRole::Employee, UserRole::Admin], true));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
