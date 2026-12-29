<?php

namespace Tests\Feature\PublicPortal;

use App\Models\User;
use App\Modules\PublicPortal\Models\Cms\CmsMediaAsset;
use App\Modules\PublicPortal\Services\Cms\BulkEditorialMediaUploader;
use App\Modules\PublicPortal\Services\Cms\DraftContentService;
use App\Modules\PublicPortal\Services\Cms\EditorialImageFormat;
use App\Modules\PublicPortal\Services\Cms\EditorialMediaLibrary;
use App\Modules\PublicPortal\Services\Cms\EditorialMediaMetadata;
use App\Modules\PublicPortal\Services\Cms\LocalPublicationService;
use App\Modules\PublicPortal\Services\Cms\PublishedPortalContent;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

final class CmsMediaMetadataPhase6Test extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $db = DB::connection();
        if (! app()->environment('testing') || config('database.default') !== 'pgsql'
            || $db->getDriverName() !== 'pgsql'
            || ! in_array($db->getConfig('host'), ['127.0.0.1', 'localhost', '::1'], true)
            || $db->selectOne('SELECT current_database() AS name')->name !== 'gef_platform_test') {
            throw new RuntimeException('Phase 6 tests require disposable local PostgreSQL gef_platform_test.');
        }
        if (! EditorialImageFormat::codecsAvailable()) {
            throw new RuntimeException('PHP GD with JPEG, PNG and WebP is required.');
        }
    }

    private function actor(bool $admin = true): User
    {
        config(['gef_demo_auth.cms_admin_emails' => ['media-editor@example.test'],
            'cache.default' => 'array', 'session.driver' => 'array']);
        return User::query()->create([
            'name' => 'Media revision user',
            'email' => $admin ? 'media-editor@example.test' : 'media-reader@example.test',
            'password' => Hash::make('Local-test-password!'),
        ]);
    }

    private function import(User $admin): CmsMediaAsset
    {
        Storage::fake(EditorialMediaLibrary::DISK);
        $result = app(BulkEditorialMediaUploader::class)->upload($admin, [
            'images' => [UploadedFile::fake()->image('forest-restoration.png', 80, 60)],
        ]);
        $this->assertSame(1, $result['uploaded']);
        return CmsMediaAsset::query()->sole();
    }

    private function correction(): array
    {
        return [
            'title' => 'Forest restoration in action',
            'alt_text' => 'Workers planting seedlings on a reforested hillside',
            'credit' => 'GEF media team',
        ];
    }

    public function test_bulk_upload_descriptions_can_be_reviewed_without_changing_the_image_or_original_record(): void
    {
        $user = $this->actor();
        $asset = $this->import($user);
        $metadata = app(EditorialMediaMetadata::class);
        $before = $metadata->current($asset);
        $this->assertTrue($metadata->isReady($asset) === false);
        $originalHash = $asset->sha256;
        $originalFile = Storage::disk(EditorialMediaLibrary::DISK)->get($asset->storage_path);

        $revision = $metadata->revise($user, $asset, 0, $this->correction());
        $this->assertSame(1, $revision->revision_number);
        $this->assertSame($user->getKey(), $revision->created_by);
        $fresh = $asset->fresh('latestMetadata');
        $this->assertTrue($metadata->isReady($fresh));
        $this->assertSame($this->correction()['alt_text'], $metadata->current($fresh)['alt_text']);
        $this->assertSame(1, $metadata->current($fresh)['expected_revision']);
        $this->assertSame($before['alt_text'], $fresh->alt_text);
        $this->assertSame($originalHash, $fresh->sha256);
        $this->assertSame($originalFile, Storage::disk(EditorialMediaLibrary::DISK)->get($fresh->storage_path));
        $this->assertDatabaseCount('cms_media_metadata_revisions', 1);
    }

    public function test_stale_metadata_edit_is_rejected_and_does_not_create_another_revision(): void
    {
        $user = $this->actor();
        $asset = $this->import($user);
        $metadata = app(EditorialMediaMetadata::class);
        $metadata->revise($user, $asset, 0, $this->correction());
        try {
            $metadata->revise($user, $asset, 0, ['title' => 'Stale', 'alt_text' => 'This is an outdated description']);
            $this->fail('Stale edit was accepted.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('expected_revision', $error->errors());
        }
        $this->assertDatabaseCount('cms_media_metadata_revisions', 1);
    }

    public function test_provisional_or_empty_descriptions_cannot_be_saved_as_reviewed(): void
    {
        $user = $this->actor();
        $asset = $this->import($user);
        foreach (['[REVIEW REQUIRED] filename', ' ', ''] as $text) {
            try {
                app(EditorialMediaMetadata::class)->revise($user, $asset, 0,
                    ['title' => 'Test', 'alt_text' => $text]);
                $this->fail('Unreviewed description accepted.');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('alt_text', $error->errors());
            }
        }
        $this->assertDatabaseCount('cms_media_metadata_revisions', 0);
    }

    public function test_unprivileged_user_cannot_correct_image_metadata(): void
    {
        $user = $this->actor();
        $asset = $this->import($user);
        $guest = $this->actor(false);
        $this->expectException(AuthorizationException::class);
        app(EditorialMediaMetadata::class)->revise($guest, $asset, 0, $this->correction());
    }

    public function test_article_cannot_publish_provisional_description_and_new_draft_snapshots_correction(): void
    {
        $user = $this->actor();
        $asset = $this->import($user);
        $draft = app(DraftContentService::class);
        $fields = [
            'title' => 'Community restoration update',
            'body' => 'A short editorial story about land restoration.',
            'body_format' => 'plain',
            'media_asset_id' => $asset->getKey(),
        ];
        $article = $draft->createArticle($user, 'community-restoration-new', $fields);
        $first = $article->latestRevision;
        $this->assertStringStartsWith('[REVIEW REQUIRED]', $first->media_image_alt);
        try {
            app(LocalPublicationService::class)->release($user, 'article', $article->getKey(), $first->getKey(), 0);
            $this->fail('Unreviewed article was published.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('release', $error->errors());
        }

        app(EditorialMediaMetadata::class)->revise($user, $asset, 0, $this->correction());
        try {
            app(LocalPublicationService::class)->release($user, 'article', $article->getKey(), $first->getKey(), 0);
            $this->fail('Old article draft was published without refreshing its image description.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('release', $error->errors());
        }

        $second = $draft->reviseArticle($user, $article, 1, $fields);
        $this->assertSame($this->correction()['alt_text'], $second->media_image_alt);
        $this->assertStringStartsWith('[REVIEW REQUIRED]', $first->fresh()->media_image_alt);
        app(LocalPublicationService::class)->release($user, 'article', $article->getKey(), $second->getKey(), 0);
        $this->assertSame($second->getKey(), $article->fresh()->published_revision_id);
    }

    public function test_page_can_publish_provisional_media_with_a_non_blocking_review_warning(): void
    {
        $user = $this->actor();
        $asset = $this->import($user);
        $page = app(DraftContentService::class)->createPage($user, 'forest-picture-page', [
            'title' => 'Forest picture',
            'body' => '',
            'content_blocks' => [[
                'type' => 'image',
                'data' => [
                    'heading' => 'Restoration project', 'visible' => true,
                    'image_key' => 'landscape', 'media_asset_id' => $asset->getKey(),
                    'image_alt' => '',
                ],
            ]],
        ]);
        $review = app(\App\Modules\PublicPortal\Services\Cms\CmsPageEditorialReview::class)
            ->inspect($page, $page->latestRevision);
        $this->assertTrue($review['ready'], implode(' ', $review['blockers']));
        $this->assertNotEmpty($review['warnings']);

        app(LocalPublicationService::class)->release($user, 'page', $page->getKey(), $page->latestRevision->getKey(), 0);
        $this->assertNotNull($page->fresh()->published_revision_id);
        $this->get('/portal/pages/forest-picture-page')
            ->assertOk()->assertSee('Restoration project')->assertDontSee('[REVIEW REQUIRED]');

        // Reviewing the image later remains possible and does not retroactively
        // modify the immutable page revision or require a fresh publication.
        app(EditorialMediaMetadata::class)->revise($user, $asset, 0, $this->correction());
        $this->assertNotNull($page->fresh()->published_revision_id);
    }

    public function test_a_later_media_correction_does_not_change_published_article_alt_snapshot(): void
    {
        $user = $this->actor();
        $asset = $this->import($user);
        $metadata = app(EditorialMediaMetadata::class);
        $metadata->revise($user, $asset, 0, $this->correction());
        $article = app(DraftContentService::class)->createArticle($user, 'media-snapshot-test', [
            'title' => 'Snapshot test', 'body' => 'This is a published local article.',
            'body_format' => 'plain', 'media_asset_id' => $asset->getKey(),
        ]);
        app(LocalPublicationService::class)->release($user, 'article', $article->getKey(), $article->latestRevision->getKey(), 0);
        $before = app(PublishedPortalContent::class)->articles();
        $this->assertSame($this->correction()['alt_text'], $before[0]['image_alt']);

        $metadata->revise($user, $asset->fresh(), 1, [
            'title' => 'Forest restoration in action',
            'alt_text' => 'A different description saved for future article revisions',
            'credit' => 'GEF media team',
        ]);
        $after = app(PublishedPortalContent::class)->articles();
        $this->assertSame($before[0]['image_alt'], $after[0]['image_alt']);
    }

}
