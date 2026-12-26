<?php

namespace App\Modules\BusinessProcesses\Notices;

/**
 * Makes plain text show as typed in an email. Laravel's emails are Markdown:
 * the template escapes HTML, then Markdown turns [words](address) into a
 * link. A reason or a project title is someone's text, so its Markdown is
 * escaped too, and nobody can put a link of their own in a portal email.
 */
final class MailText
{
    /** Characters that start Markdown anywhere in a line: links, emphasis, code, escapes. */
    private const string ANYWHERE = '/([\\\\`*_\[\]])/';

    /** Line starts Markdown reads as a heading, a list or an underline. */
    private const string LINE_START = '/^(#{1,6}(?=\s|$)|[-+=]|\d{1,9}(?=[.)]))/';

    public static function literal(string $text): string
    {
        $text = (string) preg_replace(self::ANYWHERE, '\\\\$1', $text);

        return (string) preg_replace_callback(
            self::LINE_START,
            static fn (array $start): string => ctype_digit($start[0])
                ? $start[0].'\\'
                : '\\'.$start[0],
            $text,
        );
    }
}
