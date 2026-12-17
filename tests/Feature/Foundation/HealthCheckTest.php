<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

it('reports healthy when the database responds', function () {
    $this->get('/up')->assertOk();
});

it('reports unhealthy when the database cannot be reached', function () {
    config(['database.connections.pgsql.port' => 1]);
    DB::purge('pgsql');

    $this->getJson('/up')->assertServerError();
});

it('reports unhealthy when the queue uses Redis and Redis cannot be reached', function () {
    config(['queue.default' => 'redis', 'database.redis.default.port' => 1]);
    Redis::purge('default');

    $this->getJson('/up')->assertServerError();
});

it('stays healthy without Redis when nothing uses it, as on the Railway preview', function () {
    config(['database.redis.default.port' => 1]);
    Redis::purge('default');

    $this->get('/up')->assertOk();
});
