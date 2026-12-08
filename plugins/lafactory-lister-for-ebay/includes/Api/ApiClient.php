<?php
/**
 * eBay Trading API Client
 *
 * Pure PHP - zero dependency on any framework.
 *
 * Usage:
 *   $client = LFLister\Api\ApiClient::fromSettings();
 *   $client = new LFLister\Api\ApiClient([...]);
 */

/*
Request timeout:
1. fromSettings() accepts an optional $override_timeout (seconds) to bound the request timeout when the caller (test_connection) needs a short call.
2. If $override_timeout is null, the 30s default timeout of the constructor applies.
3. The other callers (AddItem, ReviseItem, etc.) use fromSettings() without a timeout argument.
*/

namespace LFLister\Api;

/**
 * One kind per failure family.
 *
 * A DNS timeout, an HTML error portal and an eBay "Failure" acknowledgement
 * must be distinguishable for a caller, so it can decide whether a retry makes
 * sense. The base class serves `catch (ApiException $e)` callers; the
 * subclasses add a public `kind` and carry a meaningful code:
 *   transport -> transport error code, http -> HTTP status, ebay -> eBay ErrorCode.
 */
class ApiTransportException extends ApiException
{
    public string $kind = 'transport';
}

class ApiHttpException extends ApiException
{
    public string $kind = 'http';
}

class ApiEbayException extends ApiException
{
    public string $kind = 'ebay';
}

class ApiClient
{
    const VERSION          = '967';

    /**
     * Bounded retry. Three attempts, backoff 1 s then 2 s.
     * Only a transport failure or an eBay throttle (HTTP 429, or Trading
     * error 218050 "call usage limit exceeded") is retried: an eBay
     * "Failure" is a verdict, sending it again cannot change it.
     */
    const MAX_ATTEMPTS        = 3;
    const THROTTLE_ERROR_CODE = '218050';
    const ENDPOINT_LIVE    = 'https://api.ebay.com/ws/api.dll';
    const ENDPOINT_SANDBOX = 'https://api.sandbox.ebay.com/ws/api.dll';

    /**
     * Maximum width of a GetSellerList window.
     *
     * The Trading API refuses any range wider than 120 days between
     * StartTimeFrom and StartTimeTo (or EndTimeFrom / EndTimeTo):
     *   [Error] The time range between time from and time to has exceeded 120 days.
     *
     * Asking for exactly `time() - 120 * 86400` .. `time()` DOES NOT PASS: the
     * bound is evaluated against eBay's clock, not ours. The slightest drift
     * (NTP drift, request transport time, a second ticking over between the two
     * gmdate() calls) pushes the range to 120 days + epsilon, and the call fails
     * EVERY SINGLE TIME. So we keep ourselves to 119 days.
     */
    const SELLER_LIST_MAX_SPAN = 119 * 86400;

    /**
     * Splits a period of $days days into windows GetSellerList accepts.
     * Returns the most recent first, each entry already carrying the expected
     * XML keys.
     *
     * The windows are contiguous (the `from` of one is the `to` of the next):
     * eBay bounds inclusively, so a listing exactly on the boundary can come
     * out twice. The callers deduplicate by ItemID - the import queue is keyed
     * on it and overwrites the row, elsewhere the array is indexed by it.
     *
     * @param  int      $days  Wanted depth, in days (>= 1).
     * @param  int|null $now   Reference instant, current time when null.
     * @param  string   $field 'StartTime' (creation) or 'EndTime' (end).
     * The keys are NAMED, and their names depend on $field: a window carries
     * `StartTimeFrom`/`StartTimeTo` or `EndTimeFrom`/`EndTimeTo`, never 0 and 1.
     *
     * @return array<int, array<string, string>> ISO-8601 windows, most recent
     *                                           first.
     */
    public static function sellerListWindows(int $days, ?int $now = null, string $field = 'StartTime'): array
    {
        $now  = $now ?? time();
        $days = max(1, $days);

        $windows   = [];
        $remaining = $days * 86400;
        $to        = $now;

        while ($remaining > 0) {
            $chunk = min($remaining, self::SELLER_LIST_MAX_SPAN);
            $from  = $to - $chunk;
            $windows[] = [
                $field . 'From' => gmdate('Y-m-d\TH:i:s\Z', $from),
                $field . 'To'   => gmdate('Y-m-d\TH:i:s\Z', $to),
            ];
            $remaining -= $chunk;
            $to = $from;
        }

        return $windows;
    }

    /**
     * Windows that select the listings ACTIVE now, whatever their start date.
     *
     * A live listing ends in the future: a good-'til-cancelled one within its
     * current 30-day period, any other within its duration. So an END-time
     * range that starts now returns every active listing, including one put
     * on sale years ago, and no ended one. A START-time range cannot: it
     * misses every live listing older than 119 days and returns every
     * listing that ended inside it.
     *
     * Contiguous 119-day windows going forward from now, first one first.
     *
     * @param  int      $days Wanted span ahead, in days (>= 1).
     * @param  int|null $now  Reference instant, current time when null.
     * @return array<int, array<string, string>> EndTimeFrom / EndTimeTo pairs.
     */
    public static function activeListingWindows(int $days = 119, ?int $now = null): array
    {
        $now  = $now ?? time();
        $days = max(1, $days);

        $windows   = [];
        $remaining = $days * 86400;
        $from      = $now;

        while ($remaining > 0) {
            $chunk = min($remaining, self::SELLER_LIST_MAX_SPAN);
            $windows[] = [
                'EndTimeFrom' => gmdate('Y-m-d\TH:i:s\Z', $from),
                'EndTimeTo'   => gmdate('Y-m-d\TH:i:s\Z', $from + $chunk),
            ];
            $remaining -= $chunk;
            $from += $chunk;
        }

        return $windows;
    }

