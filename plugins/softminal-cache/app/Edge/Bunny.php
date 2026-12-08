<?php

namespace SoftminalCache\App\Edge;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The few bunny.net API calls the plugin makes, all with the site owner's API key: list the pull
 * zones whose origin is this site, and clear one. Bunny has no limited keys: the account's key could
 * do much more, so only these two calls exist here.
 *
 * @phpstan-type Zone array{id: int, name: string, hostname: string}
 * @phpstan-type Reply array{ok: bool, result?: mixed, error?: string}
 */
final class Bunny
{
    const API = 'https://api.bunny.net/';

    /**
     * Pull zones whose origin is one of this site's hosts (www. or not), each with the address its files
     * are served from.
     *
     * @param list<string> $hosts This site's hosts.
     * @return array{ok: bool, zones?: list<Zone>, error?: string}
     */
    public static function zones(string $key, array $hosts): array
    {
        $reply = self::call($key, 'GET', 'pullzone?' . http_build_query(['page' => 1, 'perPage' => 1000]));
        if (!$reply['ok']) {
            /* translators: %s: bunny.net's own error message */
            $format = __('Bunny did not accept this key (%s). Check that it is the API key from Account settings, copied whole.', 'softminal-cache');

            return ['ok' => false, 'error' => sprintf($format, $reply['error'] ?? '')];
        }

        return ['ok' => true, 'zones' => self::matching($reply['result'] ?? null, $hosts)];
    }

    /**
     * The zones in an API answer (a list, or a page with "Items") whose origin is this site.
     *
     * @param mixed        $result
     * @param list<string> $hosts
     * @return list<Zone>
     */
    public static function matching($result, array $hosts): array
    {
        $items = is_array($result) && isset($result['Items']) && is_array($result['Items']) ? $result['Items'] : $result;
        $own   = array_map(static fn(string $host): string => (string) preg_replace('/^www\./', '', strtolower($host)), $hosts);
        $zones = [];
        foreach (is_array($items) ? $items : [] as $zone) {
            if (!is_array($zone) || !isset($zone['Id']) || !is_numeric($zone['Id']) || (int) $zone['Id'] <= 0 || (isset($zone['Enabled']) && !$zone['Enabled'])) {
                continue;
            }
            $origin = strtolower((string) wp_parse_url((string) ($zone['OriginUrl'] ?? ''), PHP_URL_HOST));
            $port   = wp_parse_url((string) ($zone['OriginUrl'] ?? ''), PHP_URL_PORT);
            $origin = (string) preg_replace('/^www\./', '', $port ? $origin . ':' . $port : $origin);
            $host   = self::hostname($zone['Hostnames'] ?? []);
            if ($origin === '' || !in_array($origin, $own, true) || $host === '') {
                continue;
            }
            $zones[] = ['id' => (int) $zone['Id'], 'name' => substr((string) preg_replace('/[^A-Za-z0-9._-]/', '', (string) ($zone['Name'] ?? '')), 0, 60), 'hostname' => $host];
        }

        return $zones;
    }

    /**
     * The address a zone serves files from: the site owner's own hostname with a certificate if it has
     * one, else Bunny's own (name.b-cdn.net).
     *
     * @param mixed $hostnames
     */
    public static function hostname($hostnames): string
    {
        $system = '';
        foreach (is_array($hostnames) ? $hostnames : [] as $entry) {
            $value = is_array($entry) ? strtolower(trim((string) ($entry['Value'] ?? ''))) : '';
            if (preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/', $value) !== 1 || strlen($value) > 253) {
                continue;
            }
            if (!empty($entry['IsSystemHostname'])) {
                $system = $system === '' ? $value : $system;
            } elseif (!empty($entry['HasCertificate'])) {
                return $value;
            }
        }

        return $system;
    }

    /** @return Reply */
    public static function purgeZone(string $key, int $zone): array
    {
        return self::call($key, 'POST', 'pullzone/' . $zone . '/purgeCache');
    }

    /** @return Reply */
    private static function call(string $key, string $method, string $path): array
    {
        $response = wp_remote_request(self::API . $path, [
            'method'  => $method,
            'timeout' => 15,
            'headers' => ['AccessKey' => $key, 'Accept' => 'application/json'],
        ]);
        if (is_wp_error($response)) {
            return ['ok' => false, 'error' => $response->get_error_message()];
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $data = json_decode((string) wp_remote_retrieve_body($response), true);
        if ($code < 200 || $code >= 300) {
            $message = is_array($data) && isset($data['Message']) && is_string($data['Message']) ? sanitize_text_field(substr($data['Message'], 0, 200)) : '';
            /* translators: %d: HTTP status code */
            $format = __('Bunny answered with error %d.', 'softminal-cache');

            return ['ok' => false, 'error' => $message !== '' ? $message : sprintf($format, $code)];
        }

        return ['ok' => true, 'result' => $data];
    }
}
