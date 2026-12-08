<?php
/**
 * @package SendigramMail
 */

declare(strict_types=1);

namespace SendigramMail\Support;

/**
 * Checks the minimum environment versions (PHP/WordPress).
 * Values are injected through the constructor, so the class is testable without WordPress.
 */
class Requirements
{
    /** @var string */
    private $minPhp;

    /** @var string */
    private $minWp;

    /** @var string */
    private $phpVersion;

    /** @var string */
    private $wpVersion;

    public function __construct(string $minPhp, string $minWp, string $phpVersion, string $wpVersion)
    {
        $this->minPhp = $minPhp;
        $this->minWp = $minWp;
        $this->phpVersion = $phpVersion;
        $this->wpVersion = $wpVersion;
    }

    /**
     * Factory from the real environment: plugin constants + WordPress core version.
     */
    public static function fromEnvironment(): self
    {
        $minPhp = defined('SENDIGRAM_MAIL_MIN_PHP') ? SENDIGRAM_MAIL_MIN_PHP : '7.4';
        $minWp = defined('SENDIGRAM_MAIL_MIN_WP') ? SENDIGRAM_MAIL_MIN_WP : '6.2';
        $wpVersion = isset($GLOBALS['wp_version']) ? (string) $GLOBALS['wp_version'] : '0';

        return new self($minPhp, $minWp, PHP_VERSION, $wpVersion);
    }

    public function phpOk(): bool
    {
        return version_compare($this->phpVersion, $this->minPhp, '>=');
    }

    public function wpOk(): bool
    {
        return version_compare($this->wpVersion, $this->minWp, '>=');
    }

    public function isSatisfied(): bool
    {
        return $this->phpOk() && $this->wpOk();
    }

    /**
     * Human-readable error message (escaping happens on output).
     */
    public function getErrorMessage(): string
    {
        $messages = [];

        if (!$this->phpOk()) {
            $messages[] = sprintf(
                'Sendigram Mail requires PHP %s or higher. You are running %s.',
                $this->minPhp,
                $this->phpVersion
            );
        }

        if (!$this->wpOk()) {
            $messages[] = sprintf(
                'Sendigram Mail requires WordPress %s or higher. You are running %s.',
                $this->minWp,
                $this->wpVersion
            );
        }

        return implode(' ', $messages);
    }
}