    /**
     * The most recent window alone, for the callers that do not paginate
     * through time. Always legal by construction.
     */
    public static function sellerListWindow(int $days = 119, ?int $now = null, string $field = 'StartTime'): array
    {
        $windows = self::sellerListWindows($days, $now, $field);
        return $windows[0];
    }

    private string $app_id;
    private string $cert_id;
    private string $dev_id;
    private string $token;
    private int    $site_id;
    private string $endpoint;
    private int    $timeout;
    private string $mutation_scope;

    public string $last_request_xml  = '';
    public string $last_response_xml = '';

    /**
     * HTTP status of the last send.
     *
     * It tells an empty body from an unreadable one, so an error message does
     * not blame the format of an XML document that was never sent.
     */
    public int    $last_http_code    = 0;
    public string $last_content_type = '';
    public int    $last_bytes        = 0;

    /**
     * The reason libxml gives when the body does not parse.
     *
     * It tells WHETHER the document was truncated, too large for libxml's
     * limits, or simply absent. It is collected, logged and returned to the
     * screen.
     */
    public string $last_xml_error = '';

    public function __construct(array $cfg)
    {
        $this->app_id   = $cfg['app_id']  ?? '';
        $this->cert_id  = $cfg['cert_id'] ?? '';
        $this->dev_id   = $cfg['dev_id']  ?? '';
        $this->token    = $cfg['token']   ?? '';
        $this->site_id  = (int) ($cfg['site_id'] ?? 0);
        $this->endpoint = empty($cfg['sandbox']) ? self::ENDPOINT_LIVE : self::ENDPOINT_SANDBOX;
        $this->timeout  = (int) ($cfg['timeout'] ?? 30);
        $account_id = (int) ($cfg['account_id'] ?? 0);
        $this->mutation_scope = $account_id > 0
            ? 'account:' . $account_id
            : 'legacy:' . ($this->endpoint === self::ENDPOINT_SANDBOX ? 'sandbox' : 'production');

        // A user OAuth token is enough for the Trading API: eBay answers it
        // without any application header. A site served by the token broker
        // never holds the application ids, so requiring them there refused
        // every call. An Auth'n'Auth token still needs all three.
        $required = self::isOAuthToken($this->token)
            ? ['token']
            : ['dev_id', 'app_id', 'cert_id', 'token'];
        $missing = [];
        foreach ($required as $key) {
            if (trim((string)($cfg[$key] ?? '')) === '') {
                $missing[] = strtoupper(str_replace('_', ' ', $key));
            }
        }
        if (!empty($missing)) {
            throw new \InvalidArgumentException(
                esc_html('eBay API configuration is incomplete: ' . implode(', ', $missing) . '.'));
        }
    }

    /** OAuth2 user tokens start with `v^1.`; Auth'n'Auth tokens do not. */
    private static function isOAuthToken(string $token): bool
    {
        return strpos($token, 'v^1.') === 0;
    }

    /** Refuse concurrent remote mutations for the same connected account. */
    private function guardMutationCall(string $call): void
    {
        if (strpos($call, 'Get') === 0 || $call === 'VerifyAddItem') {
            return;
        }
        if (!class_exists('\LFLISTER_Sync') || !method_exists('\LFLISTER_Sync', 'claim_mutation_lock')) {
            throw new \RuntimeException(esc_html('eBay mutation guard unavailable.'));
        }
        if (\LFLISTER_Sync::claim_mutation_lock($this->mutation_scope) === null) {
            $message = function_exists('__')
                ? \__('Another eBay mutation is already running for this account.', 'lafactory-lister-for-ebay')
                : 'Another eBay mutation is already running for this account.';
            throw new \LFLISTER_Mutation_Busy_Exception(esc_html($message), 409);
        }
    }

    // ------------------------------------------------------------------------
    // Public interface
    // ------------------------------------------------------------------------

    /**
     * Execute a Trading API call.
     *
     * @param  string $call  e.g. 'AddItem', 'GetOrders'
     * @param  array  $body  Associative array converted to XML body
     * @return array         Parsed response (throws ApiException on fault)
     */
    public function request(string $call, array $body = []): array
    {
        $t0 = microtime(true);
        try {
            $xml = $this->buildXml($call, $body);
            $raw = $this->sendWithRetry($call, $xml);
            $out = $this->parseResponse($raw, $call);
            // A SUCCESS CAN CARRY A COMPLAINT.
            // checkFault() only throws on Failure and PartialFailure, so
            // `Ack=Warning` passes through, and with it warnings such as
            // 21917092 "The existing quantity value is identical to the
            // quantity specified in the request".
            //
            // Collecting them keeps `lflister_api_log` from recording a plain 'ok'
            // for a call that changed nothing.
            $warnings = self::collectWarnings($raw);
            $this->logApi($call, $warnings ? 'warning' : 'ok', $t0, implode(' | ', $warnings));
            return $out;
        } catch (\Throwable $e) {
            $this->logApi($call, 'error', $t0, $e->getMessage());
            throw $e;
        }
    }

