<?php

declare(strict_types=1);

namespace App\Modules\IntegratedPlatform\Support\Experience;

/** Public portal & CMS gateway: links to existing working Public portal & CMS routes. No changes to CMS. */
final class PortalGatewayPreview
{
    public static function dashboard(): array
    {
        return [
            'overline' => 'Public portal & CMS / ONE WEBSITE · ONE EDITORIAL WORKSPACE',
            'headline' => 'From editorial work to public experience.',
            'lead' => 'Your existing GEF public portal and Filament content-management system stay in place. This integrated workspace connects their established destinations without introducing a second CMS.',
            'metrics' => [
                ['value' => '2', 'label' => 'Existing application destinations', 'note' => 'Public portal + Filament CMS'],
                ['value' => '6', 'label' => 'Connected frontend work areas', 'note' => 'Pages, news, banners, media, publishing, settings'],
                ['value' => '1', 'label' => 'Shared Laravel application', 'note' => 'No migration and no duplicate website'],
            ],
            'journey' => [
                ['step' => '01', 'label' => 'Author', 'text' => 'Build and revise content in the existing Filament administration panel.'],
                ['step' => '02', 'label' => 'Review', 'text' => 'Inspect saved revisions and the currently available local publication controls.'],
                ['step' => '03', 'label' => 'Publish', 'text' => 'A future Business processes workflow will replace local-only approval controls.'],
                ['step' => '04', 'label' => 'Reach audiences', 'text' => 'Public visitors browse the established /portal routes.'],
            ],
            'cross_links' => [
                ['module' => 'f01', 'label' => 'Projects', 'note' => 'Future portfolio records'],
                ['module' => 'f03', 'label' => 'Documents', 'note' => 'Approved document feeds'],
                ['module' => 'f04', 'label' => 'Workflows', 'note' => 'Future editorial approvals'],
            ],
        ];
    }

