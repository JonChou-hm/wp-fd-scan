<?php
/**
 * The shared module client, its core (how-to-build 6, CLAUDE.md 15): what
 * every app with a module needs, and nothing one app needs alone. A fix goes
 * into modules/_client/ and reaches each module on its next release.
 *
 * SHARED CORE, OWN NAME, OWN EXTRAS. Each module carries this file under its
 * own name: `php bin/build-module.php <slug> --client` writes it into the
 * module (includes/client.php of a WordPress module) with the one namespace
 * line below stamped to the module's own - Optimi\AiSearch for ai-search -
 * and the build refuses a copy that differs from this file in anything else.
 * Two Optimi plugins on one shop so never share, and never clash on, a class.
 * An app's own calls (ai-search: search, index, count, ids) live in the
 * app's own file, a class built on this one; what one app uses stays there
 * until a second app needs it.
 *
 * What it owns, and a module never re-implements:
 *   - the three headers of platform-api 1 and 13: the bearer key,
 *     X-Optimi-Module: <name>/<version> and X-Optimi-Site: <the site's home
 *     URL>, plus X-Optimi-Contract
 *   - the envelope of platform-api 3, success and error, read into one array
 *   - the error catalogue of platform-api 5 mapped onto the five module states
 *   - `check`, which every app with a module offers (platform-api 13, 15)
 *   - the onboarding of platform-api 19: the keyless `plans` and `signup`
 *     (a client with key '' sends no Authorization at all), the code step
 *     of a known address, and `unbind`
 *   - the job endpoints of platform-api 14 (submit, poll, file-by-file
 *     download with resume) for a job-shaped app; the search app never calls
 *     them
 *   - the one transport rule of CLAUDE.md 13: the key travels over HTTPS only,
 *     plain http being allowed for 127.0.0.1 / localhost alone
 *
 * HTTP IS THE MODULE'S. The module hands in a transport callable: WordPress
 * passes one built on wp_remote_request(), because a WordPress plugin must use
 * the platform's HTTP API; a module outside WordPress passes the curl
 * transport of transport-curl.php, which is never shipped inside a WordPress
 * plugin. Nothing here talks to the portal (CLAUDE.md 9).
 *
 * Plain PHP, no dependency. PHP 8.1 and up; nothing 8.2-only.
 */

namespace Optimi\Optimi360Spin;

defined('ABSPATH') || exit;   // no direct request (wordpress.org reviewers grep every file for it); a module outside WordPress defines ABSPATH itself

class Client
{
    public const CONTRACT_VERSION = 1;

    /** The five states of platform-api 5, as the module shows them. */
    public const STATE_CONNECTED       = 'connected';
    public const STATE_TRY_AGAIN_LATER = 'try_again_later';
    public const STATE_UPDATE_MODULE   = 'update_module';
    public const STATE_ALLOWANCE_USED  = 'allowance_used';
    public const STATE_KEY_REFUSED     = 'key_refused';

    /**
     * Error code => module state (platform-api 5). A code outside the list,
     * or no code at all (the host did not answer), is try_again_later.
     */
    public const STATES = [
        'bad_request'        => self::STATE_CONNECTED,
        'too_large'          => self::STATE_CONNECTED,
        'not_found'          => self::STATE_CONNECTED,
        'over_cap'           => self::STATE_CONNECTED,
        'unauthorized'       => self::STATE_KEY_REFUSED,
        'key_unknown'        => self::STATE_KEY_REFUSED,
        'key_revoked'        => self::STATE_KEY_REFUSED,
        'key_site_mismatch'  => self::STATE_KEY_REFUSED,
        'service_ended'      => self::STATE_KEY_REFUSED,
        'service_suspended'  => self::STATE_KEY_REFUSED,
        'service_cancelled'  => self::STATE_ALLOWANCE_USED,
        'allowance_used'     => self::STATE_ALLOWANCE_USED,
        'no_credits'         => self::STATE_ALLOWANCE_USED,
        'module_outdated'    => self::STATE_UPDATE_MODULE,
        'app_disabled'       => self::STATE_TRY_AGAIN_LATER,
        'breaker_open'       => self::STATE_TRY_AGAIN_LATER,
        'portal_unreachable' => self::STATE_TRY_AGAIN_LATER,
        'rate_limited'       => self::STATE_TRY_AGAIN_LATER,
        'provider_failed'    => self::STATE_TRY_AGAIN_LATER,
        'internal'           => self::STATE_TRY_AGAIN_LATER,
        // platform-api 19: the key changed site or server too often today;
        // the two signup refusals, shown on the onboarding screen itself.
        'key_rebind_limit'   => self::STATE_KEY_REFUSED,
        'signup_cap'         => self::STATE_KEY_REFUSED,
        'site_taken'         => self::STATE_KEY_REFUSED,
        // platform-api 19 since portal v60 (build plan 20): the signup with a
        // known address and the two modes without a free door. All four are
        // shown on the onboarding screen; code_invalid is a wrong input, the
        // others say the key comes from the portal.
        'code_invalid'       => self::STATE_CONNECTED,
        'service_exists'     => self::STATE_KEY_REFUSED,
        'pay_in_portal'      => self::STATE_KEY_REFUSED,
        'signup_closed'      => self::STATE_KEY_REFUSED,
    ];

