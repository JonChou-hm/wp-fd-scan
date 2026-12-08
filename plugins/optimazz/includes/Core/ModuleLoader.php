<?php
/**
 * Registers modules and decides which ones actually run.
 *
 * @package Optimazz
 */

namespace Optimazz\Core;

defined( 'ABSPATH' ) || exit;

class ModuleLoader {

	/**
	 * @var ModuleInterface[]
	 */
	private $modules = array();

	/**
	 * @var License
	 */
	private $license;

	/**
	 * @param License $license Premium gate.
	 */
	public function __construct( License $license ) {
		$this->license = $license;
	}

	/**
	 * Add a module to the registry.
	 *
	 * @param ModuleInterface $module Module instance.
	 * @return void
	 */
	public function add( ModuleInterface $module ) {
		$this->modules[ $module->id() ] = $module;
	}

	/**
	 * All registered modules (for the admin UI to list).
	 *
	 * @return ModuleInterface[]
	 */
	public function all() {
		return $this->modules;
	}

	/**
	 * Register hooks for every module that is enabled and permitted.
	 *
	 * @return void
	 */
	public function boot() {
		foreach ( $this->modules as $module ) {
			if ( $module->is_premium() && ! $this->license->is_premium_active() ) {
				continue;
			}
			if ( $module instanceof AbstractModule && ! $module->is_enabled() ) {
				continue;
			}
			$module->register();
		}
	}
}