    public static function screens(): array
    {
        return [
            'pages' => [
                'overline' => 'PAGE MANAGEMENT',
                'headline' => 'Structure and publish website pages',
                'lead' => 'Navigate directly to the established page editor or see the rendered public pages. Existing draft and revision features remain in Public portal & CMS.',
                'kind' => 'gateway',
                'public_links' => [
                    ['label' => 'Public portal homepage', 'url' => '/portal', 'description' => 'View the live frontend route for site visitors.'],
                    ['label' => 'About the programme', 'url' => '/portal/about', 'description' => 'Inspect the existing public information layout.'],
                    ['label' => 'Programme cycles', 'url' => '/portal/cycles', 'description' => 'Browse GEF cycle presentation pages.'],
                ],
                'admin_links' => [
                    ['label' => 'Manage website pages', 'url' => '/admin/pages', 'description' => 'Open the existing Filament page listing and editors.'],
                    ['label' => 'CMS editorial preview', 'url' => '/cms-preview/pages', 'description' => 'Open the local editorial demonstration view.'],
                ],
                'process' => ['Create or select page', 'Save draft revision', 'Review changes', 'Release to portal'],
                'integration' => 'Project portfolio project content and Document management documents will be supplied by shared services rather than copied into page records.',
            ],
            'news' => [
                'overline' => 'EDITORIAL JOURNAL',
                'headline' => 'News, announcements and stories',
                'lead' => 'Edit structured stories and categories through Filament, then view the public news listing in the existing portal.',
                'kind' => 'gateway',
                'public_links' => [
                    ['label' => 'Public news directory', 'url' => '/portal/news', 'description' => 'See published stories and the public article design.'],
                    ['label' => 'Portal search', 'url' => '/portal/search', 'description' => 'Preview public discovery of content.'],
                ],
                'admin_links' => [
                    ['label' => 'Manage articles', 'url' => '/admin/articles', 'description' => 'Edit story drafts, summaries and publication revisions.'],
                    ['label' => 'Manage news categories', 'url' => '/admin/news-categories', 'description' => 'Organise articles for public discovery.'],
                ],
                'process' => ['Draft story', 'Add category and media', 'Review saved revision', 'Publish selected revision'],
                'integration' => 'Business processes will eventually govern editorial approvals. The existing local publication workflow is retained in the meantime.',
            ],
            'banners' => [
                'overline' => 'HOMEPAGE COMPOSITION',
                'headline' => 'Curate the public homepage',
                'lead' => 'Existing banner drafts and ordering remain inside the Public portal & CMS CMS, with the public homepage available for immediate comparison.',
                'kind' => 'gateway',
                'public_links' => [
                    ['label' => 'View public homepage', 'url' => '/portal', 'description' => 'Inspect the hero and other homepage sections.'],
                ],
                'admin_links' => [
                    ['label' => 'Manage homepage banners', 'url' => '/admin/banners', 'description' => 'Open banner configuration and revision management.'],
                    ['label' => 'CMS banner preview', 'url' => '/cms-preview/banners', 'description' => 'Explore the local editorial presentation.'],
                ],
                'process' => ['Select display content', 'Arrange banner order', 'Preview draft', 'Release selected revision'],
                'integration' => 'Banner content belongs to Public portal & CMS; shared project facts will come from Project portfolio when the integration contracts are ready.',
            ],
            'media' => [
                'overline' => 'EDITORIAL ASSET LIBRARY',
                'headline' => 'Manage and reuse approved imagery',
                'lead' => 'Use the working private media library to upload and catalogue images. Gallery and page delivery remain separate editorial workflows.',
                'kind' => 'gateway',
                'public_links' => [
                    ['label' => 'Public gallery', 'url' => '/portal/gallery', 'description' => 'Browse the existing gallery presentation page.'],
                    ['label' => 'Document catalogue', 'url' => '/portal/documents', 'description' => 'See the public document browsing interface.'],
                ],
                'admin_links' => [
                    ['label' => 'Open media library', 'url' => '/admin/media', 'description' => 'Manage existing image uploads and descriptive metadata.'],
                ],
                'process' => ['Upload and validate', 'Add descriptive metadata', 'Select within CMS', 'Publish referenced content'],
                'integration' => 'Image uploads are working; Phase 5B media-selection integration is paused pending verification.',
            ],
            'publishing' => [
                'overline' => 'PUBLICATION GOVERNANCE',
                'headline' => 'Track the editorial release journey',
                'lead' => 'View the existing editorial audit interface. Production approval rules will be implemented with Business processes; this page does not approve or release content.',
                'kind' => 'gateway',
                'public_links' => [
                    ['label' => 'Inspect public news', 'url' => '/portal/news', 'description' => 'Check what the public news interface displays.'],
                    ['label' => 'Inspect public portal', 'url' => '/portal', 'description' => 'Review the public-facing homepage.'],
                ],
                'admin_links' => [
                    ['label' => 'CMS activity history', 'url' => '/admin/cms-activity', 'description' => 'Open the existing editorial audit interface.'],
                    ['label' => 'Local publishing preview', 'url' => '/cms-preview/publishing', 'description' => 'Explore the demonstration release stages.'],
                ],
                'process' => ['Draft', 'Saved revision', 'Local review / release', 'Public version'],
                'integration' => 'Formal approval gates and delegated permissions belong to Business processes and Identity & administration and are not yet implemented.',
            ],
            'settings' => [
                'overline' => 'WEBSITE CONFIGURATION',
                'headline' => 'Control site navigation and settings',
                'lead' => 'The existing CMS already provides site-menu and configuration editors. Here they are connected to the wider platform navigation.',
                'kind' => 'gateway',
                'public_links' => [
                    ['label' => 'Public portal', 'url' => '/portal', 'description' => 'View the configured public website.'],
                    ['label' => 'Help and guidance', 'url' => '/portal/help', 'description' => 'Open the existing help page.'],
                ],
                'admin_links' => [
                    ['label' => 'Site settings', 'url' => '/admin/settings', 'description' => 'Open Filament website settings management.'],
                    ['label' => 'Navigation menus', 'url' => '/admin/menus', 'description' => 'Open Filament menu management.'],
                ],
                'process' => ['Review current setting', 'Edit draft', 'Check revision', 'Apply local release'],
                'integration' => 'Identity & administration will govern production-wide permissions. Site editorial settings remain managed in Public portal & CMS.',
            ],
        ];
    }
}
