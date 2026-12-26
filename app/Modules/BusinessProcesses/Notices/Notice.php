<?php

namespace App\Modules\BusinessProcesses\Notices;

use App\Modules\BusinessProcesses\Enums\NoticeType;
use InvalidArgumentException;

/**
 * What one notice says, the same for everyone who gets it: a subject, plain
 * text lines, and the page it opens. Nothing in it is HTML or Markdown; the
 * bell and the email each make it safe to show.
 */
final readonly class Notice
{
    /** The longest subject kept. */
    public const int MAX_SUBJECT_LENGTH = 300;

    /** @var list<string> */
    public array $lines;

    /**
     * @param  list<string>  $lines
     * @param  string|null  $url  a path in the admin panel, such as /admin/approvals/12
     */
    public function __construct(
        public NoticeType $type,
        public string $subject,
        array $lines,
        public ?string $url = null,
        public string $actionLabel = 'Open',
        public bool $inApp = true,
        public bool $email = true,
    ) {
        if (trim($subject) === '' || (! $inApp && ! $email)) {
            throw new InvalidArgumentException('A notice needs a subject, and the bell or email or both.');
        }

        if ($url !== null && preg_match('#^/[^/\\\\]#', $url) !== 1) {
            throw new InvalidArgumentException('A notice opens a path on this site, never another address.');
        }

        // One line each, so a reason can't add lines of its own to the email.
        $this->lines = array_values(array_filter(
            array_map(static fn (string $line): string => trim((string) preg_replace('/\s+/u', ' ', $line)), $lines),
            static fn (string $line): bool => $line !== '',
        ));
    }

    public function subject(): string
    {
        return mb_strimwidth(trim((string) preg_replace('/\s+/u', ' ', $this->subject)), 0, self::MAX_SUBJECT_LENGTH, '…');
    }

    public function body(): string
    {
        return implode("\n", $this->lines);
    }
}
