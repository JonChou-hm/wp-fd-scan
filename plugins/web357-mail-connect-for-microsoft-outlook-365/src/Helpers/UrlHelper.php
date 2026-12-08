<?php

/* ======================================================
 # Web357 Mail Connect for Microsoft Outlook 365 for WordPress - v1.0.4 (free version)
 # -------------------------------------------------------
 # Author: Web357
 # Copyright © 2014-2026 Web357. All rights reserved.
 # License: GNU/GPLv3, http://www.gnu.org/licenses/gpl-3.0.html
 # Website: https://www.web357.com/microsoft-outlook-365-mail-connect-wordpress-plugin
 # Demo: 
 # Support: https://www.web357.com/support
 # Last modified: Monday 07 December 2026, 09:29:01 PM
 ========================================================= */

declare(strict_types=1);

namespace Web357\WP\MicrosoftOutlook365MailConnect\Helpers;

defined('ABSPATH') || exit;

class UrlHelper
{

    /** @var string */
    protected string $currentUrl = '';

    /** @var string */
    protected string $currentUrlPath = '';

    /** @var UrlHelper|null */
    protected static ?self $instance = null;

    /** @var string */
    protected string $pluginUrl = '';

    /** @var int */
    protected static int $statusCode = 0;

    public function __construct()
    {
        $this->pluginUrl = rtrim(plugin_dir_url(dirname(__FILE__, 2)), '/');
    }

    public static function getInstance(): self
    {
        if (static::$instance === null) {
            static::$instance = new self();
        }
        return static::$instance;
    }

    /**
     * @param string $path
     * @return string
     */
    public function getPluginUrl(string $path = '', array $params = []): string
    {
        return add_query_arg($params, $this->pluginUrl . '/' . ltrim($path, '/'));
    }

    /**
     * Get the current URL.
     * @return string
     */
    public function getCurrentUrl(): string
    {
        if (!$this->currentUrl) {
            if (defined('REST_REQUEST') && \REST_REQUEST && isset($_SERVER['REQUEST_URI'])) {
                return esc_url_raw(home_url(sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI']))));
            }

            if (defined('DOING_AJAX') && \DOING_AJAX && isset($_SERVER['HTTP_REFERER'])) {
                return esc_url_raw(wp_unslash($_SERVER['HTTP_REFERER'])); // best guess
            }

            $protocol = is_ssl() ? 'https://' : 'http://';
            $host = isset($_SERVER['HTTP_HOST']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_HOST'])) : '';
            $request = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '';

            $this->currentUrl = esc_url_raw($protocol . $host . $request);
        }
        return $this->currentUrl;
    }

    /**
     * @return string
     */
    public function getCurrentUrlPath(): string
    {
        if (!$this->currentUrlPath) {
            $this->currentUrlPath = rtrim(isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '', '/');
        }
        return $this->currentUrlPath;
    }

    /**
     * @return int
     */
    public function getStatusCode(): int
    {
        return self::$statusCode;
    }

    /**
     * @param int $statusCode
     * @return void
     */
    public function setStatusCode(int $statusCode): void
    {
        static::$statusCode = $statusCode;
    }

    /**
     * Converts an Internationalized Domain Name (IDN) to ASCII-compatible encoding (ACE) format.
     *
     * @param string $url The URL or domain name to be converted to ASCII.
     * @return string|false The ASCII-encoded URL or domain name, or the original string if conversion is not possible or the intl extension is not loaded.
     */
    public static function idnToAscii(string $url)
    {
        if (extension_loaded('intl')) {
            if (defined('INTL_IDNA_VARIANT_UTS46')) {
                return idn_to_ascii($url, 0, INTL_IDNA_VARIANT_UTS46) ?: $url;
            }
            return idn_to_ascii($url) ?: $url;
        }
        return $url;
    }

    /**
     * Build the target URL for redirection.
     *
     * @param string $targetUrl The target URL from the redirect entry.
     * @return string The full target URL.
     */
    public function buildTargetUrl($targetUrl)
    {
        // If the target URL is absolute, return it directly
        if (preg_match('#^https?://#i', $targetUrl)) {
            return $targetUrl;
        }

        // Otherwise, build the full URL
        return home_url($targetUrl);
    }

    /**
     * Retrieves the URL of a menu item based on its unique identifier.
     *
     * @param int $menuItemId The unique identifier of the menu item.
     * @return string The URL corresponding to the given menu item identifier.
     */
    public function getMenuItemUrl(int $menuItemId): string
    {
        $menuItem = wp_setup_nav_menu_item(get_post($menuItemId));
        return $menuItem ? $menuItem->url : '';
    }
}