    /** Codes that mean "the owner has to do something": they earn a notice. */
    public const OWNER_NOTICE_CODES = [
        'key_unknown', 'key_revoked', 'key_site_mismatch', 'key_rebind_limit', 'service_suspended', 'service_ended',
        'allowance_used', 'no_credits', 'service_cancelled', 'over_cap', 'module_outdated',
    ];

    /** Our own codes for an answer that never came, or came broken. */
    public const CODE_UNREACHABLE = 'unreachable';
    public const CODE_BAD_ANSWER  = 'bad_answer';

    /**
     * platform-api 20: a live call gives up at 2 s. Index batches get longer. `check` runs on an
     * owner's screen and in the module's own background work, never while a visitor waits, and it
     * always asks the portal: it gets 5 s, so one slow moment does not show the owner "can't be
     * reached" (the AI Search 1.13.2 release gate).
     */
    public const TIMEOUT_LIVE  = 2.0;
    public const TIMEOUT_CHECK = 5.0;
    public const TIMEOUT_BATCH = 15.0;
    public const TIMEOUT_JOB   = 10.0;

    private string $baseUrl;
    private string $key;
    private string $moduleName;
    private string $moduleVersion;
    /** @var callable */
    private $transport;
    private string $site;

    /**
     * @param callable $transport function (string $method, string $url, array $headers,
     *                            ?string $body, float $timeout, ?string $sinkPath, int $sinkOffset): array
     *                            answering ['status' => int, 'headers' => array, 'body' => string, 'error' => ?string]
     * @param string   $site      the site's home URL, sent as X-Optimi-Site on every
     *                            request (platform-api 13): the portal binds the key
     *                            to it. '' sends no header.
     * @param string   $key       the service key. '' makes a keyless client that sends
     *                            no Authorization at all - only plans() and signup()
     *                            (platform-api 19) answer such a client.
     */
    public function __construct(string $baseUrl, string $key, string $moduleName, string $moduleVersion, callable $transport, string $site = '')
    {
        $this->baseUrl       = rtrim(trim($baseUrl), '/');
        $this->key           = trim($key);
        $this->moduleName    = $moduleName;
        $this->moduleVersion = $moduleVersion;
        $this->transport     = $transport;
        $this->site          = trim($site);
    }

    // -- the rules a module checks before it stores anything -----------------

    /** The key shape of platform-api 1. Not "is it valid" - only the portal knows that. */
    public static function key_well_formed(string $key): bool
    {
        return preg_match('/^k[a-z0-9]([a-z0-9-]{0,46}[a-z0-9])?_[A-Za-z0-9]{32,64}$/', trim($key)) === 1;
    }

    /**
     * HTTPS everywhere but a developer machine: plain http only for
     * 127.0.0.1, ::1 and localhost (CLAUDE.md 13, platform-api 2).
     */
    public static function base_url_allowed(string $baseUrl): bool
    {
        // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- the core runs outside WordPress too, where wp_parse_url() does not exist; on PHP 8.1+ parse_url() is consistent.
        $parts = parse_url(trim($baseUrl));
        if (!is_array($parts) || empty($parts['host']) || empty($parts['scheme'])) {
            return false;
        }
        $scheme = strtolower((string) $parts['scheme']);
        $host   = strtolower((string) $parts['host']);

        if ($scheme === 'https') {
            return true;
        }

        return $scheme === 'http' && in_array($host, ['127.0.0.1', 'localhost', '[::1]', '::1'], true);
    }

