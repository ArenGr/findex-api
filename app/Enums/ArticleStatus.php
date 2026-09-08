<?php

namespace App\Enums;

/**
 * Where an article is in review.
 *
 * APPROVED is the only public state. There is no separate publish step, so an
 * approved article is a live one - see Article::published().
 */
enum ArticleStatus: string
{
    case DRAFT = 'draft';
    case SUBMITTED = 'submitted';
    case APPROVED = 'approved';
    case REJECTED = 'rejected';

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
