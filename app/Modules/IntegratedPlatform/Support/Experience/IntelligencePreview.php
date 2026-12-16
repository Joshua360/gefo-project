<?php

declare(strict_types=1);

namespace App\Modules\IntegratedPlatform\Support\Experience;

/** S06: illustrative analytics and canned AI-response previews only. No AI/API calls. */
final class IntelligencePreview
{
    public static function dashboard(): array
    {
        return [
            'eyebrow' => 'INTELLIGENCE & DECISION SUPPORT',
            'headline' => 'From programme data to useful insight.',
            'lead' => 'Navigate cross-portfolio signals, financial and delivery views, risk patterns and a responsible, evidence-linked AI experience.',
            'hero_caption' => 'Fictional analysis snapshot · not official GEF performance',
            'metrics' => [
                ['label' => 'Demo project coverage', 'value' => '24', 'note' => 'Sample records only'],
                ['label' => 'Mock insight briefs', 'value' => '08', 'note' => 'Presentation content'],
                ['label' => 'Risk themes', 'value' => '04', 'note' => 'Illustrative categories'],
                ['label' => 'Cited AI examples', 'value' => '03', 'note' => 'Static responses'],
            ],
            'feature_title' => 'Evidence before inference',
            'feature_text' => 'Future analytical services will consume governed Project portfolio, Monitoring & evaluation and Document management data. AI answers must be permission-aware and traceable to source records; current examples are static.',
            'feature_link' => 'executive',
            'feature_cta' => 'Explore executive signals',
            'signal' => 'Sample analytical dimensions',
            'bars' => [
                ['label' => 'Portfolio', 'value' => 79],
                ['label' => 'Results', 'value' => 63],
                ['label' => 'Evidence', 'value' => 85],
                ['label' => 'Risk', 'value' => 37],
            ],
            'activity' => [
                ['label' => 'Executive reporting view', 'detail' => 'A fictional multi-sector performance snapshot', 'section' => 'executive'],
                ['label' => 'Risk flag register', 'detail' => 'Sample patterns, owners and mitigations', 'section' => 'risks'],
                ['label' => 'Evidence-linked answer preview', 'detail' => 'Select a demonstration question with cited sample screens', 'section' => 'ai-search'],
            ],
        ];
    }

