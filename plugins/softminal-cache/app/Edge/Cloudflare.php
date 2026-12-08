<?php

namespace SoftminalCache\App\Edge;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The few Cloudflare API calls the plugin makes, all with the site owner's API token: find the
 * zone of this site, purge everything, purge some URLs. The token needs Zone → Zone → Read and
 * Zone → Cache Purge → Purge for the zone.
 *
 * @phpstan-type Reply array{ok: bool, result?: mixed, error?: string}
 */
final class Cloudflare
{
    const API = 'https://api.cloudflare.com/client/v4/';

    /** Cloudflare purges at most this many URLs per call. */
    const BATCH = 30;

    /**
     * Find the zone this site's host belongs to.
     *
     * @return array{ok: bool, zone_id?: string, zone_name?: string, error?: string}
     */
    public static function findZone(string $token, string $host): array
    {
        $last = null;
        foreach (self::zoneCandidates($host) as $name) {
            $reply = self::call($token, 'GET', 'zones?' . http_build_query(['name' => $name, 'status' => 'active']));
            if (!$reply['ok']) {
                /* translators: %s: Cloudflare's own error message */
                $format = __('Cloudflare did not accept this token (%s). Check that it was copied whole and has not expired.', 'softminal-cache');

                return ['ok' => false, 'error' => sprintf($format, $reply['error'] ?? '')];
            }
            $zone = is_array($reply['result'] ?? null) ? ($reply['result'][0] ?? null) : null;
            if (is_array($zone) && isset($zone['id']) && preg_match('/^[a-f0-9]{32}$/', (string) $zone['id']) === 1) {
                return ['ok' => true, 'zone_id' => (string) $zone['id'], 'zone_name' => (string) ($zone['name'] ?? $name)];
            }
            $last = $name;
        }

        /* translators: %s: the site's domain name */
        $format = __('No active Cloudflare zone for %s that this token can see. Give the token "Zone → Zone → Read" for this domain.', 'softminal-cache');

        return ['ok' => false, 'error' => sprintf($format, $last ?? $host)];
    }

    /**
     * The names a host's zone can have, longest first: shop.www.example.co.uk, www.example.co.uk,
     * example.co.uk, co.uk. Two labels is the shortest a zone can be.
     *
     * @return list<string>
     */
    public static function zoneCandidates(string $host): array
    {
        $labels = explode('.', strtolower(trim((string) preg_replace('/:\d+$/', '', $host), '.')));
        $names  = [];
        for ($i = 0, $last = count($labels) - 2; $i <= $last; $i++) {
            $names[] = implode('.', array_slice($labels, $i));
        }

        return $names;
    }

    /** @return Reply */
    public static function purgeAll(string $token, string $zone): array
    {
        return self::call($token, 'POST', 'zones/' . rawurlencode($zone) . '/purge_cache', ['purge_everything' => true]);
    }

    /**
     * @param list<string> $urls
     * @return Reply
     */
    public static function purgeUrls(string $token, string $zone, array $urls): array
    {
        foreach (array_chunk($urls, self::BATCH) as $batch) {
            $reply = self::call($token, 'POST', 'zones/' . rawurlencode($zone) . '/purge_cache', ['files' => $batch]);
            if (!$reply['ok']) {
                return $reply;
            }
        }

        return ['ok' => true];
    }

    /**
     * @param array<string, mixed>|null $body
     * @return Reply
     */
    private static function call(string $token, string $method, string $path, ?array $body = null): array
    {
        $args = [
            'method'  => $method,
            'timeout' => 10,
            'headers' => ['Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json'],
        ];
        if ($body !== null) {
            $args['body'] = (string) wp_json_encode($body);
        }
        $response = wp_remote_request(self::API . $path, $args);
        if (is_wp_error($response)) {
            return ['ok' => false, 'error' => $response->get_error_message()];
        }

        $data = json_decode((string) wp_remote_retrieve_body($response), true);
        if (!is_array($data) || empty($data['success'])) {
            $first = is_array($data) && isset($data['errors'][0]['message']) ? (string) $data['errors'][0]['message'] : '';
            /* translators: %d: HTTP status code */
            $format = __('Cloudflare answered with error %d.', 'softminal-cache');

            return ['ok' => false, 'error' => $first !== '' ? $first : sprintf($format, (int) wp_remote_retrieve_response_code($response))];
        }

        return ['ok' => true, 'result' => $data['result'] ?? null];
    }
}
