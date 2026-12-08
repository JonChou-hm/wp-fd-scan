<?php

namespace SoftminalCache\App\Ai;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Ready-made instructions an AI app can offer the owner (MCP prompts): "Speed up my site safely",
 * "Why is this page not cached?" and "Check my site after a change". Served by the built-in endpoint
 * (prompts/list, prompts/get) and, when the MCP Adapter is active, by our adapter server.
 *
 * English, like the tool texts: the AI reads them and talks to the owner in the owner's language.
 *
 * @phpstan-type Argument array{name: string, description: string, required: bool}
 * @phpstan-type Prompt array{name: string, title: string, description: string, arguments: list<Argument>}
 * @phpstan-type Message array{role: string, content: array{type: string, text: string}}
 */
final class Prompts
{
    /**
     * @return array<string, Prompt>
     */
    public static function all(): array
    {
        return [
            'speed-up-safely' => [
                'name'        => 'speed-up-safely',
                'title'       => 'Speed up my site safely',
                'description' => 'Read the cache status and the speed audit, explain them in simple words, then apply one safe fix at a time and check the site after each.',
                'arguments'   => [],
            ],
            'why-not-cached' => [
                'name'        => 'why-not-cached',
                'title'       => 'Why is this page not cached?',
                'description' => 'Check one page, explain why it is or is not served from the cache, and suggest the fix.',
                'arguments'   => [
                    ['name' => 'url', 'description' => 'The page to check: a full address on this site, or a path like /shop/.', 'required' => true],
                ],
            ],
            'check-after-change' => [
                'name'        => 'check-after-change',
                'title'       => 'Check my site after a change',
                'description' => 'After a settings change: look at what changed, check the homepage and key pages, and undo the change if something broke.',
                'arguments'   => [
                    ['name' => 'url', 'description' => 'An extra page to check besides the homepage (optional).', 'required' => false],
                ],
            ],
        ];
    }

    /**
     * The prompts as prompts/list shows them.
     *
     * @return list<array<string, mixed>>
     */
    public static function listed(): array
    {
        $list = [];
        foreach (self::all() as $prompt) {
            $list[] = $prompt;
        }

        return $list;
    }

    /**
     * One prompt filled in (prompts/get).
     *
     * @param array<string, mixed> $args
     * @param bool                 $adapterNames Name the tools as the MCP Adapter server lists them (softminal-cache-check-page).
     * @return array{description: string, messages: list<Message>}
     * @throws \InvalidArgumentException For an unknown prompt or a missing argument.
     */
    public static function get(string $name, array $args, bool $adapterNames = false): array
    {
        $prompt = self::all()[$name] ?? null;
        if ($prompt === null) {
            throw new \InvalidArgumentException('Unknown prompt: ' . mb_substr($name, 0, 80)); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Sent to the AI app as JSON text, never printed as HTML
        }
        foreach ($prompt['arguments'] as $argument) {
            $value = $args[$argument['name']] ?? '';
            if ($argument['required'] && (!is_string($value) || trim($value) === '')) {
                throw new \InvalidArgumentException('Missing argument: ' . $argument['name']); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Sent to the AI app as JSON text, never printed as HTML
            }
        }
        $url = isset($args['url']) && is_string($args['url']) ? mb_substr(trim($args['url']), 0, 2000) : '';

        $text = self::text($name, $url);
        if ($adapterNames) {
            $text = (string) preg_replace_callback('/\b' . Tools::PREFIX . '([a-z_]+)/', static fn(array $match): string => 'softminal-cache-' . str_replace('_', '-', $match[1]), $text);
        }

        return [
            'description' => $prompt['description'],
            'messages'    => [['role' => 'user', 'content' => ['type' => 'text', 'text' => $text]]],
        ];
    }

    private static function text(string $name, string $url): string
    {
        $p = Tools::PREFIX;
        $rules = 'Rules: use simple words, short sentences, no jargon. Change only one thing at a time. '
            . 'Never change the CDN, speed hints that name other hosts, Script Manager rules, the exclusions and cookies lists, the database or the object cache without asking me first; '
            . 'those need my approval in WordPress (Softminal Cache → AI → Approvals), so tell me when a request is waiting. '
            . 'If a tool says this connection can only read, explain what you would change and let me do it.';

        if ($name === 'why-not-cached') {
            return 'Find out why this page is or is not served from the cache: ' . $url . "\n\n"
                . "1. Call {$p}check_page with that address.\n"
                . '2. Tell me in one or two sentences what it found: HIT (served from the cache), MISS (built now, saved for next time) or BYPASS (skipped on purpose), and what the reason means.' . "\n"
                . "3. If it is skipped, read {$p}get_settings and {$p}get_status to find the setting or rule behind it (exclusions, cookies, query parameters, logged-in visitors, a page another plugin marks as not to cache).\n"
                . "4. Suggest the smallest fix. Ask me before changing anything. If I say yes, change it with {$p}update_settings, then check the page again with {$p}check_page.\n\n"
                . $rules;
        }

        if ($name === 'check-after-change') {
            $extra = $url !== '' ? ', then ' . $url : '';

            return "Check my site after the last change.\n\n"
                . "1. Call {$p}get_history and tell me what changed last, and whether it can still be undone.\n"
                . "2. Call {$p}check_page for the homepage (/){$extra}. Tell me if each page loads and is cached.\n"
                . "3. Call {$p}get_status and tell me about the last self-check and anything that looks wrong.\n"
                . "4. Ask me to open the site in my browser and look for broken layout, missing images, menus or forms that stop working.\n"
                . "5. If anything broke, offer to undo the last change with {$p}undo. Do it only when I agree.\n\n"
                . $rules;
        }

        return "Help me make my site faster, safely.\n\n"
            . "1. Call {$p}get_status and {$p}get_audit. Explain the score and the main problems in simple words, the most important first.\n"
            . "2. If there is no audit yet, ask me to click \"Run audit\" on the Softminal Cache Dashboard, then continue.\n"
            . "3. Suggest one safe fix at a time. Prefer the audit's own fixes ({$p}apply_fix with its fix_id) and settings without a \"May break\" note. Tell me what it does and what could break, and wait for my OK.\n"
            . "4. After each change, call {$p}check_page for the homepage and one important page, and ask me to look at the site in my browser.\n"
            . "5. If anything looks broken, undo it at once with {$p}undo and tell me.\n"
            . "6. Stop after three changes and sum up what changed and what is left.\n\n"
            . $rules;
    }
}
