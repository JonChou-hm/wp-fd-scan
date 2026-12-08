<?php

namespace SoftminalCache\App\Ai;

use SoftminalCache\App\Cache\ConfigFile;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Runs one tool for one connection, the same way for every way in (the built-in MCP endpoint and the
 * WordPress abilities): the level check, the input check, the config-file rule, owner approval where the
 * tool needs it, the handler, and the activity log. Callers only turn the answer into their own format.
 *
 * @phpstan-import-type Tool from Tools
 * @phpstan-import-type Who from Approvals
 * @phpstan-type Answer array{kind: 'ok'|'error'|'invalid'|'unknown', message: string, data: array<string, mixed>}
 */
final class Runner
{
    /** @var Who */
    private array $who;

    /** @var array<string, Tool> */
    private array $tools;

    /** @var callable */
    private $log;

    /** @var callable(): bool */
    private $managed;

    private ?Approvals $approvals;

    /**
     * @param Who                      $who       The connection: id, name, level and the admin it runs as.
     * @param array<string, Tool>|null $tools     The tool list (tests pass their own).
     * @param callable|null            $log       Where calls are recorded (default: the activity log).
     * @param callable|null            $managed   Whether a config file manages the settings.
     * @param Approvals|null           $approvals Owner approvals (default: the real ones, only when needed).
     */
    public function __construct(array $who, ?array $tools = null, ?callable $log = null, ?callable $managed = null, ?Approvals $approvals = null)
    {
        $this->who       = $who;
        $this->tools     = $tools ?? Tools::all();
        $this->log       = $log ?? [ActivityLog::class, 'add'];
        $this->managed   = $managed ?? [ConfigFile::class, 'isManaged'];
        $this->approvals = $approvals;
    }

    /**
     * @return array<string, Tool>
     */
    public function tools(): array
    {
        return $this->tools;
    }

    /**
     * @param array<string, mixed> $args
     * @return Answer
     */
    public function call(string $name, array $args): array
    {
        $short = strpos($name, Tools::PREFIX) === 0 ? substr($name, strlen(Tools::PREFIX)) : $name;
        $tool  = $this->tools[$short] ?? null;
        if ($tool === null) {
            $this->record(mb_substr($short, 0, 64), $args, false, 'Unknown tool');

            return self::answer('unknown', 'Unknown tool: ' . mb_substr($name, 0, 80));
        }

        if (!Tools::allowed($tool['level'], $this->who['level'])) {
            return $this->refuse($tool['name'], $args, 'This connection can only read, so it cannot use ' . Tools::PREFIX . $tool['name'] . '. The owner can connect again and choose "Look and make changes", or make a "Read and change" token in Softminal Cache → AI.');
        }

        $problem = Tools::invalid($tool['input'], $args);
        if ($problem !== null) {
            $this->record($tool['name'], $args, false, 'Invalid arguments');

            return self::answer('invalid', 'Invalid params: ' . $problem);
        }

        if ($tool['settings'] && ($this->managed)()) {
            return $this->refuse($tool['name'], $args, 'The settings on this site are managed by a config file (softminal-cache.json), so they cannot be changed here. Change the file instead, or ask the owner.');
        }

        $approved = null;
        try {
            $reviewer = $tool['review'] ?? null;
            $review   = $reviewer !== null ? $reviewer($args) : null;
            if ($review instanceof Review) {
                $gate = $this->approvals()->check($this->who, $tool['name'], $review);
                if (isset($gate['wait'])) {
                    /* translators: %s: what the AI app asked to do */
                    $asked = sprintf(__('Asked the owner: %s', 'softminal-cache'), $review->summary);
                    if ($gate['filed']) {
                        $this->record($tool['name'], $review->args, true, $asked, null, Approvals::WAITING, $gate['request']['id']);
                    }

                    return self::answer('ok', '', $gate['wait']);
                }
                $approved = $gate['run'];
                // The approval is for these arguments in their fixed form; run exactly those.
                $args = $review->args;
            }
            $outcome = ($tool['handler'])($args, $approved !== null, $this->who);
        } catch (ToolError $error) {
            $this->finishApproval($approved, false, $error->getMessage());

            return $this->refuse($tool['name'], $args, $error->getMessage(), '', $approved);
        } catch (\Throwable $error) {
            $this->finishApproval($approved, false, 'Something went wrong on the site.');

            // The owner sees what failed in the activity log; the app gets a plain message without paths.
            return $this->refuse($tool['name'], $args, 'Something went wrong on the site while running this tool.', 'Error: ' . mb_substr($error->getMessage(), 0, 200), $approved);
        }
        if (!$outcome instanceof Outcome) {
            $this->finishApproval($approved, false, 'No result.');

            return $this->refuse($tool['name'], $args, 'Something went wrong on the site while running this tool.', '', $approved);
        }

        if ($approved !== null) {
            $this->finishApproval($approved, true, $outcome->summary);
            $outcome->data['approval'] = ['request_id' => $approved, 'note' => 'Approved by the owner and used now. The same call needs a new approval next time.'];
        }
        $this->record($tool['name'], $args, true, $outcome->summary, $outcome->snapshotId, '', $approved);
        $data = Redact::value($outcome->data);

        return self::answer('ok', $outcome->summary, is_array($data) ? $data : []);
    }

    private function approvals(): Approvals
    {
        if ($this->approvals === null) {
            $this->approvals = Approvals::instance();
        }

        return $this->approvals;
    }

    private function finishApproval(?int $id, bool $ok, string $result): void
    {
        if ($id !== null) {
            $this->approvals()->finish($id, $ok, $result);
        }
    }

    /**
     * A tool that could not do it: an error the AI can read and act on.
     *
     * @param array<string, mixed> $args
     * @param string               $logged What the activity log says, when it differs from the message.
     * @return Answer
     */
    private function refuse(string $tool, array $args, string $message, string $logged = '', ?int $requestId = null): array
    {
        $message = Redact::text($message);
        $this->record($tool, $args, false, $logged !== '' ? $logged : $message, null, '', $requestId);

        return self::answer('error', $message);
    }

    /**
     * @param array<string, mixed> $args
     */
    private function record(string $tool, array $args, bool $ok, string $summary, ?int $snapshotId = null, string $status = '', ?int $requestId = null): void
    {
        try {
            ($this->log)(['id' => $this->who['id'], 'name' => $this->who['name'], 'user_id' => $this->who['user_id']], $tool, $args, $ok, $summary, $snapshotId, $status, $requestId);
        } catch (\Throwable $error) {
            // A log that cannot be written must not stop the answer.
            unset($error);
        }
    }

    /**
     * @param 'ok'|'error'|'invalid'|'unknown' $kind
     * @param array<string, mixed>             $data
     * @return Answer
     */
    private static function answer(string $kind, string $message, array $data = []): array
    {
        return ['kind' => $kind, 'message' => $message, 'data' => $data];
    }
}
