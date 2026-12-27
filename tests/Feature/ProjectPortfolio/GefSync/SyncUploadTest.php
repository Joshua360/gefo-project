<?php

use App\Models\User;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\ProjectPortfolio\GefSync\Database\DatabaseExports;
use App\Modules\ProjectPortfolio\GefSync\Enums\FeedOrigin;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncStatus;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncTrigger;
use App\Modules\ProjectPortfolio\GefSync\Exceptions\InvalidUpload;
use App\Modules\ProjectPortfolio\GefSync\GefSync;
use App\Modules\ProjectPortfolio\GefSync\GefSyncSettings;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncRun;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncUpload;
use App\Modules\ProjectPortfolio\GefSync\Notifications\GefSyncNeedsAttention;
use App\Modules\ProjectPortfolio\GefSync\Notifications\GefSyncRunFinished;
use App\Modules\ProjectPortfolio\GefSync\Parsing\IatiFeedReader;
use App\Modules\ProjectPortfolio\GefSync\Running\SyncRequests;
use App\Modules\ProjectPortfolio\GefSync\Uploads\UploadedFeedFile;
use App\Modules\ProjectPortfolio\GefSync\Uploads\UploadedFeeds;
use App\Modules\ProjectPortfolio\Models\Project;
use Database\Seeders\AgencySeeder;
use Database\Seeders\CycleSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\ProjectPortfolio\GefSync\FakeGefHosts;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([CycleSeeder::class, AgencySeeder::class, RolesAndPermissionsSeeder::class]);
    $this->travelTo('2026-10-25 09:00:00');
    Notification::fake();
    $this->hosts = FakeGefHosts::install();
    $this->hosts->allDown();

    $this->userWith = function (Role $role, string $name = 'Staff member'): User {
        $user = User::factory()->create(['name' => $name]);
        $user->assignRole($role->value);

        return $user;
    };

    $this->check = fn (array $files): UploadedFeeds => UploadedFeeds::check($files, app(GefSyncSettings::class), app(IatiFeedReader::class), app(DatabaseExports::class));

    $fixtures = FakeGefHosts::fixtures();
    $this->uploaded = [
        'kenya' => new UploadedFeedFile('KE.xml', $fixtures['kenya']),
        'regional' => new UploadedFeedFile('C:\\Users\\ann\\Downloads\\GEF Regional.xml', $fixtures['regional']),
        'database' => new UploadedFeedFile('projects.csv', FakeGefHosts::exportFixture()),
    ];

    $this->tempFiles = [];
    $this->tempFile = function (string $contents): string {
        $path = sys_get_temp_dir().'/gef-upload-'.bin2hex(random_bytes(6)).'.xml';
        file_put_contents($path, $contents);
        $this->tempFiles[] = $path;

        return $path;
    };
});

afterEach(function () {
    foreach ($this->tempFiles as $path) {
        @unlink($path);
    }
});

it('applies the same rules to files an approver uploads, and alerts the super admins', function () {
    $admin = ($this->userWith)(Role::SuperAdmin);
    $approver = ($this->userWith)(Role::OfpApprover, 'Ann Approver');

    $run = app(SyncRequests::class)->upload($approver, ($this->check)($this->uploaded), 'GEF and IATI down since Monday');

    expect($run->status)->toBe(SyncStatus::Succeeded)
        ->and($run->trigger)->toBe(SyncTrigger::Upload)
        ->and($run->started_by)->toBe($approver->id)
        ->and($run->projects_created)->toBe(13)
        ->and(Project::query()->published()->count())->toBe(0)
        // IATI's files give their date; an uploaded export gives none for the projects only it lists.
        ->and(Project::query()->where('gef_project_id', '18')->sole()->gef_source_as_of?->toDateString())->toBe('2026-10-20')
        ->and(Project::query()->where('gef_project_id', '11636')->value('gef_source_as_of'))->toBeNull()
        ->and($run->files()->orderBy('id')->get()->map(fn ($file): array => [$file->feed, $file->origin, $file->url, $file->generated_at?->toDateTimeString(), $file->activities_kept])->all())
        ->toBe([
            ['kenya', FeedOrigin::Upload, null, '2026-10-20 12:14:12', 4],
            ['regional', FeedOrigin::Upload, null, '2026-10-20 12:14:23', 4],
            // An uploaded export says nothing of when gef.org prepared it.
            ['database', FeedOrigin::Upload, null, null, 15],
        ])
        ->and(SyncUpload::query()->orderBy('id')->get()->map(fn (SyncUpload $upload): array => [$upload->feed, $upload->file_name, $upload->bytes, $upload->sha256])->all())
        ->toBe([
            ['kenya', 'KE.xml', strlen($this->uploaded['kenya']->contents), hash('sha256', $this->uploaded['kenya']->contents)],
            ['regional', 'GEF Regional.xml', strlen($this->uploaded['regional']->contents), hash('sha256', $this->uploaded['regional']->contents)],
            ['database', 'projects.csv', strlen($this->uploaded['database']->contents), hash('sha256', $this->uploaded['database']->contents)],
        ])
        ->and(SyncUpload::query()->first()?->toArray())->not->toHaveKey('content');

    Http::assertNothingSent();
    Notification::assertSentTo($admin, GefSyncNeedsAttention::class, fn (GefSyncNeedsAttention $alert): bool => $alert->problems === [
        'Ann Approver uploaded the kenya file, the regional file and the project database export by hand instead of downloading them. Reason given: GEF and IATI down since Monday',
    ]);
    Notification::assertSentTo($approver, GefSyncRunFinished::class);
});