    /**
     * The <Errors> of a response that nevertheless
     * succeeded.
     *
     * @return string[] '[code/severity] message', empty if the response is clean
     */
    private static function collectWarnings(string $raw): array
    {
        if ($raw === '' || strpos($raw, '<Errors>') === false) {
            return [];
        }
        $xml = @simplexml_load_string($raw);
        if (!$xml || !isset($xml->Errors)) {
            return [];
        }
        $ack = (string) ($xml->Ack ?? '');
        if (in_array($ack, ['Failure', 'PartialFailure'], true)) {
            return []; // already handled as an error by checkFault()
        }
        $out = [];
        foreach ($xml->Errors as $err) {
            $text = trim((string) ($err->LongMessage ?? $err->ShortMessage ?? ''));
            if ($text === '') {
                continue;
            }
            $out[] = '[' . (string) ($err->ErrorCode ?? '?') . '/'
                . (string) ($err->SeverityCode ?? 'Warning') . '] ' . $text;
        }
        return $out;
    }

    /**
     * Same as request() but returns raw SimpleXMLElement.
     */
    public function requestRaw(string $call, array $body = []): \SimpleXMLElement
    {
        $t0 = microtime(true);
        try {
            $xml = $this->buildXml($call, $body);
            $raw = $this->sendWithRetry($call, $xml);
            $this->last_response_xml = $raw;

            $xml_obj = $this->parseXml($raw);
            if (!$xml_obj) {
                // "invalid" alone is not a reason. The start of the
                // real response (HTTP error page, empty body) is what lets a
                // reader understand, and it is shown on screen.
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message IS escaped, one call out; the sniff does not see through the method call that builds it.
                throw new ApiHttpException(esc_html($this->badBodyMessage($call, $raw)), $this->last_http_code);
            }
            $this->checkFault($xml_obj, $call);
            // Same rule as request(): Ack=Warning is logged as 'warning', with
            // the complaint eBay attached.
            $warnings = self::collectWarnings($raw);
            $this->logApi($call, $warnings ? 'warning' : 'ok', $t0, implode(' | ', $warnings));
            return $xml_obj;
        } catch (\Throwable $e) {
            $this->logApi($call, 'error', $t0, $e->getMessage());
            throw $e;
        }
    }

    /**
     * Send with a bounded retry.
     *
     * Retried: a transport failure (see transportRetryAllowed) and an eBay
     * throttle. Not retried: anything eBay actually answered. The mutation
     * guard inside sendHttp() is reentrant for the running process, so a
     * second attempt does not collide with the lock the first one claimed.
     */
    private function sendWithRetry(string $call, string $xml, ?int $override_site_id = null): string
    {
        $attempt = 0;
        while (true) {
            $attempt++;
            try {
                $raw = $this->sendHttp($call, $xml, $override_site_id);
            } catch (ApiTransportException $e) {
                if ($attempt >= self::MAX_ATTEMPTS || !$this->transportRetryAllowed($call, (int) $e->getCode())) {
                    throw $e;
                }
                self::debugLog("{$call} transport failure, retry " . ($attempt + 1) . '/' . self::MAX_ATTEMPTS . ': ' . $e->getMessage());
                $this->backoff($attempt);
                continue;
            }
            if ($attempt < self::MAX_ATTEMPTS && $this->isThrottled($raw)) {
                self::debugLog("{$call} throttled by eBay, retry " . ($attempt + 1) . '/' . self::MAX_ATTEMPTS);
                $this->backoff($attempt);
                continue;
            }
            $ended = self::endedRefusals($call, $xml, $raw);
            if ($ended && class_exists('\LFLISTER_Lineage') && method_exists('\LFLISTER_Lineage', 'note_ended_by_ebay')) {
                // The refusal itself is the proof: GetItem keeps calling such an
                // item "Active", even with an end date a month ahead (sandbox
                // 110590922218, refused by ReviseItem 291 and EndItem 1047).
                \LFLISTER_Lineage::note_ended_by_ebay($ended['items'], $call, $ended['reason']);
            }
            return $raw;
        }
    }

    /**
     * eBay error codes refusing a call on an item because eBay holds it as
     * ended, read from eBay on 2026-10-01 (sandbox item 110590833458, which
     * GetItem still called Active):
     *   291      ReviseItem, ReviseFixedPriceItem "You are not allowed to revise ended listings."
     *   21916750 ReviseInventoryStatus "You are not allowed to revise an ended item" (ItemID in ErrorParameters)
     *   21916333 ReviseInventoryStatus by SKU, multi-variation item: "... ended item ... or sku" (ItemID and SKU in ErrorParameters)
     *   1047     EndItem, EndFixedPriceItem "The auction has already been closed."
     */
    const ENDED_REFUSAL_CODES = [
        'Revise' => ['291', '21916750', '21916333'],
        'End'    => ['1047'],
    ];

    /**
     * The items a response refuses as ended, or [] when it refuses none.
     * An item is named only when the refusal names it (ErrorParameters) or
     * the request carries that single item: a refusal inside a batch is
     * never pinned on the batch's other items.
     *
     * @return array{items?: string[], reason?: string}
     */
    public static function endedRefusals(string $call, string $request_xml, string $raw): array
    {
        $codes = [];
        foreach (self::ENDED_REFUSAL_CODES as $prefix => $list) {
            if (strpos($call, $prefix) === 0) {
                $codes = $list;
            }
        }
        if (!$codes || $raw === '' || strpos($raw, '<Errors>') === false) {
            return [];
        }
        $xml = @simplexml_load_string($raw);
        if (!$xml || !isset($xml->Errors)) {
            return [];
        }
        preg_match_all('#<ItemID>\s*([0-9]{1,20})\s*</ItemID>#', $request_xml, $m);
        $requested = array_values(array_unique($m[1] ?? []));
        $items = [];
        $reason = '';
        foreach ($xml->Errors as $err) {
            if ((string) ($err->SeverityCode ?? 'Error') !== 'Error'
                || !in_array((string) ($err->ErrorCode ?? ''), $codes, true)) {
                continue;
            }
            $named = [];
            foreach ($err->ErrorParameters ?? [] as $param) {
                $value = trim((string) $param->Value);
                if (in_array($value, $requested, true)) {
                    $named[] = $value;
                }
            }
            if (!$named && count($requested) === 1) {
                $named = $requested;
            }
            if ($named && $reason === '') {
                $reason = (string) $err->ErrorCode . ' ' . trim((string) ($err->LongMessage ?? $err->ShortMessage ?? ''));
            }
            $items = array_merge($items, $named);
        }
        return $items ? ['items' => array_values(array_unique($items)), 'reason' => $reason] : [];
    }

