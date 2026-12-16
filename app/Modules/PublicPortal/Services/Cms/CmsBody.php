<?php

namespace App\Modules\PublicPortal\Services\Cms;

use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/** Restrictive text-only HTML; media remains an F03 integration. */
final class CmsBody
{
    public const MAX_BYTES = 2_000_000;

    public static function sanitize(string $html): string
    {
        // Symfony otherwise truncates input at its default size limit.
        if (strlen($html) > self::MAX_BYTES) {
            throw ValidationException::withMessages(['body' => 'Formatted content is too large.']);
        }
        $config = (new HtmlSanitizerConfig())
            ->withMaxInputLength(self::MAX_BYTES)
            ->allowElement('a', ['href', 'title'])
            ->allowLinkSchemes(['https', 'http', 'mailto'])
            ->allowRelativeLinks()
            ->blockElement('div')
            ->blockElement('span');
        foreach (['p', 'br', 'h2', 'h3', 'h4', 'strong', 'b', 'em', 'i', 'u', 's', 'strike', 'del', 'ul', 'ol', 'li', 'blockquote', 'hr'] as $tag) {
            $config = $config->allowElement($tag, []);
        }
        foreach (['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'img', 'video', 'audio', 'form', 'input', 'button', 'link', 'meta', 'base'] as $tag) {
            $config = $config->dropElement($tag);
        }
        return (new HtmlSanitizer($config))->sanitize($html);
    }

    public static function validateHtml(string $html): string
    {
        $clean = self::sanitize($html);
        $text = html_entity_decode(strip_tags($clean), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (preg_match('/[^\p{Z}\s\x{200B}\x{FEFF}]/u', $text) !== 1) {
            throw ValidationException::withMessages(['body' => 'Enter some readable text.']);
        }
        if (strlen($clean) > self::MAX_BYTES || mb_strlen($clean) > 500000) {
            throw ValidationException::withMessages(['body' => 'Formatted content is too large after cleaning.']);
        }
        return $clean;
    }

    public static function forEditor(string $body, ?string $format): string
    {
        if ($format === 'html') {
            return self::sanitize($body);
        }
        // Legacy revisions are literal plain text, even when they contain markup.
        return '<p>'.nl2br(htmlspecialchars($body, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false).'</p>';
    }

    public static function render(string $body, ?string $format): HtmlString
    {
        return new HtmlString($format === 'html'
            ? self::sanitize($body)
            : nl2br(htmlspecialchars($body, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false));
    }
}
