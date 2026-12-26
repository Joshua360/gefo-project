<?php

use App\Modules\BusinessProcesses\Enums\NoticeType;
use App\Modules\BusinessProcesses\Notices\MailText;
use App\Modules\BusinessProcesses\Notices\Notice;

/*
| A notice is plain text (step 9d). In an email, Markdown in someone's text
| shows as typed, so nobody can put a link of their own in a portal email.
*/

it('escapes the Markdown that would make links, emphasis or code', function (string $text, string $escaped) {
    expect(MailText::literal($text))->toBe($escaped);
})->with([
    'a link' => ['See [the guide](https://evil.example)', 'See \[the guide\](https://evil.example)'],
    'an image' => ['![x](https://evil.example/a.png)', '!\[x\](https://evil.example/a.png)'],
    'emphasis' => ['*now* and __here__', '\*now\* and \_\_here\_\_'],
    'code' => ['`rm -rf`', '\`rm -rf\`'],
    'a backslash' => ['C:\\temp', 'C:\\\\temp'],
    'a heading' => ['# Urgent', '\# Urgent'],
    'a list' => ['- one', '\- one'],
    'a numbered list' => ['2026. A good year', '2026\. A good year'],
    'an underline' => ['=====', '\====='],
]);

it('leaves plain text as it is', function (string $text) {
    expect(MailText::literal($text))->toBe($text);
})->with([
    'a sentence' => ['Wanjiru Clerk sent item #12 for approval, for GEF 9708 · Lake Victoria basin.'],
    'an item number' => ['#12 is waiting.'],
    'a date' => ['Sent on 3 March 2026, at 09:00.'],
]);

it('keeps each line one line, and drops empty ones', function () {
    $notice = new Notice(NoticeType::ApprovalReturned, "Changes\nrequested", ["What to change:\r\nmore detail\n\nplease", '   ', 'Done.']);

    expect($notice->subject())->toBe('Changes requested')
        ->and($notice->lines)->toBe(['What to change: more detail please', 'Done.'])
        ->and($notice->body())->toBe("What to change: more detail please\nDone.");
});

it('opens only a page of this site', function (string $url) {
    expect(fn () => new Notice(NoticeType::Test, 'Test', [], url: $url))
        ->toThrow(InvalidArgumentException::class, 'A notice opens a path on this site, never another address.');
})->with([
    'another site' => ['https://evil.example/admin'],
    'another site, without the scheme' => ['//evil.example/admin'],
    'a backslash trick' => ['/\\evil.example'],
    'a relative path' => ['admin/approvals'],
    'javascript' => ['javascript:alert(1)'],
]);

it('needs a subject, and the bell or email', function () {
    expect(fn () => new Notice(NoticeType::Test, '  ', []))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new Notice(NoticeType::Test, 'Test', [], inApp: false, email: false))->toThrow(InvalidArgumentException::class);
});

it('shortens a long subject', function () {
    expect(mb_strlen((new Notice(NoticeType::Test, str_repeat('a', 400), []))->subject()))->toBe(Notice::MAX_SUBJECT_LENGTH);
});