    /**
     * A read call is always safe to send again. A mutation (AddItem, ReviseItem,
     * CompleteSale...) is only retried when cURL proves the request never
     * left this host: a timeout after the body was sent could otherwise
     * publish the same listing twice.
     */
    private function transportRetryAllowed(string $call, int $errno): bool
    {
        if (strpos($call, 'Get') === 0 || $call === 'VerifyAddItem') {
            return true;
        }
        // CURLE_COULDNT_RESOLVE_HOST, CURLE_COULDNT_CONNECT, CURLE_SSL_CONNECT_ERROR.
        return in_array($errno, [6, 7, 35], true);
    }

    /** HTTP 429, or Trading error 218050 in the body, means "try again later". */
    private function isThrottled(string $raw): bool
    {
        if ($this->last_http_code === 429) {
            return true;
        }
        return strpos($raw, '<ErrorCode>' . self::THROTTLE_ERROR_CODE . '</ErrorCode>') !== false;
    }

    /** Exponential backoff: 1 s after the first attempt, 2 s after the second. */
    private function backoff(int $attempt): void
    {
        sleep(1 << max(0, $attempt - 1));
    }

    /**
     * Strips every secret out of an XML document before it reaches a journal.
     *
     * A secret must exist only where it is stored. A journal gets copied,
     * downloaded and attached to a support ticket without anyone thinking
     * about it.
     *
     * The original length is kept in the marker: that is what one needs in order
     * to diagnose ("the token is empty" is a frequent failure), and it reveals
     * nothing.
     */
    public static function redactSecrets(string $xml): string
    {
        return (string) preg_replace_callback(
            '#<(eBayAuthToken|RequesterCredentials|Password|AppId|DevId|CertId)>(.*?)</\1>#s',
            static function ($m) {
                return '<' . $m[1] . '>[redacted ' . strlen($m[2]) . ' chars]</' . $m[1] . '>';
            },
            $xml
        );
    }

    /**
     * WHICH DETAIL GOES INTO THE JOURNAL.
     *
     * A debug log that is neither rotated, capped nor switchable off grows
     * without bound, and with the complete XML bodies of the GetOrders calls
     * it holds the names and the postal addresses of buyers.
     *
     * Here the file belongs to WordPress (`wp-content/debug.log`), so we can
     * neither rotate it nor cap it without stepping on the core. What IS ours is
     * what we write into it. And `WP_DEBUG` does not answer the question "should
     * the buyer's address be written into a file?": it is a development flag,
     * often left on in a staging environment, sometimes in production. It cannot
     * serve as a privacy policy.
     *
     * Hence a setting with three positions:
     *   off    - nothing
     *   events - the flow, with no request or response body at all
     *   full   - with the XML bodies (buyer data)
     *
     * Default `events`: switching the journal off would make the next incident
     * impossible to diagnose, while the event lines reveal nobody.
     *
     * @return string 'off' | 'events' | 'full'
     */
    public static function debugLogLevel(): string
    {
        $level = (string) get_option('lflister_debug_log_level', '');
        if (!in_array($level, ['off', 'events', 'full'], true)) {
            // Fallback: when the option is missing or unknown, the journal keeps
            // its event lines and writes no XML bodies.
            $level = 'events';
        }
        return $level;
    }

    /**
     * Writes a journal line, according to the current level.
     *
     * @param string $message
     * @param string $channel 'event' = the flow; 'payload' = XML body, mute
     *                        outside the 'full' level.
     */
    public static function debugLog(string $message, string $channel = 'event'): void
    {
        $level = self::debugLogLevel();
        if ($level === 'off') {
            return;
        }
        if ($channel === 'payload' && $level !== 'full') {
            return;
        }
        lflister_log('[LaFactory Lister WC] ' . self::redactSecrets($message));
    }

    /**
     * Record one API call to lflister_api_log if the helper exists.
     * Best-effort, never throws.
     */
    private function logApi(string $call, string $status, float $t0, string $error = ''): void
    {
        if (!class_exists('LFLISTER_DB') || !method_exists('LFLISTER_DB', 'log_api_call')) return;
        try {
            $duration_ms = (int)round((microtime(true) - $t0) * 1000);
            // The HTTP code and the body size live in the `context` column:
            // they tell whether eBay refused or simply returned nothing.
            // The content type separates "eBay answered something else"
            // (text/html: an error portal) from "eBay answered XML we could not
            // read". Two failures, two remedies.
            $context = 'http=' . $this->last_http_code . ' bytes=' . $this->last_bytes;
            if ($this->last_content_type !== '') {
                $context .= ' type=' . preg_replace('/\s*;.*$/', '', $this->last_content_type);
            }
            \LFLISTER_DB::log_api_call($call, $status, $duration_ms, $error, $context);
        } catch (\Throwable $e) {
            // swallow
        }
    }

