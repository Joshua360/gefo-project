<?php

namespace App\Modules\BusinessProcesses\Approvals;

use LogicException;

/**
 * Every kind of thing Approvals handles, by key. Modules add theirs by
 * tagging the class with TAG in their service provider.
 */
final class ApprovalKinds
{
    public const string TAG = 'gef.approval_kinds';

    /** @var array<string, ApprovalKind> */
    private array $kinds = [];

    /** @param  iterable<ApprovalKind>  $kinds */
    public function __construct(iterable $kinds)
    {
        foreach ($kinds as $kind) {
            $key = $kind->key();

            if (preg_match('/^[a-z][a-z_]{0,39}$/', $key) !== 1) {
                throw new LogicException("An approval kind's key must be lowercase letters and underscores, up to 40: [{$key}].");
            }

            if (isset($this->kinds[$key])) {
                throw new LogicException("Two approval kinds share the key [{$key}].");
            }

            $this->kinds[$key] = $kind;
        }
    }

    /** @throws LogicException when no kind has the key: an item of a kind the app no longer knows */
    public function get(string $key): ApprovalKind
    {
        return $this->kinds[$key] ?? throw new LogicException("No approval kind has the key [{$key}].");
    }

    public function has(string $key): bool
    {
        return isset($this->kinds[$key]);
    }

    /** @return list<ApprovalKind> */
    public function all(): array
    {
        return array_values($this->kinds);
    }

    /** The label for a key, or the key itself for a kind the app no longer knows. */
    public function label(string $key): string
    {
        return isset($this->kinds[$key]) ? $this->kinds[$key]->label() : $key;
    }
}
