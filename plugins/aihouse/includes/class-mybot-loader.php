<?php
/**
 * Hook loader.
 *
 * @package AI House
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class MYBOT_Loader
 */
class MYBOT_Loader {

	/**
	 * List of actions.
	 *
	 * @var array
	 */
	protected $actions = array();

	/**
	 * List of filters.
	 *
	 * @var array
	 */
	protected $filters = array();

	/**
	 * Adds an action.
	 *
	 * @param string $hook          Hook name.
	 * @param object $component     Object.
	 * @param string $callback      Method.
	 * @param int    $priority      Priority.
	 * @param int    $accepted_args Number of arguments.
	 * @return void
	 */
	public function add_action( $hook, $component, $callback, $priority = 10, $accepted_args = 1 ) {
		$this->actions = $this->add( $this->actions, $hook, $component, $callback, $priority, $accepted_args );
	}

	/**
	 * Adds a filter.
	 *
	 * @param string $hook          Hook name.
	 * @param object $component     Object.
	 * @param string $callback      Method.
	 * @param int    $priority      Priority.
	 * @param int    $accepted_args Number of arguments.
	 * @return void
	 */
	public function add_filter( $hook, $component, $callback, $priority = 10, $accepted_args = 1 ) {
		$this->filters = $this->add( $this->filters, $hook, $component, $callback, $priority, $accepted_args );
	}

	/**
	 * Normalizes a hook entry.
	 *
	 * @param array  $hooks         Existing list.
	 * @param string $hook          Hook name.
	 * @param object $component     Object.
	 * @param string $callback      Method.
	 * @param int    $priority      Priority.
	 * @param int    $accepted_args Number of arguments.
	 * @return array
	 */
	private function add( $hooks, $hook, $component, $callback, $priority, $accepted_args ) {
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
	 * Registers every hook.
	 *
	 * @return void
	 */
	public function run() {
		foreach ( $this->filters as $hook ) {
			add_filter( $hook['hook'], array( $hook['component'], $hook['callback'] ), $hook['priority'], $hook['accepted_args'] );
		}

		foreach ( $this->actions as $hook ) {
			add_action( $hook['hook'], array( $hook['component'], $hook['callback'] ), $hook['priority'], $hook['accepted_args'] );
		}
	}
}