    /**
     * Create an ApiClient from WP options.
     *
     * $override_timeout lets a caller (e.g. test_connection) bound the request
     * timeout to avoid long hangs when eBay is slow or unreachable.
     */
    public static function fromSettings(?int $override_site_id = null, ?int $override_timeout = null,
                                        int $account_id = 0): self
    {
        // An explicit account delegates to fromAccount(), so the request is
        // signed by the seller it is about. fromAccount() is the only path
        // that ALSO resolves the right environment
        // (listing_mode P/S -> api.ebay.com or api.sandbox.ebay.com): passing
        // only the token would not be enough, a production token sent to the
        // sandbox fails just as surely.
        if ($account_id > 0) {
            return static::fromAccount($account_id, null, $override_site_id, $override_timeout);
        }

        // A connected default account owns its environment. Routing its token
        // through the global mode can combine a Production token with Sandbox
        // application keys, or the reverse.
        $account = \LFLISTER_OAuth::get_default_account();
        if ($account && (int)($account['account_id'] ?? 0) > 0
            && (!empty($account['access_token']) || !empty($account['refresh_token']))) {
            return static::fromAccount(
                (int)$account['account_id'],
                null,
                $override_site_id,
                $override_timeout
            );
        }

        // Legacy token mode remains global because no account row exists to
        // carry an environment.
        $sandbox = \LFLISTER_Plugin::is_sandbox();
        $creds = \LFLISTER_Plugin::get_credentials($sandbox);
        $token = \get_option($sandbox ? 'lflister_sandbox_token' : 'lflister_token', '');

        $cfg = [
            'app_id'  => $creds['app_id'],
            'cert_id' => $creds['cert_id'],
            'dev_id'  => $creds['dev_id'],
            'token'   => $token,
            'site_id' => $override_site_id ?? (int) \get_option('lflister_site_id', 0),
            'sandbox' => $sandbox,
        ];
        if ($override_timeout !== null) {
            $cfg['timeout'] = $override_timeout;
        }
        return new static($cfg);
    }

    /**
     * Create an ApiClient bound to a SPECIFIC OAuth account, regardless of
     * the global lflister_listing_mode setting.
     *
     * Why: multi-account is structural. One account can be in Sandbox or
     * Production mode independently of another, so each account must be
     * queried on its own environment with its own token. fromSettings() is a
     * single global default for callers that name no account.
     *
     * The listing_mode -> sandbox flag mapping:
     *   'S' = Sandbox -> api.sandbox.ebay.com
     *   'P' = Production -> api.ebay.com
     *
     * @param int  $account_id  account_id in wp_lflister_accounts
     * @param bool $force_sandbox  null=use account.listing_mode, true=force sandbox, false=force prod
     * @return static
     * @throws \RuntimeException if the account is not found or the token is missing
     */
    public static function fromAccount(int $account_id, ?bool $force_sandbox = null,
                                       ?int $override_site_id = null,
                                       ?int $override_timeout = null): self
    {
        if (!class_exists('\\LFLISTER_OAuth')) {
            throw new \RuntimeException(esc_html('LFLISTER_OAuth class unavailable'));
        }
        $accounts = \LFLISTER_OAuth::get_accounts() ?: [];
        $account = null;
        foreach ($accounts as $a) {
            if ((int)($a['account_id'] ?? 0) === $account_id) { $account = $a; break; }
        }
        if (!$account) {
            throw new \RuntimeException(esc_html("Account #{$account_id} not found"));
        }
        // Refresh the token if expired (column name: token_expires_at).
        // A 120s grace band avoids the race condition (token valid when read
        // but expired in transit -> 21917053, silently). If the
        // refresh fails but the token is only just expiring, we keep the old
        // token (callers can still succeed).
        $expires = (int)($account['token_expires_at'] ?? $account['expires_at'] ?? 0);
        $now      = time();
        $expired  = ($expires > 0 && $expires <= $now);
        $expiring = ($expires > 0 && ($expires - $now) < 120);
        if (($expired || $expiring) && method_exists('\\LFLISTER_OAuth', 'refresh_token')) {
            $refreshed = \LFLISTER_OAuth::refresh_token($account_id);
            if ($refreshed) {
                foreach (\LFLISTER_OAuth::get_accounts() ?: [] as $a) {
                    if ((int)($a['account_id'] ?? 0) === $account_id) { $account = $a; break; }
                }
            } elseif ($expired) {
                throw new \RuntimeException(esc_html("Account #{$account_id} token expired and refresh failed"));
            }
            // Only just expiring + refresh failed: we keep the old token.
        }
        $token = (string)($account['access_token'] ?? '');
        if ($token === '') {
            throw new \RuntimeException(esc_html("Account #{$account_id} has no access_token"));
        }
        $sandbox = $force_sandbox !== null
            ? $force_sandbox
            : (($account['listing_mode'] ?? 'S') === 'S');
        $creds = \LFLISTER_Plugin::get_credentials($sandbox);
        $cfg = [
            'app_id'  => $creds['app_id'],
            'cert_id' => $creds['cert_id'],
            'dev_id'  => $creds['dev_id'],
            'token'   => $token,
            'site_id'    => $override_site_id ?? (int)($account['site_id'] ?? 0),
            'sandbox'    => $sandbox,
            'account_id' => $account_id,
        ];
        if ($override_timeout !== null) {
            $cfg['timeout'] = $override_timeout;
        }
        return new static($cfg);
    }

