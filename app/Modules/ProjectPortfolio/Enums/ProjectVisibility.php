<?php

namespace App\Modules\ProjectPortfolio\Enums;

/** Whether the public can see a project. Only an approver publishes (F04). */
enum ProjectVisibility: string
{
    case Draft = 'draft';
    case Published = 'published';
}
