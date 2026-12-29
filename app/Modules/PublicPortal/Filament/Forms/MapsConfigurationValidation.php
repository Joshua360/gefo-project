<?php
namespace App\Modules\PublicPortal\Filament\Forms;
use Illuminate\Validation\ValidationException;
trait MapsConfigurationValidation
{
    private function configurationValidation(ValidationException $error,string $fallback): ValidationException
    {
        $messages=[];
        foreach ($error->errors() as $field=>$errors) {
            // Repeater UI keys may be UUIDs; server-side array indexes do not match them.
            if ($field==='revision') $field=$fallback;
            if ($fallback==='items' && (str_starts_with($field,'items.') || in_array($field,['label','target','external_url','page_slug','enabled','new_tab'],true))) $field='items';
            $key='data.'.$field;
            $messages[$key]=array_merge($messages[$key] ?? [],$errors);
        }
        return ValidationException::withMessages($messages);
    }
}
