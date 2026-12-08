<?php

namespace SoftminalCache\App\Cdn;

use SoftminalCache\App\Cache\Config;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * "Test" on the CDN card: asks the CDN for one file every WordPress site has (core's jQuery) and
 * compares it with the copy on this server, so a wrong pull-zone origin shows up before any page uses it.
 */
final class CdnCheck
{
    const FILE = 'js/jquery/jquery.min.js';

    /**
     * @return array{ok: bool, code: string, message: string, url: string}
     */
    public static function run(string $cdnUrl): array
    {
        $base = Cdn::cleanUrl($cdnUrl);
        if ($base === null) {
            return self::result(false, 'invalid', __('This is not a web address. Use something like https://cdn.example.com.', 'softminal-cache'), '');
        }
        if (in_array(Cdn::host($base), Config::hosts(), true)) {
            return self::result(false, 'same-host', __('This is your site’s own address. Enter the address your CDN gave you.', 'softminal-cache'), $base);
        }

        $folders = Cdn::folders();
        $url     = $base . end($folders) . self::FILE;
        $local   = (string) file_get_contents(ABSPATH . 'wp-includes/' . self::FILE); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A core file on this server
        // wp_safe_remote_get() refuses private and local addresses.
        $response = wp_safe_remote_get($url, ['timeout' => 10, 'redirection' => 2]);
        if (is_wp_error($response)) {
            /* translators: %s: error message from the HTTP request */
            $format = __('The CDN could not be reached. Check the address and that the CDN is set up. (%s)', 'softminal-cache');

            return self::result(false, 'unreachable', sprintf($format, $response->get_error_message()), $url);
        }

        $status = (int) wp_remote_retrieve_response_code($response);
        if ($status !== 200) {
            /* translators: %d: HTTP status code, e.g. 404 */
            $format = __('The CDN answered with error %d. Check that its origin is this site’s address.', 'softminal-cache');

            return self::result(false, 'status', sprintf($format, $status), $url);
        }
        if (md5((string) wp_remote_retrieve_body($response)) !== md5($local)) {
            return self::result(false, 'different', __('The CDN answered, but with a different file. Check that its origin is this site’s address.', 'softminal-cache'), $url);
        }

        return self::result(true, 'ok', __('The CDN serves your files.', 'softminal-cache'), $url);
    }

    /** @return array{ok: bool, code: string, message: string, url: string} */
    private static function result(bool $ok, string $code, string $message, string $url): array
    {
        return ['ok' => $ok, 'code' => $code, 'message' => $message, 'url' => $url];
    }
}