    public static function screens(): array
    {
        return [
            'executive' => [
                'type' => 'analytics',
                'overline' => 'INTELLIGENCE / EXECUTIVE VIEW',
                'summary' => 'Illustrative executive signals for project pipeline, implementation, results verification and evidence quality.',
                'metrics' => [
                    ['label' => 'Sample portfolio', 'value' => '24 projects'],
                    ['label' => 'Sample in delivery', 'value' => '14 projects'],
                    ['label' => 'Sample indicators reviewed', 'value' => '31'],
                    ['label' => 'Example alerts', 'value' => '4'],
                ],
                'bars' => [
                    ['label' => 'Portfolio data', 'value' => 82],
                    ['label' => 'M&E reporting', 'value' => 66],
                    ['label' => 'Evidence metadata', 'value' => 74],
                    ['label' => 'Review follow-up', 'value' => 49],
                ],
                'insight' => 'Production executive metrics must reconcile to authoritative records, published definitions, reporting dates and access controls. This view currently computes nothing from the database.',
                'cross_links' => [
                    ['label' => 'Project register', 'module' => 'f01', 'section' => 'projects'],
                    ['label' => 'Progress monitoring', 'module' => 'f02', 'section' => 'progress'],
                ],
            ],
            'portfolio' => [
                'type' => 'analytics',
                'overline' => 'INTELLIGENCE / PORTFOLIO ANALYSIS',
                'summary' => 'See how future dashboards can segment projects by implementation stage, cycle, theme and agency.',
                'metrics' => [
                    ['label' => 'Example active cycle', 'value' => 'GEF-8'],
                    ['label' => 'Illustrative sectors', 'value' => '4'],
                    ['label' => 'Regions in example', 'value' => '6'],
                    ['label' => 'Estimated allocation', 'value' => '$42m'],
                ],
                'bars' => [
                    ['label' => 'Biodiversity', 'value' => 77],
                    ['label' => 'Climate change', 'value' => 62],
                    ['label' => 'Land degradation', 'value' => 91],
                    ['label' => 'Chemicals / waste', 'value' => 39],
                ],
                'insight' => 'Future segmentation should use project IDs, controlled GEF cycle definitions and validated financial facts from Project portfolio; any displayed funding is fictitious until those integrations are live.',
                'cross_links' => [
                    ['label' => 'GEF funding cycles', 'module' => 'f01', 'section' => 'cycles'],
                    ['label' => 'Funding commitments', 'module' => 'f01', 'section' => 'funding'],
                ],
            ],
            'risks' => [
                'type' => 'table',
                'overline' => 'INTELLIGENCE / SIGNAL REVIEW',
                'summary' => 'Search illustrative risk themes and open a preview dossier. No alerts, predictions or risk scores are generated by a model.',
                'columns' => ['Risk ref', 'Risk theme', 'Sample consequence', 'Responsible function', 'Stage'],
                'filters' => ['Watching', 'Needs review', 'Mitigating'],
                'rows' => [
                    ['cells' => ['DEMO-K01', 'Evidence completeness', 'Reporting confidence', 'M&E assurance', 'Needs review'], 'status' => 'Needs review', 'record' => 'DEMO-K01'],
                    ['cells' => ['DEMO-K02', 'Milestone slippage', 'Delivery schedule', 'Project oversight', 'Watching'], 'status' => 'Watching', 'record' => 'DEMO-K02'],
                    ['cells' => ['DEMO-K03', 'Partner data gaps', 'Portfolio integrity', 'Data steward', 'Mitigating'], 'status' => 'Mitigating', 'record' => 'DEMO-K03'],
                    ['cells' => ['DEMO-K04', 'Delayed document review', 'Approval readiness', 'Records team', 'Watching'], 'status' => 'Watching', 'record' => 'DEMO-K04'],
                ],
                'details' => [
                    'DEMO-K01' => ['title' => 'Evidence completeness', 'description' => 'Sample assurance flag: some reporting examples lack supporting documents.', 'facts' => [['Severity', 'Illustrative medium'], ['Data origin', 'Synthetic fixture'], ['Potential owner', 'M&E assurance'], ['Next step', 'Request document verification']], 'milestones' => ['Flag created', 'Owner review', 'Resolution plan']],
                    'DEMO-K02' => ['title' => 'Milestone slippage', 'description' => 'Example delay signal for an illustrative implementation programme.', 'facts' => [['Severity', 'Illustrative high'], ['Owner', 'Project oversight'], ['Origin', 'Synthetic fixture']], 'milestones' => ['Trend reviewed', 'Mitigation identified']],
                    'DEMO-K03' => ['title' => 'Partner data gaps', 'description' => 'Sample missing metadata issue requiring a steward action.', 'facts' => [['Severity', 'Illustrative low'], ['Owner', 'Portfolio data steward'], ['Origin', 'Synthetic fixture']], 'milestones' => ['Gap noted', 'Remediation drafted']],
                    'DEMO-K04' => ['title' => 'Delayed document review', 'description' => 'Example control issue when reference material remains unverified.', 'facts' => [['Severity', 'Illustrative medium'], ['Owner', 'Records team'], ['Origin', 'Synthetic fixture']], 'milestones' => ['Pending review', 'Escalation preview']],
                ],
                'cross_links' => [
                    ['label' => 'Indicator verification', 'module' => 'f02', 'section' => 'indicators'],
                    ['label' => 'Document repository', 'module' => 'f03', 'section' => 'repository'],
                ],
            ],
            'ai-search' => [
                'type' => 'ai-explorer',
                'overline' => 'INTELLIGENCE / AI DISCOVERY',
                'summary' => 'A clickable, scripted answer preview with explicit evidence links. It is not an AI agent and cannot accept or transmit live questions.',
                'questions' => [
                    [
                        'id' => 'portfolio',
                        'question' => 'What does the demonstration project portfolio cover?',
                        'answer' => 'The fictional project catalogue shows work across biodiversity, climate change, land degradation and chemicals or waste. These records are sample examples only; no live portfolio query has been executed.',
                        'footnote' => 'Example answer assembled from presentation fixtures, not retrieved records.',
                        'evidence' => [
                            ['label' => 'Project portfolio · Project register', 'module' => 'f01', 'section' => 'projects'],
                            ['label' => 'Project portfolio · GEF cycles', 'module' => 'f01', 'section' => 'cycles'],
                        ],
                    ],
                    [
                        'id' => 'results',
                        'question' => 'How will the platform track indicator performance?',
                        'answer' => 'The target workflow links each indicator to its baseline, target, reporting period, project and evidence. The current Monitoring & Evaluation pages are static examples and do not verify actual reported results.',
                        'footnote' => 'Future live answers must preserve reporting period, indicator definition and access permissions.',
                        'evidence' => [
                            ['label' => 'Monitoring & evaluation · Indicators', 'module' => 'f02', 'section' => 'indicators'],
                            ['label' => 'Monitoring & evaluation · Progress', 'module' => 'f02', 'section' => 'progress'],
                        ],
                    ],
                    [
                        'id' => 'evidence',
                        'question' => 'Where could reviewers find supporting documents?',
                        'answer' => 'The proposed process retrieves controlled document metadata from Document management and checks whether the requesting user has access. The current document listings do not contain actual files and are not a verified evidence base.',
                        'footnote' => 'No private files or confidential content are accessed by this frontend preview.',
                        'evidence' => [
                            ['label' => 'Document management · Repository', 'module' => 'f03', 'section' => 'repository'],
                            ['label' => 'Document management · Access review', 'module' => 'f03', 'section' => 'access'],
                        ],
                    ],
                ],
                'cross_links' => [
                    ['label' => 'Portfolio analytics', 'module' => 'f05', 'section' => 'portfolio'],
                    ['label' => 'Document search', 'module' => 'f03', 'section' => 'search'],
                ],
            ],
            'insights' => [
                'type' => 'cards',
                'overline' => 'INTELLIGENCE / BRIEFING LIBRARY',
                'summary' => 'Illustrative briefs indicate how validated analytical findings, citations and review decisions would be curated.',
                'cards' => [
                    ['tag' => 'ILLUSTRATIVE BRIEF', 'title' => 'Portfolio delivery patterns', 'text' => 'A proposed cross-cycle summary with project count definitions and consistent reporting periods.', 'meta' => 'Topic · Portfolio'],
                    ['tag' => 'ILLUSTRATIVE BRIEF', 'title' => 'Evidence quality signals', 'text' => 'Planned completeness and freshness indicators linked to source documents.', 'meta' => 'Topic · Assurance'],
                    ['tag' => 'ILLUSTRATIVE BRIEF', 'title' => 'Funding and results', 'text' => 'A review of how financial progress and verified outputs can be seen together.', 'meta' => 'Topic · Performance'],
                    ['tag' => 'ILLUSTRATIVE BRIEF', 'title' => 'Delivery risk watchlist', 'text' => 'Examples of traceable flags with owners, statuses and mitigation notes.', 'meta' => 'Topic · Risk'],
                ],
                'cross_links' => [['label' => 'Executive dashboard', 'module' => 'f05', 'section' => 'executive']],
            ],
            'reports' => [
                'type' => 'table',
                'overline' => 'INTELLIGENCE / REPORT LIBRARY',
                'summary' => 'Browse fictional reporting products, owners and availability. No report export or scheduled delivery is running.',
                'columns' => ['Report ID', 'Proposed report', 'Audience', 'Format', 'Status'],
                'filters' => ['Draft', 'Review', 'Sample ready'],
                'rows' => [
                    ['cells' => ['DEMO-B01', 'Executive portfolio snapshot', 'Steering committee', 'Dashboard', 'Sample ready'], 'status' => 'Sample ready'],
                    ['cells' => ['DEMO-B02', 'Results assurance brief', 'M&E leadership', 'Report', 'Draft'], 'status' => 'Draft'],
                    ['cells' => ['DEMO-B03', 'Funding and delivery view', 'Programme finance', 'Dashboard', 'Review'], 'status' => 'Review'],
                    ['cells' => ['DEMO-B04', 'Quarterly exception register', 'Programme oversight', 'Spreadsheet', 'Draft'], 'status' => 'Draft'],
                ],
                'cross_links' => [
                    ['label' => 'Monitoring reports', 'module' => 'f02', 'section' => 'reports'],
                    ['label' => 'Workflow inbox', 'module' => 'f04', 'section' => 'inbox'],
                ],
            ],
        ];
    }
}
