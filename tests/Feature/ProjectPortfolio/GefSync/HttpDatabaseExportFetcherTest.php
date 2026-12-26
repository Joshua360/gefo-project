<?php

use App\Modules\ProjectPortfolio\GefSync\Database\DatabaseExportSource;
use App\Modules\ProjectPortfolio\GefSync\Database\HttpDatabaseExportFetcher;
use App\Modules\ProjectPortfolio\GefSync\Enums\FeedOrigin;
use App\Modules\ProjectPortfolio\GefSync\Exceptions\FeedUnavailable;
use App\Modules\ProjectPortfolio\GefSync\GefSyncSettings;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(function () {
    $this->file = '/sites/default/files/views_data_export/projects_data_export_1/1798305703/projects.csv';
    Http::preventStrayRequests();
    Sleep::fake();

    $this->source = fn (int $maxSteps = 10, int $timeLimit = 600): DatabaseExportSource => new DatabaseExportSource(
        'https://gef.example/projects-operations/database/export?page&_format=csv', 'Kenya', $maxSteps, $timeLimit, 1000,
    );
    $this->fetch = fn (?DatabaseExportSource $source = null) => app(HttpDatabaseExportFetcher::class)->fetch($source ?? ($this->source)());

    $this->refresh = fn (string $to): string => '<html><head><meta http-equiv="Refresh" content="0; URL='.$to.'" /></head><body>50%</body></html>';
    $this->linkPage = fn (string ...$links): string => '<html><body>'.implode('', array_map(fn (string $link): string => '<a href="'.$link.'">here</a>', $links)).'</body></html>';

    // gef.org's steps, by path and query; tests replace any of them.
    $this->pages = [
        '/projects-operations/database/export?page&_format=csv' => fn () => Http::response('', 302, ['Location' => '/batch?id=7&op=start', 'Set-Cookie' => 'SSESSa1=session-1; path=/; secure; HttpOnly']),
        '/batch?id=7&op=start' => fn () => Http::response(($this->refresh)('/batch?id=7&amp;op=do_nojs')),
        '/batch?id=7&op=do_nojs' => fn () => Http::response(($this->refresh)('/batch?id=7&amp;op=finished'), 200, ['Set-Cookie' => '__cf_bm=cdn-2; path=/']),
        '/batch?id=7&op=finished' => fn () => Http::response('', 302, ['Location' => 'https://gef.example/projects-operations/database']),
        '/projects-operations/database' => fn () => Http::response(($this->linkPage)('/projects-operations/database/export?page&amp;_format=csv', $this->file)),
        $this->file => fn () => Http::response("Title,ID\nLewa,18\n", 200, ['Content-Type' => 'text/csv']),
    ];

    Http::fake(function (Request $request): PromiseInterface {
        $parts = parse_url($request->url());
        $key = ($parts['path'] ?? '').(isset($parts['query']) ? "?{$parts['query']}" : '');

        return isset($this->pages[$key]) && ($parts['host'] ?? '') === 'gef.example'
            ? ($this->pages[$key])($request)
            : Http::response('Not found', 404);
    });

    $this->paths = fn (): array => Http::recorded()->map(fn (array $exchange): string => (string) preg_replace('#^https://gef\.example#', '', $exchange[0]->url()))->all();
});

it('follows gef.org’s steps as a browser without JavaScript would, and downloads the export', function () {
    $file = ($this->fetch)();

    expect($file->key)->toBe('database')
        ->and($file->origin)->toBe(FeedOrigin::GefWebsite)
        ->and($file->notModified)->toBeFalse()
        ->and($file->body)->toBe("Title,ID\nLewa,18\n")
        ->and($file->url)->toBe('https://gef.example'.$this->file)
        ->and(($this->paths)())->toBe([
            '/projects-operations/database/export?page&_format=csv',
            '/batch?id=7&op=start',
            '/batch?id=7&op=do_nojs',
            '/batch?id=7&op=finished',
            '/projects-operations/database',
            $this->file,
        ]);

    // A pause before each progress page, to spare gef.org's server.
    Sleep::assertSleptTimes(2);
    Sleep::assertSequence([Sleep::for(1000)->milliseconds(), Sleep::for(1000)->milliseconds()]);
    Http::assertSent(fn (Request $request): bool => $request->hasHeader('User-Agent', 'GEF-Kenya-Portal-Sync/1.0'));
});

