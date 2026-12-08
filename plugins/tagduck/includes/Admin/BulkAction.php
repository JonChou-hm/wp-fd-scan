<?php
/**
 * Media Library bulk action "Describe with TagDuck": hands the selection to the TagDuck page.
 *
 * @package TagDuck
 */

namespace TagDuck\Admin;

use TagDuck\Access;
use TagDuck\Queue\Gates;
use TagDuck\Queue\Messages;
use TagDuck\Queue\StartSelection;

defined( 'ABSPATH' ) || exit;

/**
 * List view only: WordPress has no bulk-action hook in the grid view, which gets the same
 * hand-over from a toolbar button instead (`src/lib/gridBulk.js` -> REST `queue/start-token`,
 * built on `start_url()` below). WordPress verifies the `bulk-media` nonce before the handler
 * filter runs. Nothing is queued here:
 * the images wait in a short-lived selection and the TagDuck page opens its Start
 * dialog for them, where the context, keywords and language of the batch are chosen.
 */
class BulkAction {

	public const ACTION = 'tagduck_describe';

	private const ARG_REFUSED = 'tagduck_refused';

	/**
	 * Gates (lazy).
	 *
	 * @var Gates|null
	 */
	private ?Gates $gates;

	/**
	 * Constructor.
	 *
	 * @param Gates|null $gates Global gates.
	 */
	public function __construct( ?Gates $gates = null ) {
		$this->gates = $gates;
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'bulk_actions-upload', array( $this, 'add_action' ) );
		add_filter( 'handle_bulk_actions-upload', array( $this, 'handle' ), 10, 3 );
		add_action( 'admin_notices', array( $this, 'render_notice' ) );
	}

	/**
	 * Adds the action to the dropdown (only for people who may use TagDuck).
	 *
	 * @param mixed $actions Existing actions.
	 * @return array<string,string>
	 */
	public function add_action( $actions ): array {
		$actions = is_array( $actions ) ? $actions : array();
		if ( current_user_can( Access::CAP ) ) {
			$actions[ self::ACTION ] = __( 'Describe with TagDuck', 'tagduck' );
		}

		return $actions;
	}

	/**
	 * Handles the action and returns the URL to redirect to.
	 *
	 * @param mixed $redirect_to Redirect URL.
	 * @param mixed $action      Chosen action.
	 * @param mixed $ids         Selected attachment IDs.
	 * @return mixed
	 */
	public function handle( $redirect_to, $action, $ids ) {
		if ( self::ACTION !== $action || ! is_string( $redirect_to ) ) {
			return $redirect_to;
		}
		$redirect_to = remove_query_arg( self::ARG_REFUSED, $redirect_to );

		if ( ! current_user_can( Access::CAP ) ) {
			return add_query_arg( self::ARG_REFUSED, Messages::NO_PERMISSION, $redirect_to );
		}
		// Hard gates: refuse and select nothing.
		$reason = $this->gates()->closed_reason();
		if ( '' !== $reason ) {
			return add_query_arg( self::ARG_REFUSED, $reason, $redirect_to );
		}

		$ids   = is_array( $ids ) ? array_values( array_map( 'intval', $ids ) ) : array();
		$token = StartSelection::store( get_current_user_id(), $ids );

		return self::start_url( $token, count( $ids ) );
	}

	/**
	 * The TagDuck page with the Start dialog open for a stored selection.
	 *
	 * @param string $token Token from StartSelection::store().
	 * @param int    $count Number of selected images.
	 * @return string
	 */
	public static function start_url( string $token, int $count ): string {
		$args = array(
			'view'  => 'review',
			'start' => $token,
		);
		// A server that cuts off big POST bodies (max_input_vars) silently drops part of a large selection.
		$limit = (int) ini_get( 'max_input_vars' );
		if ( $limit > 0 && $count >= $limit - 100 ) {
			$args['trunc'] = 1;
		}

		return add_query_arg( $args, QueuePage::url() );
	}

	/**
	 * Prints the refusal notice on the Media Library screen.
	 *
	 * @return void
	 */
	public function render_notice(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( null === $screen || 'upload' !== $screen->id || ! current_user_can( Access::CAP ) ) {
			return;
		}

		// Display-only flag from our own redirect; the value is whitelisted below.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$refused = isset( $_GET[ self::ARG_REFUSED ] ) ? sanitize_key( wp_unslash( $_GET[ self::ARG_REFUSED ] ) ) : '';
		if ( '' !== $refused ) {
			$this->print_notice( 'error', $this->refusal_text( $refused ) );
		}
	}

	/**
	 * Text of a refusal (details only for administrators).
	 *
	 * @param string $code Whitelisted code.
	 * @return string Plain text.
	 */
	private function refusal_text( string $code ): string {
		if ( Messages::NO_PERMISSION === $code ) {
			return __( 'You are not allowed to use TagDuck. Ask a site administrator.', 'tagduck' );
		}
		$known = array( Gates::NOT_CONNECTED, Gates::KEY_UNREADABLE, Gates::KEY_REJECTED, Gates::BLOCKED );
		if ( ! in_array( $code, $known, true ) ) {
			return '';
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return __( 'TagDuck is not available right now, so nothing was selected. Ask a site administrator.', 'tagduck' );
		}
		if ( Gates::NOT_CONNECTED === $code ) {
			return __( 'TagDuck is not connected, so nothing was selected. Add your API key in the TagDuck settings.', 'tagduck' );
		}
		if ( Gates::BLOCKED === $code ) {
			return __( 'This version of the plugin is no longer supported, so nothing was selected. Please update the plugin.', 'tagduck' );
		}

		return __( 'TagDuck cannot be used right now, so nothing was selected. See the notice at the top of the page and the TagDuck settings.', 'tagduck' );
	}

	/**
	 * Prints a notice from plain text.
	 *
	 * @param string $type error|warning|success.
	 * @param string $text Plain text.
	 * @return void
	 */
	private function print_notice( string $type, string $text ): void {
		if ( '' === $text ) {
			return;
		}
		printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $type ), esc_html( $text ) );
	}

	/**
	 * Gates.
	 *
	 * @return Gates
	 */
	private function gates(): Gates {
		if ( null === $this->gates ) {
			$this->gates = new Gates();
		}

		return $this->gates;
	}
}
