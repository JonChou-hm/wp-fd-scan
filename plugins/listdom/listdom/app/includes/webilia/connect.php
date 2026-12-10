<?php

use Webilia\Connect\Client;
use Webilia\Connect\Exception\RequestException;
use Webilia\Connect\Exception\TransientException;
use Webilia\Connect\WordPress\ConnectionStatus;
use Webilia\Connect\WordPress\WordPressHttpClient;
use Webilia\Connect\WordPress\WordPressStorage;

class LSD_Webilia_Connect
{
    private const BROKER_INTEGRATION = 'listdom';
    private const WINDOWS_STORAGE_KEY_OPTION = 'lsd_webilia_connect_windows_key';
    private const ANNOUNCEMENT_RECONNECT = 'lsd_private_announcements_reconnect_';
    private static ?Client $client = null;
    private static ?bool $connection_status = null;
    private static array $authorizations = [];
    private static string $error = '';

    public static function enabled(): bool
    {
        return (bool) apply_filters('lsd_webilia_connect_enabled', true);
    }

    public static function isConnected(): bool
    {
        if (!self::enabled()) return false;
        if (self::$connection_status !== null) return self::$connection_status;

        try
        {
            $status = new ConnectionStatus(self::client());
            $connected = $status->isConnected();
            if ($status->error() !== '') self::$error = $status->error();
            return self::$connection_status = $connected;
        }
        catch (Throwable $e)
        {
            self::$error = $e->getMessage();
            return self::$connection_status = false;
        }
    }

    /**
     * Check the locally stored connection without making a status request.
     */
    public static function hasConnection(): bool
    {
        if (!self::enabled()) return false;

        try
        {
            return self::client()->isConnected();
        }
        catch (Throwable $e)
        {
            self::$error = $e->getMessage();
            return false;
        }
    }

    public static function announcementConnection(): ?array
    {
        if (!self::enabled() || !method_exists(WordPressStorage::class, 'connectionSnapshot')) return null;

        self::ensureStorageKey();

        return (new WordPressStorage())->connectionSnapshot();
    }

    public static function consumeAnnouncementReconnect(): bool
    {
        $key = self::ANNOUNCEMENT_RECONNECT . get_current_user_id();
        return get_transient($key) && delete_transient($key);
    }

    public static function maskedAccountEmail(): string
    {
        if (!self::isConnected()) return '';

        try
        {
            $connection = self::client()->connection();
            if (!$connection) return '';

            $cacheKey = 'lsd_webilia_email_' . hash('sha256', $connection->credential());
            $cached = get_transient($cacheKey);
            if (is_string($cached)) return $cached;

            $response = (new WordPressHttpClient())->get('https://api.webilia.com/v1/connect/connection', [], [
                'Authorization' => 'Bearer ' . $connection->credential(),
            ]);
            $email = $response['data']['email'] ?? '';
            if (!is_string($email) || !is_email($email)) return '';

            [$local, $domain] = explode('@', $email, 2);
            $masked = substr($local, 0, strlen($local) > 2 ? 2 : 1) . '***'
                . (strlen($local) > 3 ? substr($local, -1) : '') . '@' . $domain;
            set_transient($cacheKey, $masked, 5 * MINUTE_IN_SECONDS);
            return $masked;
        }
        catch (Throwable $e)
        {
            return '';
        }
    }

    public static function isAllowed(string $basename, string $type = 'use'): bool
    {
        if (!self::enabled() || !self::integration($basename) || !self::isConnected()) return false;
        $cache_key = $basename . '|' . $type;
        if (isset(self::$authorizations[$cache_key])) return self::$authorizations[$cache_key];
        try
        {
            $authorization = self::client()->authorize(self::integration($basename), self::capability($basename, $type));
            self::$authorizations[$cache_key] = $authorization->allowed();
        }
        catch (Throwable $e)
        {
            self::$error = $e->getMessage();
            self::$authorizations[$cache_key] = false;
        }

        return self::$authorizations[$cache_key];
    }

    public static function connectUrl(string $return_url = ''): string
    {
        $url = add_query_arg('action', 'lsd_webilia_connect_start', admin_url('admin-post.php'));

        return wp_nonce_url(
            add_query_arg('return_to', self::returnUrl($return_url), $url),
            'lsd_webilia_connect_start'
        );
    }

