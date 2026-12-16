<?php

declare(strict_types=1);

namespace App\Modules\IntegratedPlatform\Support;

/**
 * Presentation-only registry for the Platform overview-Identity & administration workspaces.
 * Values describe proposed screens, not implemented backend workflows.
 */
final class ModuleRegistry
{
    private const MODULES = [
        'f00' => [
            'title' => 'Integration Overview',
            'short' => 'Platform overview',
            'description' => 'One workspace connecting programme data, projects, evidence, workflows, intelligence and public communication.',
            'discipline' => 'Shared platform',
            'color' => '#005833',
            'sections' => [
                'architecture' => ['label' => 'Architecture', 'description' => 'Shared platform design, module boundaries and data exchange.', 'kind' => 'cards'],
                'modules' => ['label' => 'Module catalogue', 'description' => 'Project portfolio–Identity & administration capability map and integration responsibilities.', 'kind' => 'table'],
                'deliverables' => ['label' => 'TOR deliverables', 'description' => 'A unified register for deliverables, owners and evidence.', 'kind' => 'table'],
                'roadmap' => ['label' => 'Implementation roadmap', 'description' => 'Milestones, dependencies and readiness across the platform.', 'kind' => 'timeline'],
            ],
        ],
        'f01' => [
            'title' => 'Project Portfolio Management',
            'short' => 'Project portfolio',
            'description' => 'Register, organise and oversee GEF projects, programme cycles, participating institutions and commitments.',
            'discipline' => 'Portfolio management',
            'color' => '#007f77',
            'sections' => [
                'projects' => ['label' => 'Project register', 'description' => 'Find and review projects, statuses and profiles.', 'kind' => 'table'],
                'project-entry' => ['label' => 'Project entry', 'description' => 'Preview how new project records will be entered and validated.', 'kind' => 'form'],
                'cycles' => ['label' => 'GEF cycles', 'description' => 'Browse funding cycles and programme timelines.', 'kind' => 'cards'],
                'agencies' => ['label' => 'Agencies and partners', 'description' => 'Maintain implementing organisations and relationships.', 'kind' => 'table'],
                'funding' => ['label' => 'Funding commitments', 'description' => 'Track planned financial commitments and allocations.', 'kind' => 'analytics'],
                'imports' => ['label' => 'Data imports', 'description' => 'Preview imports, validation and data quality review.', 'kind' => 'workflow'],
            ],
        ],
        'f02' => [
            'title' => 'Monitoring & Evaluation',
            'short' => 'Monitoring & evaluation',
            'description' => 'Follow programme results through indicators, targets, milestones, monitoring and evaluations.',
            'discipline' => 'Results and performance',
            'color' => '#317e59',
            'sections' => [
                'indicators' => ['label' => 'Indicator register', 'description' => 'Define indicators, baselines, units and targets.', 'kind' => 'table'],
                'progress' => ['label' => 'Progress monitoring', 'description' => 'Review reported performance against targets.', 'kind' => 'analytics'],
                'milestones' => ['label' => 'Milestones', 'description' => 'Monitor project events, due dates and completion.', 'kind' => 'timeline'],
                'evaluations' => ['label' => 'Evaluations', 'description' => 'Plan and review evidence from evaluations.', 'kind' => 'cards'],
                'financial-monitoring' => ['label' => 'Financial monitoring', 'description' => 'Compare planned and reported financial progress.', 'kind' => 'analytics'],
                'reports' => ['label' => 'M&E reports', 'description' => 'Preview monitoring reports and review cycles.', 'kind' => 'table'],
            ],
        ],
        'f03' => [
            'title' => 'Electronic Document Management',
            'short' => 'Document management',
            'description' => 'Centralise official documents, classifications, versions and controlled access to evidence.',
            'discipline' => 'Records and evidence',
            'color' => '#3b6597',
            'sections' => [
                'repository' => ['label' => 'Document repository', 'description' => 'Browse and locate managed documents.', 'kind' => 'table'],
                'upload' => ['label' => 'Document intake', 'description' => 'Preview a controlled document upload form.', 'kind' => 'form'],
                'versions' => ['label' => 'Version history', 'description' => 'Review revisions, ownership and document status.', 'kind' => 'timeline'],
                'classification' => ['label' => 'Classification', 'description' => 'Group documents by type, programme and access level.', 'kind' => 'cards'],
                'search' => ['label' => 'Advanced search', 'description' => 'Explore filters, metadata and result presentation.', 'kind' => 'table'],
                'access' => ['label' => 'Access review', 'description' => 'Preview document access requests and permissions.', 'kind' => 'workflow'],
            ],
        ],
        'f04' => [
            'title' => 'Business Process Management',
            'short' => 'Business processes',
            'description' => 'Provide one place for submissions, approval steps, assignments and auditable process history.',
            'discipline' => 'Workflow orchestration',
            'color' => '#ae6e27',
            'sections' => [
                'inbox' => ['label' => 'Workflow inbox', 'description' => 'See tasks awaiting action and assigned work.', 'kind' => 'table'],
                'submissions' => ['label' => 'Submissions', 'description' => 'Preview request submission forms and validation.', 'kind' => 'form'],
                'approvals' => ['label' => 'Approval queue', 'description' => 'Follow review stages and approval decisions.', 'kind' => 'workflow'],
                'processes' => ['label' => 'Process catalogue', 'description' => 'Browse configured workflows and their stages.', 'kind' => 'cards'],
                'history' => ['label' => 'Workflow history', 'description' => 'View step-by-step process records and audit trails.', 'kind' => 'timeline'],
                'notifications' => ['label' => 'Notifications', 'description' => 'Preview task alerts and workflow reminders.', 'kind' => 'table'],
            ],
        ],
        'f05' => [
            'title' => 'AI & Business Intelligence',
            'short' => 'Analytics & intelligence',
            'description' => 'Bring portfolio-wide insight into executive reporting, analytical trends and responsible AI-assisted discovery.',
            'discipline' => 'Insights and reporting',
            'color' => '#5556a4',
            'sections' => [
                'executive' => ['label' => 'Executive dashboard', 'description' => 'A cross-programme summary for decision-makers.', 'kind' => 'analytics'],
                'portfolio' => ['label' => 'Portfolio analytics', 'description' => 'Explore trends and project segmentation.', 'kind' => 'analytics'],
                'risks' => ['label' => 'Risk intelligence', 'description' => 'Preview risk patterns and mitigation summaries.', 'kind' => 'table'],
                'ai-search' => ['label' => 'AI-assisted search', 'description' => 'Explore a future cited, permission-aware question interface.', 'kind' => 'form'],
                'insights' => ['label' => 'Insights library', 'description' => 'Browse analytical findings and recurring themes.', 'kind' => 'cards'],
                'reports' => ['label' => 'BI reports', 'description' => 'Preview report listings and presentation outputs.', 'kind' => 'table'],
            ],
        ],
        'f06' => [
            'title' => 'Public Portal & CMS',
            'short' => 'Portal & CMS',
            'description' => 'Connect the existing public website and Filament CMS into the wider GEF operational workspace.',
            'discipline' => 'Public communication',
            'color' => '#005833',
            'sections' => [
                'pages' => ['label' => 'Website pages', 'description' => 'Access page structures and the established CMS editor.', 'kind' => 'cards'],
                'news' => ['label' => 'News & articles', 'description' => 'Review story management and public communication.', 'kind' => 'table'],
                'banners' => ['label' => 'Homepage banners', 'description' => 'Preview banner curation and publication.', 'kind' => 'cards'],
                'media' => ['label' => 'Media library', 'description' => 'Link to the working Public portal & CMS image library.', 'kind' => 'cards'],
                'publishing' => ['label' => 'Publishing overview', 'description' => 'Preview draft, review and publication stages.', 'kind' => 'workflow'],
                'settings' => ['label' => 'Website configuration', 'description' => 'Connect site settings and navigation management.', 'kind' => 'form'],
            ],
        ],
        'f07' => [
            'title' => 'Identity & Administration',
            'short' => 'Identity & administration',
            'description' => 'Present the future shared identity, role management, system administration and access oversight.',
            'discipline' => 'Users and access',
            'color' => '#3e625b',
            'admin_only' => true,
            'sections' => [
                'users' => ['label' => 'User directory', 'description' => 'Preview managed user accounts and status.', 'kind' => 'table'],
                'roles' => ['label' => 'Roles', 'description' => 'Browse planned cross-module responsibility groups.', 'kind' => 'cards'],
                'permissions' => ['label' => 'Permissions', 'description' => 'View capability assignments and access boundaries.', 'kind' => 'table'],
                'profiles' => ['label' => 'Profiles', 'description' => 'Preview account profile and preference management.', 'kind' => 'form'],
                'audit' => ['label' => 'Access audit', 'description' => 'Preview access and administrative event history.', 'kind' => 'timeline'],
                'configuration' => ['label' => 'Platform settings', 'description' => 'Present platform-wide administrative settings.', 'kind' => 'cards'],
            ],
        ],
    ];

    public static function all(): array
    {
        return self::MODULES;
    }

    public static function find(string $code): ?array
    {
        return self::MODULES[strtolower($code)] ?? null;
    }

    public static function sectionCount(): int
    {
        return array_sum(array_map(static fn (array $module): int => count($module['sections']), self::MODULES));
    }
}
