<?php

declare(strict_types=1);

namespace App\Modules\IntegratedPlatform\Support\Experience;

/** Document repository mockups. No file writes or access-policy changes. */
final class DocumentsPreview
{
    public static function dashboard(): array
    {
        return [
            'eyebrow' => 'RECORDS & EVIDENCE',
            'headline' => 'A trusted home for programme knowledge.',
            'lead' => 'Explore official document journeys from intake through classification, version history, access review and controlled publication.',
            'hero_caption' => 'Demonstration document inventory · not official files',
            'metrics' => [
                ['label' => 'Example documents', 'value' => '128', 'note' => 'Synthetic library'],
                ['label' => 'Awaiting review', 'value' => '16', 'note' => 'Illustrative queue'],
                ['label' => 'File classifications', 'value' => '05', 'note' => 'Sample categories'],
                ['label' => 'Version entries', 'value' => '42', 'note' => 'Demonstration history'],
            ],
            'feature_title' => 'One document, complete context',
            'feature_text' => 'Trace a sample document from source to review, linked project, visibility rules and record history.',
            'feature_link' => 'repository',
            'feature_cta' => 'Open document repository',
            'signal' => 'Sample document composition',
            'bars' => [
                ['label' => 'Project', 'value' => 81],
                ['label' => 'Monitoring', 'value' => 62],
                ['label' => 'Policy', 'value' => 37],
                ['label' => 'Communication', 'value' => 51],
            ],
            'activity' => [
                ['label' => 'Document DEMO-D01', 'detail' => 'Record preview and version link available', 'section' => 'repository'],
                ['label' => 'Classification matrix', 'detail' => 'Example retention and access categories', 'section' => 'classification'],
                ['label' => 'Access review', 'detail' => 'Approval journey visualised, no permissions changed', 'section' => 'access'],
            ],
        ];
    }

