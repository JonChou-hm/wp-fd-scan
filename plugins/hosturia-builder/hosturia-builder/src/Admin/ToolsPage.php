<?php
/**
 * Hosturia Builder > Tools: rebuild page styles.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Admin;

use Hosturia\Builder\Core\Capabilities;
use Hosturia\Builder\Styling\DocumentStyleWriter;

defined( 'ABSPATH' ) || exit;

/**
 * Page CSS is compiled in the browser. After a widget design changes, this
 * screen recompiles the affected pages in the admin's browser, one by one.
 */
final class ToolsPage {

	public const SLUG = 'hosturia-builder-tools';

	/**
	 * Screen hook suffix.
	 *
	 * @var string
	 */
	private string $hook = '';

	/**
	 * Constructor.
	 *
	 * @param \Closure $writer Factory returning the DocumentStyleWriter.
	 */
	public function __construct(
		private readonly \Closure $writer
	) {}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ), 30 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Add the submenu.
	 */
	public function add_menu(): void {
		$this->hook = (string) add_submenu_page(
			SettingsPage::SLUG,
			__( 'Tools', 'hosturia-builder' ),
			__( 'Tools', 'hosturia-builder' ),
			Capabilities::EDIT_DOCUMENTS,
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Load the tools app on this screen only.
	 *
	 * @param string $hook Current screen hook.
	 */
	public function enqueue( string $hook ): void {
		if ( $hook !== $this->hook ) {
			return;
		}

		/** Style writer. @var DocumentStyleWriter $writer */
		$writer = ( $this->writer )();

		AdminAssets::enqueue(
			array(
				'mode'     => 'tools',
				'staleIds' => array_values( array_filter( $writer->stale_ids(), static fn( int $id ): bool => current_user_can( 'edit_post', $id ) ) ),
			)
		);
	}

	/**
	 * Render the mount point.
	 */
	public function render(): void {
		if ( ! current_user_can( Capabilities::EDIT_DOCUMENTS ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Tools', 'hosturia-builder' ); ?></h1>
			<div id="hb-tools"></div>
			<noscript><?php esc_html_e( 'This tool needs JavaScript.', 'hosturia-builder' ); ?></noscript>
		</div>
		<?php
	}
}
