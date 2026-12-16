<?php

declare(strict_types=1);

namespace App\Modules\IntegratedPlatform\Support\Experience;

/** S05: frontend demonstration fixtures; no model access, writes or approvals. */
final class WorkflowPreview
{
    public static function dashboard(): array
    {
        return [
            'eyebrow' => 'PROCESS OPERATIONS DESK',
            'headline' => 'Every decision has a clear next step.',
            'lead' => 'Follow requests, approval stages, assignments and process records across one coordinated GEF workspace.',
            'hero_caption' => 'Fictional workflow activity · demonstration mode only',
            'metrics' => [
                ['label' => 'Sample open tasks', 'value' => '18', 'note' => 'Illustrative workload'],
                ['label' => 'Awaiting review', 'value' => '07', 'note' => 'Sample queue'],
                ['label' => 'Process templates', 'value' => '05', 'note' => 'Proposed patterns'],
                ['label' => 'Escalation examples', 'value' => '02', 'note' => 'No real alerts sent'],
            ],
            'feature_title' => 'Decisions supported by evidence',
            'feature_text' => 'The future workflow engine will connect Project portfolio project submissions and Document management evidence with Identity & administration role controls. Here the complete screen journey is visible without executing decisions.',
            'feature_link' => 'approvals',
            'feature_cta' => 'Explore approval board',
            'signal' => 'Illustrative stage capacity',
            'bars' => [
                ['label' => 'Intake', 'value' => 58],
                ['label' => 'Check', 'value' => 74],
                ['label' => 'Review', 'value' => 91],
                ['label' => 'Close', 'value' => 42],
            ],
            'activity' => [
                ['label' => 'DEMO-W01 · Programme amendment', 'detail' => 'Sample request currently awaiting technical review', 'section' => 'approvals'],
                ['label' => 'Illustrative assignment inbox', 'detail' => 'Preview task ownership and priority filters', 'section' => 'inbox'],
                ['label' => 'Process activity trail', 'detail' => 'See the proposed immutable workflow timeline', 'section' => 'history'],
            ],
        ];
    }

