<?php

namespace App\Enums;

/**
 * What a knowledge-base article teaches the assistant.
 */
enum KbArticleKind: string
{
    case Faq = 'faq';
    case PosRequirement = 'pos_requirement';
    case Product = 'product';
    case Troubleshooting = 'troubleshooting';
    case Policy = 'policy';
}