    public static function begin(string $return_url = ''): string
    {
        $return_url = self::returnUrl($return_url);
        self::rememberReturnUrl($return_url);

        try
        {
            return self::client()->begin(self::BROKER_INTEGRATION, get_site_url(), $return_url);
        }
        catch (Throwable $e)
        {
            self::forgetReturnUrl();

            throw $e;
        }
    }

    public static function returnUrl(string $return_url = ''): string
    {
        $default = admin_url('admin.php?page=listdom-connect&tab=connect');
        $return_url = trim($return_url) ?: $default;
        $return_url = wp_validate_redirect($return_url, $default);

        return strpos($return_url, admin_url()) === 0 ? $return_url : $default;
    }

    public static function currentReturnUrl(): string
    {
        $request_uri = isset($_SERVER['REQUEST_URI']) ? (string) wp_unslash($_SERVER['REQUEST_URI']) : '';
        if ($request_uri === '') return self::returnUrl();

        return self::returnUrl(home_url(remove_query_arg(['webilia_connect_code', 'webilia_connect_state'], $request_uri)));
    }

    public static function pendingReturnUrl(): string
    {
        $return_url = get_transient(self::returnUrlTransientKey());
        self::forgetReturnUrl();

        return self::returnUrl(is_string($return_url) ? $return_url : self::currentReturnUrl());
    }

    public static function notice(): array
    {
        $key = 'lsd_webilia_connect_notice_' . get_current_user_id();
        $notice = get_transient($key);
        delete_transient($key);

        return is_array($notice) ? $notice : [];
    }

    public static function setNotice(string $type, string $message): void
    {
        set_transient('lsd_webilia_connect_notice_' . get_current_user_id(), compact('type', 'message'), MINUTE_IN_SECONDS);
    }

    private static function rememberReturnUrl(string $return_url): void
    {
        set_transient(self::returnUrlTransientKey(), $return_url, 10 * MINUTE_IN_SECONDS);
    }

    private static function forgetReturnUrl(): void
    {
        delete_transient(self::returnUrlTransientKey());
    }

    private static function returnUrlTransientKey(): string
    {
        return 'lsd_webilia_connect_return_url_' . get_current_user_id();
    }

    /**
     * @throws Throwable
     */
    public static function complete(string $code, string $state): void
    {
        self::client()->complete($code, $state);

        ConnectionStatus::clearCache();
        self::$connection_status = null;
        self::$authorizations = [];
        self::$error = '';
        LSD_Announcements::instance()->invalidate_private();
        set_transient(self::ANNOUNCEMENT_RECONNECT . get_current_user_id(), 1, MINUTE_IN_SECONDS);
        do_action('lsd_webilia_connect_changed');
    }

    /**
     * @throws Throwable
     */
    public static function disconnect(): void
    {
        try
        {
            self::client()->disconnect();
            ConnectionStatus::clearCache();
            self::$connection_status = null;
            self::$authorizations = [];
            self::$error = '';
            LSD_Announcements::instance()->invalidate_private();
            do_action('lsd_webilia_connect_changed');
        }
        catch (Throwable $e)
        {
            // Keep the local credential intact when the API cannot confirm a
            // revocation. This is intentional: a failed disconnect must never
            // make the UI claim that a website was disconnected when it was not.
            self::$error = $e->getMessage();

            throw $e;
        }
    }

    public static function error(): string
    {
        return self::$error;
    }

    public static function forgetAuthorization(string $basename): void
    {
        unset(self::$authorizations[$basename . '|use'], self::$authorizations[$basename . '|update']);
    }

    public static function integration(string $basename): string
    {
        if (preg_match('#^(listdom-[^/]+)/.+\.php$#', $basename, $matches) !== 1) return '';
        return 'listdom:' . $matches[1];
    }

    public static function capability(string $basename, string $type): string
    {
        $integration = self::integration($basename);
        return $integration === '' ? '' : $integration . '.' . $type;
    }

