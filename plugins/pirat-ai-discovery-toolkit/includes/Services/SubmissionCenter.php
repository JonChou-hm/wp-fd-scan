<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Services;

use AIST\Core\AdminLanguage;

use AIST\Support\Helpers;
use AIST\Support\Logger;
use AIST\Support\Validator;

if (!defined('ABSPATH')) {
    exit;
}

final class SubmissionCenter
{
    /**
     * @param mixed $value
     */
    public static function sanitize_property($value): string
    {
		if ( ! is_string( $value ) ) {
			return '';
		}
        $value = trim($value);
        if (str_starts_with($value, 'sc-domain:')) {
			$domain = substr( $value, 10 );
			$label  = '[\p{L}\p{N}](?:[\p{L}\p{N}\p{M}-]{0,61}[\p{L}\p{N}\p{M}])?';
			return strlen( $domain ) <= 253 && preg_match( '/^' . $label . '(?:\.' . $label . ')*$/uD', $domain )
				? 'sc-domain:' . $domain : '';
        }

		$parts = wp_parse_url( $value );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] )
			|| ! in_array( strtolower( $parts['scheme'] ?? '' ), array( 'https', 'http' ), true )
			|| preg_match( '/[\s<>\\\\]/u', $value ) ) {
			return '';
		}
		return esc_url_raw( $value, array( 'http', 'https' ) );
    }


    public static function sanitize_bing_api_key(mixed $value): string
    {
        return BingCredentials::sanitize($value);
    }

    public static function bing_api_key(): string
    {
        return BingCredentials::read();
    }

    public static function has_bing_api_key(): bool
    {
        return BingCredentials::status() === 'encrypted';
    }

    public static function bing_api_key_status_label(): string
    {
        return BingCredentials::status_label();
    }
    /**
     * @return array<mixed>
     */
    public static function sitemap_choices(): array
    {
        $choices = [
            Robots::detect_standard_sitemap() => AdminLanguage::text('sub_verified_classic_sitemap'),
            Helpers::current_site_url('/ai-index.xml') => 'AI Sitemap Index',
            Helpers::current_site_url('/ai-products.xml') => AdminLanguage::text('sub_products'),
            Helpers::current_site_url('/ai-categories.xml') => AdminLanguage::text('sub_public_taxonomies'),
            Helpers::current_site_url('/ai-pages.xml') => AdminLanguage::text('sub_pages'),
            Helpers::current_site_url('/ai-posts.xml') => AdminLanguage::text('sub_articles'),
            Helpers::current_site_url('/ai-faq.xml') => 'FAQ',
        ];

        return array_filter($choices, static fn(string $url): bool => $url !== '', ARRAY_FILTER_USE_KEY);
    }

    /**
     * @return array<mixed>
     */
    public static function submit_google(string $property, string $sitemapUrl, string $accessToken): array
    {
        $property = self::sanitize_property($property);
        $sitemapUrl = esc_url_raw($sitemapUrl);
        $accessToken = trim($accessToken);

        if ($property === '' || $sitemapUrl === '' || $accessToken === '') {
            return self::result(false, 0, AdminLanguage::text('sub_google_missing_fields'));
        }

        if (!self::is_local_url($sitemapUrl)) {
            return self::result(false, 0, AdminLanguage::text('sub_same_site_sitemap_only'));
        }

        $localValidation = self::validate_generated_sitemap($sitemapUrl);
        if (!$localValidation['ok']) {
            return self::result(false, 0, AdminLanguage::text('sub_sitemap_not_sent_prefix') . $localValidation['message']);
        }

        $endpoint = 'https://www.googleapis.com/webmasters/v3/sites/'
            . rawurlencode($property)
            . '/sitemaps/'
            . rawurlencode($sitemapUrl);

        $response = wp_remote_request($endpoint, [
            'method' => 'PUT',
            'timeout' => 25,
            'redirection' => 2,
            'headers' => [
                'Authorization' => 'Bearer ' . $accessToken,
                'Accept' => 'application/json',
            ],
        ]);

        if (is_wp_error($response)) {
            return self::result(false, 0, $response->get_error_message());
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $body = trim((string) wp_remote_retrieve_body($response));
        $ok = $code >= 200 && $code < 300;
        $message = $ok ? AdminLanguage::text('sub_google_accepted') : self::remote_error_message($body, AdminLanguage::text('sub_google_http_prefix') . $code . '.');

        $result = self::result($ok, $code, $message, ['property' => $property, 'sitemap' => $sitemapUrl]);
        update_option('aist_last_google_submission', $result, false);
        Logger::info('Google sitemap submission.', ['ok' => $ok, 'code' => $code, 'property' => $property, 'sitemap' => $sitemapUrl]);
        return $result;
    }

    /**
     * @return array<mixed>
     */
    public static function submit_bing(string $apiKey, string $siteUrl, string $sitemapUrl): array
    {
        $apiKey = trim($apiKey);
        $siteUrl = esc_url_raw($siteUrl);
        $sitemapUrl = esc_url_raw($sitemapUrl);

        if ($apiKey === '' || $siteUrl === '' || $sitemapUrl === '') {
            return self::result(false, 0, AdminLanguage::text('sub_bing_missing_fields'));
        }

        if (!self::is_local_url($siteUrl) || !self::is_local_url($sitemapUrl)) {
            return self::result(false, 0, AdminLanguage::text('sub_same_site_bing_only'));
        }

        $localValidation = self::validate_generated_sitemap($sitemapUrl);
        if (!$localValidation['ok']) {
            return self::result(false, 0, AdminLanguage::text('sub_sitemap_not_sent_prefix') . $localValidation['message']);
        }

        $json = wp_json_encode([
            'siteUrl' => $siteUrl,
            'feedUrl' => $sitemapUrl,
        ]);
        if (!is_string($json)) {
            return self::result(false, 0, AdminLanguage::text('sub_json_encode_failed'));
        }

        $endpoint = add_query_arg('apikey', $apiKey, 'https://ssl.bing.com/webmaster/api.svc/json/SubmitFeed');
        $response = wp_remote_post($endpoint, [
            'timeout' => 25,
            'redirection' => 2,
            'headers' => [
                'Content-Type' => 'application/json; charset=utf-8',
                'Accept' => 'application/json',
            ],
            'body' => $json,
        ]);

        if (is_wp_error($response)) {
            return self::result(false, 0, $response->get_error_message());
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $body = trim((string) wp_remote_retrieve_body($response));
        $ok = $code >= 200 && $code < 300;
        $message = $ok ? AdminLanguage::text('sub_bing_accepted') : self::remote_error_message($body, AdminLanguage::text('sub_bing_http_prefix') . $code . '.');

        $result = self::result($ok, $code, $message, ['site' => $siteUrl, 'sitemap' => $sitemapUrl]);
        update_option('aist_last_bing_submission', $result, false);
        Logger::info('Bing sitemap submission.', ['ok' => $ok, 'code' => $code, 'site' => $siteUrl, 'sitemap' => $sitemapUrl]);
        return $result;
    }


    /**
     * @return array<mixed>
     */
    public static function indexnow_url_choices(): array
    {
        $files = [
            'llms.txt' => 'LLMS',
            'llms-full.txt' => 'LLMS Full',
            'ai-sitemap.xml' => 'AI Sitemap',
            'ai-index.xml' => 'AI Sitemap Index',
            'ai-products.xml' => AdminLanguage::text('sub_products'),
            'ai-categories.xml' => AdminLanguage::text('sub_public_taxonomies'),
            'ai-pages.xml' => AdminLanguage::text('sub_pages'),
            'ai-posts.xml' => AdminLanguage::text('sub_articles'),
            'ai-faq.xml' => 'FAQ',
            'ai-product-feed.xml' => AdminLanguage::text('sub_product_feed'),
            'ai-faq-feed.xml' => 'FAQ AI feed',
            'ai-knowledge-graph.json' => 'AI Knowledge Graph',
            'ai-feed.json' => 'AI feed',
            'ai-export-chatgpt.json' => AdminLanguage::text('sub_export_for_chatgpt'),
            'ai-export-claude.json' => AdminLanguage::text('sub_export_for_claude'),
            'ai-export-perplexity.json' => AdminLanguage::text('sub_export_for_perplexity'),
        ];

        $choices = [];
        foreach ($files as $file => $label) {
            if (is_file(Helpers::file_path($file))) {
                $choices[Helpers::current_site_url('/' . $file)] = $label;
            }
        }
        return $choices;
    }

    public static function indexnow_key(): string
    {
        $key = (string) get_option('aist_indexnow_key', '');
        if (preg_match('/^[a-zA-Z0-9\-]{8,128}$/', $key)) {
            return $key;
        }

        try {
            $key = bin2hex(random_bytes(16));
        } catch (\Throwable $e) {
            $key = wp_generate_password(32, false, false);
        }

        $key = preg_replace('/[^a-zA-Z0-9\-]/', '', (string) $key);
        if (!is_string($key) || strlen($key) < 8) {
            $key = hash('sha256', home_url('/') . '|' . wp_salt('auth') . '|' . microtime(true));
        }

        update_option('aist_indexnow_key', $key, false);
        return $key;
    }

    public static function indexnow_key_filename(): string
    {
        return self::indexnow_key() . '.txt';
    }

    public static function indexnow_key_location(): string
    {
        return esc_url_raw(home_url('/' . self::indexnow_key_filename()));
    }

    /**
     * @return array<mixed>
     */
    public static function ensure_indexnow_key_file(): array
    {
        $key = self::indexnow_key();
        $filename = self::indexnow_key_filename();
        $target = \AIST\Support\Filesystem::indexNowRootPath( $filename );

        // Preserve existing user/other-plugin physical files untouched.
        // An old owned key with matching content is still valid.
        if ( '' !== $target && ( is_link( $target ) || is_dir( $target ) ) ) {
            return self::result( false, 0, AdminLanguage::text( 'indexnow_local_verify_failed' ), array(
                'key_location' => self::indexnow_key_location(),
                'file' => $target,
            ) );
        }
        if ( '' !== $target && is_file( $target ) ) {
            $existing = trim( (string) \AIST\Support\Filesystem::readFile( $target ) );
            if ( ! hash_equals( $key, $existing ) ) {
                return self::result( false, 0, AdminLanguage::text( 'indexnow_local_verify_failed' ), array(
                    'key_location' => self::indexnow_key_location(),
                    'file' => $target,
                ) );
            }
            return self::result( true, 200, AdminLanguage::text( 'indexnow_ready_root' ), array(
                'key' => $key,
                'key_location' => self::indexnow_key_location(),
                'file' => $target,
            ) );
        }

        // Register and flush the site's exact key URL when first configured
        // or upgrading from a physical-key plugin version. No root writes.
        $pattern = '^' . preg_quote( $key, '/' ) . '\.txt$';
        $rules = get_option( 'rewrite_rules', array() );
        if ( ! is_array( $rules ) || ! array_key_exists( $pattern, $rules ) ) {
            Router::register_rewrites_static();
            Router::flush_now_if_ready();
        }

        return self::result( true, 200, AdminLanguage::text( 'indexnow_ready_root' ), array(
            'key' => $key,
            'key_location' => self::indexnow_key_location(),
            'file' => '',
            'method' => 'virtual',
        ) );
    }

    /**
     * @return array<mixed>
     */
    public static function verify_indexnow_key_file(): array
    {
        $local = self::ensure_indexnow_key_file();
        if (empty($local['ok'])) {
            return $local;
        }

        $url = self::indexnow_key_location();
        $response = wp_remote_get($url, [
            'timeout' => 20,
            'redirection' => 3,
            'headers' => ['Accept' => 'text/plain'],
        ]);

        if (is_wp_error($response)) {
            return self::result(false, 0, AdminLanguage::text('indexnow_public_check_failed_prefix') . $response->get_error_message(), [
                'key_location' => $url,
            ]);
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $body = trim((string) wp_remote_retrieve_body($response));
        $ok = $code >= 200 && $code < 300 && hash_equals(self::indexnow_key(), $body);

        return self::result(
            $ok,
            $code,
            $ok ? AdminLanguage::text('indexnow_public_ok')
                : AdminLanguage::text('indexnow_public_wrong'),
            ['key_location' => $url]
        );
    }

    /**
     * @param array<mixed> $urls
     * @return array<mixed>
     */
    public static function submit_indexnow(array $urls): array
    {
        $prepared = self::ensure_indexnow_key_file();
        if (empty($prepared['ok'])) {
            return $prepared;
        }

        $homeHost = strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST));
        $clean = [];

        foreach ($urls as $url) {
            $url = esc_url_raw((string) $url);
            if ($url === '' || !self::is_local_url($url)) {
                continue;
            }

            $path = (string) wp_parse_url($url, PHP_URL_PATH);
            $filename = sanitize_file_name(basename($path));
            if ($filename !== '' && Helpers::is_allowed_generated_file($filename) && !is_file(Helpers::file_path($filename))) {
                continue;
            }

            $clean[] = $url;
        }

        $clean = array_values(array_unique($clean));
        if (empty($clean)) {
            return self::result(false, 0, AdminLanguage::text('indexnow_no_valid_urls'));
        }
        if (count($clean) > 10000) {
            $clean = array_slice($clean, 0, 10000);
        }

        $payload = [
            'host' => $homeHost,
            'key' => self::indexnow_key(),
            'keyLocation' => self::indexnow_key_location(),
            'urlList' => $clean,
        ];

        $json = wp_json_encode($payload);
        if (!is_string($json)) {
            return self::result(false, 0, AdminLanguage::text('sub_json_encode_failed'));
        }

        $response = wp_remote_post('https://api.indexnow.org/indexnow', [
            'timeout' => 30,
            'redirection' => 2,
            'headers' => [
                'Content-Type' => 'application/json; charset=utf-8',
                'Accept' => 'application/json, text/plain, */*',
            ],
            'body' => $json,
            'data_format' => 'body',
        ]);

        if (is_wp_error($response)) {
            $result = self::result(false, 0, $response->get_error_message(), [
                'urls' => $clean,
                'count' => count($clean),
                'key_location' => self::indexnow_key_location(),
            ]);
            update_option('aist_last_indexnow_submission', $result, false);
            return $result;
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $body = trim((string) wp_remote_retrieve_body($response));
        $ok = in_array($code, [200, 202], true);

        if ($code === 200) {
            $message = AdminLanguage::text('indexnow_accepted');
        } elseif ($code === 202) {
            $message = AdminLanguage::text('indexnow_accepted_new_key');
        } elseif ($code === 400) {
            $message = AdminLanguage::text('indexnow_invalid_request');
        } elseif ($code === 403) {
            $message = AdminLanguage::text('indexnow_ownership_failed');
        } elseif ($code === 422) {
            $message = AdminLanguage::text('indexnow_host_rejected');
        } elseif ($code === 429) {
            $message = AdminLanguage::text('indexnow_rate_limited');
        } else {
            $message = self::remote_error_message($body, AdminLanguage::text('indexnow_http_prefix') . $code . '.');
        }

        $result = self::result($ok, $code, $message, [
            'urls' => $clean,
            'count' => count($clean),
            'host' => $homeHost,
            'key_location' => self::indexnow_key_location(),
        ]);

        update_option('aist_last_indexnow_submission', $result, false);
        Logger::info('IndexNow URL submission.', [
            'ok' => $ok,
            'code' => $code,
            'count' => count($clean),
            'host' => $homeHost,
        ]);

        return $result;
    }

    /**
     * @return array<mixed>
     */
    public static function last_indexnow(): array
    {
        $value = get_option('aist_last_indexnow_submission', []);
        return is_array($value) ? $value : [];
    }

    /**
     * @return array<mixed>
     */
    public static function last_google(): array
    {
        $value = get_option('aist_last_google_submission', []);
        return is_array($value) ? $value : [];
    }

    /**
     * @return array<mixed>
     */
    public static function last_bing(): array
    {
        $value = get_option('aist_last_bing_submission', []);
        return is_array($value) ? $value : [];
    }

    /**
     * @return array<mixed>
     */
    private static function validate_generated_sitemap(string $url): array
    {
        $path = (string) wp_parse_url($url, PHP_URL_PATH);
        $filename = sanitize_file_name(basename($path));

        if (!Helpers::is_allowed_generated_file($filename)) {
            return ['ok' => true, 'message' => AdminLanguage::text('sub_external_sitemap_target_validates')];
        }

        $filePath = Helpers::file_path($filename);
        if (!is_file($filePath)) {
            return ['ok' => false, 'message' => AdminLanguage::text('sub_generated_missing_prefix') . $filename . AdminLanguage::text('sub_generated_missing_suffix')];
        }

        $validation = Validator::validate_xml_file_detailed($filePath);
        if (empty($validation['ok'])) {
            return ['ok' => false, 'message' => (string) ($validation['message'] ?? AdminLanguage::text('sub_xml_invalid'))];
        }

        $root = (string) ($validation['root'] ?? '');
        if ($root !== '' && !in_array($root, ['urlset', 'sitemapindex'], true)) {
            return ['ok' => false, 'message' => AdminLanguage::text('sub_root_wrong')];
        }

        return ['ok' => true, 'message' => AdminLanguage::text('sub_sitemap_local_valid')];
    }

    private static function is_local_url(string $url): bool
    {
        $homeHost = strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST));
        $urlHost = strtolower((string) wp_parse_url($url, PHP_URL_HOST));
        return $homeHost !== '' && $urlHost !== '' && $homeHost === $urlHost;
    }

    /**
     * @param array<mixed> $extra
     * @return array<mixed>
     */
    private static function result(bool $ok, int $code, string $message, array $extra = []): array
    {
        return array_merge([
            'ok' => $ok,
            'code' => $code,
            'message' => $message,
            'time' => current_time('mysql'),
        ], $extra);
    }

    private static function remote_error_message(string $body, string $fallback): string
    {
        if ($body === '') {
            return $fallback;
        }
        $data = json_decode($body, true);
        if (is_array($data)) {
            $message = $data['error']['message'] ?? $data['Message'] ?? $data['message'] ?? '';
            if (is_string($message) && $message !== '') {
                return sanitize_text_field($message);
            }
        }
        return $fallback;
    }
}
