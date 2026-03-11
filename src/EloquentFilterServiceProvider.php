<?php
namespace Hamoood\EloquentFilter;

use Illuminate\Support\ServiceProvider;

class EloquentFilterServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/config/eloquent-filter.php', 'eloquent-filter');
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__ . '/config/eloquent-filter.php' => config_path('eloquent-filter.php'),
        ], 'eloquent-filter');
    }
}
