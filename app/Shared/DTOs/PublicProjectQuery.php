<?php

namespace App\Shared\DTOs;

/**
 * What a visitor asked for on the projects page, in the header search or
 * in the CSV download. One query drives all three, so they list the same
 * projects.
 */
final readonly class PublicProjectQuery
{
    public const int MAX_TEXT_LENGTH = 120;

    /** Keywords as the visitor typed them, or null for none. */
    public ?string $text;

    /** A cycle code, such as GEF-8. */
    public ?string $cycle;

    /** A value from PublicProjectFilterOptions::$focalAreas. */
    public ?string $focalArea;

    /** An agency's short name, such as UNDP, or its full name. */
    public ?string $agency;

    /** A value from PublicProjectFilterOptions::$statuses. */
    public ?string $status;

    /**
     * Trims each value, removes control characters, turns '' into null and
     * cuts $text to 120 characters.
     */
    public function __construct(
        ?string $text = null,
        ?string $cycle = null,
        ?string $focalArea = null,
        ?string $agency = null,
        ?string $status = null,
    ) {
        $this->text = self::clean($text, self::MAX_TEXT_LENGTH);
        $this->cycle = self::clean($cycle);
        $this->focalArea = self::clean($focalArea);
        $this->agency = self::clean($agency);
        $this->status = self::clean($status);
    }

    /**
     * Reads q, cycle, focal, agency and status: the names the public forms
     * use, so existing links keep working. A value that isn't a string, such
     * as ?q[]=x, is ignored.
     *
     * @param  array<array-key, mixed>  $input
     */
    public static function fromInput(array $input): self
    {
        $value = static fn (string $key): ?string => is_string($input[$key] ?? null) ? $input[$key] : null;

        return new self(
            text: $value('q'),
            cycle: $value('cycle'),
            focalArea: $value('focal'),
            agency: $value('agency'),
            status: $value('status'),
        );
    }

    /**
     * The same keys without the empty ones, for links such as the download.
     *
     * @return array<string, string>
     */
    public function toInput(): array
    {
        return array_filter([
            'q' => $this->text,
            'cycle' => $this->cycle,
            'focal' => $this->focalArea,
            'agency' => $this->agency,
            'status' => $this->status,
        ], static fn (?string $value): bool => $value !== null);
    }

    private static function clean(?string $value, ?int $maxLength = null): ?string
    {
        if ($value === null) {
            return null;
        }

        // PostgreSQL refuses text that isn't valid UTF-8, so bad bytes become "?".
        // Control characters and runs of spaces of any kind become one space.
        $value = trim((string) preg_replace('/[\p{Cc}\p{Z}]+/u', ' ', mb_scrub($value, 'UTF-8')));

        if ($maxLength !== null) {
            $value = rtrim(mb_substr($value, 0, $maxLength));
        }

        return $value === '' ? null : $value;
    }
}
