<?php

namespace SoftminalCache\App\Ai;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The second way in, for developers who use the WordPress standard (G15 step 4):
 *
 * - On WordPress 6.9+ every tool is also an ability `softminal-cache/<name>` (underscores become dashes)
 *   in the category `softminal-cache`. The caller is the logged-in WordPress user (an application
 *   password, WP-CLI's --user, a cookie with a REST nonce), so it needs manage_options and AI access must
 *   be on. Such a caller counts as a "Read and change" connection named "WordPress Abilities" (one per
 *   user) for the limits, the activity log and approvals: risky tools still only file a request that the
 *   owner approves in wp-admin.
 * - When the MCP Adapter plugin is active, a server `softminal-cache` is added through it with our
 *   abilities as tools and our prompts, so `wp mcp-adapter serve --server=softminal-cache --user=admin`
 *   works. The adapter is before 1.0 and changes between versions: every use of it is checked first and
 *   wrapped, so a missing or different adapter never stops the site.
 *
 * @phpstan-import-type Tool from Tools
 * @phpstan-import-type Who from Approvals
 */
final class Abilities
{
    const CATEGORY = 'softminal-cache';

    /** Ability names: softminal-cache/get-status. */
    const PREFIX = 'softminal-cache/';

    /** The adapter server. */
    const SERVER_ID = 'softminal-cache';
    const ROUTE     = 'mcp-adapter';

    /** Name the activity log and the Approvals list show for calls that came this way. */
    const APP_NAME = 'WordPress Abilities';

    public function init(): void
    {
        if (Access::killed() || !function_exists('wp_register_ability')) {
            return;
        }
        add_action('wp_abilities_api_categories_init', [self::class, 'registerCategory']);
        add_action('wp_abilities_api_init', [self::class, 'register']);
        add_action('mcp_adapter_init', [self::class, 'adapterServer']);
    }

    /** True when the MCP Adapter plugin is loaded (for the screen's one line). */
    public static function adapterActive(): bool
    {
        return class_exists('WP\MCP\Core\McpAdapter');
    }

    /** The adapter server's command for the screen. */
    public static function adapterCommand(): string
    {
        return 'wp mcp-adapter serve --server=' . self::SERVER_ID . ' --user=<admin>';
    }

    /**
     * @return lowercase-string&non-falsy-string
     */
    public static function name(string $tool): string
    {
        return strtolower(self::PREFIX . str_replace('_', '-', $tool));
    }

    public static function registerCategory(): void
    {
        if (!function_exists('wp_register_ability_category')) {
            return;
        }
        try {
            wp_register_ability_category(self::CATEGORY, [
                'label'       => 'Softminal Cache',
                'description' => __('Page cache and speed tools of Softminal Cache.', 'softminal-cache'),
            ]);
        } catch (\Throwable $error) {
            unset($error);
        }
    }

    public static function register(): void
    {
        if (!function_exists('wp_register_ability')) {
            return;
        }
        foreach (self::definitions() as $name => $args) {
            try {
                wp_register_ability($name, $args);
            } catch (\Throwable $error) {
                // One ability that core refuses must not stop the others (or the site).
                unset($error);
            }
        }
    }

    /**
     * Every tool as wp_register_ability() arguments, by ability name.
     *
     * @param array<string, Tool>|null $tools
     * @return array<lowercase-string&non-falsy-string, array<string, mixed>>
     */
    public static function definitions(?array $tools = null): array
    {
        $list = [];
        foreach ($tools ?? Tools::all() as $tool) {
            $short = $tool['name'];
            $list[self::name($short)] = [
                'label'               => $tool['title'],
                'description'         => $tool['description'],
                'category'            => self::CATEGORY,
                'input_schema'        => self::inputSchema($tool['input']),
                'execute_callback'    => static fn($input = null) => self::execute($short, $input),
                'permission_callback' => [self::class, 'permission'],
                'meta'                => [
                    'annotations'  => [
                        'readonly'    => $tool['annotations']['readOnlyHint'],
                        'destructive' => $tool['annotations']['destructiveHint'],
                        'idempotent'  => $tool['annotations']['idempotentHint'],
                    ],
                    'show_in_rest' => true,
                    'mcp'          => ['public' => true, 'type' => 'tool'],
                ],
            ];
        }

        return $list;
    }

    /** Who may use the abilities: an administrator, while AI access is on (and not killed in wp-config.php). */
    public static function permission(): bool
    {
        return Access::enabled() && current_user_can(Gate::CAPABILITY);
    }

    /**
     * Run one tool for the logged-in user, through the same Runner as the MCP endpoint.
     *
     * @param mixed $input
     * @return array<string, mixed>|\WP_Error
     */
    public static function execute(string $tool, $input, ?Runner $runner = null)
    {
        if (!self::permission()) {
            return new \WP_Error('softminal_cache_forbidden', 'AI access is off, or this user cannot manage Softminal Cache.', ['status' => 403]);
        }
        $who = self::connection();
        if (!Gate::withinRate($who['id'])) {
            return new \WP_Error('softminal_cache_rate', 'Too many calls. Wait a minute, then try again.', ['status' => 429]);
        }
        $args = [];
        if (is_array($input)) {
            foreach ($input as $key => $value) {
                $args[(string) $key] = $value;
            }
        }
        $answer = ($runner ?? new Runner($who))->call($tool, $args);
        if ($answer['kind'] !== 'ok') {
            return new \WP_Error('softminal_cache_' . $answer['kind'], $answer['message'], ['status' => $answer['kind'] === 'error' ? 422 : 400]);
        }

        return $answer['data'];
    }

    /**
     * The logged-in user as a connection: "Read and change", one per user.
     *
     * @return Who
     */
    public static function connection(): array
    {
        $userId = get_current_user_id();

        return ['id' => 'wpuser-' . $userId, 'name' => self::APP_NAME, 'level' => Tokens::CHANGE, 'user_id' => $userId];
    }

    /**
     * Our server on the MCP Adapter (mcp_adapter_init).
     *
     * @param mixed $adapter The adapter (WP\MCP\Core\McpAdapter).
     */
    public static function adapterServer($adapter): void
    {
        $transport = 'WP\MCP\Transport\HttpTransport';
        if (!is_object($adapter) || !method_exists($adapter, 'create_server') || !class_exists($transport) || Access::killed()) {
            return;
        }
        try {
            $tools = array_keys(self::definitions());
            $adapter->create_server(
                self::SERVER_ID,
                SOFTMINAL_CACHE_API_NAMESPACE,
                self::ROUTE,
                'Softminal Cache',
                'Page cache and speed tools of Softminal Cache. Risky actions wait for the owner\'s approval in wp-admin.',
                SOFTMINAL_CACHE_VERSION,
                [$transport],
                null,
                null,
                $tools,
                [],
                self::adapterPrompts(),
                [self::class, 'permission']
            );
        } catch (\Throwable $error) {
            // A different adapter version: no adapter server, the built-in endpoint still works.
            unset($error);
        }
    }

    /**
     * Our prompts as adapter prompts, when this adapter version has them.
     *
     * @return list<object>
     */
    public static function adapterPrompts(): array
    {
        $factory = self::callableIn('WP\MCP\Domain\Prompts\McpPrompt', 'fromArray');
        if ($factory === null) {
            return [];
        }
        $prompts = [];
        foreach (Prompts::all() as $prompt) {
            $name = $prompt['name'];
            try {
                $made = call_user_func($factory, [
                    'name'        => $name,
                    'title'       => $prompt['title'],
                    'description' => $prompt['description'],
                    'arguments'   => $prompt['arguments'],
                    'handler'     => static function ($args) use ($name) {
                        try {
                            return Prompts::get($name, is_array($args) ? $args : [], true);
                        } catch (\InvalidArgumentException $error) {
                            return new \WP_Error('softminal_cache_prompt', $error->getMessage());
                        }
                    },
                    'permission'  => [self::class, 'permission'],
                ]);
            } catch (\Throwable $error) {
                continue;
            }
            if (is_object($made) && !$made instanceof \WP_Error) {
                $prompts[] = $made;
            }
        }

        return $prompts;
    }

    /**
     * [class, method] when that class is loaded and has that static method (the adapter is optional and
     * changes between versions).
     *
     */
    private static function callableIn(string $class, string $method): ?callable
    {
        $callable = [$class, $method];

        return class_exists($class) && is_callable($callable) ? $callable : null;
    }

    /**
     * Our input schema as core's validator wants it: properties as an array, and none at all for a tool
     * without arguments (core reads properties as an array; the adapter adds an empty object for MCP).
     * An empty object is the default, so a call without input is valid for tools without required fields.
     *
     * @param array<string, mixed> $schema
     * @return array<string, mixed>
     */
    public static function inputSchema(array $schema): array
    {
        if (!isset($schema['properties']) || !is_array($schema['properties']) || $schema['properties'] === []) {
            unset($schema['properties']);
        }
        if (empty($schema['required'])) {
            $schema['default'] = [];
        }

        return $schema;
    }
}
