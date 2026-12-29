<?php

namespace App\Modules\PublicPortal\Services\Cms;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** A closed catalogue: editors choose approved components, never arbitrary markup or templates. */
final class CmsBlockContent
{
    public const IMAGES = ['landscape' => 'Landscape', 'forest' => 'Forest', 'climate' => 'Climate', 'waters' => 'Water resources', 'land' => 'Land restoration', 'community' => 'Community', 'circular' => 'Circular economy',
        'photo-home' => 'Photo: homepage banner', 'photo-climate-action' => 'Photo: climate action',
        'photo-climate-action-2' => 'Photo: climate awareness', 'photo-knowledge' => 'Photo: environmental knowledge',
        'photo-land' => 'Photo: land restoration', 'photo-portfolio' => 'Photo: portfolio',
        'photo-solar' => 'Photo: solar energy', 'photo-stories' => 'Photo: stories and landscapes',
        'photo-sustainability' => 'Photo: sustainability', 'photo-water' => 'Photo: water management',
    ];
    public const TARGETS = ['home' => 'Homepage', 'about' => 'About', 'projects' => 'Project directory', 'cycles' => 'GEF cycles', 'documents' => 'Documents', 'news' => 'News', 'contact' => 'Contact', 'help' => 'Help', 'gallery' => 'Gallery', 'community' => 'Community'];
    public const TYPES = [
        'hero', 'text', 'image_text', 'featured_projects', 'cta', 'youtube', 'social_links',
        'hero_text', 'image', 'quote', 'text_columns', 'feature_grid',
        'home_hero', 'home_stats', 'home_focus_areas', 'home_projects',
        'home_cycles', 'home_news', 'home_resources',
        ...PortalPageTemplates::TYPES,
    ];

    public static function imageUrl(string $key): ?string
    {
        return isset(self::IMAGES[$key]) ? \App\Shared\BrandAssets::image($key) : null;
    }

    public static function targetUrl(string $key): ?string
    {
        return isset(self::TARGETS[$key]) ? url($key === 'home' ? '/portal' : '/portal/'.$key) : null;
    }

