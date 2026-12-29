<?php

namespace App\Modules\PublicPortal\Filament\Forms;

/** Summarize a saved GEF section in the collapsed Filament block list. */
final class CmsBlockLabels
{
    public static function display(string $typeLabel, ?array $state): string
    {
        if ($state === null) {
            return $typeLabel; // The "Add a GEF section" picker must show the original type name.
        }

        $heading = null;
        foreach (['heading', 'quote', 'eyebrow'] as $field) {
            if (isset($state[$field]) && is_string($state[$field])) {
                $value = trim(strip_tags($state[$field]));
                if ($value !== '') {
                    $heading = preg_replace('/\s+/u', ' ', $value) ?: $value;
                    break;
                }
            }
        }

        if ($heading !== null) {
            $characters = preg_split('//u', $heading, -1, PREG_SPLIT_NO_EMPTY);
            if (is_array($characters) && count($characters) > 56) {
                $heading = implode('', array_slice($characters, 0, 56)).'...';
            }
        }

        $label = $heading !== null ? $typeLabel.' - '.$heading : $typeLabel;

        return ($state['visible'] ?? true) === false ? 'Hidden - '.$label : $label;
    }
}
