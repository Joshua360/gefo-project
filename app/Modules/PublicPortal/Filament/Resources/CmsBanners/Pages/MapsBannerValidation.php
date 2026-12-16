<?php
namespace App\Modules\PublicPortal\Filament\Resources\CmsBanners\Pages;
use Illuminate\Validation\ValidationException;
trait MapsBannerValidation
{
    private function formValidation(ValidationException $error): ValidationException
    {
        $messages = [];
        foreach ($error->errors() as $key => $errors) {
            $field = $key === 'revision' ? 'title' : $key;
            $messages['data.'.$field] = array_merge($messages['data.'.$field] ?? [], $errors);
        }
        return ValidationException::withMessages($messages);
    }
}