it('sends back only the cookies gef.org set, as plain names and values', function () {
    $this->pages['/batch?id=7&op=start'] = fn () => Http::response(($this->refresh)('/batch?id=7&amp;op=do_nojs'), 200, ['Set-Cookie' => [
        'bad name=1; path=/',
        'quoted="no"; path=/',
        '_cfuvid=cdn-1; path=/; domain=.gef.example',
    ]]);
    $this->pages['/batch?id=7&op=finished'] = fn () => Http::response('', 302, ['Location' => '/projects-operations/database', 'Set-Cookie' => '__cf_bm=deleted; expires=Thu, 01 Jan 1970 00:00:00 GMT']);

    ($this->fetch)();

    $cookies = Http::recorded()->mapWithKeys(fn (array $exchange): array => [
        (string) preg_replace('#^https://gef\.example#', '', $exchange[0]->url()) => $exchange[0]->header('Cookie')[0] ?? null,
    ])->all();

    expect($cookies)->toBe([
        '/projects-operations/database/export?page&_format=csv' => null,
        '/batch?id=7&op=start' => 'SSESSa1=session-1',
        '/batch?id=7&op=do_nojs' => 'SSESSa1=session-1; _cfuvid=cdn-1',
        '/batch?id=7&op=finished' => 'SSESSa1=session-1; _cfuvid=cdn-1; __cf_bm=cdn-2',
        '/projects-operations/database' => 'SSESSa1=session-1; _cfuvid=cdn-1',
        $this->file => 'SSESSa1=session-1; _cfuvid=cdn-1',
    ]);
});

it('keeps at most 20 cookies', function () {
    $this->pages['/batch?id=7&op=start'] = fn () => Http::response(($this->refresh)('/batch?id=7&amp;op=do_nojs'), 200, [
        'Set-Cookie' => array_map(fn (int $n): string => "c{$n}=v{$n}", range(1, 30)),
    ]);

    ($this->fetch)();

    $last = Http::recorded()->last()[0]->header('Cookie')[0];
    expect(explode('; ', $last))->toHaveCount(20)->toContain('SSESSa1=session-1')->not->toContain('c20=v20');
});

it('takes the export link that passes its checks, skipping others', function () {
    $this->pages['/projects-operations/database'] = fn () => Http::response(($this->linkPage)(
        'https://evil.example'.$this->file,
        '/sites/default/files/annual-report.csv',
        $this->file,
    ));

    expect(($this->fetch)()->url)->toBe('https://gef.example'.$this->file);
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'evil.example') || str_contains($request->url(), 'annual-report'));
});