    /** Below the minimum? Numeric on major, minor, patch; a suffix ignored (decision 18). */
    public static function version_below(string $given, string $minimum): bool
    {
        $parse = static function (string $version): array {
            $version = preg_replace('/[-+].*$/', '', $version) ?? $version;
            $parts   = array_map('intval', explode('.', $version));

            return [$parts[0] ?? 0, $parts[1] ?? 0, $parts[2] ?? 0];
        };

        return $parse($given) < $parse($minimum);
    }

    /** The module state for one error code (platform-api 5). */
    public static function state_for(?string $code): string
    {
        if ($code === null) {
            return self::STATE_CONNECTED;
        }

        return self::STATES[$code] ?? self::STATE_TRY_AGAIN_LATER;
    }

    // -- the calls every app with a module has (platform-api 13, 15) ---------

    /** POST /<slug>/v1/check - `{}`, validated every time, what a settings page calls. */
    public function check(string $slug): array
    {
        return $this->call($slug, 'check', [], self::TIMEOUT_CHECK);
    }

    // -- onboarding from inside the module (platform-api 19) ---------------

    /**
     * GET /<slug>/v1/plans - no key. What the portal sells for this app: app,
     * currency, plans (free first), packs, links (portal, terms, privacy).
     * The onboarding screen is rendered from this and from nothing else; no
     * price, package or rule lives in module code. The app caches it for ten
     * minutes, so a cold answer may take a portal round trip.
     */
    public function plans(string $slug): array
    {
        return $this->request('GET', $slug, 'plans', null, self::TIMEOUT_JOB);
    }

    /**
     * POST /<slug>/v1/signup - no key. The email is the whole signup: the
     * portal makes the client, the service on the free plan and the key,
     * bound to $site and to the address the app saw this server on, and the
     * raw key comes back ONCE in `data.key`. Store it at once; it is never
     * shown again.
     *
     * An address the portal already knows is mailed a six-digit code first:
     * the answer is then HTTP 202 with `data.state` "code_sent" and
     * `data.email`, ok true, no key. Call again with $code - the six digits,
     * as a string - and the portal answers the key, or service_exists (409,
     * `url` and `nickname` in the answer: the address already has a live
     * service, paste its key), or pay_in_portal (402, `url`: no free door,
     * the order is finished in the portal). A wrong or expired code is
     * code_invalid (400); a resend (a call without a code) inside ten
     * minutes is rate_limited with retry_after. A closed app answers
     * signup_closed (403) - `plans` said so before, in `signup`.
     *
     * Other refusals: bad_request, signup_cap, site_taken, rate_limited
     * (retry_after), app_disabled, try_again_later.
     *
     * $extra: further fields of the signup body the contract defines
     * (platform-api 19.1; `data_region` since host v75), merged in as they
     * are. A field the contract adds later travels the same way, with no
     * change here. The core's own fields (email, site, code) are never
     * replaced by one of them.
     */
    public function signup(string $slug, string $email, string $site, ?string $code = null, array $extra = []): array
    {
        $body = ['email' => trim($email), 'site' => trim($site)];
        if ($code !== null) {
            $body['code'] = $code;
        }
        $body += $extra;

        return $this->call($slug, 'signup', $body, self::TIMEOUT_BATCH);
    }

    /**
     * POST /<slug>/v1/unbind - with the key, `{}`. The portal clears the key's
     * site and server, so the next check from another site binds it there:
     * "deactivate here, activate there". The key stays valid and stays stored.
     * Answers `data` { released: true, service_id }.
     */
    public function unbind(string $slug): array
    {
        return $this->call($slug, 'unbind', [], self::TIMEOUT_JOB);
    }

    // -- a job-shaped app (platform-api 14) ----------------------------------
    // Not yet exercised by a shipped module: the search app has no jobs.
    // Optimi 360 Spin is the first to use these.

    /** POST /<slug>/v1/<operation> - submit a job, the app's own input. */
    public function submit(string $slug, string $operation, array $input): array
    {
        return $this->call($slug, $operation, $input, self::TIMEOUT_JOB);
    }