    /**
     * Execute a call using pre-built full XML.
     *
     * @return array{0: bool, 1: \SimpleXMLElement|null, 2: string}
     */
    public function rawRequest(string $call, string $full_xml, ?int $override_site_id = null): array
    {
        // Logged to lflister_api_log like request(): AddItems, ReviseItem,
        // RelistItem and EndItem all go through this path, and they are the
        // calls that matter most to a merchant.
        $t0 = microtime(true);
        try {
            $raw = $this->sendWithRetry($call, $full_xml, $override_site_id);
        } catch (\Throwable $e) {
            $this->logApi($call, 'error', $t0, $e->getMessage());
            throw $e;
        }

        $xml_obj = $this->parseXml($raw);
        if (!$xml_obj) {
            // Same message as parseResponse(): the call name, the HTTP code
            // and an excerpt of the body.
            $message = $this->badBodyMessage($call, $raw);
            $this->logApi($call, 'error', $t0, $message);
            return [false, null, $message];
        }

        $ack = (string) ($xml_obj->Ack ?? '');
        if (in_array($ack, ['Failure', 'PartialFailure'], true)) {
            $errors = [];
            if (isset($xml_obj->Errors)) {
                foreach ($xml_obj->Errors as $e) {
                    $errors[] = (string) $e->LongMessage;
                }
            }
            $message = implode('; ', $errors);
            $this->logApi($call, 'error', $t0, $message);
            return [false, $xml_obj, $message];
        }

        $warnings = self::collectWarnings($raw);
        $this->logApi($call, $warnings ? 'warning' : 'ok', $t0, implode(' | ', $warnings));
        return [true, $xml_obj, ''];
    }

    /**
     * Build XML credentials block for raw XML building.
     */
    public function credentialsXml(): string
    {
        return "<RequesterCredentials>\n"
             . "    <eBayAuthToken>{$this->token}</eBayAuthToken>\n"
             . "</RequesterCredentials>";
    }

    public function getSiteId(): int     { return $this->site_id; }
    public function getEndpoint(): string { return $this->endpoint; }
    public function isSandbox(): bool     { return $this->endpoint === self::ENDPOINT_SANDBOX; }
    public function getToken(): string    { return $this->token; }

    // ------------------------------------------------------------------------
    // XML builder
    // ------------------------------------------------------------------------

    private function buildXml(string $call, array $body): string
    {
        $inner = $this->arrayToXml($body);

        $xml = '<?xml version="1.0" encoding="utf-8"?>' . "\n"
            . "<{$call}Request xmlns=\"urn:ebay:apis:eBLBaseComponents\">\n"
            . "  <RequesterCredentials>\n"
            . "    <eBayAuthToken>{$this->token}</eBayAuthToken>\n"
            . "  </RequesterCredentials>\n"
            . $inner
            . "</{$call}Request>";

        $this->last_request_xml = $xml;
        return $xml;
    }

    /**
     * Recursively convert array to XML fragment.
     */
    private function arrayToXml(array $data, int $depth = 1): string
    {
        $indent = str_repeat('  ', $depth);
        $out    = '';

        foreach ($data as $key => $value) {
            if (is_int($key)) {
                $out .= $this->arrayToXml((array) $value, $depth);
                continue;
            }

            if (is_array($value)) {
                // `['_attributes' => [...], '_value' => '12.00']` carries an
                // XML attribute, the shape eBay demands for a money amount
                // (`<CounterOfferPrice currencyID="GBP">12.00</...>`). Without
                // this branch the keys would be emitted as child elements and
                // the currency would be lost.
                if (isset($value['_attributes']) || array_key_exists('_value', $value)) {
                    $attrs = '';
                    foreach ((array)($value['_attributes'] ?? []) as $attr_name => $attr_value) {
                        $attrs .= ' ' . $attr_name . '="' . htmlspecialchars((string)$attr_value, ENT_XML1 | ENT_QUOTES) . '"';
                    }
                    $inner = $value['_value'] ?? '';
                    if (is_array($inner)) {
                        $out .= "{$indent}<{$key}{$attrs}>\n" . $this->arrayToXml($inner, $depth + 1) . "{$indent}</{$key}>\n";
                    } else {
                        $out .= "{$indent}<{$key}{$attrs}>" . htmlspecialchars((string)$inner, ENT_XML1) . "</{$key}>\n";
                    }
                    continue;
                }
                if (isset($value[0])) {
                    foreach ($value as $item) {
                        if (is_array($item)) {
                            $out .= "{$indent}<{$key}>\n"
                                 . $this->arrayToXml($item, $depth + 1)
                                 . "{$indent}</{$key}>\n";
                        } else {
                            $out .= "{$indent}<{$key}>" . htmlspecialchars((string)$item, ENT_XML1) . "</{$key}>\n";
                        }
                    }
                } else {
                    $out .= "{$indent}<{$key}>\n"
                         . $this->arrayToXml($value, $depth + 1)
                         . "{$indent}</{$key}>\n";
                }
            } else {
                $out .= "{$indent}<{$key}>" . htmlspecialchars((string)$value, ENT_XML1) . "</{$key}>\n";
            }
        }

        return $out;
    }

    // ------------------------------------------------------------------------
    // HTTP transport
    // ------------------------------------------------------------------------

