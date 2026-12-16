<?php

declare(strict_types=1);

namespace App\Modules\IntegratedPlatform\Support\Experience;

/** Presentation fixtures only. No models, database reads or write methods. */
final class ProjectPortfolioPreview
{
    public static function dashboard(): array
    {
        return [
            'eyebrow' => 'PORTFOLIO COMMAND CENTRE',
            'headline' => 'Every project. One line of sight.',
            'lead' => 'Navigate project profiles, GEF cycles, implementing partners and funding commitments in one joined-up workspace.',
            'hero_caption' => 'Sample portfolio snapshot · not official GEF data',
            'metrics' => [
                ['label' => 'Sample projects', 'value' => '24', 'note' => 'Illustrative catalogue'],
                ['label' => 'In implementation', 'value' => '14', 'note' => 'Sample lifecycle status'],
                ['label' => 'Funding cycles', 'value' => '03', 'note' => 'Example cohorts'],
                ['label' => 'Items for review', 'value' => '04', 'note' => 'Demonstration queue'],
            ],
            'feature_title' => 'A connected project record',
            'feature_text' => 'See a project from initial registration through programme oversight, monitoring, evidence management and communication.',
            'feature_link' => 'projects',
            'feature_cta' => 'Explore project register',
            'signal' => 'Lifecycle coverage',
            'bars' => [
                ['label' => 'Concept', 'value' => 26],
                ['label' => 'Design', 'value' => 43],
                ['label' => 'Delivery', 'value' => 84],
                ['label' => 'Closure', 'value' => 37],
            ],
            'activity' => [
                ['label' => 'Project DEMO-P01', 'detail' => 'Illustrative profile updated · sample event', 'section' => 'projects'],
                ['label' => 'Programme funding view', 'detail' => 'Commitment breakdown prepared for demonstration', 'section' => 'funding'],
                ['label' => 'Demo import batch', 'detail' => 'Validation steps mapped · no upload performed', 'section' => 'imports'],
            ],
        ];
    }

