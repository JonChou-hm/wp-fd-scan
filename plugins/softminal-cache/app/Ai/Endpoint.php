<?php

namespace SoftminalCache\App\Ai;

use SoftminalCache\App\Cache\ConfigFile;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The built-in MCP server: JSON-RPC 2.0 messages over the Streamable HTTP transport, answered as
 * plain `application/json` (no event stream). The caller (McpController) has already checked the
 * token; this class speaks the protocol: initialize, ping, tools/list, tools/call (through Runner, the
 * same path the WordPress abilities use), prompts/list and prompts/get, with notifications accepted
 * and answered with 202 and no body.
 *
 * @phpstan-import-type Token from Access
 * @phpstan-import-type Tool from Tools
 * @phpstan-type Reply array{status: int, body: array<string, mixed>|null}
 */
final class Endpoint
{
    /** Protocol versions this server speaks, newest first. */
    const VERSIONS = ['2025-06-18', '2025-03-26'];

    const PARSE_ERROR      = -32700;
    const INVALID_REQUEST  = -32600;
    const METHOD_NOT_FOUND = -32601;
    const INVALID_PARAMS   = -32602;
    const INTERNAL_ERROR   = -32603;

    /** Largest request body accepted, in bytes. */
    const MAX_BODY = 256000;

    /** @var Token */
    private array $token;

    private Runner $runner;

    /**
     * @param Token                    $token     The token the call came with.
     * @param array<string, Tool>|null $tools     The tool list (tests pass their own).
     * @param callable|null            $log       Where calls are recorded (default: the activity log).
     * @param callable|null            $managed   Whether a config file manages the settings.
     * @param Approvals|null           $approvals Owner approvals (tests pass their own).
     */
    public function __construct(array $token, ?array $tools = null, ?callable $log = null, ?callable $managed = null, ?Approvals $approvals = null)
    {
        $this->token  = $token;
        $this->runner = new Runner($token, $tools, $log, $managed ?? [ConfigFile::class, 'isManaged'], $approvals);
    }

    /**
     * Answer one HTTP request body.
     *
     * @return Reply
     */
    public function handle(string $body): array
    {
        if (strlen($body) > self::MAX_BODY) {
            return ['status' => 413, 'body' => self::error(null, self::INVALID_REQUEST, 'The request is too large.')];
        }
        $message = json_decode($body, true);
        if (!is_array($message)) {
            return ['status' => 400, 'body' => self::error(null, self::PARSE_ERROR, 'Parse error: the body is not JSON.')];
        }
        if ($message !== [] && array_keys($message) === range(0, count($message) - 1)) {
            return ['status' => 400, 'body' => self::error(null, self::INVALID_REQUEST, 'Batches are not supported. Send one message per request.')];
        }

        $reply = $this->dispatch($message);
        if ($reply === null) {
            return ['status' => 202, 'body' => null];
        }

        return ['status' => isset($reply['error']) && in_array($reply['error']['code'], [self::PARSE_ERROR, self::INVALID_REQUEST], true) ? 400 : 200, 'body' => $reply];
    }