    public static function screens(): array
    {
        return [
            'repository' => [
                'type' => 'table',
                'overline' => 'EDMS / REPOSITORY',
                'summary' => 'Find programme documents by classification, ownership, project and publication status.',
                'columns' => ['Record ID', 'Document name', 'Classification', 'Linked project', 'State'],
                'filters' => ['Draft', 'Controlled', 'Public sample', 'Review'],
                'rows' => [
                    ['cells' => ['DEMO-D01', 'Project initiation brief', 'Project record', 'DEMO-P01', 'Controlled'], 'status' => 'Controlled', 'record' => 'DEMO-D01'],
                    ['cells' => ['DEMO-D02', 'Quarterly monitoring report', 'M&E evidence', 'DEMO-P02', 'Review'], 'status' => 'Review', 'record' => 'DEMO-D02'],
                    ['cells' => ['DEMO-D03', 'Environmental safeguards note', 'Safeguards', 'DEMO-P03', 'Draft'], 'status' => 'Draft', 'record' => 'DEMO-D03'],
                    ['cells' => ['DEMO-D04', 'Programme overview leaflet', 'Public communication', 'Portfolio', 'Public sample'], 'status' => 'Public sample', 'record' => 'DEMO-D04'],
                ],
                'details' => [
                    'DEMO-D01' => ['title' => 'Project initiation brief', 'description' => 'Illustrative document metadata preview. This is not a real downloadable file.', 'facts' => [['Document ID', 'DEMO-D01'], ['Class', 'Project record'], ['Linked project', 'DEMO-P01'], ['Example version', '1.2'], ['Example access', 'Controlled'], ['Storage', 'No underlying file']], 'milestones' => ['Metadata captured', 'Review requested', 'Version recorded']],
                    'DEMO-D02' => ['title' => 'Quarterly monitoring report', 'description' => 'Illustrative monitoring evidence record.', 'facts' => [['Document ID', 'DEMO-D02'], ['Class', 'M&E evidence'], ['Linked project', 'DEMO-P02'], ['Status', 'Review'], ['Storage', 'No underlying file']], 'milestones' => ['Draft authored', 'Reviewer assigned']],
                    'DEMO-D03' => ['title' => 'Environmental safeguards note', 'description' => 'Example safeguards record with draft-only visibility.', 'facts' => [['Document ID', 'DEMO-D03'], ['Class', 'Safeguards'], ['State', 'Draft']], 'milestones' => ['Draft created']],
                    'DEMO-D04' => ['title' => 'Programme overview leaflet', 'description' => 'Illustrative public-document classification, not actual publication.', 'facts' => [['Document ID', 'DEMO-D04'], ['Class', 'Public communication'], ['State', 'Public sample']], 'milestones' => ['Metadata', 'Illustrative editorial approval']],
                ],
                'cross_links' => [['label' => 'Project portfolio project register', 'module' => 'f01', 'section' => 'projects'], ['label' => 'Monitoring & evaluation monitoring reports', 'module' => 'f02', 'section' => 'reports']],
            ],
            'upload' => [
                'type' => 'form',
                'overline' => 'EDMS / FILE INTAKE',
                'summary' => 'Demonstration intake form showing the metadata and validation requirements before official files may be stored.',
                'groups' => [
                    ['title' => '01 / Document identity', 'fields' => [['label' => 'Title', 'placeholder' => 'Document name'], ['label' => 'Classification', 'placeholder' => 'Select classification', 'type' => 'select', 'options' => ['Project', 'M&E', 'Policy', 'Public']], ['label' => 'Linked project', 'placeholder' => 'DEMO-P01'], ['label' => 'Description', 'placeholder' => 'Purpose and document summary', 'type' => 'textarea']]],
                    ['title' => '02 / Governance', 'fields' => [['label' => 'Document owner', 'placeholder' => 'Accountable officer'], ['label' => 'Version label', 'placeholder' => 'e.g. 1.0'], ['label' => 'Access level', 'placeholder' => 'Choose level', 'type' => 'select', 'options' => ['Restricted', 'Internal', 'Public after approval']], ['label' => 'File attachment', 'placeholder' => 'File intake will activate in Document management backend phase', 'type' => 'file']]],
                ],
                'cross_links' => [['label' => 'Classification rules', 'module' => 'f03', 'section' => 'classification']],
            ],
            'versions' => [
                'type' => 'timeline',
                'overline' => 'EDMS / CHANGE HISTORY',
                'summary' => 'Trace a sample record through successive document revisions and review actions.',
                'steps' => [
                    ['title' => 'Version 1.0 · Initial draft', 'detail' => 'DEMO-D01 example created with required metadata.', 'state' => 'Illustrative start'],
                    ['title' => 'Version 1.1 · Reviewer notes', 'detail' => 'Comments recorded and ownership confirmed.', 'state' => 'Illustrative review'],
                    ['title' => 'Version 1.2 · Controlled revision', 'detail' => 'Proposed file replacement and new checksum.', 'state' => 'Illustrative current'],
                ],
                'cross_links' => [['label' => 'Document repository', 'module' => 'f03', 'section' => 'repository']],
            ],
            'classification' => [
                'type' => 'cards',
                'overline' => 'EDMS / TAXONOMY',
                'summary' => 'Document types, confidentiality and provenance rules can be applied consistently across modules.',
                'cards' => [
                    ['tag' => 'DEMO CLASS 01', 'title' => 'Project records', 'text' => 'Project agreements, design papers and implementation correspondence.', 'meta' => 'Illustrative retention: project lifecycle'],
                    ['tag' => 'DEMO CLASS 02', 'title' => 'Monitoring evidence', 'text' => 'Indicator submissions, verification materials and evaluation notes.', 'meta' => 'Illustrative access: internal'],
                    ['tag' => 'DEMO CLASS 03', 'title' => 'Policies & guidance', 'text' => 'Approved guidance, circulars and reference documentation.', 'meta' => 'Illustrative access: controlled'],
                    ['tag' => 'DEMO CLASS 04', 'title' => 'Public communications', 'text' => 'Public documents released through the separate Public portal & CMS publication process.', 'meta' => 'Illustrative access: publication pending'],
                ],
                'cross_links' => [['label' => 'Document intake', 'module' => 'f03', 'section' => 'upload']],
            ],
            'search' => [
                'type' => 'table',
                'overline' => 'EDMS / DISCOVERY',
                'summary' => 'Search and filter the demonstration document index. Filtering is functional in-browser, with no backend search.',
                'columns' => ['Record ID', 'Title', 'Record type', 'Cycle', 'State'],
                'filters' => ['Controlled', 'Review', 'Public sample', 'Draft'],
                'rows' => [
                    ['cells' => ['DEMO-D01', 'Project initiation brief', 'Project record', 'GEF-8', 'Controlled'], 'status' => 'Controlled'],
                    ['cells' => ['DEMO-D02', 'Quarterly monitoring report', 'Monitoring', 'GEF-8', 'Review'], 'status' => 'Review'],
                    ['cells' => ['DEMO-D03', 'Environmental safeguards note', 'Safeguards', 'GEF-7', 'Draft'], 'status' => 'Draft'],
                    ['cells' => ['DEMO-D04', 'Programme overview leaflet', 'Communication', 'GEF-8', 'Public sample'], 'status' => 'Public sample'],
                ],
                'cross_links' => [['label' => 'Open repository', 'module' => 'f03', 'section' => 'repository']],
            ],
            'access' => [
                'type' => 'workflow',
                'overline' => 'EDMS / ACCESS & CONTROL',
                'summary' => 'See how access to official evidence could be reviewed without exposing restricted content.',
                'steps' => [
                    ['title' => 'Access requested', 'detail' => 'User identifies the requested document and justified purpose.', 'state' => 'Preview'],
                    ['title' => 'Classification checked', 'detail' => 'Document owner and confidentiality level are verified.', 'state' => 'Preview'],
                    ['title' => 'Authorised decision', 'detail' => 'An approved role accepts or refuses access with recorded reasoning.', 'state' => 'Backend pending'],
                    ['title' => 'Audit trail', 'detail' => 'Record the request, outcome and access history.', 'state' => 'Backend pending'],
                ],
                'cross_links' => [['label' => 'Version history', 'module' => 'f03', 'section' => 'versions']],
            ],
        ];
    }
}
