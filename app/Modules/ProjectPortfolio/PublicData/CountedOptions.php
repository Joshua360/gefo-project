<?php

namespace App\Modules\ProjectPortfolio\PublicData;

use App\Shared\DTOs\PublicFilterOption;
use App\Shared\DTOs\PublicProjectData;
use Closure;

/** Builds filter choices from a list of projects, with how many have each. */
final class CountedOptions
{
    /**
     * One choice per value that at least one project has, sorted by label.
     *
     * @param  list<PublicProjectData>  $projects
     * @param  Closure(PublicProjectData): array<string, string>  $choicesOf  A project's choices, value => label.
     * @return list<PublicFilterOption>
     */
    public static function from(array $projects, Closure $choicesOf): array
    {
        $labels = [];
        $counts = [];

        foreach ($projects as $project) {
            foreach ($choicesOf($project) as $value => $label) {
                // Array keys such as "2024" come back as integers.
                $value = (string) $value;

                if ($value === '') {
                    continue;
                }

                $labels[$value] = $label;
                $counts[$value] = ($counts[$value] ?? 0) + 1;
            }
        }

        $options = [];

        foreach ($labels as $value => $label) {
            $options[] = new PublicFilterOption(value: (string) $value, label: $label, projectCount: $counts[$value]);
        }

        usort($options, static fn (PublicFilterOption $a, PublicFilterOption $b): int => strcasecmp($a->label, $b->label) ?: strcmp($a->value, $b->value));

        return $options;
    }
}
