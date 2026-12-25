<?php

namespace App\Modules\BusinessProcesses\Filament\Proposals;

use LogicException;

/** The proposal forms the modules tag, by the key of their approval kind. */
final class ProposalForms
{
    public const string TAG = 'gef.approval_proposal_forms';

    /** @var array<string, ProposalForm> */
    private array $forms = [];

    /** @param  iterable<ProposalForm>  $forms */
    public function __construct(iterable $forms)
    {
        foreach ($forms as $form) {
            if (isset($this->forms[$form->kind()])) {
                throw new LogicException("Two proposal forms are for the approval kind [{$form->kind()}].");
            }

            $this->forms[$form->kind()] = $form;
        }
    }

    /** The form for the kind, or null when the kind takes no proposal. */
    public function for(string $kind): ?ProposalForm
    {
        return $this->forms[$kind] ?? null;
    }
}
