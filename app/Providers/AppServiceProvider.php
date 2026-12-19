<?php

namespace App\Providers;

use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        // Refuse migrate:fresh, db:wipe and similar commands on the live database.
        DB::prohibitDestructiveCommands($this->app->isProduction());

        // /up is what uptime monitoring and the container health check call.
        // It returns 500 if the database, or Redis where the app uses it, is down.
        Event::listen(DiagnosingHealth::class, function (): void {
            DB::select('select 1');

            if ($this->usesRedis()) {
                Redis::connection()->ping();
            }
        });
    }

    /**
     * Whether the queue, the cache or the sessions are kept in Redis. Hosts
     * without Redis (the Railway preview) must still report healthy.
     */
    private function usesRedis(): bool
    {
        $config = $this->app->make('config');

        return in_array('redis', [
            $config->get('queue.connections.'.$config->get('queue.default').'.driver'),
            $config->get('cache.stores.'.$config->get('cache.default').'.driver'),
            $config->get('session.driver'),
        ], true);
    }
}


