<?php

namespace Tests\Feature\PublicPortal;

use App\Models\User;
use App\Modules\PublicPortal\Services\Cms\CmsAccess;
use App\Modules\PublicPortal\Services\Cms\DraftContentService;
use App\Modules\PublicPortal\Services\Cms\LocalPublicationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

final class CmsProductionSafeguardsTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $db = DB::connection();
        if (!app()->environment('testing') || config('database.default') !== 'pgsql'
            || $db->getDriverName() !== 'pgsql'
            || !in_array($db->getConfig('host'), ['127.0.0.1', 'localhost', '::1'], true)
            || $db->selectOne('SELECT current_database() AS name')->name !== 'gef_platform_test') {
            throw new RuntimeException('Refusing database reset outside local PostgreSQL gef_platform_test.');
        }
    }

    private function user(string $email): User
    {
        return User::query()->create([
            'name' => 'CMS security test', 'email' => $email,
            'password' => Hash::make('Local-test-password!'),
        ]);
    }

    private function inProduction(callable $run): void
    {
        $old = app()->environment();
        app()->instance('env', 'production');
        try {
            $run();
        } finally {
            app()->instance('env', $old);
        }
    }

    private function root(): string
    {
        $path = sys_get_temp_dir().'/gef-cms-security-test-'.bin2hex(random_bytes(5)).'/gef-f06-media';
        if (! mkdir($path, 0700, true) && !is_dir($path)) throw new RuntimeException('Could not create local test media root');
        return $path;
    }

    public function test_production_flags_default_to_denial_even_for_a_local_demo_admin(): void
    {
        $actor = $this->user('local-admin@example.test');
        config(['gef_demo_auth.cms_admin_emails' => [$actor->email], 'gef_cms.production_enabled' => false,
            'gef_cms.public_media_enabled' => false, 'gef_cms.publication_enabled' => false]);
        $this->inProduction(function () use ($actor): void {
            $this->assertFalse(CmsAccess::enabled());
            $this->assertFalse(CmsAccess::publicMediaEnabled());
            $this->assertTrue(Gate::forUser($actor)->denies('gef-demo-cms'));
            $this->assertTrue(Gate::forUser($actor)->denies('gef-cms-publish'));
        });
    }

    public function test_production_editor_cannot_publish_but_publisher_can_publish_after_explicit_enablement(): void
    {
        $root = $this->root();
        $editor = $this->user('editor@example.test');
        $publisher = $this->user('publisher@example.test');
        DB::table('cms_staff_access')->insert([
            ['user_id'=>$editor->id, 'role'=>'editor', 'created_at'=>now(), 'updated_at'=>now()],
            ['user_id'=>$publisher->id, 'role'=>'publisher', 'created_at'=>now(), 'updated_at'=>now()],
        ]);
        config(['gef_cms.production_enabled'=>true, 'gef_cms.publication_enabled'=>false,
            'gef_cms.media_root'=>$root, 'gef_cms.railway_environment'=>null]);
        try {
            $this->inProduction(function () use ($editor, $publisher): void {
                $this->assertTrue(CmsAccess::enabled());
                $this->assertTrue(Gate::forUser($editor)->allows('gef-demo-cms'));
                $this->assertTrue(Gate::forUser($publisher)->allows('gef-demo-cms'));
                $this->assertTrue(Gate::forUser($publisher)->denies('gef-cms-publish'));
                $page = app(DraftContentService::class)->createPage($editor, 'cms-production-test', [
                    'title'=>'Production draft', 'body'=>'Safe content', 'body_format'=>'plain',
                ]);
                config(['gef_cms.publication_enabled'=>true]);
                $this->assertTrue(Gate::forUser($editor)->denies('gef-cms-publish'));
                $this->assertTrue(Gate::forUser($publisher)->allows('gef-cms-publish'));
                try {
                    app(LocalPublicationService::class)->release($editor,'page',$page->id,$page->latestRevision->id,0);
                    $this->fail('Editor should be forbidden from publishing.');
                } catch (AuthorizationException) {}
                $this->assertNull($page->fresh()->published_revision_id);
                app(LocalPublicationService::class)->release($publisher,'page',$page->id,$page->latestRevision->id,0);
                $this->assertNotNull($page->fresh()->published_revision_id);
                $this->assertDatabaseHas('cms_activity_logs', ['action'=>'page.cms.published', 'page_revision_id'=>$page->latestRevision->id]);
            });
        } finally {
            @rmdir($root); @rmdir(dirname($root));
        }
    }

    public function test_railway_requires_matching_persistent_volume_mount(): void
    {
        $root = $this->root();
        config(['gef_cms.production_enabled'=>true, 'gef_cms.media_root'=>$root,
            'gef_cms.railway_environment'=>'production', 'gef_cms.railway_volume_mount_path'=>null]);
        try {
            $this->inProduction(function () use ($root): void {
                $this->assertFalse(CmsAccess::enabled());
                config(['gef_cms.railway_volume_mount_path'=>$root]);
                $this->assertTrue(CmsAccess::enabled());
                config(['gef_cms.media_root'=>$root.'/public/gef-f06-media']);
                $this->assertFalse(CmsAccess::enabled());
            });
        } finally {
            @rmdir($root); @rmdir(dirname($root));
        }
    }

    public function test_role_assignments_are_console_only_and_audited(): void
    {
        $actor = $this->user('cms-staff@example.test');
        $args = ['email'=>$actor->email, 'role'=>'editor', '--database'=>'gef_platform_test', '--confirm'=>true];
        $this->artisan('gef:cms-staff', $args)->assertExitCode(0);
        $this->assertDatabaseHas('cms_staff_access', ['user_id'=>$actor->id, 'role'=>'editor']);
        $this->assertDatabaseHas('cms_staff_access_events', ['user_id'=>$actor->id, 'action'=>'assigned', 'new_role'=>'editor']);
        $this->artisan('gef:cms-staff', ['email'=>$actor->email,'role'=>'publisher','--database'=>'wrong','--confirm'=>true])->assertExitCode(1);
        $this->assertDatabaseHas('cms_staff_access', ['user_id'=>$actor->id, 'role'=>'editor']);
        $this->artisan('gef:cms-staff', ['email'=>$actor->email, '--revoke'=>true, '--database'=>'gef_platform_test', '--confirm'=>true])->assertExitCode(0);
        $this->assertDatabaseMissing('cms_staff_access', ['user_id'=>$actor->id]);
        $this->assertDatabaseHas('cms_staff_access_events', ['user_id'=>$actor->id, 'action'=>'revoked']);
    }
}
