<?php

namespace App\Modules\PublicPortal\Services\Cms;

use App\Modules\PublicPortal\Models\Cms\CmsMediaAsset;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Reject media removed from the active library even when its audit record still exists. */
final class AvailableMediaAsset implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ((! is_int($value) && ! is_string($value))
            || ! preg_match('/\A[1-9][0-9]*\z/', (string) $value)
            || ! CmsMediaAsset::query()->inLibrary()->whereKey($value)->exists()) {
            $fail('Choose an image that is currently available in the media library.');
        }
    }
}