    public static function screens(): array
    {
        return [
            'inbox' => [
                'type' => 'table',
                'overline' => 'WORKFLOWS / ASSIGNED TASKS',
                'summary' => 'Search and filter a realistic review inbox. Open a fictional task to inspect its proposed dossier and routing.',
                'columns' => ['Reference', 'Assigned task', 'Owner group', 'Priority', 'Stage'],
                'filters' => ['New', 'In review', 'Awaiting evidence', 'Escalated'],
                'rows' => [
                    ['cells' => ['DEMO-W01', 'Programme scope amendment', 'Technical review', 'High', 'In review'], 'status' => 'In review', 'record' => 'DEMO-W01'],
                    ['cells' => ['DEMO-W02', 'Quarterly evidence submission', 'M&E coordinator', 'Normal', 'New'], 'status' => 'New', 'record' => 'DEMO-W02'],
                    ['cells' => ['DEMO-W03', 'Budget reallocation request', 'Finance reviewer', 'High', 'Awaiting evidence'], 'status' => 'Awaiting evidence', 'record' => 'DEMO-W03'],
                    ['cells' => ['DEMO-W04', 'Document release clearance', 'Records manager', 'Urgent', 'Escalated'], 'status' => 'Escalated', 'record' => 'DEMO-W04'],
                    ['cells' => ['DEMO-W05', 'Project milestone validation', 'Programme lead', 'Normal', 'In review'], 'status' => 'In review', 'record' => 'DEMO-W05'],
                ],
                'details' => self::sampleDossiers(),
                'cross_links' => [
                    ['label' => 'Approval queue', 'module' => 'f04', 'section' => 'approvals'],
                    ['label' => 'Project register', 'module' => 'f01', 'section' => 'projects'],
                    ['label' => 'Document access review', 'module' => 'f03', 'section' => 'access'],
                ],
            ],
            'submissions' => [
                'type' => 'form',
                'overline' => 'WORKFLOWS / REQUEST INTAKE',
                'summary' => 'A guided submission mock-up showing the proposed request, scope, evidence and routing fields. No request is saved.',
                'groups' => [
                    ['title' => '01 / Request context', 'fields' => [
                        ['label' => 'Request type', 'type' => 'select', 'placeholder' => 'Select workflow', 'options' => ['Project amendment', 'Evidence acceptance', 'Publication clearance', 'Funding adjustment']],
                        ['label' => 'Related project', 'placeholder' => 'Select an approved Project portfolio project'],
                        ['label' => 'Requested by', 'placeholder' => 'Current authenticated user'],
                        ['label' => 'Reason and supporting context', 'type' => 'textarea', 'placeholder' => 'Describe the change and expected impact'],
                    ]],
                    ['title' => '02 / Review and evidence', 'fields' => [
                        ['label' => 'Priority', 'type' => 'select', 'placeholder' => 'Select priority', 'options' => ['Normal', 'High', 'Urgent']],
                        ['label' => 'Responsible unit', 'placeholder' => 'Select assigned unit'],
                        ['label' => 'Supporting document reference', 'placeholder' => 'Link to controlled Document management document'],
                        ['label' => 'Required decision date', 'placeholder' => 'YYYY-MM-DD'],
                    ]],
                ],
                'cross_links' => [
                    ['label' => 'Process catalogue', 'module' => 'f04', 'section' => 'processes'],
                    ['label' => 'Document repository', 'module' => 'f03', 'section' => 'repository'],
                ],
            ],
            'approvals' => [
                'type' => 'approval-board',
                'overline' => 'WORKFLOWS / DECISION DESK',
                'summary' => 'A staged approval board illustrating ownership, evidence checks and final disposition. Cards open demonstration dossiers; none can be moved or approved.',
                'lanes' => [
                    ['label' => 'Submitted', 'note' => 'New intake', 'items' => [
                        ['code' => 'DEMO-W02', 'title' => 'Quarterly evidence submission', 'owner' => 'M&E coordinator', 'detail' => 'Initial verification pending'],
                        ['code' => 'DEMO-W06', 'title' => 'Partner onboarding review', 'owner' => 'Programme support', 'detail' => 'Documentation check'],
                    ]],
                    ['label' => 'Technical check', 'note' => 'Completeness', 'items' => [
                        ['code' => 'DEMO-W01', 'title' => 'Programme scope amendment', 'owner' => 'Technical reviewer', 'detail' => 'Impact assessment'],
                    ]],
                    ['label' => 'Decision pending', 'note' => 'Approver review', 'items' => [
                        ['code' => 'DEMO-W03', 'title' => 'Budget reallocation request', 'owner' => 'Finance reviewer', 'detail' => 'Evidence requested'],
                        ['code' => 'DEMO-W04', 'title' => 'Document release clearance', 'owner' => 'Records manager', 'detail' => 'Role check required'],
                    ]],
                    ['label' => 'Outcome recorded', 'note' => 'Sample closure', 'items' => [
                        ['code' => 'DEMO-W07', 'title' => 'Completed milestone review', 'owner' => 'Programme lead', 'detail' => 'Illustrative close-out'],
                    ]],
                ],
                'details' => self::sampleDossiers(),
                'cross_links' => [
                    ['label' => 'Workflow history', 'module' => 'f04', 'section' => 'history'],
                    ['label' => 'Document access review', 'module' => 'f03', 'section' => 'access'],
                ],
            ],
            'processes' => [
                'type' => 'cards',
                'overline' => 'WORKFLOWS / PROCESS TEMPLATES',
                'summary' => 'An example catalogue of governable approval patterns and hand-offs. No workflow templates have been configured in the backend.',
                'cards' => [
                    ['tag' => 'REQUEST / REVIEW', 'title' => 'Project change control', 'text' => 'Initiation, evidence check, technical endorsement and recorded programme decision.', 'meta' => 'Sample · 4 stages'],
                    ['tag' => 'CONTENT / RELEASE', 'title' => 'Publication clearance', 'text' => 'Draft submission, editorial validation, approval and public release through Public portal & CMS.', 'meta' => 'Sample · 4 stages'],
                    ['tag' => 'FINANCE / REVIEW', 'title' => 'Funding adjustment', 'text' => 'Proposed adjustment, financial review, delegated approval and notification.', 'meta' => 'Sample · 5 stages'],
                    ['tag' => 'RECORDS / ACCESS', 'title' => 'Document access request', 'text' => 'Eligibility, classification check, owner decision and traceable audit outcome.', 'meta' => 'Sample · 3 stages'],
                    ['tag' => 'RESULTS / ASSURANCE', 'title' => 'Indicator verification', 'text' => 'Reported result, data quality checks, evidence review and approval state.', 'meta' => 'Sample · 4 stages'],
                ],
                'cross_links' => [['label' => 'Request submission', 'module' => 'f04', 'section' => 'submissions']],
            ],
            'history' => [
                'type' => 'timeline',
                'overline' => 'WORKFLOWS / AUDIT TRAIL',
                'summary' => 'Proposed lifecycle of a request with ownership, timestamps and evidence references. Entries shown are illustrative, not actual audit records.',
                'steps' => [
                    ['title' => 'Request submitted', 'detail' => 'Fictional DEMO-W01 received with project reference and business justification.', 'state' => 'Demo · 09:15'],
                    ['title' => 'Completeness validated', 'detail' => 'Required fields and supporting evidence checked by the intake rule.', 'state' => 'Demo · 09:22'],
                    ['title' => 'Technical review assigned', 'detail' => 'An authorised reviewer receives the task and due-date context.', 'state' => 'Demo · 10:04'],
                    ['title' => 'Evidence requested', 'detail' => 'Reviewer asks for an updated impact note from the project owner.', 'state' => 'Demo · 11:38'],
                    ['title' => 'Approval and retention', 'detail' => 'A future signed decision will be recorded with actor, time and immutable event history.', 'state' => 'Backend pending'],
                ],
                'cross_links' => [
                    ['label' => 'Document version history', 'module' => 'f03', 'section' => 'versions'],
                    ['label' => 'Workflow inbox', 'module' => 'f04', 'section' => 'inbox'],
                ],
            ],
            'notifications' => [
                'type' => 'table',
                'overline' => 'WORKFLOWS / NOTIFICATION CENTRE',
                'summary' => 'Preview how assignments, reminders, escalations and completed decisions will appear. No messages are sent.',
                'columns' => ['Alert ID', 'Notification', 'Audience', 'Sample time', 'Status'],
                'filters' => ['Unread', 'Read', 'Attention'],
                'rows' => [
                    ['cells' => ['DEMO-N01', 'New approval task assigned', 'Technical reviewer', '09:15', 'Unread'], 'status' => 'Unread'],
                    ['cells' => ['DEMO-N02', 'Supporting evidence requested', 'Project owner', '10:42', 'Attention'], 'status' => 'Attention'],
                    ['cells' => ['DEMO-N03', 'Review reminder', 'Programme lead', 'Yesterday', 'Unread'], 'status' => 'Unread'],
                    ['cells' => ['DEMO-N04', 'Sample workflow completed', 'Submitting officer', 'Monday', 'Read'], 'status' => 'Read'],
                ],
                'cross_links' => [['label' => 'Workflow inbox', 'module' => 'f04', 'section' => 'inbox']],
            ],
        ];
    }

