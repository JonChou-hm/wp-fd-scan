<?php

namespace SoftminalCache\App\PageSpeed;

use SoftminalCache\App\Audit\Findings;
use SoftminalCache\App\Audit\Runner;
use SoftminalCache\App\Cache\Config;
use SoftminalCache\App\Edge\Secret;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * "Check with Google": runs Google's PageSpeed Insights (real Lighthouse, on Google's servers) for one
 * page of this site, only when the admin clicks, and keeps the last runs so the Dashboard can show the
 * score before and after a fix.
 *
 * Google needs a free API key for this (keyless calls get no quota). The key is a secret: kept in its
 * own option, sealed (Edge\Secret) and never shown back, or set as `SOFTMINAL_CACHE_PAGESPEED_KEY` in
 * wp-config.php. Like the Cloudflare token it is never exported or kept in the settings history.
 *
 * @phpstan-import-type Run from Report
 * @phpstan-type Data array{key: string, runs: list<Run>}
 */
final class PageSpeed
{
    const OPTION       = 'softminal_cache_pagespeed';
    const KEY_CONSTANT = 'SOFTMINAL_CACHE_PAGESPEED_KEY';
    const API          = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed';
    const KEEP         = 20;

    /** Google takes 10–60 seconds per check. */
    const TIMEOUT = 90;

    /** Host names that only exist on the admin's own computer or network. */
    const LOCAL_SUFFIXES = ['.test', '.local', '.localhost', '.invalid', '.example', '.internal', '.lan', '.home.arpa'];

    /** @return Data */
    public static function get(): array
    {
        $stored = get_option(self::OPTION, []);
        $stored = is_array($stored) ? $stored : [];
        $runs   = [];
        foreach (isset($stored['runs']) && is_array($stored['runs']) ? $stored['runs'] : [] as $run) {
            if (is_array($run) && isset($run['at'], $run['url'], $run['strategy'], $run['score'])) {
                $runs[] = $run;
            }
        }

        /** @var list<Run> $runs */
        return ['key' => is_string($stored['key'] ?? null) ? $stored['key'] : '', 'runs' => $runs];
    }

    /** The API key: the wp-config.php constant, or the sealed stored one. */
    public static function key(): ?string
    {
        if (self::keyFromConstant()) {
            return (string) constant(self::KEY_CONSTANT);
        }
        $sealed = self::get()['key'];

        return $sealed === '' ? null : Secret::open($sealed);
    }

    public static function keyFromConstant(): bool
    {
        return defined(self::KEY_CONSTANT) && is_string(constant(self::KEY_CONSTANT)) && constant(self::KEY_CONSTANT) !== '';
    }

    /**
     * Store a new key (sealed), or forget the stored one with an empty string.
     *
     * @return array{ok: bool, error?: string}
     */
    public static function saveKey(string $key): array
    {
        $key = trim($key);
        if ($key !== '' && preg_match('/^[A-Za-z0-9_-]{20,100}$/', $key) !== 1) {
            return ['ok' => false, 'error' => __('That does not look like a Google API key. It starts with “AIza” and has about 39 letters and numbers.', 'softminal-cache')];
        }
        $data        = self::get();
        $data['key'] = $key === '' ? '' : Secret::seal($key);
        update_option(self::OPTION, $data, false);

        return ['ok' => true];
    }

