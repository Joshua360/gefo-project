<?php

namespace App\Modules\PublicPortal\Services;

/** Editorial fixtures, not published ministry content. No writes or persistence. */
final class PresentationContent
{
    public function navigation(): array
    {
        return [
            'Home' => 'home', 'About' => 'about', 'GEF cycles' => 'cycles.index',
            'Projects' => 'projects.index', 'News & media' => 'news.index',
            'Gallery' => 'gallery', 'Documents' => 'documents', 'Community' => 'community',
            'Contact' => 'contact', 'Help & FAQs' => 'help', 'Sitemap' => 'sitemap',
        ];
    }

    public function cycles(): array
    {
        return array_map(static fn (int $number): string => 'GEF-'.$number, range(1, 8));
    }

    public function articles(): array
    {
        return [
            ['slug' => 'portfolio-briefing-preview', 'title' => 'Portfolio briefing', 'category' => 'Programme updates', 'summary' => 'An example editorial layout for a future portfolio briefing.', 'body' => 'This demonstration article illustrates how approved programme updates will appear. Content editors will manage article revisions, photographs and publication dates in the CMS.'],
            ['slug' => 'field-stories-preview', 'title' => 'Stories from the field', 'category' => 'Project stories', 'summary' => 'A preview of the space for approved project stories and field reports.', 'body' => 'This is sample editorial content, not a report of a real field activity. The final portal will connect published stories to their relevant project records and approved media assets.'],
            ['slug' => 'knowledge-sharing-preview', 'title' => 'Sharing environmental knowledge', 'category' => 'Announcements', 'summary' => 'A sample announcement for the public news and media section.', 'body' => 'This article is illustrative. The final editorial team will approve and publish announcements using the shared workflow.'],
        ];
    }
}
