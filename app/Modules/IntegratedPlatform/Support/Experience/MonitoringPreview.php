<?php

declare(strict_types=1);

namespace App\Modules\IntegratedPlatform\Support\Experience;

/** Illustrated M&E screens: synthetic numbers and entries, no real monitoring data. */
final class MonitoringPreview
{
    public static function dashboard(): array
    {
        return [
            'eyebrow' => 'RESULTS & ASSURANCE',
            'headline' => 'From activities to accountable results.',
            'lead' => 'Follow indicators, milestones, evaluation evidence and financial performance across a connected programme portfolio.',
            'hero_caption' => 'Illustrative programme results · not measured performance',
            'metrics' => [
                ['label' => 'Example indicators', 'value' => '48', 'note' => 'Synthetic register'],
                ['label' => 'Reported on-track', 'value' => '72%', 'note' => 'Example only'],
                ['label' => 'Milestones due', 'value' => '06', 'note' => 'Illustrative workplan'],
                ['label' => 'Evaluation briefs', 'value' => '03', 'note' => 'Not submitted evidence'],
            ],
            'feature_title' => 'Every result has a source',
            'feature_text' => 'Link programme targets to milestones, supporting files, evaluation decisions and public reporting.',
            'feature_link' => 'indicators',
            'feature_cta' => 'Review indicator register',
            'signal' => 'Performance by theme',
            'bars' => [
                ['label' => 'Climate', 'value' => 72],
                ['label' => 'Biodiversity', 'value' => 58],
                ['label' => 'Land', 'value' => 82],
                ['label' => 'Waste', 'value' => 43],
            ],
            'activity' => [
                ['label' => 'Indicator DEMO-I01', 'detail' => 'Example baseline and target displayed', 'section' => 'indicators'],
                ['label' => 'Milestone review', 'detail' => 'Illustrative schedule visualised', 'section' => 'milestones'],
                ['label' => 'Evaluation workplan', 'detail' => 'Planning cards available for demonstration', 'section' => 'evaluations'],
            ],
        ];
    }