    /** Accept a YouTube link, never an arbitrary embed or script. */
    public static function youtubeEmbedUrl(string $url): ?string
    {
        $parts = parse_url($url);
        if ($parts === false || ($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            return null;
        }
        $host = strtolower($parts['host'] ?? '');
        $path = $parts['path'] ?? '';
        $id = null;
        if ($host === 'youtu.be' && preg_match('~^/([A-Za-z0-9_-]{11})/?$~', $path, $match)) {
            $id = $match[1];
        } elseif (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com'], true)) {
            if ($path === '/watch') {
                parse_str($parts['query'] ?? '', $query);
                $id = $query['v'] ?? null;
            } elseif (preg_match('~^/(?:embed|shorts)/([A-Za-z0-9_-]{11})/?$~', $path, $match)) {
                $id = $match[1];
            }
        }
        return is_string($id) && preg_match('/\A[A-Za-z0-9_-]{11}\z/', $id)
            ? 'https://www.youtube-nocookie.com/embed/'.$id : null;
    }

    public static function validate(mixed $blocks, string $slug = ''): array
    {
        if (!is_array($blocks) || !array_is_list($blocks) || count($blocks) > 20) {
            throw ValidationException::withMessages(['content_blocks' => 'Use an ordered list of at most 20 sections.']);
        }
        $result = [];
        foreach ($blocks as $index => $block) {
            if (!is_array($block) || !in_array($block['type'] ?? null, self::TYPES, true) || !is_array($block['data'] ?? null)) {
                throw ValidationException::withMessages(['content_blocks' => 'Section '.($index + 1).' has an unsupported type or data.']);
            }
            $type = $block['type'];
            if (in_array($type, HomePageTemplate::TYPES, true) && $slug !== 'home') {
                throw ValidationException::withMessages(['content_blocks' => 'Homepage sections can only be used on the Home page.']);
            }
            if (in_array($type, PortalPageTemplates::TYPES, true) && $type !== 'portal_notice'
                && !in_array($type, array_column(PortalPageTemplates::defaults($slug), 'type'), true)) {
                throw ValidationException::withMessages(['content_blocks' => 'This section is not available on the selected page template.']);
            }
            $rules = [
                'heading' => ['required', 'string', 'max:200'],
                'visible' => ['required', 'boolean'],
            ];
            // New homepage sections have individually styled fields. Dynamic values are not stored by editors.
            if (in_array($type, ['hero', 'text', 'image_text', 'cta'], true)) {
                $rules['body'] = ['required', 'string', 'max:10000'];
            }
            if (in_array($type, ['hero', 'image_text'], true)) {
                $rules += self::imageRules();
            }
            if (in_array($type, ['hero', 'cta'], true)) {
                $rules += self::buttonRules();
            }
            if ($type === 'featured_projects') {
                $rules['limit'] = ['required', 'integer', 'between:1,6'];
            }
            if ($type === 'youtube') {
                $rules['youtube_url'] = ['required', 'string', 'max:500'];
            }
            if ($type === 'hero_text') {
                $rules['eyebrow'] = ['nullable', 'string', 'max:200'];
                $rules['body'] = ['required', 'string', 'max:10000'];
                $rules['cta_label'] = ['nullable', 'string', 'max:80'];
                $rules['cta_target'] = ['nullable', Rule::in(array_keys(self::TARGETS))];
            }
            if ($type === 'image') {
                $rules += self::imageRules();
                $rules['caption'] = ['nullable', 'string', 'max:500'];
                $rules['credit'] = ['nullable', 'string', 'max:200'];
            }
            if ($type === 'quote') {
                $rules['quote'] = ['required', 'string', 'max:1200'];
                $rules['attribution'] = ['nullable', 'string', 'max:200'];
            }
            if ($type === 'text_columns') {
                $rules['left_heading'] = ['required', 'string', 'max:200'];
                $rules['left_body'] = ['required', 'string', 'max:5000'];
                $rules['right_heading'] = ['required', 'string', 'max:200'];
                $rules['right_body'] = ['required', 'string', 'max:5000'];
            }
            if ($type === 'feature_grid') {
                foreach (range(1, 3) as $number) {
                    $rules['card'.$number.'_title'] = ['required', 'string', 'max:200'];
                    $rules['card'.$number.'_body'] = ['required', 'string', 'max:1000'];
                }
            }
            if ($type === 'home_hero') {
                $rules = array_merge($rules, self::textRules(['eyebrow', 'heading_line', 'heading_highlight', 'body']), self::imageRules(), self::buttonRules(), [
                    'secondary_label' => ['nullable', 'string', 'max:80'],
                    'secondary_target' => ['nullable', Rule::in(array_keys(self::TARGETS))],
                    'note' => ['nullable', 'string', 'max:200'],
                ]);
            }
            if ($type === 'home_stats') {
                $rules = array_merge($rules, self::textRules(['eyebrow', 'note', 'projects_label', 'cycles_label', 'grant_label', 'cofinance_label']));
            }
            if (in_array($type, ['home_focus_areas', 'home_projects', 'home_news'], true)) {
                $rules = array_merge($rules, self::textRules(['eyebrow', 'body', 'link_label']));
            }
            if (in_array($type, ['home_projects', 'home_news'], true)) {
                $rules['limit'] = ['required', 'integer', 'between:1,6'];
            }
            if ($type === 'home_cycles') {
                $rules = array_merge($rules, self::textRules(['eyebrow', 'body']), self::imageRules(), [
                    'cta_label' => ['required', 'string', 'max:80'],
                ]);
            }
            if ($type === 'home_resources') {
                $rules = array_merge($rules, self::textRules(['eyebrow', 'body', 'primary_label', 'secondary_label']));
            }
            if ($type === 'portal_intro') {
                $rules = array_merge($rules, self::textRules(['eyebrow', 'body']), self::imageRules(), [
                    'cta_label' => ['nullable', 'string', 'max:80'],
                    'cta_target' => ['nullable', Rule::in(array_keys(self::TARGETS))],
                ]);
            }
            if ($type === 'portal_feature_cards') {
                $rules['eyebrow'] = ['required', 'string', 'max:200'];
                foreach (range(1, 3) as $number) {
                    $rules['card'.$number.'_title'] = ['required', 'string', 'max:200'];
                    $rules['card'.$number.'_body'] = ['required', 'string', 'max:10000'];
                }
            }
            if ($type === 'portal_notice') {
                $rules['body'] = ['required', 'string', 'max:10000'];
                $rules['badge'] = ['nullable', 'string', 'max:200'];
                $rules['cta_label'] = ['nullable', 'string', 'max:80'];
                $rules['cta_target'] = ['nullable', Rule::in(array_keys(self::TARGETS))];
            }
            if (in_array($type, ['portal_project_directory', 'portal_gallery', 'portal_community_preview', 'portal_contact_details', 'portal_enquiry_preview'], true)) {
                $rules['body'] = ['required', 'string', 'max:10000'];
            }
            if ($type === 'portal_community_preview') {
                $rules['secondary_heading'] = ['required', 'string', 'max:200'];
                $rules['secondary_body'] = ['required', 'string', 'max:10000'];
            }
            $data = array_intersect_key($block['data'], $rules);
            foreach ($data as $field => $value) {
                if (is_string($value)) {
                    $data[$field] = trim($value);
                }
            }
            try {
                $data = Validator::make($data, $rules)->validate();
                if ($type === 'text') {
                    $data['body'] = CmsBody::validateHtml($data['body']);
                }
                if ($type === 'youtube' && self::youtubeEmbedUrl($data['youtube_url']) === null) {
                    throw ValidationException::withMessages(['youtube_url' => 'Enter a valid HTTPS YouTube video link.']);
                }
                if (in_array($type, ['portal_intro', 'portal_notice'], true) && (empty($data['cta_label']) !== empty($data['cta_target']))) {
                    throw ValidationException::withMessages(['cta_label' => 'A link needs both a label and a destination.']);
                }
                if ($type === 'hero_text' && (empty($data['cta_label']) !== empty($data['cta_target']))) {
                    throw ValidationException::withMessages(['cta_label' => 'A text hero button requires both a label and an approved page destination.']);
                }
                if ($type === 'home_hero' && (empty($data['secondary_label']) !== empty($data['secondary_target']))) {
                    throw ValidationException::withMessages(['secondary_label' => 'The secondary button requires both a label and a destination.']);
                }
            } catch (ValidationException $error) {
                throw ValidationException::withMessages(['content_blocks' => 'Section '.($index + 1).': '.implode(' ', $error->errors() ? array_merge(...array_values($error->errors())) : ['Invalid content.'])]);
            }
            $data['visible'] = (bool) $data['visible'];
            if (isset($data['limit'])) {
                $data['limit'] = (int) $data['limit'];
            }
            $result[] = ['type' => $type, 'data' => $data];
        }
        return $result;
    }

    private static function textRules(array $fields): array
    {
        $rules = [];
        foreach ($fields as $field) {
            $rules[$field] = ['required', 'string', 'max:'.($field === 'body' ? '10000' : '200')];
        }
        return $rules;
    }

    private static function imageRules(): array
    {
        return [
            'image_key' => ['required', Rule::in(array_keys(self::IMAGES))],
            'media_asset_id' => ['nullable', 'integer', new AvailableMediaAsset()],
            'image_alt' => ['nullable', 'string', 'max:200'],
        ];
    }

    private static function buttonRules(): array
    {
        return [
            'cta_label' => ['required', 'string', 'max:80'],
            'cta_target' => ['required', Rule::in(array_keys(self::TARGETS))],
        ];
    }
}