it('never leaves gef.org’s host or its own steps', function (string $step, Closure $answer) {
    $this->pages[$step] = $answer;

    expect(fn () => ($this->fetch)())->toThrow(FeedUnavailable::class, 'to an address it doesn’t follow, so the export may have changed.');
    Http::assertNotSent(fn (Request $request): bool => ! str_starts_with($request->url(), 'https://gef.example/'));
})->with([
    'a redirect to another host' => ['/projects-operations/database/export?page&_format=csv', fn () => Http::response('', 302, ['Location' => 'https://evil.example/batch?id=7&op=start'])],
    'a redirect without https' => ['/projects-operations/database/export?page&_format=csv', fn () => Http::response('', 302, ['Location' => 'http://gef.example/batch?id=7&op=start'])],
    'a redirect to a scheme-relative host' => ['/projects-operations/database/export?page&_format=csv', fn () => Http::response('', 302, ['Location' => '//evil.example/batch?id=7&op=start'])],
    'a redirect to another port' => ['/projects-operations/database/export?page&_format=csv', fn () => Http::response('', 302, ['Location' => 'https://gef.example:8443/batch?id=7&op=start'])],
    'a redirect with a user name' => ['/projects-operations/database/export?page&_format=csv', fn () => Http::response('', 302, ['Location' => 'https://admin@gef.example/batch?id=7&op=start'])],
    'a redirect without an address' => ['/projects-operations/database/export?page&_format=csv', fn () => Http::response('', 302)],
    'a refresh to another host' => ['/batch?id=7&op=start', fn () => Http::response('<meta http-equiv="refresh" content="0; url=https://evil.example/batch?id=7&amp;op=do_nojs">')],
    'a refresh outside the progress pages' => ['/batch?id=7&op=start', fn () => Http::response('<meta http-equiv="refresh" content="0; url=/user/login">')],
]);

it('fails when gef.org finishes without a file to download', function () {
    $this->pages['/projects-operations/database'] = fn () => Http::response('<html><body>An error has occurred.</body></html>');

    expect(fn () => ($this->fetch)())->toThrow(FeedUnavailable::class, 'GEF’s project database export could not be fetched from gef.org. gef.org finished, but its page had no export file to download, so the export may have changed. If this keeps happening, download it from gef.org’s project database in a browser (Download CSV) and upload it on the GEF sync screen.');
});

it('stops waiting after the step limit', function () {
    $this->pages['/batch?id=7&op=do_nojs'] = fn () => Http::response(($this->refresh)('/batch?id=7&amp;op=do_nojs'));

    expect(fn () => ($this->fetch)(($this->source)(maxSteps: 10)))->toThrow(FeedUnavailable::class, 'gef.org hadn’t finished preparing it after 10 pages, so the run stopped waiting.');
    expect(Http::recorded())->toHaveCount(10);
});

it('stops waiting after the time limit', function () {
    Sleep::fake(syncWithCarbon: true);
    $this->freezeTime();
    $this->pages['/batch?id=7&op=do_nojs'] = fn () => Http::response(($this->refresh)('/batch?id=7&amp;op=do_nojs'));

    expect(fn () => ($this->fetch)(($this->source)(maxSteps: 100, timeLimit: 5)))->toThrow(FeedUnavailable::class, 'gef.org hadn’t finished preparing it after 5 seconds, so the run stopped waiting.');
    // A second's pause after each progress page: after the seventh page, six seconds had passed.
    expect(Http::recorded())->toHaveCount(7);
});

it('says how gef.org failed', function (Closure $answer, string $message) {
    $this->pages['/batch?id=7&op=start'] = $answer;

    expect(fn () => ($this->fetch)())->toThrow(FeedUnavailable::class, "GEF’s project database export could not be fetched from gef.org. {$message}");
})->with([
    'refused' => [fn () => Http::response('Forbidden', 403), 'gef.org answered with HTTP 403.'],
    'down' => [fn () => Http::response('Service unavailable', 503), 'gef.org answered with HTTP 503.'],
    'unreachable' => [fn (Request $request) => Http::failedConnection()($request), 'gef.org could not be reached.'],
    'a page too large' => [fn () => Http::response(str_repeat('a', 2 * 1024 * 1024 + 1)), 'A page from gef.org is larger than the 2 MB limit.'],
]);

it('refuses an export over the size limit', function () {
    config(['gef_sync.max_file_bytes' => 1024]);
    app()->forgetInstance(GefSyncSettings::class);
    $this->pages[$this->file] = fn () => Http::response(str_repeat('a', 1025));

    expect(fn () => ($this->fetch)())->toThrow(FeedUnavailable::class, 'The export is larger than the 1 KB limit.');
});
