<?php
namespace App\Modules\PublicPortal\Services\Cms;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use App\Modules\PublicPortal\Models\Cms\CmsPage;

final class CmsSiteConfiguration
{
    public const LOCATIONS = ['header'=>'Header navigation','footer'=>'Footer navigation'];
    public const TARGETS = ['home'=>'Homepage','about'=>'About GEF','cycles'=>'GEF cycles','projects'=>'Project directory','news'=>'News','gallery'=>'Gallery','documents'=>'Documents','community'=>'Community','contact'=>'Contact','search'=>'Search','sitemap'=>'Sitemap','help'=>'Help / FAQs','page'=>'Custom website page','external'=>'External HTTPS link'];
    public const SOCIALS = ['facebook'=>'Facebook','x'=>'X','linkedin'=>'LinkedIn','youtube'=>'YouTube','instagram'=>'Instagram'];
    public const SETTING_LABELS = ['site_name'=>'Website name','tagline'=>'Tagline','contact_email'=>'Public contact email','contact_phone'=>'Public contact phone','contact_address'=>'Public contact address','footer_text'=>'Footer text','seo_title'=>'Default SEO title','seo_description'=>'Default SEO description'];

    public static function httpsUrl(mixed $value): bool
    {
        if (!is_string($value) || strlen($value)>2048 || preg_match('/[\x00-\x20\x7f\\\\]/', $value) || !filter_var($value,FILTER_VALIDATE_URL)) return false;
        $parts = parse_url($value);
        return is_array($parts) && strtolower($parts['scheme'] ?? '') === 'https' && !empty($parts['host']) && !isset($parts['user']) && !isset($parts['pass']);
    }
    public static function targetUrl(string $target, ?string $external = null): ?string
    {
        if ($target === 'external') return self::httpsUrl($external) ? $external : null;
        if ($target === 'page') return null; // Needs a published CMS page, resolved by PublishedPortalContent.
        if (!isset(self::TARGETS[$target])) return null;
        return url($target === 'home' ? '/portal' : '/portal/'.$target);
    }
    public static function menu(array $data): array
    {
        $items = $data['items'] ?? [];
        if (!is_array($items) || !array_is_list($items) || count($items)>20) throw ValidationException::withMessages(['items'=>'Use an ordered list of at most 20 links.']);
        $result = [];
        foreach ($items as $i=>$item) {
            if (!is_array($item)) throw ValidationException::withMessages(['items'=>'Invalid link at position '.($i+1).'.']);
            if (is_string($item['label'] ?? null)) $item['label'] = trim($item['label']);
            $validator = Validator::make($item, [
                'label'=>['required','string','max:100'],
                'target'=>['required',Rule::in(array_keys(self::TARGETS))],
                'external_url'=>['nullable','string','max:2048'],
                'page_slug'=>['nullable','string','max:160','regex:/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/'],
                'enabled'=>['required','boolean'],
                'new_tab'=>['required','boolean'],
            ]);
            if ($validator->fails()) throw ValidationException::withMessages(['items'=>'Link '.($i+1).': '.implode(' ', $validator->errors()->all())]);
            $v=$validator->validated();
            $external = $v['external_url'] ?? null;
            if ($v['target'] === 'external' && !self::httpsUrl($external)) throw ValidationException::withMessages(['items'=>'Link '.($i+1).': enter a valid HTTPS URL without credentials.']);
            if ($v['target'] !== 'external') $external = null;
            $pageSlug = $v['target'] === 'page' ? ($v['page_slug'] ?? null) : null;
            if ($v['target'] === 'page') {
                if (!$pageSlug || in_array($pageSlug, ['home', 'help', 'about', 'cycles', 'projects', 'news', 'gallery', 'documents', 'community', 'contact'], true)
                    || !CmsPage::query()->where('slug', $pageSlug)->exists()) {
                    throw ValidationException::withMessages(['items'=>'Link '.($i+1).': select an existing custom website page. It can be published later.']);
                }
            }
            $result[] = ['label'=>$v['label'],'target'=>$v['target'],'external_url'=>$external,'page_slug'=>$pageSlug,'enabled'=>(bool)$v['enabled'],'new_tab'=>(bool)$v['new_tab']];
        }
        return ['items'=>$result];
    }
    public static function settings(array $data): array
    {
        foreach (array_keys(self::SETTING_LABELS) as $field) if (is_string($data[$field] ?? null)) $data[$field] = trim($data[$field]) === '' ? null : trim($data[$field]);
        $rules = ['site_name'=>['required','string','max:160'],'tagline'=>['nullable','string','max:200'],'contact_email'=>['nullable','email:rfc','max:254'],'contact_phone'=>['nullable','string','max:80'],'contact_address'=>['nullable','string','max:500'],'footer_text'=>['nullable','string','max:1000'],'seo_title'=>['nullable','string','max:160'],'seo_description'=>['nullable','string','max:320']];
        foreach (self::SOCIALS as $key=>$label) $rules['social_'.$key]=['nullable','string','max:2048'];
        $v=Validator::make($data,$rules)->validate();
        $result=[];
        foreach (array_keys($rules) as $field) {
            $value=$v[$field] ?? null;
            if (str_starts_with($field,'social_') && $value !== null && $value !== '' && !self::httpsUrl($value)) throw ValidationException::withMessages([$field=>'Enter a valid HTTPS URL without credentials.']);
            $result[$field]=$value === '' ? null : $value;
        }
        return $result;
    }
}