    /**
     * Ask Google to test one page and keep the result.
     *
     * @return array{ok: bool, run?: Run, error?: string, needsKey?: bool}
     */
    public static function run(string $url, string $strategy): array
    {
        $strategy = $strategy === 'desktop' ? 'desktop' : 'mobile';
        $url      = trim($url);
        if (!self::ownPage($url)) {
            return ['ok' => false, 'error' => __('Only pages of this site can be checked.', 'softminal-cache')];
        }
        $host = strtolower((string) wp_parse_url($url, PHP_URL_HOST));
        if (self::isLocalHost($host)) {
            /* translators: %s: the site's host name, e.g. mysite.test */
            $format = __('Google can’t open %s because it only exists on your computer or network. The check works once the site is online.', 'softminal-cache');

            return ['ok' => false, 'error' => sprintf($format, $host)];
        }
        $key = self::key();
        if ($key === null) {
            return ['ok' => false, 'needsKey' => true, 'error' => __('Add your free Google API key first.', 'softminal-cache')];
        }

        $query = [
            'url'      => $url,
            'strategy' => $strategy,
            'category' => 'performance',
            // Google writes the findings in the admin's language.
            'locale'   => str_replace('_', '-', (string) get_user_locale()),
        ];
        if (function_exists('set_time_limit')) {
            set_time_limit(self::TIMEOUT + 30); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Google needs up to a minute per check; only runs on an admin's click
        }
        // The key travels in a header, so it never ends up in a URL or a server log.
        $response = wp_remote_get(self::API . '?' . http_build_query($query), ['timeout' => self::TIMEOUT, 'headers' => ['X-Goog-Api-Key' => $key]]);
        if (is_wp_error($response)) {
            /* translators: %s: the connection error */
            $format = __('Google did not answer (%s). Try again in a minute.', 'softminal-cache');

            return ['ok' => false, 'error' => sprintf($format, $response->get_error_message())];
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $data = json_decode((string) wp_remote_retrieve_body($response), true);
        $run  = $code === 200 ? Report::parse($data, $url, $strategy, time()) : null;
        if ($run === null) {
            return ['ok' => false] + self::explain($code, Report::error($data));
        }

        $all         = self::get();
        $all['runs'] = array_slice(array_merge($all['runs'], [$run]), -self::KEEP);
        update_option(self::OPTION, $all, false);

        return ['ok' => true, 'run' => $run];
    }

    /**
     * A plain sentence for each way Google can say no.
     *
     * @param array{status: string, message: string, quota: bool} $error
     * @return array{error: string, needsKey?: bool}
     */
    public static function explain(int $code, array $error): array
    {
        if (stripos($error['message'], 'API key') !== false || in_array($error['status'], ['PERMISSION_DENIED', 'UNAUTHENTICATED'], true)) {
            return ['needsKey' => true, 'error' => __('Google did not accept the API key. Check that it was copied whole and that the PageSpeed Insights API is turned on for it.', 'softminal-cache')];
        }
        if ($code === 429 || $error['quota']) {
            return ['error' => __('Google’s limit for this key is used up for now. Try again later.', 'softminal-cache')];
        }
        if ($code === 400 || $code === 500) {
            /* translators: %s: Google's own error message */
            $format = __('Google could not test this page (%s). Check that it opens for visitors who are not logged in.', 'softminal-cache');

            return ['error' => sprintf($format, $error['message'] !== '' ? $error['message'] : (string) $code)];
        }

        /* translators: %d: HTTP status code */
        $format = __('Google answered with error %d. Try again in a minute.', 'softminal-cache');

        return ['error' => sprintf($format, $code)];
    }

    /** An http(s) address on one of this site's own hosts. */
    public static function ownPage(string $url): bool
    {
        if (strlen($url) > 2000 || preg_match('#^https?://[^/?\#@\s]+(/[^\s]*)?$#i', $url) !== 1) {
            return false;
        }
        $host = strtolower((string) wp_parse_url($url, PHP_URL_HOST));
        $port = wp_parse_url($url, PHP_URL_PORT);

        return in_array($port ? $host . ':' . $port : $host, Config::hosts(), true);
    }

    /** Whether Google could never reach this host: local names and private or reserved addresses. */
    public static function isLocalHost(string $host): bool
    {
        $host = strtolower(trim($host, '[]'));
        if ($host === '' || $host === 'localhost') {
            return true;
        }
        foreach (self::LOCAL_SUFFIXES as $suffix) {
            if (substr($host, -strlen($suffix)) === $suffix) {
                return true;
            }
        }
        $ip = filter_var($host, FILTER_VALIDATE_IP) !== false ? $host : gethostbyname($host);
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false; // Not resolvable here: let Google try.
        }

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }

