<?php

namespace SoftminalCache\App\Ai;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Owner approval for risky AI calls (G15 step 4). Learned from xSpeed Cache: a confirm token handed back
 * to the same AI is not a decision, because the AI can read it and send it again. Here only the owner's
 * click in wp-admin decides:
 *
 * 1. The AI calls the tool. A request is stored (waiting) with the tool, the arguments in one fixed form
 *    and their hash, the connection, and a plain-words summary with dry-run counts. The AI is told to
 *    ask the owner and call again with the same arguments.
 * 2. The owner clicks Approve (or Deny) in Softminal Cache → AI → Approvals.
 * 3. The same connection calls the same tool with identical arguments within 1 hour: it runs once
 *    (a conditional UPDATE approved → running decides who wins), then done or failed.
 *
 * Waiting requests run out after 24 hours. A connection may have at most 5 waiting and file at most 10
 * an hour. Only "Read and change" connections can file.
 *
 * @phpstan-import-type Request from ApprovalStore
 * @phpstan-type Who array{id: string, name: string, level: string, user_id: int}
 */
final class Approvals
{
    const WAITING  = 'waiting';
    const APPROVED = 'approved';
    const DENIED   = 'denied';
    const EXPIRED  = 'expired';
    const RUNNING  = 'running';
    const DONE     = 'done';
    const FAILED   = 'failed';

    /** How long the owner has to decide. */
    const WAIT_FOR = DAY_IN_SECONDS;

    /** How long an approval can be used, from the click. */
    const RUN_WITHIN = HOUR_IN_SECONDS;

    /** A run that has not reported back after this long was cut off (failed). */
    const RUN_LIMIT = 900;
    const STOPPED   = 'Stopped before it finished.';

    const MAX_WAITING  = 5;
    const MAX_PER_HOUR = 10;

    /** Finished requests are kept this long, and at most this many. */
    const KEEP_DAYS = 90;
    const KEEP_ROWS = 500;

    /** What the AI is told while a request waits. */
    const ASK_OWNER = 'Waiting for the site owner to approve this in WordPress → Softminal Cache → AI → Approvals. Ask them to approve, then call the same tool again with the same arguments. The approval works once, only for this connection and these exact arguments, within 1 hour of the click.';

    private static ?self $instance = null;

    private ApprovalStore $store;

    /** @var callable(Request): void */
    private $notify;

    /** @var callable(): int */
    private $clock;