    /** A product that requires live verification must also reject the SDK's outage cache. */
    public static function liveProductAuthorization(string $integration, string $capability): ?array
    {
        try
        {
            if (!self::enabled() || !self::client()->isConnected()) return ['allowed' => false, 'reason' => 'not_connected'];

            $result = self::client()->authorize($integration, $capability, true)->payload();

            return empty($result['cached']) ? $result : null;
        }
        catch (RequestException $e)
        {
            return $e->getCode() === 401 ? ['allowed' => false, 'reason' => 'not_connected'] : null;
        }
        catch (Throwable $e)
        {
            return null;
        }
    }

    public static function changeProductActivation(string $integration, string $action): ?array
    {
        try
        {
            if (!self::enabled() || !self::client()->isConnected()) return null;
            $connection = self::client()->connection();
            if (!$connection) return null;

            $url = 'https://api.webilia.com/v1/connect/integrations/' . rawurlencode($integration) . '/activations';
            $response = (new WordPressHttpClient())->post($url, ['action' => $action], [
                'Authorization' => 'Bearer ' . $connection->credential(),
            ]);

            return is_array($response['data'] ?? null) ? $response['data'] : null;
        }
        catch (Throwable $e)
        {
            return null;
        }
    }

    public static function productUpdate(string $integration, string $basename, string $version): ?array
    {
        try
        {
            if (!self::enabled() || !self::client()->isConnected()) return null;

            return self::client()->update($integration, $basename, $version, LSD_VERSION);
        }
        catch (Throwable $e)
        {
            return null;
        }
    }

    /**
     * @param callable(): array|object|false|null $fallback
     */
    public static function updateClient(string $basename, string $version, ?callable $fallback = null): bool
    {
        if (!self::enabled() || self::integration($basename) === '') return false;

        // Update delivery is an enhancement to the existing licensing path.
        // Never let a missing or incompatible SDK build prevent Listdom (or a
        // legacy license activation) from loading.
        $update_client = '\\Webilia\\Connect\\WordPress\\UpdateClient';
        if (!class_exists($update_client))
        {
            self::$error = 'Webilia Connect update support is unavailable.';
            return false;
        }

        try
        {
            // Older SDKs do not support the controlled legacy fallback. Keep their
            // existing updater path rather than registering an incomplete one.
            $constructor = new ReflectionMethod($update_client, '__construct');
            if ($constructor->getNumberOfParameters() < 7) return false;

            new $update_client(self::client(), self::integration($basename), $version, $basename, LSD_VERSION, self::capability($basename, 'update'), $fallback);

            return true;
        }
        catch (Throwable $e)
        {
            // Keep the established update client and all legacy licensing
            // behaviour available when Connect cannot initialize.
            self::$error = $e->getMessage();

            return false;
        }
    }

    /**
     * Get a signed package for an add-on that the connected account can use.
     *
     * The update endpoint performs its own update-capability check. Checking
     * the use capability first keeps install authorization explicit and avoids
     * treating update delivery as feature access.
     *
     * @throws RuntimeException
     */
    public static function package(string $basename): array
    {
        $integration = self::integration($basename);
        if (!self::enabled() || $integration === '' || !self::isConnected())
        {
            throw new RuntimeException('Webilia Connect is unavailable.');
        }

        if (!self::isAllowed($basename))
        {
            throw new RuntimeException('Your connected Webilia account is not entitled to this product.');
        }

        try
        {
            $package = self::client()->update($integration, $basename, '', LSD_VERSION);
        }
        catch (Throwable $e)
        {
            self::$error = $e->getMessage();
            throw new RuntimeException('Webilia could not provide an installation package.', 0, $e);
        }

        if (($package['allowed'] ?? null) !== true || empty($package['download_link']) || !is_string($package['download_link']))
        {
            throw new RuntimeException('No installation package is available for this product.');
        }

        return $package;
    }

    /**
     * Retrieve the API-owned Overture Places taxonomy for the connected website.
     * The later search UI owns the short-lived WordPress transient cache.
     *
     * @throws RuntimeException
     */
    public static function overtureCategories(array $query = []): array
    {
        if (!self::enabled() || !self::isConnected())
        {
            throw new RuntimeException('Webilia Connect is unavailable.');
        }

        $client = self::client();
        if (!method_exists($client, 'overturePlaceCategories'))
        {
            throw new RuntimeException('Webilia Business Data requires Webilia Connect SDK 1.1.0 or newer.');
        }

        try
        {
            return $client->overturePlaceCategories($query);
        }
        catch (Throwable $e)
        {
            self::$error = $e->getMessage();
            throw new RuntimeException('Webilia could not provide Business Data categories.', 0, $e);
        }
    }

