<?php

declare(strict_types=1);

namespace App\Modules\IntegratedPlatform\Support;

/**
 * Curated, read-only demo paths through existing registered frontend screens.
 * No records or performance results here are production data.
 */
final class PresentationJourneys
{
    public static function all(bool $isAdmin): array
    {
        $journeys = [
            [
                'code' => '01',
                'label' => 'Portfolio to evidence',
                'summary' => 'Follow a sample project from registration to monitoring, evidence and executive insight.',
                'audience' => 'Programme managers and stakeholders',
                'accent' => '#007f77',
                'steps' => [
                    ['f01', 'projects', 'Project register', 'Open the searchable portfolio and a sample project dossier.'],
                    ['f02', 'progress', 'Progress monitoring', 'Compare synthetic reported progress with targets.'],
                    ['f03', 'repository', 'Evidence documents', 'Explore the document register and sample file metadata.'],
                    ['f05', 'portfolio', 'Portfolio analytics', 'Review visual, illustrative portfolio summaries.'],
                ],
            ],
            [
                'code' => '02',
                'label' => 'Funding to risk',
                'summary' => 'Connect funding information with financial monitoring, risks and reporting.',
                'audience' => 'Portfolio leads and analysts',
                'accent' => '#5556a4',
                'steps' => [
                    ['f01', 'funding', 'Funding commitments', 'Examine demonstration commitment categories.'],
                    ['f02', 'financial-monitoring', 'Financial monitoring', 'Review planned and illustrative financial progress.'],
                    ['f05', 'risks', 'Risk intelligence', 'Inspect simulated risks and mitigation summaries.'],
                    ['f05', 'reports', 'BI reports', 'Open the read-only report catalogue.'],
                ],
            ],
            [
                'code' => '03',
                'label' => 'Approval and evidence',
                'summary' => 'Demonstrate a submission, its review queue and the associated document trail.',
                'audience' => 'Reviewers and process owners',
                'accent' => '#ae6e27',
                'steps' => [
                    ['f04', 'submissions', 'Submission screen', 'Preview the form; saving is intentionally disabled.'],
                    ['f04', 'approvals', 'Approval queue', 'Select a simulated request without granting approval.'],
                    ['f04', 'history', 'Workflow history', 'Inspect the fictional process history.'],
                    ['f03', 'versions', 'Document versions', 'Review sample version tracking for evidence.'],
                ],
            ],
            [
                'code' => '04',
                'label' => 'Public communication',
                'summary' => 'Move through the existing F06 gateway and reach the established public website.',
                'audience' => 'Communication and CMS teams',
                'accent' => '#005833',
                'steps' => [
                    ['f06', 'media', 'Media library gateway', 'See existing image destinations and access restrictions.'],
                    ['f06', 'news', 'News management gateway', 'Follow the link to approved public-facing news.'],
                    ['f06', 'publishing', 'Publishing overview', 'Inspect the editorial release flow preview.'],
                    ['f06', 'pages', 'Website pages', 'Return to the real public website links.'],
                ],
            ],
        ];

        if ($isAdmin) {
            $journeys[] = [
                'code' => '05',
                'label' => 'Identity and oversight',
                'summary' => 'Preview the guarded administration directory, roles and fictional access-audit flow.',
                'audience' => 'Administrators only',
                'accent' => '#3e625b',
                'steps' => [
                    ['f07', 'users', 'User directory', 'Search synthetic people without touching real accounts.'],
                    ['f07', 'roles', 'Role catalogue', 'Explore proposed role groupings.'],
                    ['f07', 'permissions', 'Permission matrix', 'Review illustrative authorization boundaries.'],
                    ['f07', 'audit', 'Access-audit preview', 'Inspect fictional audit events.'],
                ],
            ];
        }

        return $journeys;
    }
}