    /**
     * Answer one JSON-RPC message. Null for notifications and for replies from the app (nothing to send back).
     *
     * @param array<string, mixed> $message
     * @return array<string, mixed>|null
     */
    public function dispatch(array $message): ?array
    {
        $hasId = array_key_exists('id', $message);
        $id    = $message['id'] ?? null;
        if ($hasId && !is_string($id) && !is_int($id)) {
            return self::error(null, self::INVALID_REQUEST, 'Invalid request: the id must be a string or a number.');
        }
        if (($message['jsonrpc'] ?? '') !== '2.0') {
            return self::error($hasId ? $id : null, self::INVALID_REQUEST, 'Invalid request: jsonrpc must be "2.0".');
        }
        if (!isset($message['method'])) {
            // A reply or an error from the app to something we asked: we never ask, so there is nothing to do.
            if ($hasId && (array_key_exists('result', $message) || array_key_exists('error', $message))) {
                return null;
            }

            return self::error($hasId ? $id : null, self::INVALID_REQUEST, 'Invalid request: method is missing.');
        }
        if (!is_string($message['method'])) {
            return self::error($hasId ? $id : null, self::INVALID_REQUEST, 'Invalid request: method must be a string.');
        }
        if (!$hasId) {
            // notifications/initialized, notifications/cancelled and the rest: accepted, no answer.
            return null;
        }

        $params = $message['params'] ?? [];
        if (!is_array($params)) {
            return self::error($id, self::INVALID_PARAMS, 'Invalid params: params must be an object.');
        }

        switch ($message['method']) {
            case 'initialize':
                return self::result($id, $this->initialize($params));
            case 'ping':
                return self::result($id, new \stdClass());
            case 'tools/list':
                return self::result($id, ['tools' => $this->listTools()]);
            case 'tools/call':
                return $this->callTool($id, $params);
            case 'prompts/list':
                return self::result($id, ['prompts' => Prompts::listed()]);
            case 'prompts/get':
                return $this->getPrompt($id, $params);
        }

        return self::error($id, self::METHOD_NOT_FOUND, 'Method not found: ' . mb_substr($message['method'], 0, 80));
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private function initialize(array $params): array
    {
        $asked   = isset($params['protocolVersion']) && is_string($params['protocolVersion']) ? $params['protocolVersion'] : '';
        $version = in_array($asked, self::VERSIONS, true) ? $asked : self::VERSIONS[0];

        return [
            'protocolVersion' => $version,
            'capabilities'    => ['tools' => ['listChanged' => false], 'prompts' => ['listChanged' => false]],
            'serverInfo'      => ['name' => 'softminal-cache', 'title' => 'Softminal Cache', 'version' => SOFTMINAL_CACHE_VERSION],
            'instructions'    => $this->instructions(),
        ];
    }

    private function instructions(): string
    {
        $text = 'Softminal Cache is the page cache and speed plugin of this WordPress site. '
            . 'Read ' . Tools::PREFIX . 'get_status first. Change one thing at a time, then check a page with ' . Tools::PREFIX . 'check_page and ask the owner to look at the site in a browser; '
            . 'if anything broke, use ' . Tools::PREFIX . 'undo. '
            . 'Some things only work in the owner\'s browser: running the speed audit (Dashboard) and making critical CSS (Optimize). Ask the owner to click them. '
            . 'Risky actions (database clean-up, table work, restoring older settings, importing, the object cache, settings that load files from other hosts, and the exclusions and cookies lists) need the owner\'s approval: '
            . 'the first call returns status "waiting" with a request_id; ask the owner to approve it in WordPress → Softminal Cache → AI → Approvals, then call the same tool again with the same arguments. ' . Tools::PREFIX . 'get_approval shows where a request stands. '
            . 'Every call is written in an activity log the owner can read.';
        if ($this->token['level'] !== Tokens::CHANGE) {
            $text .= ' This connection can only read. For changes, the owner can connect again and choose "Look and make changes", or make a "Read and change" token.';
        }

        return $text;
    }

    /**
     * The tools this token may use.
     *
     * @return list<array<string, mixed>>
     */
    private function listTools(): array
    {
        $list = [];
        foreach ($this->runner->tools() as $tool) {
            if (!Tools::allowed($tool['level'], $this->token['level'])) {
                continue;
            }
            $list[] = [
                'name'        => Tools::PREFIX . $tool['name'],
                'title'       => $tool['title'],
                'description' => $tool['description'],
                'inputSchema' => $tool['input'],
                'annotations' => ['title' => $tool['title']] + $tool['annotations'],
            ];
        }

        return $list;
    }

    /**
     * @param string|int           $id
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private function callTool($id, array $params): array
    {
        $name = $params['name'] ?? null;
        if (!is_string($name) || $name === '') {
            return self::error($id, self::INVALID_PARAMS, 'Invalid params: name is missing.');
        }
        $args = $params['arguments'] ?? [];
        if (!is_array($args) || ($args !== [] && array_keys($args) === range(0, count($args) - 1))) {
            return self::error($id, self::INVALID_PARAMS, 'Invalid params: arguments must be an object.');
        }
        /** @var array<string, mixed> $args */
        $answer = $this->runner->call($name, $args);
        if ($answer['kind'] === 'unknown' || $answer['kind'] === 'invalid') {
            return self::error($id, self::INVALID_PARAMS, $answer['message']);
        }
        if ($answer['kind'] === 'error') {
            return self::result($id, [
                'content'           => [['type' => 'text', 'text' => $answer['message']]],
                'structuredContent' => ['error' => $answer['message']],
                'isError'           => true,
            ]);
        }
        $data = $answer['data'] !== [] ? $answer['data'] : new \stdClass();

        return self::result($id, [
            'content'           => [['type' => 'text', 'text' => (string) wp_json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]],
            'structuredContent' => $data,
            'isError'           => false,
        ]);
    }

    /**
     * @param string|int           $id
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private function getPrompt($id, array $params): array
    {
        $name = $params['name'] ?? null;
        if (!is_string($name) || $name === '') {
            return self::error($id, self::INVALID_PARAMS, 'Invalid params: name is missing.');
        }
        $args = $params['arguments'] ?? [];
        if (!is_array($args)) {
            return self::error($id, self::INVALID_PARAMS, 'Invalid params: arguments must be an object.');
        }
        try {
            return self::result($id, Prompts::get($name, $args));
        } catch (\InvalidArgumentException $error) {
            return self::error($id, self::INVALID_PARAMS, 'Invalid params: ' . $error->getMessage());
        }
    }

    /**
     * @param string|int    $id
     * @param array<string, mixed>|\stdClass $result
     * @return array<string, mixed>
     */
    private static function result($id, $result): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
    }

    /**
     * @param string|int|null $id
     * @return array{jsonrpc: string, id: string|int|null, error: array{code: int, message: string}}
     */
    public static function error($id, int $code, string $message): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
    }
}
