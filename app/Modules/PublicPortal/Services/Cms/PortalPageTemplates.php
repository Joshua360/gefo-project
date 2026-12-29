<?php

namespace App\Modules\PublicPortal\Services\Cms;

/** Approved, versioned layouts for the eight fixed inner portal pages. */
final class PortalPageTemplates
{
    public const KEYS = [
        'about' => 'about_v1',
        'cycles' => 'cycles_v1',
        'projects' => 'projects_v1',
        'news' => 'news_v1',
        'gallery' => 'gallery_v1',
        'documents' => 'documents_v1',
        'community' => 'community_v1',
        'contact' => 'contact_v1',
    ];

    public const TYPES = [
        'portal_intro', 'portal_feature_cards', 'portal_notice', 'portal_cycles_grid',
        'portal_project_directory', 'portal_news_grid', 'portal_gallery',
        'portal_document_directory', 'portal_community_preview',
        'portal_contact_details', 'portal_enquiry_preview',
    ];

    public static function keyFor(string $slug): ?string
    {
        return self::KEYS[$slug] ?? null;
    }

    public static function slugFor(string $key): ?string
    {
        $slug = array_search($key, self::KEYS, true);
        return is_string($slug) ? $slug : null;
    }

    private static function block(string $type, array $data): array
    {
        return ['type' => $type, 'data' => ['visible' => true] + $data];
    }

    public static function defaults(string $slug): array
    {
        return match ($slug) {
            'about' => [
                self::block('portal_intro', [
                    'eyebrow' => 'ONE INTEGRATED PLATFORM', 'heading' => 'Connecting project information to the public.',
                    'body' => 'The planned portal brings approved project information, environmental progress, programme news and public reports together. It is part of the shared Laravel platform, not a separate data register.',
                    'image_key' => 'photo-sustainability', 'image_alt' => 'Illustrative environmental landscape',
                    'cta_label' => 'Explore projects', 'cta_target' => 'projects',
                ]),
                self::block('portal_feature_cards', [
                    'eyebrow' => 'OUR PURPOSE', 'heading' => 'Discover, understand and engage',
                    'card1_title' => 'Portfolio transparency', 'card1_body' => 'Explore projects, cycles and approved funding information in a single place.',
                    'card2_title' => 'Knowledge and progress', 'card2_body' => 'Access published project updates, public reports and environmental insights.',
                    'card3_title' => 'Public engagement', 'card3_body' => 'Find information, participate in moderated discussions and follow programme news.',
                ]),
                self::block('portal_notice', [
                    'heading' => 'About GEF and the national focal point',
                    'body' => 'Official mandate, institutional descriptions, partner logos and contact information will be added following stakeholder approval.',
                    'badge' => 'Official editorial copy pending',
                ]),
            ],
            'cycles' => [
                self::block('portal_cycles_grid', ['heading' => 'Explore GEF funding cycles']),
                self::block('portal_notice', [
                    'heading' => 'Prefer to search across cycles?',
                    'body' => 'Filter by project name, focal area, implementing agency or status.',
                    'cta_label' => 'All projects', 'cta_target' => 'projects',
                ]),
            ],
            'projects' => [
                self::block('portal_project_directory', [
                    'heading' => 'Project catalogue',
                    'body' => 'Browse sample project records using the existing search and filter controls.',
                ]),
            ],
            'news' => [
                self::block('portal_news_grid', ['heading' => 'Latest news & media']),
                self::block('portal_notice', [
                    'heading' => 'Explore environmental imagery',
                    'body' => 'The gallery is prepared for approved photographs and other media from the shared document module.',
                    'cta_label' => 'Open gallery', 'cta_target' => 'gallery',
                ]),
            ],
            'gallery' => [
                self::block('portal_gallery', [
                    'heading' => 'Environmental image gallery',
                    'body' => 'These illustrative images provide visual context; they do not document verified GEF projects or events.',
                ]),
            ],
            'documents' => [
                self::block('portal_notice', [
                    'heading' => 'Reports and resources',
                    'body' => 'Sample document records only. Approved files and authorised downloads will be supplied by the shared EDMS service.',
                    'badge' => 'Public information preview',
                ]),
                self::block('portal_document_directory', ['heading' => 'Search public document records']),
            ],
            'community' => [
                self::block('portal_intro', [
                    'eyebrow' => 'JOIN THE CONVERSATION', 'heading' => 'Shared knowledge. Collective action.',
                    'body' => 'Authorised participants will be able to join discussions and respond to approved polls through the shared platform.',
                    'image_key' => 'photo-climate-action', 'image_alt' => 'Illustrative climate action',
                ]),
                self::block('portal_community_preview', [
                    'heading' => 'Discussion forum', 'body' => 'Example topics showing the planned community experience.',
                    'secondary_heading' => 'Poll preview', 'secondary_body' => 'Which area of the portal would you explore first?',
                ]),
            ],
            'contact' => [
                self::block('portal_contact_details', [
                    'heading' => 'We’re here to help.',
                    'body' => 'Official contact details and the enquiry routing process are awaiting stakeholder approval.',
                ]),
                self::block('portal_enquiry_preview', [
                    'heading' => 'Send an enquiry',
                    'body' => 'Form preview only. No messages or personal information are submitted or stored.',
                ]),
            ],
            default => [],
        };
    }

    /** Earlier published revisions remain unchanged; editing upgrades only the new draft. */
    public static function forEditor(string $slug, array $legacy): array
    {
        if (self::keyFor($slug) === null) {
            return $legacy;
        }
        foreach ($legacy as $block) {
            if (in_array($block['type'] ?? null, self::TYPES, true)) {
                return $legacy;
            }
        }
        $defaults = self::defaults($slug);
        return [$defaults[0], ...$legacy, ...array_slice($defaults, 1)];
    }
}
