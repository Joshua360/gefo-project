<?php

namespace App\Modules\BusinessProcesses\Filament\Proposals;

use App\Modules\ProjectPortfolio\Models\Project;
use Filament\Schemas\Components\Component;

/**
 * The form for what staff propose in one kind of approval, such as a
 * correction's new values, so a returned item can be changed before it is
 * sent again. Kinds without a proposal, such as publishing a project, have
 * none: they are sent again as the project is then. A form is tagged with
 * ProposalForms::TAG in its module's service provider; the kind itself
 * checks every value again.
 */
interface ProposalForm
{
    /** The key of the approval kind the form is for. */
    public function kind(): string;

    /** @return list<Component> */
    public function components(Project $project): array;

    /**
     * The form's values: the proposal's, and what the project shows for the
     * rest.
     *
     * @param  array<string, mixed>  $proposal
     * @return array<string, mixed>
     */
    public function fill(Project $project, array $proposal): array;

    /**
     * The proposal from the form's values.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function proposal(array $data): array;
}