    private function sendHttp(string $call, string $xml, ?int $override_site_id = null): string
    {
        $this->guardMutationCall($call);
        $site_id = $override_site_id ?? $this->site_id;
        $headers = [
            'X-EBAY-API-COMPATIBILITY-LEVEL: ' . self::VERSION,
            'X-EBAY-API-CALL-NAME: '           . $call,
            'X-EBAY-API-SITEID: '              . $site_id,
            'Content-Type: text/xml;charset=utf-8',
        ];
        // The application ids travel only when this site holds them.
        foreach (['X-EBAY-API-DEV-NAME' => $this->dev_id,
                  'X-EBAY-API-APP-NAME' => $this->app_id,
                  'X-EBAY-API-CERT-NAME' => $this->cert_id] as $name => $value) {
            if (trim($value) !== '') {
                $headers[] = $name . ': ' . $value;
            }
        }
        // OAuth2 tokens (v^1.1#i^1#...) REQUIRE the
        // X-EBAY-API-IAF-TOKEN header. Without it eBay closes the connection
        // silently (cURL 52 "Empty reply"). Auth'n'Auth tokens (AgAAAA**...) keep
        // working through the eBayAuthToken body element, so detection is by prefix.
        if (is_string($this->token) && strpos($this->token, 'v^1.') === 0) {
            $headers[] = 'X-EBAY-API-IAF-TOKEN: ' . $this->token;
        }

        // Debug logging of the REQUEST (symmetrical with the response log
        // further down): indispensable to diagnose the error 37 "Input data
        // invalid" responses, which only ever name the tag.
        //
        // debugLog() STRIPS the token before writing. A log file gets copied,
        // downloaded and attached to a support ticket without anyone thinking
        // about it, and that token acts on the shop.
        //
        // The body of a request carries the shipping address of an AddItem.
        // WP_DEBUG says "I am developing", not "I may copy a buyer's data into
        // a file". Channel 'payload', mute until the merchant has asked for the
        // 'full' level.
        self::debugLog("{$call} request: " . mb_substr($xml, 0, 4000, 'UTF-8'), 'payload');

        // The WordPress HTTP API, not cURL. A site may run behind a proxy, may
        // pin a different transport, may filter timeouts site-wide: all of that
        // is configured once for WordPress, and a raw cURL handle ignores every
        // bit of it.
        //
        // The headers are built as a list of "Name: value" strings; the HTTP
        // API wants a map, so they are turned into one first.
        $header_map = [];
        foreach ($headers as $header_line) {
            $parts = explode(':', (string) $header_line, 2);
            if (count($parts) === 2) {
                $header_map[trim($parts[0])] = trim($parts[1]);
            }
        }

        $result = wp_remote_post($this->endpoint, [
            'body'        => $xml,
            'headers'     => $header_map,
            'timeout'     => $this->timeout,
            'sslverify'   => true,
            'redirection' => 0,
        ]);

        if (is_wp_error($result)) {
            // The WP_Error code is a string. The exception carries a non-zero
            // int, which callers read as "transport failed", and the message
            // carries what actually went wrong.
            $message = $result->get_error_message();
            $this->last_http_code    = 0;
            $this->last_content_type = '';
            $this->last_bytes        = 0;
            // The cURL transport writes its errno into the message
            // ("cURL error 6: Could not resolve host"). Carried as the code,
            // transportRetryAllowed() can tell a request that never left this
            // host (safe to send again) from one that may have reached eBay.
            $errno = max(1, preg_match('/\bcURL error (\d+)\b/i', $message, $m) ? (int) $m[1] : 1);
            throw new ApiTransportException(
                esc_html("HTTP error on {$call}: {$message}"),
                (int) $errno
            );
        }

        $response = (string) wp_remote_retrieve_body($result);
        $this->last_http_code    = (int) wp_remote_retrieve_response_code($result);
        $this->last_content_type = (string) wp_remote_retrieve_header($result, 'content-type');
        $this->last_bytes        = strlen($response);

        $response = (string) $response;
        $this->last_response_xml = $response;

        // The event line (which call, how many bytes) reveals nobody. The
        // body goes to the 'payload' channel.
        self::debugLog("{$call} response: " . strlen($response) . ' bytes');
        self::debugLog("{$call} response: " . mb_substr($response, 0, 1000, 'UTF-8'), 'payload');

        return $response;
    }

    // ------------------------------------------------------------------------
    // Response parser
    // ------------------------------------------------------------------------

    /**
     * The sentence returned when eBay did not answer with XML. It travels all
     * the way to the screen, so it must name the call AND tell the cases apart.
     *
     * The HTTP code is the only way of separating "eBay returned nothing"
     * (2xx + 0 bytes) from "eBay refused" (4xx/5xx). A withdrawn call answers
     * HTTP 410 Gone with an empty body: the body alone cannot say that, the
     * code can.
     */
    private function badBodyMessage(string $call, string $raw): string
    {
        $label = $call !== '' ? $call : 'the eBay call';
        $code  = $this->last_http_code;
        $where = ' [' . wp_parse_url($this->endpoint, PHP_URL_HOST) . ', HTTP '
               . ($code > 0 ? $code : 'none') . ', ' . $this->last_bytes . ' bytes]';

        if (trim($raw) === '') {
            return $code >= 400
                ? "eBay refused {$call} with HTTP {$code} and sent no body at all.{$where}"
                : "eBay sent no response body for {$label} - the request left and came back empty.{$where}";
        }
        if ($code >= 400) {
            return "eBay answered HTTP {$code} for {$label}, not XML: " . mb_substr(trim($raw), 0, 300, 'UTF-8') . $where;
        }
        // The body exists and is not parsable. Without libxml's sentence we
        // cannot tell a TRUNCATED document from a document too large for the
        // parser's limits - two failures that do not have the same remedy. So it
        // comes before the excerpt.
        $why  = $this->last_xml_error !== '' ? ' (' . $this->last_xml_error . ')' : '';
        $type = $this->last_content_type !== '' ? " (content-type {$this->last_content_type})" : '';
        return "eBay returned a non-XML response for {$label}{$type}{$why}: " . mb_substr(trim($raw), 0, 300, 'UTF-8') . $where;
    }

