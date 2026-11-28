<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Dto;

/**
 * The names of the query parameters the shared data is sent in. They are identifiers the receiving endpoint reads,
 * not texts shown to the user, so they are never translated.
 */
final class ShareTargetParameters
{
    public null|string $title = null;

    public null|string $text = null;

    public null|string $url = null;

    /**
     * @var array<File>
     */
    public array $files = [];
}