    public static function screens(): array
    {
        return [
            'projects' => [
                'type' => 'table',
                'overline' => 'PORTFOLIO / REGISTER',
                'summary' => 'A single searchable directory for GEF programme records with quick access to the project dossier.',
                'columns' => ['Project code', 'Project name', 'GEF cycle', 'Focus', 'Stage'],
                'filters' => ['Concept', 'Design', 'Implementation', 'Closure'],
                'rows' => [
                    ['cells' => ['DEMO-P01', 'Catchment rehabilitation programme', 'GEF-8', 'Land degradation', 'Implementation'], 'status' => 'Implementation', 'record' => 'DEMO-P01'],
                    ['cells' => ['DEMO-P02', 'Distributed clean-energy access', 'GEF-8', 'Climate change', 'Design'], 'status' => 'Design', 'record' => 'DEMO-P02'],
                    ['cells' => ['DEMO-P03', 'Coastal ecosystem resilience', 'GEF-7', 'Biodiversity', 'Implementation'], 'status' => 'Implementation', 'record' => 'DEMO-P03'],
                    ['cells' => ['DEMO-P04', 'Circular materials initiative', 'GEF-9', 'Chemicals and waste', 'Concept'], 'status' => 'Concept', 'record' => 'DEMO-P04'],
                    ['cells' => ['DEMO-P05', 'Sustainable landscape transition', 'GEF-7', 'Land degradation', 'Closure'], 'status' => 'Closure', 'record' => 'DEMO-P05'],
                ],
                'details' => [
                    'DEMO-P01' => ['title' => 'Catchment rehabilitation programme', 'description' => 'Illustrative project dossier connecting project governance, results and evidence.', 'facts' => [['Project code', 'DEMO-P01'], ['GEF cycle', 'GEF-8'], ['Focus', 'Land degradation'], ['Status', 'Implementation'], ['Lead partner', 'Demonstration agency A'], ['Data origin', 'Sample presentation fixture']], 'milestones' => ['Concept registered', 'Design reviewed', 'Implementation preview']],
                    'DEMO-P02' => ['title' => 'Distributed clean-energy access', 'description' => 'Illustrative concept progressing through design review.', 'facts' => [['Project code', 'DEMO-P02'], ['GEF cycle', 'GEF-8'], ['Focus', 'Climate change'], ['Status', 'Design'], ['Lead partner', 'Demonstration agency B'], ['Data origin', 'Sample presentation fixture']], 'milestones' => ['Concept registered', 'Design under review']],
                    'DEMO-P03' => ['title' => 'Coastal ecosystem resilience', 'description' => 'Illustrative biodiversity project overview.', 'facts' => [['Project code', 'DEMO-P03'], ['GEF cycle', 'GEF-7'], ['Focus', 'Biodiversity'], ['Status', 'Implementation'], ['Lead partner', 'Demonstration agency C']], 'milestones' => ['Concept registered', 'Implementation preview']],
                    'DEMO-P04' => ['title' => 'Circular materials initiative', 'description' => 'Demonstration concept-stage project.', 'facts' => [['Project code', 'DEMO-P04'], ['GEF cycle', 'GEF-9'], ['Focus', 'Chemicals and waste'], ['Status', 'Concept']], 'milestones' => ['Concept preview']],
                    'DEMO-P05' => ['title' => 'Sustainable landscape transition', 'description' => 'Demonstration close-out project.', 'facts' => [['Project code', 'DEMO-P05'], ['GEF cycle', 'GEF-7'], ['Focus', 'Land degradation'], ['Status', 'Closure']], 'milestones' => ['Design', 'Delivery', 'Closure preview']],
                ],
                'cross_links' => [['label' => 'Progress monitoring', 'module' => 'f02', 'section' => 'progress'], ['label' => 'Document repository', 'module' => 'f03', 'section' => 'repository']],
            ],
            'project-entry' => [
                'type' => 'form',
                'overline' => 'PORTFOLIO / PROJECT INTAKE',
                'summary' => 'A structured project onboarding experience with grouped identity, delivery and financing fields.',
                'groups' => [
                    ['title' => '01 / Project identity', 'fields' => [['label' => 'Project title', 'placeholder' => 'Example: Sustainable catchments programme'], ['label' => 'GEF cycle', 'placeholder' => 'Choose cycle', 'type' => 'select', 'options' => ['GEF-7', 'GEF-8', 'GEF-9']], ['label' => 'Thematic focus', 'placeholder' => 'Choose focus', 'type' => 'select', 'options' => ['Biodiversity', 'Climate change', 'Land degradation']], ['label' => 'Project description', 'placeholder' => 'Project objectives and expected outcomes', 'type' => 'textarea']]],
                    ['title' => '02 / Delivery & funding', 'fields' => [['label' => 'Implementing agency', 'placeholder' => 'Select partner'], ['label' => 'Indicative GEF grant (USD)', 'placeholder' => '0.00'], ['label' => 'Expected start', 'placeholder' => 'YYYY-MM-DD'], ['label' => 'Project focal person', 'placeholder' => 'Select accountable user']]],
                ],
                'cross_links' => [['label' => 'Agencies & partners', 'module' => 'f01', 'section' => 'agencies']],
            ],
            'cycles' => [
                'type' => 'cards',
                'overline' => 'PORTFOLIO / COHORTS',
                'summary' => 'GEF cycles organise projects into funding windows and support portfolio comparisons.',
                'cards' => [
                    ['tag' => 'SAMPLE COHORT', 'title' => 'GEF-7', 'text' => 'Illustrative legacy project cohort with results and closure records.', 'meta' => '5 sample records'],
                    ['tag' => 'SAMPLE COHORT', 'title' => 'GEF-8', 'text' => 'Illustrative active portfolio with design and implementation tracks.', 'meta' => '13 sample records'],
                    ['tag' => 'SAMPLE COHORT', 'title' => 'GEF-9', 'text' => 'Illustrative future-cycle pipeline, not a statement of eligibility or approvals.', 'meta' => '6 sample records'],
                ],
                'cross_links' => [['label' => 'Project register', 'module' => 'f01', 'section' => 'projects']],
            ],
            'agencies' => [
                'type' => 'table',
                'overline' => 'PORTFOLIO / DELIVERY PARTNERS',
                'summary' => 'Illustrative register of counterpart organisations and their programme roles.',
                'columns' => ['Partner ID', 'Organisation', 'Delivery role', 'Illustrative portfolio', 'Status'],
                'filters' => ['Active', 'Review'],
                'rows' => [
                    ['cells' => ['DEMO-A01', 'Demonstration agency A', 'Implementing partner', 'Land programmes', 'Active'], 'status' => 'Active'],
                    ['cells' => ['DEMO-A02', 'Demonstration agency B', 'Executing partner', 'Energy transition', 'Active'], 'status' => 'Active'],
                    ['cells' => ['DEMO-A03', 'Demonstration agency C', 'Technical partner', 'Coastal resilience', 'Review'], 'status' => 'Review'],
                    ['cells' => ['DEMO-A04', 'Demonstration agency D', 'Knowledge partner', 'Cross-portfolio', 'Active'], 'status' => 'Active'],
                ],
                'cross_links' => [['label' => 'Project register', 'module' => 'f01', 'section' => 'projects']],
            ],
            'funding' => [
                'type' => 'analytics',
                'overline' => 'PORTFOLIO / FINANCE',
                'summary' => 'A planned versus committed funding view across project stages. All amounts below are invented sample values.',
                'metrics' => [['label' => 'Illustrative allocation', 'value' => '$42m'], ['label' => 'Indicative co-finance', 'value' => '$71m'], ['label' => 'Commitment view', 'value' => '63%']],
                'bars' => [['label' => 'Biodiversity', 'value' => 64], ['label' => 'Climate', 'value' => 88], ['label' => 'Land', 'value' => 43], ['label' => 'Waste', 'value' => 27]],
                'insight' => 'Production funding totals must come from Project portfolio project agreements and approved financial data; Monitoring & evaluation will consume those through a shared contract.',
                'cross_links' => [['label' => 'Financial monitoring', 'module' => 'f02', 'section' => 'financial-monitoring']],
            ],
            'imports' => [
                'type' => 'workflow',
                'overline' => 'PORTFOLIO / DATA QUALITY',
                'summary' => 'Import steps are visible for demonstration; uploads and writes are intentionally disabled.',
                'steps' => [
                    ['title' => 'Choose source', 'detail' => 'Select the approved source workbook and record its provenance.', 'state' => 'Preview'],
                    ['title' => 'Map columns', 'detail' => 'Match programme fields to the common Project portfolio project contract.', 'state' => 'Preview'],
                    ['title' => 'Validate records', 'detail' => 'Inspect missing keys, duplicate IDs, dates and classifications.', 'state' => 'Preview'],
                    ['title' => 'Review & approve', 'detail' => 'Data steward signs off before committing changes.', 'state' => 'Backend pending'],
                ],
                'cross_links' => [['label' => 'Project entry', 'module' => 'f01', 'section' => 'project-entry']],
            ],
        ];
    }
}