    /**
     * The ONLY place where an eBay response is parsed. Two reasons:
     *
     *   1. libxml's own reason is kept. It can say "Document is empty", "Extra
     *      content at the end of the document" or "xmlSAX2Characters: huge text
     *      node", which an `@` in front of the call would throw away.
     *   2. LIBXML_PARSEHUGE. GetCategories with DetailLevel=ReturnAll returns the
     *      complete tree of a marketplace - tens of thousands of nodes, several
     *      tens of megabytes. Without that flag libxml applies its default
     *      safeguards (depth, node size) and refuses the document the server did
     *      transmit in full.
     */
    private function parseXml(string $raw): ?\SimpleXMLElement
    {
        $this->last_xml_error = '';

        $prev = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $xml = simplexml_load_string($raw, 'SimpleXMLElement', LIBXML_PARSEHUGE);
        $errors = libxml_get_errors();
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        if ($xml === false || $xml === null) {
            $first = $errors ? trim((string) $errors[0]->message) : '';
            $line  = $errors ? (int) $errors[0]->line : 0;
            $this->last_xml_error = $first !== ''
                ? ('libxml: ' . $first . ($line > 0 ? ' at line ' . $line : ''))
                : 'libxml gave no reason';
            return null;
        }

        return $xml;
    }

    private function parseResponse(string $raw, string $call = ''): array
    {
        $xml = $this->parseXml($raw);
        if (!$xml) {
            // Kind http, code = HTTP status (0 when none).
            $http_failure = new ApiHttpException(esc_html($this->badBodyMessage($call, $raw)), $this->last_http_code);
            throw $http_failure;
        }

        // The call name goes into the fault message: this text is rendered on
        // screen, so it must say which request eBay refused.
        $this->checkFault($xml, $call);
        return $this->xmlToArray($xml);
    }

    private function checkFault(\SimpleXMLElement $xml, string $call): void
    {
        $ack = (string) ($xml->Ack ?? '');
        if (in_array($ack, ['Failure', 'PartialFailure'], true)) {
            // The message returned to the merchant must be eBay's own
            // SENTENCE, not an aggregate that drowns it. A refused GetSellerList
            // typically comes back with two nodes: a [Warning] about the schema,
            // of no interest, and the [Error] that explains everything ("The time
            // range ... exceeded 120 days"). We isolate the Error severities;
            // the Warnings only serve as text if eBay sent nothing else.
            $errors   = [];
            $warnings = [];
            $code     = 0;
            if (isset($xml->Errors)) {
                foreach ($xml->Errors as $err) {
                    $severity = (string)($err->SeverityCode ?? 'Error');
                    $text     = trim((string)($err->LongMessage ?? $err->ShortMessage ?? ''));
                    if ($text === '') continue;
                    if ($severity === 'Warning') {
                        $warnings[] = $text;
                        continue;
                    }
                    $errors[] = $text;
                    if ($code === 0) $code = (int)($err->ErrorCode ?? 0);
                }
            }
            $parts = $errors ?: $warnings;
            $msg   = $parts ? implode(' ', $parts) : 'no error detail returned';

            // Kind ebay, code = first eBay ErrorCode.
            $ebay_failure = new ApiEbayException(esc_html("eBay {$call} {$ack}: {$msg}"), $code);
            throw $ebay_failure;
        }
    }

    /**
     * Recursively convert SimpleXMLElement to a plain array.
     *
     * XML attributes are exposed, so the currency of an amount
     * (`<Total currencyID="GBP">12.00</Total>`) reaches the callers:
     * an element with children keeps its array shape and gains an
     *     `@attributes` entry;
     * a leaf keeps its scalar value (so `(float)$o['Total']` keeps working)
     *     and its attributes sit beside it under `<name>@attributes`,
     *     e.g. `$o['Total@attributes']['currencyID']`.
     * Repeated elements are collected into a list.
     */
    public function xmlToArray(\SimpleXMLElement $xml): array
    {
        $result = [];

        foreach ($xml->children() as $key => $child) {
            $attributes = self::xmlAttributes($child);
            if (count($child->children())) {
                $val = $this->xmlToArray($child);
                if ($attributes) {
                    $val['@attributes'] = $attributes;
                }
                self::xmlPush($result, (string) $key, $val);
                continue;
            }
            self::xmlPush($result, (string) $key, (string) $child);
            if ($attributes) {
                self::xmlPush($result, $key . '@attributes', $attributes);
            }
        }

        return $result;
    }

    /** Set a key, or turn it into a list when the element repeats. */
    private static function xmlPush(array &$result, string $key, $val): void
    {
        if (isset($result[$key])) {
            if (!is_array($result[$key]) || !isset($result[$key][0])) {
                $result[$key] = [$result[$key]];
            }
            $result[$key][] = $val;
        } else {
            $result[$key] = $val;
        }
    }

    /** @return array<string,string> attribute name => value, empty when none */
    private static function xmlAttributes(\SimpleXMLElement $element): array
    {
        $out = [];
        foreach ($element->attributes() as $name => $value) {
            $out[(string) $name] = (string) $value;
        }
        return $out;
    }
}

// LFLISTER_OAuth is loaded before this file via the main plugin bootstrap.
// If called standalone, token must be provided directly via constructor.
