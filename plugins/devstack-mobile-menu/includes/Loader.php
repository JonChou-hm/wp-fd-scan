<?php
/**
 * DS Mobile Menu — Hook Loader
 *
 * Maintains a collection of all hooks registered throughout the plugin
 * and registers them with the WordPress API in a single run() call.
 * This separates hook registration from hook execution, keeping the
 * architecture testable and the bootstrap clean.
 *
 * @package DSMobileMenu
 * @since   1.0.0
 */

declare( strict_types=1 );

namespace DSMobileMenu;

defined( 'ABSPATH' ) || exit;

/**
 * Hook registration manager.
 *
 * @package DSMobileMenu
 * @since   1.0.0
 */
class Loader {

	/**
	 * WordPress actions to register.
	 *
	 * @since 1.0.0
	 * @var   array<int, array<string, mixed>>
	 */
	protected array $actions = array();

	/**
	 * WordPress filters to register.
	 *
	 * @since 1.0.0
	 * @var   array<int, array<string, mixed>>
	 */
	protected array $filters = array();

	/**
	 * Queue an action for registration with WordPress.
	 *
	 * @since 1.0.0
	 *
	 * @param string $hook          WordPress action hook name.
	 * @param object $component     Instance of the class containing the callback.
	 * @param string $callback      Method name on $component to call.
	 * @param int    $priority      Hook priority. Default 10.
	 * @param int    $accepted_args Number of accepted arguments. Default 1.
	 */
	public function add_action(
		string $hook,
		object $component,
		string $callback,
		int $priority = 10,
		int $accepted_args = 1
	): void {
		$this->actions = $this->add(
			$this->actions,
			$hook,
			$component,
			$callback,
			$priority,
			$accepted_args
		);
	}

	/**
	 * Queue a filter for registration with WordPress.
	 *
	 * @since 1.0.0
	 *
	 * @param string $hook          WordPress filter hook name.
	 * @param object $component     Instance of the class containing the callback.
	 * @param string $callback      Method name on $component to call.
	 * @param int    $priority      Hook priority. Default 10.
	 * @param int    $accepted_args Number of accepted arguments. Default 1.
	 */
	public function add_filter(
		string $hook,
		object $component,
		string $callback,
		int $priority = 10,
		int $accepted_args = 1
	): void {
		$this->filters = $this->add(
			$this->filters,
			$hook,
			$component,
			$callback,
			$priority,
			$accepted_args
		);
	}

	/**
	 * Internal helper: append a hook entry to the given collection.
	 *
	 * @since  1.0.0
	 * @access private
	 *
	 * @param  array<int, array<string, mixed>> $hooks         The collection to append to.
	 * @param  string                           $hook          Hook name.
	 * @param  object                           $component     Callback class instance.
	 * @param  string                           $callback      Callback method name.
	 * @param  int                              $priority      Hook priority.
	 * @param  int                              $accepted_args Number of accepted arguments.
	 * @return array<int, array<string, mixed>> The updated collection.
	 */
	private function add(
		array $hooks,
		string $hook,
		object $component,
		string $callback,
		int $priority,
		int $accepted_args
	): array {
		$hooks[] = array(
			'hook'          => $hook,
			'component'     => $component,
			'callback'      => $callback,
			'priority'      => $priority,
			'accepted_args' => $accepted_args,
		);

		return $hooks;
	}

	/**
	 * Register all queued filters and actions with WordPress.
	 *
	 * @since 1.0.0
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
