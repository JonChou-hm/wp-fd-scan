<?php
/**
 * Hook loader.
 *
 * @package RaulRochaCalendar_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores actions and filters until plugin boot.
 */
class RaulRochaCalendar_Loader {
	/**
	 * Registered actions.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $actions = array();

	/**
	 * Registered filters.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $filters = array();

	/**
	 * Adds an action hook.
	 */
	public function add_action( string $hook, object $component, string $callback, int $priority = 10, int $accepted_args = 1 ): void {
		$this->actions[] = $this->build_hook( $hook, $component, $callback, $priority, $accepted_args );
	}

	/**
	 * Adds a filter hook.
	 */
	public function add_filter( string $hook, object $component, string $callback, int $priority = 10, int $accepted_args = 1 ): void {
		$this->filters[] = $this->build_hook( $hook, $component, $callback, $priority, $accepted_args );
	}

	/**
	 * Builds a hook definition.
	 *
	 * @return array<string, mixed>
	 */
	private function build_hook( string $hook, object $component, string $callback, int $priority, int $accepted_args ): array {
		return array(
			'hook'          => $hook,
			'component'     => $component,
			'callback'      => $callback,
			'priority'      => $priority,
			'accepted_args' => $accepted_args,
		);
	}

	/**
	 * Registers all hooks with WordPress.
	 */
	public function run(): void {
		foreach ( $this->filters as $hook ) {
			add_filter(
				$hook['hook'],
				array( $hook['component'], $hook['callback'] ),
				$hook['priority'],
				$hook['accepted_args']
			);
		}

		foreach ( $this->actions as $hook ) {
			add_action(
				$hook['hook'],
				array( $hook['component'], $hook['callback'] ),
				$hook['priority'],
				$hook['accepted_args']
			);
		}
	}
}