    /** POST /<slug>/v1/jobs/status (14.2). */
    public function job_status(string $slug, string $jobId): array
    {
        return $this->call($slug, 'jobs/status', ['job_id' => $jobId], self::TIMEOUT_JOB);
    }

    /**
     * GET /<slug>/v1/jobs/<job_id>/files/<file_id> (14.3), into $path. Resumes
     * from the bytes already there with a Range header, so a shared-hosting
     * time limit costs one call, never the whole file. Answers the same array
     * shape as call(); `data` is ['bytes' => int, 'complete' => bool].
     */
    public function download(string $slug, string $jobId, string $fileId, string $path, int $expectedBytes, float $timeout = 60.0): array
    {
        $have = is_file($path) ? (int) filesize($path) : 0;
        if ($expectedBytes > 0 && $have >= $expectedBytes) {
            return $this->answer(200, [], ['ok' => true, 'data' => ['bytes' => $have, 'complete' => true],
                'balance' => null, 'min_module_version' => null]);
        }

        $url     = $this->baseUrl . '/' . rawurlencode($slug) . '/v1/jobs/' . rawurlencode($jobId) . '/files/' . rawurlencode($fileId);
        $headers = $this->headers();
        if ($have > 0) {
            $headers['Range'] = 'bytes=' . $have . '-';
        }

        $raw = $this->transport('GET', $url, $headers, null, $timeout, $path, $have);

        if ($raw['error'] !== null) {
            return $this->unreachable($raw['error']);
        }

        $status = (int) $raw['status'];
        if ($status === 200 || $status === 206) {
            $now = is_file($path) ? (int) filesize($path) : 0;

            return $this->answer($status, $raw['headers'], ['ok' => true,
                'data' => ['bytes' => $now, 'complete' => $expectedBytes <= 0 || $now >= $expectedBytes],
                'balance' => null, 'min_module_version' => null]);
        }

        // Errors on the file route are still the JSON envelope (14.3).
        return $this->parse($status, $raw['headers'], (string) $raw['body']);
    }

    // -- the one call -----------------------------------------------------------