    public static function screens(): array
    {
        return [
            'indicators' => [
                'type' => 'table',
                'overline' => 'RESULTS / INDICATOR CATALOGUE',
                'summary' => 'Define, disaggregate and track indicators against their baselines, targets and sources of verification.',
                'columns' => ['Indicator ID', 'Measure', 'Unit', 'Baseline', 'Target', 'Status'],
                'filters' => ['On track', 'Watch', 'Planning'],
                'rows' => [
                    ['cells' => ['DEMO-I01', 'Landscape under restoration', 'Hectares', '1,200', '5,000', 'On track'], 'status' => 'On track', 'record' => 'DEMO-I01'],
                    ['cells' => ['DEMO-I02', 'Renewable energy reach', 'Households', '2,500', '9,000', 'Watch'], 'status' => 'Watch', 'record' => 'DEMO-I02'],
                    ['cells' => ['DEMO-I03', 'Conservation agreements', 'Agreements', '18', '60', 'On track'], 'status' => 'On track', 'record' => 'DEMO-I03'],
                    ['cells' => ['DEMO-I04', 'Waste diversion pilot', 'Tonnes', '0', '2,000', 'Planning'], 'status' => 'Planning', 'record' => 'DEMO-I04'],
                ],
                'details' => [
                    'DEMO-I01' => ['title' => 'Landscape under restoration', 'description' => 'Synthetic indicator specification for a demonstration landscape programme.', 'facts' => [['Indicator code', 'DEMO-I01'], ['Measurement unit', 'Hectares'], ['Example baseline', '1,200'], ['Example target', '5,000'], ['Frequency', 'Quarterly'], ['Source', 'Illustrative field survey']], 'milestones' => ['Define baseline', 'Quarterly verification', 'Target review']],
                    'DEMO-I02' => ['title' => 'Renewable energy reach', 'description' => 'Illustrative reach indicator, with household count as the proposed unit.', 'facts' => [['Indicator code', 'DEMO-I02'], ['Measurement unit', 'Households'], ['Example baseline', '2,500'], ['Example target', '9,000'], ['Reporting status', 'Watch']], 'milestones' => ['Baseline', 'Verification', 'Report preview']],
                    'DEMO-I03' => ['title' => 'Conservation agreements', 'description' => 'Mock count of illustrative conservation agreements.', 'facts' => [['Indicator code', 'DEMO-I03'], ['Unit', 'Agreements'], ['Example target', '60']], 'milestones' => ['Register agreements', 'Validate sources']],
                    'DEMO-I04' => ['title' => 'Waste diversion pilot', 'description' => 'Planning-stage example for circular materials monitoring.', 'facts' => [['Indicator code', 'DEMO-I04'], ['Unit', 'Tonnes'], ['Example baseline', '0']], 'milestones' => ['Agree method', 'Establish baseline']],
                ],
                'cross_links' => [['label' => 'Supporting documents', 'module' => 'f03', 'section' => 'repository']],
            ],
            'progress' => [
                'type' => 'analytics',
                'overline' => 'RESULTS / PERFORMANCE',
                'summary' => 'Illustrative progress view comparing sample indicator attainment across thematic categories.',
                'metrics' => [['label' => 'Example indicators', 'value' => '48'], ['label' => 'Illustrative attainment', 'value' => '72%'], ['label' => 'Needs review', 'value' => '07']],
                'bars' => [['label' => 'Biodiversity', 'value' => 58], ['label' => 'Climate', 'value' => 72], ['label' => 'Land', 'value' => 82], ['label' => 'Waste', 'value' => 43]],
                'insight' => 'In production, this view will display measured values, reporting periods, baselines, approved targets and the evidence supporting each figure.',
                'cross_links' => [['label' => 'Indicator definitions', 'module' => 'f02', 'section' => 'indicators'], ['label' => 'Portfolio projects', 'module' => 'f01', 'section' => 'projects']],
            ],
            'milestones' => [
                'type' => 'timeline',
                'overline' => 'RESULTS / DELIVERY EVENTS',
                'summary' => 'A workplan-style timeline for programme outputs, deadlines, owners and verification.',
                'steps' => [
                    ['title' => 'Baseline agreement', 'detail' => 'Sample workplan: methodology approved by programme focal team.', 'state' => 'Demo · Q1'],
                    ['title' => 'Field verification', 'detail' => 'Sample site observations and supporting evidence reviewed.', 'state' => 'Demo · Q2'],
                    ['title' => 'Mid-term performance review', 'detail' => 'Indicators compared with agreed targets and delivery risks.', 'state' => 'Demo · Q3'],
                    ['title' => 'Reporting and learning', 'detail' => 'Draft portfolio insights prepared for editorial review.', 'state' => 'Demo · Q4'],
                ],
                'cross_links' => [['label' => 'Document versions', 'module' => 'f03', 'section' => 'versions']],
            ],
            'evaluations' => [
                'type' => 'cards',
                'overline' => 'RESULTS / LEARNING',
                'summary' => 'Structured evaluation cards for terms of reference, evidence collection, conclusions and corrective actions.',
                'cards' => [
                    ['tag' => 'ILLUSTRATIVE PLANNING', 'title' => 'Baseline assessment', 'text' => 'Establish starting conditions, data sources and reporting limitations.', 'meta' => 'Example stage · Planning'],
                    ['tag' => 'ILLUSTRATIVE PLANNING', 'title' => 'Mid-term review', 'text' => 'Review effectiveness, delivery risks and course corrections.', 'meta' => 'Example stage · Design'],
                    ['tag' => 'ILLUSTRATIVE PLANNING', 'title' => 'Terminal evaluation', 'text' => 'Summarise outcomes, sustainability and lessons learned.', 'meta' => 'Example stage · Pending'],
                ],
                'cross_links' => [['label' => 'Document repository', 'module' => 'f03', 'section' => 'repository']],
            ],
            'financial-monitoring' => [
                'type' => 'analytics',
                'overline' => 'RESULTS / FINANCIAL PERFORMANCE',
                'summary' => 'Indicative tracking of financial delivery alongside physical programme progress. Values are mock figures only.',
                'metrics' => [['label' => 'Illustrative planned', 'value' => '$42m'], ['label' => 'Illustrative reported', 'value' => '$26m'], ['label' => 'Sample variance', 'value' => '38%']],
                'bars' => [['label' => 'Grant drawdown', 'value' => 62], ['label' => 'Co-finance', 'value' => 46], ['label' => 'Verified outputs', 'value' => 71], ['label' => 'Evidence attached', 'value' => 54]],
                'insight' => 'Commitments are governed in Project portfolio; monitoring and verification sit in Monitoring & evaluation. No transactions or balances are retrieved by this frontend.',
                'cross_links' => [['label' => 'Funding commitments', 'module' => 'f01', 'section' => 'funding']],
            ],
            'reports' => [
                'type' => 'table',
                'overline' => 'RESULTS / REPORTING',
                'summary' => 'An illustrative list of monitoring and evaluation products with status, period and responsibility.',
                'columns' => ['Reference', 'Reporting product', 'Coverage', 'Owner', 'Stage'],
                'filters' => ['Draft', 'Review', 'Approved sample'],
                'rows' => [
                    ['cells' => ['DEMO-R01', 'Quarterly progress brief', 'Demo Q1', 'M&E team A', 'Draft'], 'status' => 'Draft'],
                    ['cells' => ['DEMO-R02', 'Indicator verification summary', 'Demo Q2', 'M&E team B', 'Review'], 'status' => 'Review'],
                    ['cells' => ['DEMO-R03', 'Evaluation learning note', 'Demo Q3', 'Technical group', 'Approved sample'], 'status' => 'Approved sample'],
                    ['cells' => ['DEMO-R04', 'Programme dashboard extract', 'Demo Q4', 'Analytics group', 'Draft'], 'status' => 'Draft'],
                ],
                'cross_links' => [['label' => 'Document intake', 'module' => 'f03', 'section' => 'upload']],
            ],
        ];
    }
}
