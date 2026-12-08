<?php
/**
 * Registers all WordPress hooks (actions and filters) used by the plugin.
 *
 * @package ABDS_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Queues actions/filters from every module and registers them with
 * WordPress in one place via run().
 */
class ABDS_SEO_Loader {

	/**
	 * Queued actions, added via add_action(), not yet registered with WordPress.
	 *
	 * @var array<int, array{hook:string,component:object,callback:string,priority:int,accepted_args:int}>
	 */
	protected $actions = array();

	/**
	 * Queued filters, added via add_filter(), not yet registered with WordPress.
	 *
	 * @var array<int, array{hook:string,component:object,callback:string,priority:int,accepted_args:int}>
	 */
	protected $filters = array();

	/**
	 * Queues an action to be registered with WordPress on run().
	 *
	 * @param string $hook           Action hook name.
	 * @param object $component      Object the callback method lives on.
	 * @param string $callback       Method name on $component.
	 * @param int    $priority       Hook priority. Default 10.
	 * @param int    $accepted_args  Number of arguments the callback accepts. Default 1.
	 */
	public function add_action( $hook, $component, $callback, $priority = 10, $accepted_args = 1 ) {
		$this->actions = $this->add( $this->actions, $hook, $component, $callback, $priority, $accepted_args );
	}

	/**
	 * Queues a filter to be registered with WordPress on run().
	 *
	 * @param string $hook           Filter hook name.
	 * @param object $component      Object the callback method lives on.
	 * @param string $callback       Method name on $component.
	 * @param int    $priority       Hook priority. Default 10.
	 * @param int    $accepted_args  Number of arguments the callback accepts. Default 1.
	 */
	public function add_filter( $hook, $component, $callback, $priority = 10, $accepted_args = 1 ) {
		$this->filters = $this->add( $this->filters, $hook, $component, $callback, $priority, $accepted_args );
	}

	/**
	 * Appends one hook entry to a queue.
	 *
	 * @param array<int, array{hook:string,component:object,callback:string,priority:int,accepted_args:int}> $hooks         Existing queue.
	 * @param string                                                                                         $hook          Hook name.
	 * @param object                                                                                         $component     Object the callback method lives on.
	 * @param string                                                                                         $callback      Method name on $component.
	 * @param int                                                                                            $priority      Hook priority.
	 * @param int                                                                                            $accepted_args Number of arguments the callback accepts.
	 * @return array<int, array{hook:string,component:object,callback:string,priority:int,accepted_args:int}> Updated queue.
	 */
	protected function add( $hooks, $hook, $component, $callback, $priority, $accepted_args ) {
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
	 * Registers every queued action/filter with WordPress.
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
