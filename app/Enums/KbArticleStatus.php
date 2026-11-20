<?php

namespace App\Enums;

/**
 * Only published articles are given to the assistant.
 */
enum KbArticleStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Archived = 'archived';
}