    /**
     * @param callable|null $notify Told about each new request (default: the email to the owner).
     * @param callable|null $clock  The time now (tests move it).
     */
    public function __construct(ApprovalStore $store, ?callable $notify = null, ?callable $clock = null)
    {
        $this->store  = $store;
        $this->notify = $notify ?? [ApprovalMail::class, 'send'];
        $this->clock  = $clock ?? 'time';
    }

    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self(new ApprovalDbStore());
        }

        return self::$instance;
    }

    /**
     * The hash an approval is bound to: the tool and its arguments in one fixed form (object keys sorted
     * at every level, list order kept), so the same call always gives the same hash.
     *
     * @param array<string, mixed> $args
     */
    public static function hash(string $tool, array $args): string
    {
        return hash('sha256', $tool . "\n" . (string) wp_json_encode(self::canonical($args), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /**
     * @param array<mixed> $value
     * @return array<mixed>
     */
    public static function canonical(array $value): array
    {
        $isList = $value === [] || array_keys($value) === range(0, count($value) - 1);
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = self::canonical($item);
            }
        }
        if (!$isList) {
            ksort($value, SORT_STRING);
        }

        return $value;
    }

    /**
     * Decide what happens to a call that needs approval: run it now (an approved request was claimed),
     * or wait (a request was filed, or one is already waiting).
     *
     * @param Who $who
     * @return array{run: int}|array{wait: array<string, mixed>, request: Request, filed: bool}
     */
    public function check(array $who, string $tool, Review $review): array
    {
        if ($who['level'] !== Tokens::CHANGE) {
            throw new ToolError('This connection can only read, so it cannot ask for this. The owner can connect again and choose "Look and make changes", or make a "Read and change" token in Softminal Cache → AI.');
        }
        $now = ($this->clock)();
        $this->store->expire($now);
        $hash   = self::hash($tool, $review->args);
        $latest = $this->store->latest($who['id'], $tool, $hash);

        if ($latest !== null && $latest['status'] === self::APPROVED && $latest['expires'] > $now) {
            // Only one caller can turn approved into running; a second one at the same moment loses here.
            if ($this->store->update($latest['id'], ['status' => self::RUNNING, 'used' => $now], ['status' => self::APPROVED, 'token_id' => $who['id'], 'args_hash' => $hash, 'tool' => $tool], $now)) {
                return ['run' => $latest['id']];
            }
            $latest = $this->store->find($latest['id']);
        }
        if ($latest !== null && $latest['status'] === self::WAITING && $latest['expires'] > $now) {
            return ['wait' => $this->waitReply($latest, null), 'request' => $latest, 'filed' => false];
        }
        if ($latest !== null && $latest['status'] === self::RUNNING) {
            throw new ToolError('This approved request is running right now. Wait a moment, then read the result with get_approval (request_id ' . $latest['id'] . ').'); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Sent to the AI app as JSON text, never printed as HTML
        }

        if ($this->store->countWaiting($who['id'], $now) >= self::MAX_WAITING) {
            throw new ToolError('This connection already has ' . self::MAX_WAITING . ' requests waiting for the owner. Ask the owner to look at Softminal Cache → AI → Approvals first.'); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Sent to the AI app as JSON text, never printed as HTML
        }
        if ($this->store->countSince($who['id'], $now - HOUR_IN_SECONDS) >= self::MAX_PER_HOUR) {
            throw new ToolError('This connection asked the owner ' . self::MAX_PER_HOUR . ' times in the last hour. Try again later.'); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Sent to the AI app as JSON text, never printed as HTML
        }

        $row = [
            'created'    => $now,
            'token_id'   => $who['id'],
            'token_name' => $who['name'],
            'user_id'    => $who['user_id'],
            'tool'       => $tool,
            'args_hash'  => $hash,
            'input'      => Redact::forLog($review->args),
            'summary'    => Redact::text($review->summary),
            'details'    => array_map([Redact::class, 'text'], $review->details),
            'status'     => self::WAITING,
            'expires'    => $now + self::WAIT_FOR,
        ];
        $id = $this->store->add($row);
        if ($id <= 0) {
            throw new ToolError('The request could not be stored on the site. Nothing was done.');
        }
        $request = $this->store->find($id);
        if ($request === null) {
            throw new ToolError('The request could not be stored on the site. Nothing was done.');
        }
        $this->store->prune($now - self::KEEP_DAYS * DAY_IN_SECONDS, self::KEEP_ROWS);

        try {
            ($this->notify)($request);
        } catch (\Throwable $error) {
            // A mail that cannot be sent must not lose the request: it shows in wp-admin anyway.
            unset($error);
        }

        return ['wait' => $this->waitReply($request, $latest), 'request' => $request, 'filed' => true];
    }

    /** The approved call ran: done or failed, with a short result. */
    public function finish(int $id, bool $ok, string $result): void
    {
        $this->store->update($id, ['status' => $ok ? self::DONE : self::FAILED, 'result' => mb_substr(Redact::text($result), 0, 255)], ['status' => self::RUNNING]);
    }

    /**
     * The owner's Approve: a waiting request becomes usable for 1 hour.
     *
     * @return Request|null Null when it is not waiting (any more).
     */
    public function approve(int $id, int $userId): ?array
    {
        return $this->decide($id, $userId, self::APPROVED);
    }

    /** @return Request|null */
    public function deny(int $id, int $userId): ?array
    {
        return $this->decide($id, $userId, self::DENIED);
    }

    /**
     * One request, for the connection that filed it only (get_approval).
     *
     * @param Who $who
     * @return Request|null
     */
    public function forApp(array $who, int $id): ?array
    {
        $this->store->expire(($this->clock)());
        $request = $this->store->find($id);

        return $request !== null && hash_equals($request['token_id'], $who['id']) ? $request : null;
    }

    /** @return list<Request> */
    public function waiting(): array
    {
        $this->store->expire(($this->clock)());

        return $this->store->list([self::WAITING], 50);
    }

    /** @return list<Request> Decided, used and expired requests, newest first. */
    public function recent(int $limit = 20): array
    {
        $this->store->expire(($this->clock)());

        return $this->store->list([self::APPROVED, self::DENIED, self::EXPIRED, self::RUNNING, self::DONE, self::FAILED], $limit);
    }

    public function waitingCount(): int
    {
        return $this->store->countWaiting('', ($this->clock)());
    }

    /**
     * What the AI reads about a request (get_approval and the waiting reply).
     *
     * @param Request $request
     * @return array<string, mixed>
     */
    public function describe(array $request): array
    {
        $next = [
            self::WAITING  => self::ASK_OWNER,
            self::APPROVED => 'Approved. Call ' . Tools::PREFIX . $request['tool'] . ' again with exactly the same arguments before ' . gmdate('c', $request['expires']) . '. It runs once.',
            self::DENIED   => 'The owner said no. Do not ask again unless the owner tells you to.',
            self::EXPIRED  => 'This request ran out without being used. Call the tool again to file a new one if the owner still wants it.',
            self::RUNNING  => 'It is running now. Read this again in a moment.',
            self::DONE     => 'Done.',
            self::FAILED   => 'It ran but did not work. See result.',
        ];

        return [
            'request_id' => $request['id'],
            'tool'       => Tools::PREFIX . $request['tool'],
            'status'     => $request['status'],
            'what'       => $request['summary'],
            'details'    => $request['details'],
            'asked_at'   => gmdate('c', $request['created']),
            'decided_at' => $request['decided'] > 0 ? gmdate('c', $request['decided']) : null,
            'usable_until' => in_array($request['status'], [self::WAITING, self::APPROVED], true) ? gmdate('c', $request['expires']) : null,
            'result'     => $request['result'] !== '' ? $request['result'] : null,
            'next'       => $next[$request['status']] ?? '',
        ];
    }

    /**
     * @param Request      $request
     * @param Request|null $previous The newest earlier request for the same call.
     * @return array<string, mixed>
     */
    private function waitReply(array $request, ?array $previous): array
    {
        $reply = ['status' => self::WAITING, 'request_id' => $request['id'], 'what' => $request['summary']];
        if ($request['details'] !== []) {
            $reply['details'] = $request['details'];
        }
        $reply['message']     = self::ASK_OWNER;
        $reply['waits_until'] = gmdate('c', $request['expires']);
        if ($previous !== null && $previous['status'] === self::DENIED) {
            $reply['note'] = 'The owner said no to the same request before (request_id ' . $previous['id'] . '). This is a new request.';
        }

        return $reply;
    }

    /** @return Request|null */
    private function decide(int $id, int $userId, string $to): ?array
    {
        $now = ($this->clock)();
        $this->store->expire($now);
        $fields = ['status' => $to, 'decided' => $now, 'decided_by' => $userId];
        if ($to === self::APPROVED) {
            $fields['expires'] = $now + self::RUN_WITHIN;
        }
        if (!$this->store->update($id, $fields, ['status' => self::WAITING], $now)) {
            return null;
        }

        return $this->store->find($id);
    }
}
