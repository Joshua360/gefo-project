<?php

namespace App\Modules\PublicPortal\Services;

use App\Shared\Contracts\PublicProjectCatalog;
use App\Shared\DTOs\PublicProjectData;

class FixturePublicProjectCatalog implements PublicProjectCatalog
{
    private function projects(): array
    {
        return [
            new PublicProjectData(
                gefId: 'DEMO-001',
                title: 'Sustainable Landscape Restoration',
                cycle: 'GEF-8',
                description: 'Demonstration project for landscape restoration.',
                focalAreas: ['Biodiversity', 'Land Degradation'],
                implementingAgencies: ['Demo Agency A'],
                approvalStage: 'Approved',
                implementationStatus: 'On Track',
                gefGrantUsd: '5000000.00',
                coFinancingUsd: '12000000.00',
                startDate: '2026-01-01',
                endDate: '2030-12-31',
            ),

            new PublicProjectData(
                gefId: 'DEMO-002',
                title: 'Climate Resilience and Adaptation',
                cycle: 'GEF-7',
                description: 'Demonstration project for climate resilience.',
                focalAreas: ['Climate Change'],
                implementingAgencies: ['Demo Agency B'],
                approvalStage: 'Approved',
                implementationStatus: 'In Progress',
                gefGrantUsd: '3500000.00',
                coFinancingUsd: '8000000.00',
            ),

            new PublicProjectData(
                gefId: 'DEMO-003',
                title: 'Integrated Water Resource Management',
                cycle: 'GEF-8',
                description: 'Demonstration project for water management.',
                focalAreas: ['International Waters'],
                implementingAgencies: ['Demo Agency C'],
                approvalStage: 'Approved',
                implementationStatus: null,
                gefGrantUsd: '4200000.00',
                coFinancingUsd: '10000000.00',
            ),
        ];
    }

    public function listPublished(
        ?string $search = null,
        ?string $cycle = null
    ): array {
        $search = trim($search ?? '');

        return array_values(array_filter(
            $this->projects(),
            function (PublicProjectData $project) use ($search, $cycle) {
                $matchesCycle = !$cycle ||
                    $project->cycle === $cycle;

                $matchesSearch = $search === '' ||
                    stripos($project->title, $search) !== false ||
                    stripos($project->gefId, $search) !== false;

                return $matchesCycle && $matchesSearch;
            }
        ));
    }

    public function findPublishedByGefId(
        string $gefId
    ): ?PublicProjectData {
        foreach ($this->projects() as $project) {
            if ($project->gefId === $gefId) {
                return $project;
            }
        }

        return null;
    }
}
