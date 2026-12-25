<?php

namespace App\Modules\BusinessProcesses\Approvals;

/**
 * One line of "what changes on the public site": a field, what the public
 * sees now (null when it sees nothing) and what it would see once approved.
 */
final readonly class ApprovalField
{
    public function __construct(
        public string $label,
        public ?string $publicNow,
        public ?string $proposed,
    ) {}

    public function changes(): bool
    {
        return $this->publicNow !== $this->proposed;
    }
}