    /**
     * What the Dashboard shows: the latest phone and desktop result for the page tested last, the one
     * before each, and for every finding what this plugin can do about it now. Never the key.
     *
     * @return array<string, mixed>
     */
    public static function status(): array
    {
        $runs  = self::get()['runs'];
        $last  = $runs === [] ? null : $runs[count($runs) - 1];
        $sides = ['mobile' => null, 'desktop' => null];
        if ($last !== null) {
            $actions = self::actions();
            foreach (array_keys($sides) as $strategy) {
                $same = array_values(array_filter($runs, static fn(array $run): bool => $run['url'] === $last['url'] && $run['strategy'] === $strategy));
                $now  = $same === [] ? null : $same[count($same) - 1];
                if ($now !== null) {
                    $before            = count($same) > 1 ? $same[count($same) - 2] : null;
                    $sides[$strategy]  = self::withActions($now, $actions) + ['before' => $before === null ? null : ['at' => $before['at'], 'score' => $before['score']]];
                }
            }
        }

        return [
            'url'        => $last === null ? '' : $last['url'],
            'results'    => $sides,
            'pages'      => Runner::pages(),
            'hasKey'     => self::key() !== null,
            'constant'   => self::keyFromConstant(),
            'unreadable' => !self::keyFromConstant() && self::get()['key'] !== '' && self::key() === null,
            'local'      => self::isLocalHost(strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST))),
            'now'        => time(),
        ];
    }

    /**
     * The newest phone result (else desktop) for the page tested last.
     *
     * @return Run|null
     */
    public static function latest(): ?array
    {
        $runs = self::get()['runs'];
        if ($runs === []) {
            return null;
        }
        $url  = $runs[count($runs) - 1]['url'];
        $best = null;
        foreach ($runs as $run) {
            if ($run['url'] === $url && ($best === null || $run['strategy'] === 'mobile' || $best['strategy'] === 'desktop')) {
                $best = $run;
            }
        }

        return $best;
    }

    /**
     * What Google's newest result says about each Dashboard check it flagged: its finding's title and
     * the biggest saving, for the "Google: …" note in Recommended fixes.
     *
     * @return array<string, array{title: string, savings: int, display: string}>
     */
    public static function flagged(): array
    {
        $run     = self::latest();
        $flagged = [];
        foreach ($run === null ? [] : $run['findings'] as $finding) {
            foreach (Report::FIXES[$finding['id']] ?? [] as $check) {
                if (!isset($flagged[$check]) || $finding['savings'] > $flagged[$check]['savings']) {
                    $flagged[$check] = ['title' => $finding['title'], 'savings' => $finding['savings'], 'display' => $finding['display']];
                }
            }
        }

        return $flagged;
    }

    /**
     * For each Dashboard check: open (its Fix lives in Recommended fixes), "already on" once it passes, or who handles it.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function actions(): array
    {
        // Every check applies here: Google, not the local audit, says what the page needs.
        $found = Runner::evaluate(Findings::allSignals());

        $actions = [];
        foreach ($found['open'] as $open) {
            $actions[$open['id']] = ['type' => 'fix', 'id' => $open['id'], 'name' => Findings::name($open['id'])];
        }
        foreach ($found['handled'] as $handled) {
            $actions[$handled['id']] = ['type' => 'handled', 'by' => $handled['by']];
        }
        foreach ($found['passed'] as $id) {
            $actions[$id] = ['type' => 'on', 'name' => Findings::name($id)];
        }

        return $actions;
    }

    /**
     * @param Run                                 $run
     * @param array<string, array<string, mixed>> $actions
     * @return array<string, mixed>
     */
    public static function withActions(array $run, array $actions): array
    {
        $findings = [];
        foreach ($run['findings'] as $finding) {
            $action = null;
            // An open fix beats "already on": Google's finding may have two causes we handle.
            foreach (Report::FIXES[$finding['id']] ?? [] as $check) {
                $candidate = $actions[$check] ?? null;
                if ($candidate !== null && ($action === null || $candidate['type'] === 'fix')) {
                    $action = $candidate;
                }
            }
            $findings[] = $finding + ['action' => $action];
        }
        $run['findings'] = $findings;

        return $run;
    }
}
