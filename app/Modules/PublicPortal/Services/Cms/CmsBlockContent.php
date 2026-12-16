<?php
namespace App\Modules\PublicPortal\Services\Cms;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Version 1 block schema: closed types, validated data, no arbitrary templates, URLs or uploads. */
final class CmsBlockContent
{
    public const IMAGES = ['landscape' => 'Landscape', 'forest' => 'Forest', 'climate' => 'Climate', 'waters' => 'Water resources', 'land' => 'Land restoration', 'community' => 'Community', 'circular' => 'Circular economy',
        'photo-home' => 'Photo: homepage banner', 'photo-climate-action' => 'Photo: climate action',
        'photo-climate-action-2' => 'Photo: climate awareness', 'photo-knowledge' => 'Photo: environmental knowledge',
        'photo-land' => 'Photo: land restoration', 'photo-portfolio' => 'Photo: portfolio',
        'photo-solar' => 'Photo: solar energy', 'photo-stories' => 'Photo: stories and landscapes',
        'photo-sustainability' => 'Photo: sustainability', 'photo-water' => 'Photo: water management',
    ];
    public const TARGETS = ['home' => 'Homepage', 'projects' => 'Project directory', 'cycles' => 'GEF cycles', 'documents' => 'Documents', 'news' => 'News', 'contact' => 'Contact'];
    public const TYPES = ['hero', 'text', 'image_text', 'featured_projects', 'cta'];

    public static function imageUrl(string $key): ?string
    {
        return isset(self::IMAGES[$key]) ? \App\Shared\BrandAssets::image($key) : null;
    }
    public static function targetUrl(string $key): ?string
    {
        return isset(self::TARGETS[$key]) ? url($key === 'home' ? '/portal' : '/portal/'.$key) : null;
    }
    public static function validate(mixed $blocks): array
    {
        if (!is_array($blocks) || !array_is_list($blocks) || count($blocks) > 20) {
            throw ValidationException::withMessages(['content_blocks' => 'Use an ordered list of at most 20 sections.']);
        }
        $result = [];
        foreach ($blocks as $index => $block) {
            if (!is_array($block) || !in_array($block['type'] ?? null, self::TYPES, true) || !is_array($block['data'] ?? null)) {
                throw ValidationException::withMessages(['content_blocks' => 'Section '.($index+1).' has an unsupported type or data.']);
            }
            $type = $block['type'];
            $rules = ['heading' => ['required', 'string', 'max:200'], 'visible' => ['required', 'boolean']];
            if (in_array($type, ['hero','text','image_text','cta'], true)) $rules['body'] = ['required', 'string', 'max:10000'];
            if (in_array($type, ['hero','image_text'], true)) {
                $rules['image_key'] = ['required', Rule::in(array_keys(self::IMAGES))];
                $rules['media_asset_id'] = ['nullable', 'integer', 'exists:cms_media_assets,id'];
                $rules['image_alt'] = ['required','string','max:200'];
            }
            if (in_array($type, ['hero','cta'], true)) {
                $rules['cta_label'] = ['required','string','max:80'];
                $rules['cta_target'] = ['required', Rule::in(array_keys(self::TARGETS))];
            }
            if ($type === 'featured_projects') $rules['limit'] = ['required','integer','between:1,6'];
            $data = array_intersect_key($block['data'], $rules);
            foreach (['heading', 'body', 'image_alt', 'cta_label'] as $field) {
                if (is_string($data[$field] ?? null)) $data[$field] = trim($data[$field]);
            }
            try {
                $data = Validator::make($data, $rules)->validate();
                if ($type === 'text') $data['body'] = CmsBody::validateHtml($data['body']);
            } catch (ValidationException $e) {
                throw ValidationException::withMessages(['content_blocks' => 'Section '.($index+1).': '.implode(' ', $e->validator->errors()->all())]);
            }
            $data['visible'] = (bool) $data['visible'];
            if (isset($data['limit'])) $data['limit'] = (int) $data['limit'];
            $result[] = ['type' => $type, 'data' => $data];
        }
        return $result;
    }
}