    /**
     * One POST to /<slug>/v1/<endpoint>: what an app's own calls are built on.
     * Always answers an array, never throws:
     *
     *   ok                 bool
     *   status             int, 0 when nothing came back
     *   data               array|null, the call's payload when ok
     *   code               ?string, an error code of platform-api 5, or our own
     *                      `unreachable` / `bad_answer`
     *   message            ?string, the sentence the app sent, for the owner
     *   retry_after        ?int
     *   site               ?string, on key_site_mismatch only: the website the key
     *                      is bound to (platform-api 3, 5)
     *   url                ?string, on service_exists and pay_in_portal only: the
     *                      portal page that is the answer (platform-api 19)
     *   nickname           ?string, on service_exists only: the live service's name
     *   state              one of the five STATE_* values
     *   balance            array|null (3.1)
     *   min_module_version ?string
     *   outdated           bool, true when min_module_version is above ours
     */
    public function call(string $slug, string $endpoint, array $body, float $timeout): array
    {
        $json = json_encode($body === [] ? new \stdClass() : $body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($json === false) {
            return $this->unreachable('body could not be encoded');
        }

        return $this->request('POST', $slug, $endpoint, $json, $timeout);
    }

    /** One request to /<slug>/v1/<endpoint>, POST with a JSON body or GET without one. */
    private function request(string $method, string $slug, string $endpoint, ?string $json, float $timeout): array
    {
        if (!self::base_url_allowed($this->baseUrl)) {
            return $this->unreachable('base url refused: not https');
        }

        $url     = $this->baseUrl . '/' . rawurlencode($slug) . '/v1/' . str_replace('%2F', '/', rawurlencode($endpoint));
        $headers = $this->headers();
        if ($json !== null) {
            $headers['Content-Type'] = 'application/json';
        }

        $raw = $this->transport($method, $url, $headers, $json, $timeout, null, 0);

        if ($raw['error'] !== null) {
            return $this->unreachable($raw['error']);
        }

        return $this->parse((int) $raw['status'], (array) $raw['headers'], (string) $raw['body']);
    }

    /**
     * The headers of platform-api 1 and 13. The key is a bearer, nowhere
     * else; a keyless client (key '') sends no Authorization at all, which is
     * what the two onboarding endpoints of 19 expect.
     */
    private function headers(): array
    {
        $headers = [
            'X-Optimi-Module'  => $this->moduleName . '/' . $this->moduleVersion,
            'X-Optimi-Contract' => (string) self::CONTRACT_VERSION,
            'Accept'           => 'application/json',
        ];

        if ($this->key !== '') {
            $headers['Authorization'] = 'Bearer ' . $this->key;
        }
        if ($this->site !== '') {
            $headers['X-Optimi-Site'] = $this->site;
        }

        return $headers;
    }

    /** The envelope of platform-api 3 read into the answer array. */
    private function parse(int $status, array $headers, string $body): array
    {
        $decoded = json_decode($body, true);

        if (!is_array($decoded) || !array_key_exists('ok', $decoded)) {
            // Not the envelope: a proxy page, an empty body, a host that is
            // not ours. The module treats it as the host not answering.
            return $this->answer($status, $headers, ['ok' => false, 'error' => [
                'code' => self::CODE_BAD_ANSWER, 'message' => null, 'retry_after' => null,
            ], 'balance' => null, 'min_module_version' => null]);
        }

        return $this->answer($status, $headers, $decoded);
    }

    private function answer(int $status, array $headers, array $envelope): array
    {
        $ok    = ($envelope['ok'] ?? false) === true;
        $error = is_array($envelope['error'] ?? null) ? $envelope['error'] : [];
        $code  = $ok ? null : (string) ($error['code'] ?? self::CODE_BAD_ANSWER);
        $min   = $envelope['min_module_version'] ?? null;
        $min   = is_string($min) ? $min : null;

        $retry = $error['retry_after'] ?? null;
        if ($retry === null) {
            foreach ($headers as $name => $value) {
                if (strcasecmp((string) $name, 'Retry-After') === 0 && is_numeric(is_array($value) ? ($value[0] ?? '') : $value)) {
                    $retry = (int) (is_array($value) ? $value[0] : $value);
                }
            }
        }

        return [
            'ok'                 => $ok,
            'status'             => $status,
            'data'               => $ok && is_array($envelope['data'] ?? null) ? $envelope['data'] : null,
            'code'               => $code,
            'message'            => isset($error['message']) && is_string($error['message']) ? $error['message'] : null,
            'retry_after'        => $retry === null ? null : max(1, (int) $retry),
            'site'               => isset($error['site']) && is_string($error['site']) ? $error['site'] : null,
            'url'                => isset($error['url']) && is_string($error['url']) ? $error['url'] : null,
            'nickname'           => isset($error['nickname']) && is_string($error['nickname']) ? $error['nickname'] : null,
            'state'              => self::state_for($code),
            'balance'            => is_array($envelope['balance'] ?? null) ? $envelope['balance'] : null,
            'min_module_version' => $min,
            'outdated'           => $min !== null && self::version_below($this->moduleVersion, $min),
        ];
    }

    /** The host did not answer at all: try_again_later, retry in 30 s. */
    private function unreachable(string $detail): array
    {
        return [
            'ok'                 => false,
            'status'             => 0,
            'data'               => null,
            'code'               => self::CODE_UNREACHABLE,
            'message'            => null,
            'retry_after'        => 30,
            'site'               => null,
            'url'                => null,
            'nickname'           => null,
            'state'              => self::STATE_TRY_AGAIN_LATER,
            'balance'            => null,
            'min_module_version' => null,
            'outdated'           => false,
            'detail'             => $detail,
        ];
    }

    /** The module's transport, its answer normalised. */
    private function transport(string $method, string $url, array $headers, ?string $body, float $timeout, ?string $sinkPath, int $sinkOffset): array
    {
        $out = call_user_func($this->transport, $method, $url, $headers, $body, $timeout, $sinkPath, $sinkOffset);

        return [
            'status'  => (int) ($out['status'] ?? 0),
            'headers' => is_array($out['headers'] ?? null) ? $out['headers'] : [],
            'body'    => (string) ($out['body'] ?? ''),
            'error'   => isset($out['error']) && $out['error'] !== null && $out['error'] !== '' ? (string) $out['error'] : null,
        ];
    }
}