it('downloads the files an approver did not upload', function () {
    $this->hosts->down = [FakeGefHosts::GEF_WEBSITE_HOST];
    $admin = ($this->userWith)(Role::SuperAdmin);
    $approver = ($this->userWith)(Role::OfpApprover, 'Ann Approver');

    $run = app(SyncRequests::class)->upload($approver, ($this->check)(['database' => $this->uploaded['database']]), 'gef.org down');

    expect($run->status)->toBe(SyncStatus::Succeeded)
        ->and($run->projects_created)->toBe(13)
        ->and($run->files()->orderBy('id')->get()->map(fn ($file): array => [$file->feed, $file->origin])->all())
        ->toBe([['kenya', FeedOrigin::Gef], ['regional', FeedOrigin::Gef], ['database', FeedOrigin::Upload]])
        ->and($run->uploads()->pluck('feed')->all())->toBe(['database']);
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), FakeGefHosts::GEF_WEBSITE_HOST));
    Notification::assertSentTo($admin, GefSyncNeedsAttention::class, fn (GefSyncNeedsAttention $alert): bool => $alert->problems === [
        'Ann Approver uploaded the project database export by hand instead of downloading it. Reason given: gef.org down',
    ]);
});

it('fetches the export from gef.org when only IATI files were uploaded', function () {
    $run = app(SyncRequests::class)->upload(($this->userWith)(Role::OfpApprover), ($this->check)(['kenya' => $this->uploaded['kenya'], 'regional' => $this->uploaded['regional']]), 'GEF and IATI down');

    expect($run->status)->toBe(SyncStatus::Succeeded)
        ->and($run->files()->orderBy('id')->pluck('origin')->all())->toBe([FeedOrigin::Upload, FeedOrigin::Upload, FeedOrigin::GefWebsite]);
});

it('refuses an upload from someone without the permission', function () {
    $clerk = ($this->userWith)(Role::DataClerk);

    expect(fn () => app(SyncRequests::class)->upload($clerk, ($this->check)($this->uploaded), 'GEF is down'))
        ->toThrow(AuthorizationException::class)
        ->and(SyncRun::query()->count())->toBe(0)
        ->and(SyncUpload::query()->count())->toBe(0);
});

it('checks uploaded files before accepting them', function (Closure $change, string $message) {
    expect(fn () => ($this->check)($change($this->uploaded)))->toThrow(InvalidUpload::class, $message);
})->with([
    'no file' => [
        fn (array $files): array => [],
        'Upload at least one file: kenya, regional, database.',
    ],
    'a file GEF does not publish' => [
        fn (array $files): array => [...$files, 'global' => $files['kenya']],
        'There is no GEF file called "global". Upload any of: kenya, regional, database.',
    ],
    'an IATI file as the export' => [
        fn (array $files): array => ['database' => new UploadedFeedFile('KE.xml', $files['kenya']->contents)],
        'The database file was refused. It has no “Title”, “ID”, “Countries”',
    ],
    'an export without a column the sync reads' => [
        fn (array $files): array => ['database' => new UploadedFeedFile('projects.csv', str_replace(',"GEF Period"', ',"Period"', $files['database']->contents))],
        'The database file was refused. It has no “GEF Period” column, so gef.org’s export has changed or this is another file.',
    ],
    'an export without a Kenyan project' => [
        fn (array $files): array => ['database' => new UploadedFeedFile('projects.csv', str_replace('Kenya', 'Kenia', $files['database']->contents))],
        'The database file was refused. It lists no projects in the configured country, so it is probably broken.',
    ],
    'an export that is not UTF-8' => [
        fn (array $files): array => ['database' => new UploadedFeedFile('projects.csv', mb_convert_encoding($files['database']->contents, 'UTF-16'))],
        'The database file is not UTF-8 text, so it is not GEF’s project database export.',
    ],
    'the same file twice' => [
        fn (array $files): array => ['kenya' => $files['kenya'], 'regional' => $files['kenya']],
        'The kenya and regional files are the same file.',
    ],
    'not XML' => [
        fn (array $files): array => [...$files, 'kenya' => new UploadedFeedFile('KE.xml', 'Project list, 2026')],
        'The kenya file was refused.',
    ],
    'a DOCTYPE' => [
        fn (array $files): array => [...$files, 'kenya' => new UploadedFeedFile('KE.xml', '<?xml version="1.0"?><!DOCTYPE x [<!ENTITY a "b">]><iati-activities version="2.03"/>')],
        'The kenya file was refused. The file declares a DOCTYPE',
    ],
    'not UTF-8' => [
        fn (array $files): array => [...$files, 'kenya' => new UploadedFeedFile('KE.xml', mb_convert_encoding($files['kenya']->contents, 'UTF-16'))],
        'The kenya file is not UTF-8 text',
    ],
    'no activities' => [
        fn (array $files): array => [...$files, 'kenya' => new UploadedFeedFile('KE.xml', '<?xml version="1.0"?><iati-activities version="2.03"></iati-activities>')],
        'The kenya file holds no activities.',
    ],
]);

