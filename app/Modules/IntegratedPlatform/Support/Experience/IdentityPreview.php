<?php

declare(strict_types=1);

namespace App\Modules\IntegratedPlatform\Support\Experience;

/** Identity & administration synthetic identity designs. These are NOT real users, roles, policies or events. */
final class IdentityPreview
{
    public static function dashboard(): array
    {
        return [
            'overline' => 'Identity & administration / IDENTITY · ACCESS · ADMINISTRATION',
            'headline' => 'A clear view of access across the platform.',
            'lead' => 'Explore the proposed user directory, role model, capability boundaries and audit interfaces. This is a presentation of Identity & administration, not an operational identity-management system.',
            'metrics' => [
                ['value' => '6', 'label' => 'Proposed role templates', 'note' => 'Design examples, not assigned roles'],
                ['value' => '7', 'label' => 'Functional modules', 'note' => 'Project portfolio–Identity & administration within one workspace'],
                ['value' => '1', 'label' => 'Current demo authorization gate', 'note' => 'Administrator access uses gef-demo-cms'],
            ],
            'journey' => [
                ['step' => '01', 'label' => 'Identify', 'text' => 'Authenticate through the future shared Identity & administration identity provider.'],
                ['step' => '02', 'label' => 'Assign', 'text' => 'Provision only the roles and capabilities needed for each person.'],
                ['step' => '03', 'label' => 'Verify', 'text' => 'Enforce server-side permissions in every module and action.'],
                ['step' => '04', 'label' => 'Audit', 'text' => 'Record security-relevant events for authorized review.'],
            ],
            'cross_links' => [
                ['module' => 'f04', 'label' => 'Approval workflows', 'note' => 'Delegated review authority'],
                ['module' => 'f03', 'label' => 'Document access', 'note' => 'Records permissions'],
                ['module' => 'f06', 'label' => 'Public portal & CMS', 'note' => 'Editorial roles'],
            ],
        ];
    }

