<?php

namespace App\Modules\PublicPortal\Services;

/** Read-only editorial design fixtures; not an editorial data store. */
final class CmsPreviewContent
{
    public function pages(): array
    {
        return [
            ['slug'=>'home', 'title'=>'Homepage', 'route'=>'home', 'status'=>'Published example', 'description'=>'Explore Kenya’s environmental project portfolio.', 'body'=>'Discover project cycles, environmental focal areas and public resources.'],
            ['slug'=>'about', 'title'=>'About GEF', 'route'=>'about', 'status'=>'Published example', 'description'=>'About the national GEF platform.', 'body'=>'Learn about the programme, its mandate and the national environmental portfolio.'],
            ['slug'=>'contact', 'title'=>'Contact', 'route'=>'contact', 'status'=>'Draft example', 'description'=>'Contact the national programme team.', 'body'=>'Approved contact information and enquiry instructions will be maintained here.'],
            ['slug'=>'help', 'title'=>'Help & FAQs', 'route'=>'help', 'status'=>'Review example', 'description'=>'Find answers to common questions.', 'body'=>'Guidance on locating projects, reports and other resources.'],
        ];
    }

    public function findPage(string $slug): ?array
    {
        foreach ($this->pages() as $page) {
            if ($page['slug'] === $slug) {
                return $page;
            }
        }
        return null;
    }

    public function media(): array
    {
        return [
            ['title'=>'Landscape illustration', 'file'=>'landscape.svg', 'type'=>'Illustration'],
            ['title'=>'Forest & biodiversity', 'file'=>'forest.svg', 'type'=>'Illustration'],
            ['title'=>'Climate resilience', 'file'=>'climate.svg', 'type'=>'Illustration'],
            ['title'=>'International waters', 'file'=>'waters.svg', 'type'=>'Illustration'],
            ['title'=>'Land restoration', 'file'=>'land.svg', 'type'=>'Illustration'],
            ['title'=>'Community participation', 'file'=>'community.svg', 'type'=>'Illustration'],
            ['title'=>'Circular economy', 'file'=>'circular.svg', 'type'=>'Illustration'],
        ];
    }

    public function queue(): array
    {
        return [
            ['title'=>'Help & FAQs', 'type'=>'Page revision', 'state'=>'Awaiting review', 'source'=>'Communications (example)'],
            ['title'=>'Portfolio briefing', 'type'=>'Article', 'state'=>'Ready for review', 'source'=>'Editorial team (example)'],
            ['title'=>'Contact information', 'type'=>'Page revision', 'state'=>'Returned', 'source'=>'Communications (example)'],
        ];
    }
}