    /**
     * Retrieve the current Webilia Credits balance for the connected website owner.
     *
     * @throws RuntimeException
     */
    public static function creditBalance(): array
    {
        if (!self::enabled() || !self::isConnected())
        {
            throw new RuntimeException('Webilia Connect is unavailable.');
        }

        $client = self::client();
        if (!method_exists($client, 'creditBalance'))
        {
            throw new RuntimeException('Webilia Business Data requires Webilia Connect SDK 1.1.1 or newer.');
        }

        try
        {
            return $client->creditBalance();
        }
        catch (Throwable $e)
        {
            self::$error = $e->getMessage();
            throw new RuntimeException('Webilia could not provide your credit balance.', 0, $e);
        }
    }

    /**
     * Execute one bounded, metered Overture Places search for the connected website.
     *
     * @throws RuntimeException
     */
    public static function overturePlacesSearch(array $request): array
    {
        if (!self::enabled() || !self::isConnected())
        {
            throw new RuntimeException('Webilia Connect is unavailable.');
        }

        $client = self::client();
        if (!method_exists($client, 'overturePlacesSearch'))
        {
            throw new RuntimeException('Webilia Business Data requires Webilia Connect SDK 1.1.0 or newer.');
        }

        try
        {
            return $client->overturePlacesSearch($request);
        }
        catch (Throwable $e)
        {
            self::$error = $e->getMessage();
            if ($e instanceof RequestException) throw new RuntimeException($e->getMessage(), (int) $e->getCode(), $e);
            if ($e instanceof TransientException && in_array($e->getMessage(), ['Overture Places search rate limit exceeded.', 'Overture Places is temporarily unavailable.', 'Overture Places search is not enabled.'], true)) throw new RuntimeException($e->getMessage(), 503, $e);
            throw new RuntimeException('Webilia could not complete the Webilia Business Data search.', 0, $e);
        }
    }

    public static function businessDataMaintenance(string $operation, array $request): array
    {
        if (!self::enabled() || !self::isConnected()) throw new RuntimeException('Webilia Connect is unavailable.');
        $client = self::client();
        if (!method_exists($client, 'overtureMaintenanceQuote')) throw new RuntimeException('Update Webilia Connect before using Business Data maintenance.', 503);

        try
        {
            if ($operation === 'quote') return $client->overtureMaintenanceQuote((string) $request['operation'], (int) $request['count']);
            if ($operation === 'match') return $client->overturePlacesMatch((string) $request['idempotency_key'], (array) $request['listings']);
            if ($operation === 'lookup') return $client->overturePlacesLookup((string) $request['idempotency_key'], (array) $request['place_ids']);
            throw new RuntimeException('Unknown Business Data operation.', 422);
        }
        catch (Throwable $e)
        {
            self::$error = $e->getMessage();
            if ($e instanceof RequestException) throw new RuntimeException($e->getMessage(), (int) $e->getCode(), $e);
            if ($e instanceof TransientException && $e->getCode()) throw new RuntimeException($e->getMessage(), (int) $e->getCode(), $e);
            throw $e;
        }
    }

    private static function client(): Client
    {
        if (self::$client instanceof Client) return self::$client;

        self::ensureStorageKey();
        self::$client = new Client(new WordPressHttpClient(), new WordPressStorage(), 'https://api.webilia.com', get_site_url());
        return self::$client;
    }

    private static function ensureStorageKey(): void
    {
        if (defined('WEBILIA_CONNECT_KEY') || PHP_OS_FAMILY !== 'Windows') return;

        // Windows does not expose the POSIX permissions required by the SDK's
        // file-based key storage. Keep a dedicated key in the database so a
        // WordPress salt rotation does not invalidate the saved connection.
        $key = get_option(self::WINDOWS_STORAGE_KEY_OPTION, '');
        if (!is_string($key) || $key === '')
        {
            $key = wp_generate_password(64, true, true);
            add_option(self::WINDOWS_STORAGE_KEY_OPTION, $key, '', false);
        }

        define('WEBILIA_CONNECT_KEY', $key);
    }
}
