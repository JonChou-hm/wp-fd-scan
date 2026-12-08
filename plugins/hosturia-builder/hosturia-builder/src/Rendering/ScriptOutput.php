<?php
/**
 * Front-end scripts of widgets.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Rendering;

defined( 'ABSPATH' ) || exit;

/**
 * Pages load no builder JavaScript by default. A widget that needs a script
 * (for example the countdown) names it; the page then loads only that small
 * file, deferred in the footer. The list is stored with the document at save
 * time, so nothing is computed per request.
 */
final class ScriptOutput {

	public const HANDLE_PREFIX = 'hosturia-builder-';

	// Scripts that must run before the page is shown.
	private const HEAD_SCRIPTS = array( 'dark-mode' );

	// Our own scripts ("countdown"), or a script WordPress already registered ("wp:wc-add-to-cart").
	private const NAME_PATTERN = '/^(wp:)?[a-z][a-z0-9_.-]{1,40}$/';

	/**
	 * Script names to load.
	 *
	 * @var array<string, true>
	 */
	private array $queue = array();

	/**
	 * Constructor.
	 *
	 * @param \Closure $all_scripts Returns every script name (editor canvas only).
	 */
	public function __construct( private readonly \Closure $all_scripts ) {}

	/**
	 * Queue scripts by name.
	 *
	 * @param string[] $names Script names.
	 */
	public function add( array $names ): void {
		foreach ( $names as $name ) {
			if ( is_string( $name ) && 1 === preg_match( self::NAME_PATTERN, $name ) ) {
				$this->queue[ $name ] = true;
			}
		}
	}

	/**
	 * Queue every widget script (the editor canvas can show any widget).
	 */
	public function add_all(): void {
		$this->add( (array) ( $this->all_scripts )() );
	}

	/**
	 * Enqueue the queued scripts. Called on wp_enqueue_scripts or later.
	 */
	public function enqueue(): void {
		foreach ( array_keys( $this->queue ) as $name ) {
			if ( str_starts_with( $name, 'wp:' ) ) {
				$this->enqueue_registered( substr( $name, 3 ) );
				continue;
			}

			/**
			 * URL of a widget's front-end script. Lets add-ons ship their own files.
			 *
			 * @param string $url  Default URL inside this plugin.
			 * @param string $name Script name.
			 */
			$url = (string) apply_filters( 'hosturia_builder/frontend_script_url', HOSTURIA_BUILDER_URL . 'assets/build/frontend/' . $name . '.js', $name );

			// The dark mode script runs in <head> (tiny, before the page paints) so a
			// visitor's stored choice never shows a flash of the other scheme.
			$head = in_array( $name, self::HEAD_SCRIPTS, true );
			wp_enqueue_script(
				self::HANDLE_PREFIX . $name,
				$url,
				array(),
				HOSTURIA_BUILDER_VERSION,
				$head ? array( 'in_footer' => false ) : array(
					'in_footer' => true,
					'strategy'  => 'defer',
				)
			);
		}//end foreach

		$this->queue = array();
	}

	/**
	 * Load a script WordPress or a plugin registered (WooCommerce's
	 * add-to-cart, cart fragments...). Plugins register theirs on
	 * wp_enqueue_scripts too, so it waits until they had their turn.
	 *
	 * @param string $handle Script handle.
	 */
	private function enqueue_registered( string $handle ): void {
		$load = static function () use ( $handle ): void {
			if ( wp_script_is( $handle, 'registered' ) ) {
				wp_enqueue_script( $handle );
			}
		};

		if ( doing_action( 'wp_enqueue_scripts' ) ) {
			add_action( 'wp_enqueue_scripts', $load, 20 );
			return;
		}
		$load();
	}
}