it('refuses an uploaded file over the size limit', function () {
    config(['gef_sync.max_file_bytes' => 1024]);
    app()->forgetInstance(GefSyncSettings::class);

    expect(fn () => ($this->check)($this->uploaded))->toThrow(InvalidUpload::class, 'The kenya file is larger than the 1 KB limit.');
});

it('keeps an upload whose name has nothing safe to show, without a name', function () {
    $fixtures = FakeGefHosts::fixtures();

    $files = ($this->check)([
        'kenya' => new UploadedFeedFile("\t\x01", $fixtures['kenya']),
        'regional' => new UploadedFeedFile('C:\\Downloads\\', $fixtures['regional']),
    ]);

    expect($files->files['kenya']->name)->toBeNull()
        ->and($files->files['regional']->name)->toBe('Downloads');

    app(SyncRequests::class)->upload(($this->userWith)(Role::OfpApprover), $files, 'GEF is down');

    expect(SyncUpload::query()->orderBy('feed')->pluck('file_name')->all())->toBe([null, 'Downloads']);
});

it("downloads GEF's files in full on the next run after an upload", function () {
    $approver = ($this->userWith)(Role::OfpApprover);
    app(SyncRequests::class)->upload($approver, ($this->check)($this->uploaded), 'GEF is down');
    $this->hosts->down = [];

    $run = app(GefSync::class)->run(SyncTrigger::Console);

    expect($run->status)->toBe(SyncStatus::Succeeded)
        ->and($run->changes_applied + $run->changes_pending + $run->conflicts)->toBe(0);
    expect(Http::recorded()->filter(fn (array $exchange): bool => $exchange[0]->hasHeader('If-None-Match')))->toBeEmpty();
});

it('runs from files on the server when GEF is down', function () {
    $this->artisan('gef:sync', [
        '--file' => [
            'kenya='.($this->tempFile)($this->uploaded['kenya']->contents),
            'regional='.($this->tempFile)($this->uploaded['regional']->contents),
            'database='.($this->tempFile)($this->uploaded['database']->contents),
        ],
        '--reason' => 'GEF and IATI down',
    ])->assertSuccessful();

    $run = SyncRun::query()->sole();

    expect($run->trigger)->toBe(SyncTrigger::Upload)
        ->and($run->status)->toBe(SyncStatus::Succeeded)
        ->and($run->started_by)->toBeNull()
        ->and($run->reason)->toBe('GEF and IATI down')
        ->and($run->uploads()->count())->toBe(3);
    Http::assertNothingSent();
});

it('refuses files on the server without a reason, or that it cannot read', function () {
    $kenya = ($this->tempFile)($this->uploaded['kenya']->contents);
    $regional = ($this->tempFile)($this->uploaded['regional']->contents);

    $this->artisan('gef:sync', ['--file' => ["kenya={$kenya}", "regional={$regional}"]])
        ->expectsOutputToContain('Say why you are using files')
        ->assertExitCode(2);

    $this->artisan('gef:sync', ['--file' => ["kenya={$kenya}", 'regional=/no/such/file.xml'], '--reason' => 'GEF down'])
        ->expectsOutputToContain('/no/such/file.xml is not a file this command can read.')
        ->assertExitCode(2);

    $this->artisan('gef:sync', ['--file' => ["global={$kenya}"], '--reason' => 'GEF down'])
        ->expectsOutputToContain('There is no GEF file called "global".')
        ->assertExitCode(2);

    expect(SyncRun::query()->count())->toBe(0);
    Http::assertNothingSent();
});
