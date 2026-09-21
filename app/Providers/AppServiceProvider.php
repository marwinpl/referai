<?php

namespace App\Providers;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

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
        $this->configureHealthCheck();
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

    /**
     * Fail the /up health check (instead of silently serving a broken app)
     * when the database is unreachable or the mounted volume isn't
     * writable. See deployment-plan.md Faza 1 / Faza 2, E3.
     */
    protected function configureHealthCheck(): void
    {
        Event::listen(function (DiagnosingHealth $event): void {
            DB::select('select 1');

            $database = config('database.connections.'.config('database.default').'.database');

            if (! is_string($database) || $database === ':memory:' || ! str_starts_with($database, '/')) {
                return;
            }

            if (! is_writable(dirname($database))) {
                throw new RuntimeException("Database volume [{$database}] is not writable.");
            }
        });
    }
}
