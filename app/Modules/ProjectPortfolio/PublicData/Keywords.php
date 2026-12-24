<?php

namespace App\Modules\ProjectPortfolio\PublicData;

/** What a visitor typed into a search box, read the ways the searches need it. */
final readonly class Keywords
{
    /**
     * The GEF ID the text could name on its own, lower-cased: 5404 for
     * "5404", "GEF 5404", "GEF-5404" or "GEF ID 5404", and a single word as
     * it is, such as demo-001. Null when the text holds several words.
     */
    public ?string $gefId;

    public function __construct(public string $text)
    {
        $this->gefId = self::gefIdIn($text);
    }

    /** The text for a LIKE pattern: %, _ and \ match only themselves. */
    public function likeEscaped(): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $this->text);
    }

    /**
     * The words, lower-cased and without quotes, for the simpler search over
     * sample data.
     *
     * @return list<string>
     */
    public function words(): array
    {
        $words = preg_split('/\s+/u', mb_strtolower(str_replace('"', ' ', $this->text)), -1, PREG_SPLIT_NO_EMPTY);

        return $words === false ? [] : $words;
    }

    public function namesGefId(string $gefId): bool
    {
        return $this->gefId !== null && mb_strtolower($gefId) === $this->gefId;
    }

    private static function gefIdIn(string $text): ?string
    {
        $text = mb_strtolower(trim($text));

        if (preg_match('/^gef[\s_-]*(?:id)?[\s:#_-]*(\d+)$/u', $text, $match) === 1) {
            return $match[1];
        }

        return preg_match('/\s/u', $text) === 1 ? null : $text;
    }
}
