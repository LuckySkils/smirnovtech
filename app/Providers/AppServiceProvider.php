<?php

namespace App\Providers;

use App\Domain\Decomposition\Baseline;
use App\Domain\Decomposition\StageReasons;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(Baseline::class, fn () => Baseline::fromFile(config('decomposition.baseline_path')));
        $this->app->singleton(StageReasons::class, fn () => new StageReasons(config('decomposition.stage_reasons_path')));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
