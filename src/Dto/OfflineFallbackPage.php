<?php

declare(strict_types=1);

namespace SpomkyLabs\PwaBundle\Dto;

/**
 * An offline page served when a navigation fails and its URL matches the pattern, e.g. the page in the locale of
 * the visitor.
 */
final class OfflineFallbackPage
{
    /**
     * @param string $match A JavaScript regular expression, tested against the URL of the failed navigation
     */
    public function __construct(
        public Url $page,
        public string $match,
    ) {
    }
}