    public static function screens(): array
    {
        return [
            'users' => [
                'kind' => 'directory',
                'overline' => 'IDENTITY DIRECTORY / SAMPLE RECORDS',
                'headline' => 'People and account access',
                'lead' => 'Preview an administrative user register with filters, account summaries and role visibility. All entries here are invented for demonstration.',
                'rows' => [
                    ['code' => 'DEMO-U01', 'name' => 'Amina Njeri', 'team' => 'Programme office', 'role' => 'Portfolio editor', 'status' => 'Enabled'],
                    ['code' => 'DEMO-U02', 'name' => 'David Otieno', 'team' => 'M&E team', 'role' => 'M&E reviewer', 'status' => 'Enabled'],
                    ['code' => 'DEMO-U03', 'name' => 'Leah Mwangi', 'team' => 'Communications', 'role' => 'CMS administrator', 'status' => 'Enabled'],
                    ['code' => 'DEMO-U04', 'name' => 'Peter Kariuki', 'team' => 'Records office', 'role' => 'Document custodian', 'status' => 'Invitation pending'],
                    ['code' => 'DEMO-U05', 'name' => 'Nadia Wekesa', 'team' => 'Governance', 'role' => 'Workflow approver', 'status' => 'Enabled'],
                    ['code' => 'DEMO-U06', 'name' => 'Samuel Kibet', 'team' => 'Management', 'role' => 'Executive viewer', 'status' => 'Suspended (example)'],
                ],
                'details' => [
                    'DEMO-U01' => ['title' => 'Amina Njeri — hypothetical account', 'facts' => [['Unit', 'Programme office'], ['Access profile', 'Portfolio editor'], ['Proposed scope', 'Project portfolio portfolio screens'], ['Account', 'Synthetic example; does not exist in users table']]],
                    'DEMO-U02' => ['title' => 'David Otieno — hypothetical account', 'facts' => [['Unit', 'Monitoring & Evaluation'], ['Access profile', 'M&E reviewer'], ['Proposed scope', 'Monitoring & evaluation monitoring records'], ['Account', 'Synthetic example; does not exist in users table']]],
                    'DEMO-U03' => ['title' => 'Leah Mwangi — hypothetical account', 'facts' => [['Unit', 'Communications'], ['Access profile', 'CMS administrator'], ['Proposed scope', 'Public portal & CMS editorial screens'], ['Account', 'Synthetic example; does not exist in users table']]],
                    'DEMO-U04' => ['title' => 'Peter Kariuki — hypothetical account', 'facts' => [['Unit', 'Records office'], ['Access profile', 'Document custodian'], ['Proposed scope', 'Document management document metadata'], ['Account', 'Synthetic example; does not exist in users table']]],
                    'DEMO-U05' => ['title' => 'Nadia Wekesa — hypothetical account', 'facts' => [['Unit', 'Governance'], ['Access profile', 'Workflow approver'], ['Proposed scope', 'Business processes routed approvals'], ['Account', 'Synthetic example; does not exist in users table']]],
                    'DEMO-U06' => ['title' => 'Samuel Kibet — hypothetical account', 'facts' => [['Unit', 'Management'], ['Access profile', 'Executive viewer'], ['Proposed scope', 'Analytics & intelligence analytics read-only'], ['Account', 'Synthetic example; does not exist in users table']]],
                ],
                'aside' => 'Actual demo account creation continues through the existing authentication tooling. This directory performs no identity lookups or user updates.',
            ],
            'roles' => [
                'kind' => 'roles',
                'overline' => 'ROLE LIBRARY / PROPOSED MODEL',
                'headline' => 'Responsibilities before entitlements',
                'lead' => 'Six role templates demonstrate how future responsibilities may be divided across GEF modules. They are not provisioned or enforced.',
                'roles' => [
                    ['name' => 'Portfolio editor', 'code' => 'PR', 'scope' => 'Project and cycle catalogue', 'detail' => 'Propose and maintain project drafts; submit for review.'],
                    ['name' => 'M&E reviewer', 'code' => 'M&E', 'scope' => 'Indicators and reporting', 'detail' => 'Review monitoring values, milestones and evidence.'],
                    ['name' => 'Document custodian', 'code' => 'DOC', 'scope' => 'Official document repository', 'detail' => 'Classify documents and manage controlled versions.'],
                    ['name' => 'Workflow approver', 'code' => 'BPM', 'scope' => 'Assigned workflow stages', 'detail' => 'Take actions only on explicitly assigned approval tasks.'],
                    ['name' => 'Executive viewer', 'code' => 'BI', 'scope' => 'Approved portfolio intelligence', 'detail' => 'See authorized dashboards without editing source records.'],
                    ['name' => 'CMS administrator', 'code' => 'CMS', 'scope' => 'Editorial and public content', 'detail' => 'Manage pages and editorial content in the existing CMS.'],
                ],
                'aside' => 'In production, a user may hold more than one role. Each permission must also be enforced within the module service.',
            ],
            'permissions' => [
                'kind' => 'matrix',
                'overline' => 'CAPABILITY BOUNDARIES / DESIGN',
                'headline' => 'Access by module and responsibility',
                'lead' => 'A sample matrix of future permissions. These labels do not represent the permissions granted by today\'s demo gate.',
                'modules' => ['Projects', 'M&E', 'Documents', 'Workflows', 'Analytics', 'Portal & CMS'],
                'rows' => [
                    ['name' => 'Portfolio editor', 'values' => ['Draft', 'View', 'View', 'Submit', 'View', '—']],
                    ['name' => 'M&E reviewer', 'values' => ['View', 'Review', 'View', 'Submit', 'View', '—']],
                    ['name' => 'Document custodian', 'values' => ['View', 'View', 'Manage', 'Submit', '—', 'View']],
                    ['name' => 'Workflow approver', 'values' => ['View', 'View', 'View', 'Approve', 'View', '—']],
                    ['name' => 'Executive viewer', 'values' => ['View', 'View', 'View', 'View', 'View', 'View']],
                    ['name' => 'CMS administrator', 'values' => ['View', 'View', 'View', 'Submit', 'View', 'Manage']],
                ],
                'aside' => 'The active local admin check is gef-demo-cms, not this illustrative matrix. Future Identity & administration identity integration is needed for fine-grained authorization.',
            ],
            'profiles' => [
                'kind' => 'profile',
                'overline' => 'ACCOUNT SETTINGS / CURRENT SESSION',
                'headline' => 'A clear personal access profile',
                'lead' => 'View the current signed-in demo account and a proposed account-preferences layout. This screen does not change credentials, names, emails or preferences.',
                'aside' => 'The existing /members/profile page is the current application profile route. Production profile editing will require Identity & administration identity integration.',
            ],
            'audit' => [
                'kind' => 'timeline',
                'overline' => 'SECURITY EVENT DESIGN / SYNTHETIC',
                'headline' => 'A traceable access story',
                'lead' => 'Explore how future sign-ins, permission changes and account reviews could be displayed. These are invented events, not a real access log.',
                'events' => [
                    ['id' => 'DEMO-E01', 'when' => '09:40', 'type' => 'Role review', 'detail' => 'A hypothetical administrator reviews a proposed workflow-approver role.'],
                    ['id' => 'DEMO-E02', 'when' => '10:15', 'type' => 'Access request', 'detail' => 'A fictional records custodian requests access to a restricted folder.'],
                    ['id' => 'DEMO-E03', 'when' => '11:30', 'type' => 'Session review', 'detail' => 'An example policy flags a stale authenticated session for review.'],
                    ['id' => 'DEMO-E04', 'when' => '14:05', 'type' => 'Permission check', 'detail' => 'A hypothetical approval action is checked against assigned capabilities.'],
                ],
                'aside' => 'For real editorial activity, the existing Filament CMS has a separate administrative audit page. It is not a substitute for future security-event logging.',
            ],
            'configuration' => [
                'kind' => 'settings',
                'overline' => 'PLATFORM SECURITY POSTURE / PLAN',
                'headline' => 'One place for administrative policies',
                'lead' => 'Proposed platform-wide configuration panels for future identity and security services. All settings below are illustrative and not persisted.',
                'cards' => [
                    ['label' => 'Authentication provider', 'value' => 'Shared identity (future)', 'detail' => 'Federated sign-in and verified user lifecycle.'],
                    ['label' => 'Session controls', 'value' => 'Policy design', 'detail' => 'Idle timeout, sign-out and token lifecycle.'],
                    ['label' => 'Role assignments', 'value' => 'Approval model', 'detail' => 'Least-privilege role changes and review trail.'],
                    ['label' => 'Access recertification', 'value' => 'Scheduled review', 'detail' => 'Periodic entitlement confirmation.'],
                    ['label' => 'Audit retention', 'value' => 'Retention policy', 'detail' => 'Controlled retention and restricted audit access.'],
                    ['label' => 'Module entitlements', 'value' => 'Project portfolio–Identity & administration scope', 'detail' => 'Service-enforced capabilities by action and record.'],
                ],
                'aside' => 'Changing actual session, authentication, authorisation and audit settings requires production Identity & administration backend work; this preview intentionally exposes no save endpoint.',
            ],
        ];
    }
}
