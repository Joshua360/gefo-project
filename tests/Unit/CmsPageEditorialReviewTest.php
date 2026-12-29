<?php

namespace Tests\Unit;

use App\Modules\PublicPortal\Models\Cms\CmsPage;
use App\Modules\PublicPortal\Models\Cms\CmsPageRevision;
use App\Modules\PublicPortal\Services\Cms\CmsPageEditorialReview;
use App\Modules\PublicPortal\Services\Cms\HomePageTemplate;
use Tests\TestCase;

final class CmsPageEditorialReviewTest extends TestCase
{
    private function inspect(string $slug, array $fields): array
    {
        $revision = new CmsPageRevision;
        $revision->forceFill(array_merge([
            'revision_number' => 1, 'template_key' => 'standard',
            'title' => 'Example page', 'body' => '', 'summary' => 'An approved introduction',
            'content_blocks' => [],
        ], $fields));
        $page = new CmsPage;
        $page->forceFill(['slug' => $slug]);
        $page->setRelation('latestRevision', $revision);
        return app(CmsPageEditorialReview::class)->inspect($page, $revision);
    }

    public function test_the_default_homepage_template_passes_automatic_content_checks(): void
    {
        $result = $this->inspect('home', [
            'template_key' => HomePageTemplate::KEY,
            'content_blocks' => HomePageTemplate::defaults(),
        ]);
        $this->assertTrue($result['ready']);
        $this->assertSame('Checks passed', $result['label']);
        $this->assertSame(7, $result['visible_sections']);
        $this->assertSame([], $result['blockers']);
    }

    public function test_empty_and_hidden_only_pages_are_blocked(): void
    {
        $empty = $this->inspect('a-custom-page', ['summary' => '']);
        $this->assertFalse($empty['ready']);
        $this->assertNotEmpty($empty['warnings']);
        $this->assertStringContainsString('visible content section', implode(' ', $empty['blockers']));

        $hidden = $this->inspect('a-custom-page', ['content_blocks' => [
            ['type' => 'quote', 'data' => ['heading' => 'Hidden quote', 'visible' => false, 'quote' => 'Example']],
        ]]);
        $this->assertFalse($hidden['ready']);
        $this->assertSame(0, $hidden['visible_sections']);
    }

    public function test_image_accessibility_and_video_links_require_corrections(): void
    {
        $result = $this->inspect('a-custom-page', ['content_blocks' => [
            ['type' => 'image', 'data' => ['heading' => 'Featured photo', 'image_alt' => '', 'visible' => true]],
            ['type' => 'youtube', 'data' => ['heading' => 'Video', 'youtube_url' => 'http://example.org/unsafe', 'visible' => true]],
        ]]);
        $this->assertFalse($result['ready']);
        $this->assertStringContainsString('alternative text', implode(' ', $result['blockers']));
        $this->assertStringContainsString('YouTube', implode(' ', $result['blockers']));
    }

    public function test_legacy_published_compatible_layout_is_not_forcibly_upgraded(): void
    {
        $result = $this->inspect('about', [
            'body' => 'Previously published text', 'template_key' => 'standard',
        ]);
        $this->assertTrue($result['ready']);
        $this->assertSame('Review recommended', $result['label']);
        $this->assertStringContainsString('legacy layout', implode(' ', $result['warnings']));
    }
}
