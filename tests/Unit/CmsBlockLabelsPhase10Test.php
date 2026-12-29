<?php

namespace Tests\Unit;

use App\Modules\PublicPortal\Filament\Forms\CmsBlockLabels;
use PHPUnit\Framework\TestCase;

final class CmsBlockLabelsPhase10Test extends TestCase
{
    public function test_block_picker_still_uses_the_predefined_gef_label(): void
    {
        self::assertSame('Generic - Text-only hero', CmsBlockLabels::display('Generic - Text-only hero', null));
    }

    public function test_collapsed_section_shows_a_sanitized_heading(): void
    {
        self::assertSame('Home - Image hero - Restore the landscape', CmsBlockLabels::display(
            'Home - Image hero', ['heading' => "  Restore  the\nlandscape "]
        ));
    }

    public function test_hidden_section_is_easy_to_identify(): void
    {
        self::assertSame('Hidden - Generic - Featured quotation - Preserve biodiversity', CmsBlockLabels::display(
            'Generic - Featured quotation', ['quote' => '<b>Preserve biodiversity</b>', 'visible' => false]
        ));
    }

    public function test_missing_or_non_text_heading_falls_back_safely(): void
    {
        self::assertSame('Generic - Three feature cards', CmsBlockLabels::display(
            'Generic - Three feature cards', ['heading' => ['unexpected'], 'visible' => true]
        ));
    }

    public function test_heading_length_is_bounded_for_mobile_and_collapsed_lists(): void
    {
        $label = CmsBlockLabels::display('Generic - Rich text', ['heading' => str_repeat('Environment ', 25)]);
        self::assertLessThanOrEqual(90, strlen($label));
        self::assertStringEndsWith('...', $label);
    }
}
