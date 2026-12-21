<?php

namespace App\Providers;

use App\Services\ActivityLogRecorder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        if ($this->app->isLocal()) {
            $this->app->register(\Barryvdh\LaravelIdeHelper\IdeHelperServiceProvider::class);
        }

        $this->app->singleton(ActivityLogRecorder::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Tangkap semua DML PHP (Eloquent mass update/insert/upsert, raw
        // DB::update/DB::statement, web & API) di level query listener.
        DB::listen(function (QueryExecuted $query) {
            app(ActivityLogRecorder::class)->handle($query);
        });
    }
}
