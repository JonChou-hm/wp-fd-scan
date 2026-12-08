<?php
/**
 * Central hook loader.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Loader
 */
class NXTAF_Loader {


	/**
	 * Registered actions.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	protected $actions = array();

	/**
	 * Registered filters.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	protected $filters = array();

	/**
	 * Add an action hook.
	 *
	 * @param  string $hook          Hook name.
	 * @param  object $component     Class instance.
	 * @param  string $callback      Method name.
	 * @param  int    $priority      Hook priority.
	 * @param  int    $accepted_args Accepted arguments.
	 * @return void
	 */
	public function add_action( $hook, $component, $callback, $priority = 10, $accepted_args = 1 ) {
		$this->actions[] = $this->build_hook_definition( $hook, $component, $callback, $priority, $accepted_args );
	}

	/**
	 * Add a filter hook.
	 *
	 * @param  string $hook          Hook name.
	 * @param  object $component     Class instance.
	 * @param  string $callback      Method name.
	 * @param  int    $priority      Hook priority.
	 * @param  int    $accepted_args Accepted arguments.
	 * @return void
	 */
	public function add_filter( $hook, $component, $callback, $priority = 10, $accepted_args = 1 ) {
		$this->filters[] = $this->build_hook_definition( $hook, $component, $callback, $priority, $accepted_args );
	}

	/**
	 * Register all collected hooks.
	 *
	 * @return void
	 */
	public function run() {
		foreach ( $this->filters as $filter ) {
			add_filter( $filter['hook'], array( $filter['component'], $filter['callback'] ), $filter['priority'], $filter['accepted_args'] );
		}

		foreach ( $this->actions as $action ) {
			add_action( $action['hook'], array( $action['component'], $action['callback'] ), $action['priority'], $action['accepted_args'] );
		}
	}

	/**
	 * Build a hook definition.
	 *
	 * @param  string $hook          Hook name.
	 * @param  object $component     Class instance.
	 * @param  string $callback      Method name.
	 * @param  int    $priority      Hook priority.
	 * @param  int    $accepted_args Accepted arguments.
	 * @return array<string, mixed>
	 */
	protected function build_hook_definition( $hook, $component, $callback, $priority, $accepted_args ) {
		return array(
			'hook'          => $hook,
			'component'     => $component,
			'callback'      => $callback,
			'priority'      => (int) $priority,
			'accepted_args' => (int) $accepted_args,
		);
	}
}
