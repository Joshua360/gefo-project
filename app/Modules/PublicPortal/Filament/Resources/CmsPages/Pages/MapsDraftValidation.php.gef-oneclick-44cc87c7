<?php
namespace App\Modules\PublicPortal\Filament\Resources\CmsPages\Pages;

use Illuminate\Validation\ValidationException;

trait MapsDraftValidation
{
    // Service validation keys are independent of the Filament form's data state path.
    private function formValidation(ValidationException $error): ValidationException
    {
        $messages = [];
        foreach ($error->errors() as $key => $errors) {
            $field = match ($key) {
                'slug', 'title', 'summary', 'body', 'content_blocks' => $key,
                'release' => 'content_blocks',
                default => 'body',
            };
            $path = 'data.'.$field;
            $messages[$path] = array_merge($messages[$path] ?? [], $errors);
        }
        return ValidationException::withMessages($messages);
    }
}