    /** Whitelisted sample dossiers shown when a user opens a board or inbox item. */
    private static function sampleDossiers(): array
    {
        return [
            'DEMO-W01' => ['title' => 'Programme scope amendment', 'description' => 'Fictional project change record awaiting technical evaluation.', 'facts' => [['Stage', 'Technical check'], ['Requested by', 'Demonstration programme team'], ['Priority', 'High'], ['Next action', 'Impact assessment'], ['Evidence', 'Proposed Document management record link']], 'milestones' => ['Submitted', 'Completeness review', 'Technical check']],
            'DEMO-W02' => ['title' => 'Quarterly evidence submission', 'description' => 'Fictional request for validation of reported indicator evidence.', 'facts' => [['Stage', 'Submitted'], ['Owner', 'M&E coordinator'], ['Priority', 'Normal'], ['Data', 'Synthetic']], 'milestones' => ['Submission', 'Evidence screening']],
            'DEMO-W03' => ['title' => 'Budget reallocation request', 'description' => 'Illustrative finance change requiring independent review.', 'facts' => [['Stage', 'Decision pending'], ['Owner', 'Finance reviewer'], ['Evidence state', 'Additional notes needed'], ['Data', 'Synthetic']], 'milestones' => ['Submission', 'Finance review']],
            'DEMO-W04' => ['title' => 'Document release clearance', 'description' => 'Fictional permission-gated document publication request.', 'facts' => [['Stage', 'Decision pending'], ['Owner', 'Records manager'], ['Risk', 'Access classification'], ['Data', 'Synthetic']], 'milestones' => ['Submission', 'Classification check']],
            'DEMO-W05' => ['title' => 'Project milestone validation', 'description' => 'Illustrative control point before a milestone is verified.', 'facts' => [['Stage', 'In review'], ['Owner', 'Programme lead'], ['Data', 'Synthetic']], 'milestones' => ['Reported', 'Awaiting verification']],
            'DEMO-W06' => ['title' => 'Partner onboarding review', 'description' => 'Example administrative request for partner information validation.', 'facts' => [['Stage', 'Submitted'], ['Owner', 'Programme support'], ['Data', 'Synthetic']], 'milestones' => ['Received', 'Document review']],
            'DEMO-W07' => ['title' => 'Completed milestone review', 'description' => 'Example of the final recorded state; no actual approval was performed.', 'facts' => [['Stage', 'Sample close-out'], ['Owner', 'Programme lead'], ['Data', 'Synthetic']], 'milestones' => ['Submitted', 'Reviewed', 'Recorded']],
        ];
    }
}
