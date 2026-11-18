<?php

namespace App\Providers;

use App\Jobs\SyncMarketplaceCategory;
use App\Jobs\SyncMarketplaceReferences;
use App\Jobs\SyncMarketplaceTechnicalSpecs;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\DevCommands;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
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

        RateLimiter::for('marketplace-taxonomy', fn (SyncMarketplaceCategory|SyncMarketplaceTechnicalSpecs|SyncMarketplaceReferences $job) => Limit::perMinute(30)->by('taxonomy:'.$job->marketplace));

        if ($this->app->isLocal() && config('development.tunnel')) {
            Vite::useHotFile(storage_path('framework/vite-tunnel.hot'));
            URL::forceScheme('https');
            DevCommands::node('dev:tunnel', 'vite');
        }

        DevCommands::except('queue');
        DevCommands::artisan('schedule:work', 'scheduler');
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
