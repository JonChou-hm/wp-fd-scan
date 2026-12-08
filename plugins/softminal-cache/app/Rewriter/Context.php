<?php

namespace SoftminalCache\App\Rewriter;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * What a pass may need to know about the request, without reaching for globals.
 */
final class Context
{
    private string $homeUrl;
    private bool $loggedIn;

    public function __construct(string $homeUrl, bool $loggedIn)
    {
        $this->homeUrl  = $homeUrl;
        $this->loggedIn = $loggedIn;
    }

    /** Home URL with a trailing slash. */
    public function homeUrl(): string
    {
        return $this->homeUrl;
    }

    public function isLoggedIn(): bool
    {
        return $this->loggedIn;
    }
}
