<?php

namespace Tests\Feature\PublicPortal;

use App\Models\User;
use App\Modules\PublicPortal\Models\Cms\CmsMediaAsset;
use App\Modules\PublicPortal\Services\Cms\CmsBlockContent;
use App\Modules\PublicPortal\Services\Cms\DraftContentService;
use App\Modules\PublicPortal\Services\Cms\EditorialMediaLibrary;
use App\Modules\PublicPortal\Services\Cms\LocalPublicationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

/** Local-only regression checks for the reusable, design-controlled CMS block library. */
final class CmsBlockLibraryPhase5Test extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $connection = DB::connection();
        if (! app()->environment('testing') || $connection->getDriverName() !== 'pgsql'
            || ! in_array($connection->getConfig('host'), ['localhost', '127.0.0.1', '::1'], true)
            || $connection->selectOne('SELECT current_database() AS name')->name !== 'gef_platform_test') {
            throw new RuntimeException('Phase 5 CMS tests require disposable local PostgreSQL gef_platform_test. Database reset refused.');
        }
    }

    private function editor(): User
    {
        config([
            'gef_demo_auth.cms_admin_emails' => ['cms-block-editor@example.test'],
            'cache.default' => 'array',
            'session.driver' => 'array',
        ]);

        return User::query()->create([
            'name' => 'CMS block editor',
            'email' => 'cms-block-editor@example.test',
            'password' => Hash::make('Local-Strong-Testing-Password!'),
        ]);
    }

    private function publish(User $editor, $page): void
    {
        $page = $page->fresh();
        app(LocalPublicationService::class)->release(
            $editor,
            'page',
            $page->getKey(),
            $page->latestRevision->getKey(),
            (int) $page->published_revision_id,
        );
    }

    private function exampleBlocks(): array
    {
        return [
            ['type' => 'hero_text', 'data' => [
                'eyebrow' => 'GEF FIELD NOTES', 'heading' => 'A story without a hero image',
                'body' => 'A text-only headline with an approved GEF layout.',
                'cta_label' => 'About the platform', 'cta_target' => 'about', 'visible' => true,
            ]],
            ['type' => 'image', 'data' => [
                'heading' => 'Landscape photograph', 'image_key' => 'photo-land',
                'image_alt' => 'Illustrative land restoration image',
                'caption' => 'Photo from the GEF design library', 'credit' => 'Illustrative imagery',
                'visible' => true,
            ]],
            ['type' => 'quote', 'data' => [
                'heading' => 'People and the environment',
                'quote' => 'The story of conservation belongs to everyone.',
                'attribution' => 'GEF portal editorial example', 'visible' => true,
            ]],
            ['type' => 'text_columns', 'data' => [
                'heading' => 'Two related themes',
                'left_heading' => 'Landscapes', 'left_body' => 'Restoration and biodiversity.',
                'right_heading' => 'Communities', 'right_body' => 'Partnership and inclusion.',
                'visible' => true,
            ]],
            ['type' => 'feature_grid', 'data' => [
                'heading' => 'Three approved feature cards',
                'card1_title' => 'Biodiversity', 'card1_body' => 'Protect nature.',
                'card2_title' => 'Climate', 'card2_body' => 'Support resilience.',
                'card3_title' => 'Water', 'card3_body' => 'Improve water stewardship.',
                'visible' => true,
            ]],
        ];
    }

    public function test_new_reusable_sections_render_in_editor_order_only_after_publication(): void
    {
        $editor = $this->editor();
        $blocks = $this->exampleBlocks();
        $page = app(DraftContentService::class)->createPage($editor, 'field-notes', [
            'title' => 'Field Notes', 'body' => '', 'content_blocks' => $blocks,
        ]);

        $this->assertSame(array_column($blocks, 'type'), array_column($page->latestRevision->content_blocks, 'type'));
        $this->get('/portal/pages/field-notes')->assertNotFound();
        $preview = route('gef.cms.pages.full-preview', ['page' => $page->getKey()]);
        $this->get($preview)->assertRedirect(route('login'));
        $this->actingAs($editor, 'web')->get($preview)->assertOk()
            ->assertSee('PRIVATE DRAFT PREVIEW')
            ->assertSee('A story without a hero image')
            ->assertSee('Landscape photograph')
            ->assertSee('Three approved feature cards');

        $this->publish($editor, $page);
        $response = $this->get('/portal/pages/field-notes')->assertOk()
            ->assertSee('A story without a hero image')->assertSee('Photo from the GEF design library')
            ->assertSee('The story of conservation belongs to everyone.')
            ->assertSee('Two related themes')->assertSee('Three approved feature cards');
        $html = $response->getContent();
        $this->assertLessThan(strpos($html, 'Landscape photograph'), strpos($html, 'A story without a hero image'));
        $this->assertLessThan(strpos($html, 'Two related themes'), strpos($html, 'The story of conservation belongs to everyone.'));
    }

    public function test_reordering_new_blocks_remains_a_private_draft_until_released(): void
    {
        $editor = $this->editor();
        $page = app(DraftContentService::class)->createPage($editor, 'stories', [
            'title' => 'Stories', 'body' => '', 'content_blocks' => $this->exampleBlocks(),
        ]);
        $this->publish($editor, $page);
        $blocks = $page->latestRevision->content_blocks;
        $blocks[0]['data']['heading'] = 'Unpublished new hero';
        $blocks = [$blocks[4], $blocks[0], ...array_slice($blocks, 1, 3)];
        app(DraftContentService::class)->revisePage($editor, $page, 1, [
            'title' => 'Stories', 'body' => '', 'content_blocks' => $blocks,
        ]);
        $this->get('/portal/pages/stories')->assertOk()
            ->assertDontSee('Unpublished new hero');
        $this->actingAs($editor, 'web')->get(route('gef.cms.pages.full-preview', ['page' => $page->getKey()]))
            ->assertOk()->assertSee('Unpublished new hero');
        $this->publish($editor, $page);
        $response = $this->get('/portal/pages/stories')->assertOk()->assertSee('Unpublished new hero');
        $this->assertLessThan(
            strpos($response->getContent(), 'Unpublished new hero'),
            strpos($response->getContent(), 'Three approved feature cards'),
        );
    }

    public function test_hero_buttons_reject_unapproved_destinations(): void
    {
        $block = $this->exampleBlocks()[0];
        $block['data']['cta_target'] = 'https://untrusted.example.test';
        $this->expectException(ValidationException::class);
        CmsBlockContent::validate([$block], 'field-notes');
    }

    public function test_hero_buttons_must_supply_both_text_and_destination(): void
    {
        $block = $this->exampleBlocks()[0];
        unset($block['data']['cta_target']);
        $this->expectException(ValidationException::class);
        CmsBlockContent::validate([$block], 'field-notes');
    }

    public function test_image_requires_accessible_alt_text(): void
    {
        $block = $this->exampleBlocks()[1];
        $block['data']['image_alt'] = '';
        $this->expectException(ValidationException::class);
        CmsBlockContent::validate([$block], 'field-notes');
    }

    public function test_editor_text_is_escaped_in_new_block_templates(): void
    {
        $editor = $this->editor();
        $block = $this->exampleBlocks()[2];
        $block['data']['quote'] = '<script>alert(123)</script> · safe text';
        $page = app(DraftContentService::class)->createPage($editor, 'safe-quote', [
            'title' => 'Safe quotation', 'body' => '', 'content_blocks' => [$block],
        ]);
        $this->publish($editor, $page);
        $this->get('/portal/pages/safe-quote')->assertOk()
            ->assertDontSee('<script>alert(123)</script>', false)
            ->assertSee('&lt;script&gt;alert(123)&lt;/script&gt;', false);
    }

    public function test_standalone_image_is_private_until_its_revision_is_published(): void
    {
        $editor = $this->editor();
        Storage::fake(EditorialMediaLibrary::DISK);
        $asset = new CmsMediaAsset;
        $asset->forceFill([
            'title' => 'Approved landscape photo', 'alt_text' => 'Landscape photograph',
            'storage_path' => str_repeat('b', 32).'.png', 'mime_type' => 'image/png',
            'size_bytes' => 8, 'width' => 2, 'height' => 2,
            'sha256' => str_repeat('b', 64), 'uploaded_by' => $editor->getKey(), 'created_at' => now(),
        ])->saveOrFail();
        Storage::disk(EditorialMediaLibrary::DISK)->put($asset->storage_path, 'testbytes');
        $imageBlock = $this->exampleBlocks()[1];
        $imageBlock['data']['media_asset_id'] = $asset->getKey();
        $page = app(DraftContentService::class)->createPage($editor, 'media-example', [
            'title' => 'Media example', 'body' => '', 'content_blocks' => [$imageBlock],
        ]);
        $url = route('gef.portal.media.show', ['asset' => $asset->getKey()]);
        $this->get($url)->assertNotFound();
        $this->publish($editor, $page);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
    }
}
