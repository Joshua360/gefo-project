<?php
namespace App\Modules\PublicPortal\Filament\Forms;

use Filament\Forms\Components\RichEditor;

final class CmsRichBody
{
    public static function make(string $label): RichEditor
    {
        return RichEditor::make('body')->label($label)->required()
            ->toolbarButtons([
                ['bold', 'italic', 'underline', 'strike', 'link'],
                ['h2', 'h3'], ['blockquote', 'bulletList', 'orderedList'], ['undo', 'redo'],
            ])
            ->fileAttachments(false)
            ->getFileAttachmentUrlUsing(static fn (): ?string => null)
            ->minHeight('280px')->columnSpanFull()
            ->helperText('Save as a private draft. Use the F06 Media library for images; publishing is a separate reviewed action.');
    }
}
