<?php
/**
 * Register all actions and filters for the plugin.
 *
 * Maintains a list of all hooks that are registered throughout
 * the plugin, and registers them with the WordPress API.
 *
 * @package    Mobile_Footer_Builder
 * @subpackage Mobile_Footer_Builder/includes
 */

defined('ABSPATH') || exit;

class DesignMatra_Mobile_Footer_Builder_Loader {

    /**
     * The array of actions registered with WordPress.
     *
     * @var array<int, array{hook: string, component: object|string, callback: string, priority: int, accepted_args: int}>
     */
    protected array $actions = [];

    /**
     * The array of filters registered with WordPress.
     *
     * @var array<int, array{hook: string, component: object|string, callback: string, priority: int, accepted_args: int}>
     */
    protected array $filters = [];

    /**
     * Add a new action to the collection to be registered with WordPress.
     *
     * @param string        $hook          The name of the WordPress action that is being registered.
     * @param object|string $component     A reference to the instance of the object or class name on which the action is defined.
     * @param string        $callback      The name of the function definition on the $component.
     * @param int           $priority      Optional. The priority at which the function should be fired. Default is 10.
     * @param int           $accepted_args Optional. The number of arguments that should be passed to the $callback. Default is 1.
     * @return void
     */
    public function add_action(string $hook, object|string $component, string $callback, int $priority = 10, int $accepted_args = 1): void {
        $this->actions[] = [
            'hook'          => $hook,
            'component'     => $component,
            'callback'      => $callback,
            'priority'      => $priority,
            'accepted_args' => $accepted_args,
        ];
    }

    /**
     * Add a new filter to the collection to be registered with WordPress.
     *
     * @param string        $hook          The name of the WordPress filter that is being registered.
     * @param object|string $component     A reference to the instance of the object or class name on which the filter is defined.
     * @param string        $callback      The name of the function definition on the $component.
     * @param int           $priority      Optional. The priority at which the function should be fired. Default is 10.
     * @param int           $accepted_args Optional. The number of arguments that should be passed to the $callback. Default is 1.
     * @return void
     */
    public function add_filter(string $hook, object|string $component, string $callback, int $priority = 10, int $accepted_args = 1): void {
        $this->filters[] = [
            'hook'          => $hook,
            'component'     => $component,
            'callback'      => $callback,
            'priority'      => $priority,
            'accepted_args' => $accepted_args,
        ];
    }

    /**
     * Register the filters and actions with WordPress.
     *
     * @return void
     */
    public function run(): void {
        foreach ($this->filters as $hook) {
            add_filter(
                $hook['hook'],
                [$hook['component'], $hook['callback']],
                $hook['priority'],
                $hook['accepted_args']
            );
        }

        foreach ($this->actions as $hook) {
            add_action(
                $hook['hook'],
                [$hook['component'], $hook['callback']],
                $hook['priority'],
                $hook['accepted_args']
            );
        }
    }
}
