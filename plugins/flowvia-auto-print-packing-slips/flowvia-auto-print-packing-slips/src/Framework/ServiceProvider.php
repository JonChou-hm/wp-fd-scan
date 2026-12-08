<?php
/**
 * Base class for feature modules. Each provider wires one area of the plugin.
 *
 * Lifecycle: register() for container bindings (always runs, also on activation),
 * boot() for hooks (normal requests only), activate()/deactivate() for setup/teardown.
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

namespace Flowvia\AutoPrintPackingSlips\Framework;

defined( 'ABSPATH' ) || exit;

abstract class ServiceProvider {

	public function __construct( protected Plugin $plugin ) {}

	public function register(): void {}

	public function boot(): void {}

	public function activate(): void {}

	public function deactivate(): void {}
}
