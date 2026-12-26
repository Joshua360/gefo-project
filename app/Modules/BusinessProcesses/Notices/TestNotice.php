<?php

namespace App\Modules\BusinessProcesses\Notices;

use App\Models\User;
use App\Modules\BusinessProcesses\Enums\NoticeType;
use App\Modules\BusinessProcesses\Models\NoticeDelivery;
use Filament\Pages\Dashboard;
use Illuminate\Cache\RateLimiter;

/**
 * A test notice to oneself (TOR M09-003: "configured recipients receive test
 * notices; failed messages are logged"), through the bell and by email, so
 * staff can check both work on this server. It goes only to the person who
 * asks, a few times an hour at most, so nobody can flood an inbox with it.
 */
final readonly class TestNotice
{
    public const int PER_HOUR = 5;

    public function __construct(
        private NoticeSender $sender,
        private RateLimiter $limiter,
    ) {}

    /** The copy sent, or null when the person sent too many this hour. */
    public function sendTo(User $user): ?NoticeDelivery
    {
        $key = "gef-test-notice:{$user->getKey()}";

        if ($this->limiter->tooManyAttempts($key, self::PER_HOUR)) {
            return null;
        }

        $this->limiter->hit($key, 3600);

        return $this->sender->send(new Notice(
            type: NoticeType::Test,
            subject: 'Test notice from the GEF Kenya portal',
            lines: [
                "{$user->name} asked for this test notice, to check the portal’s notices reach them.",
                'If it came by email and in the bell, both work. Nothing else needs doing.',
            ],
            url: Dashboard::getUrl(isAbsolute: false, panel: 'admin'),
        ), [$user])[0] ?? null;
    }
}
