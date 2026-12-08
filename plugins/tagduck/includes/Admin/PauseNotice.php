<?php
/**
 * Notice with a Resume button while the dispatcher is paused.
 *
 * @package TagDuck
 */

namespace TagDuck\Admin;

use TagDuck\Access;
use TagDuck\Queue\Manager;
use TagDuck\Queue\Pause;

defined( 'ABSPATH' ) || exit;

/**
 * Shown on the Media Library and on the TagDuck settings screen (the queue
 * page has the same controls inline). Only people who control the queue (`edit_others_posts`) may resume;
 * others see the notice without the button.
 */
class PauseNotice {

	public const ACTION = 'tagduck_resume';

	/**
	 * Pause state.
	 *
	 * @var Pause
	 */
	private Pause $pause;

	/**
	 * Constructor.
	 *
	 * @param Pause|null $pause Pause state.
	 */
	public function __construct( ?Pause $pause = null ) {
		$this->pause = $pause ?? new Pause();
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_notices', array( $this, 'render' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_resume' ) );
	}

	/**
	 * Prints the notice.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( Access::CAP ) || ! $this->on_notice_screen() ) {
			return;
		}
		$pause = $this->pause->get();
		if ( null === $pause || Pause::MANUAL === $pause['reason'] ) {
			return;
		}

		if ( Pause::QUOTA === $pause['reason'] ) {
			$text = null !== $pause['available']
				? sprintf(
					/* translators: %d: images available in the TagDuck quota. */
					_n(
						'TagDuck is paused: there is not enough TagDuck quota (%d image available). Resume when there is quota again.',
						'TagDuck is paused: there is not enough TagDuck quota (%d images available). Resume when there is quota again.',
						$pause['available'],
						'tagduck'
					),
					$pause['available']
				)
				: __( 'TagDuck is paused: there is no TagDuck quota left. Resume when there is quota again.', 'tagduck' );
		} elseif ( current_user_can( 'manage_options' ) && '' !== $pause['message'] ) {
			/* translators: %s: reason. */
			$text = sprintf( __( 'TagDuck is paused because of a problem: %s', 'tagduck' ), $pause['message'] );
		} else {
			$text = __( 'TagDuck is paused: ask a site administrator.', 'tagduck' );
		}

		if ( ! Access::can_control_queue() ) {
			printf( '<div class="notice notice-warning"><p>%s</p></div>', esc_html( $text ) );
			return;
		}

		printf(
			'<div class="notice notice-warning"><p>%1$s</p><form method="post" action="%2$s"><input type="hidden" name="action" value="%3$s" />%4$s<p><button type="submit" class="button button-primary">%5$s</button></p></form></div>',
			esc_html( $text ),
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr( self::ACTION ),
			wp_nonce_field( self::ACTION, '_wpnonce', true, false ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core returns escaped markup.
			esc_html__( 'Resume', 'tagduck' )
		);
	}

	/**
	 * "Resume" button handler.
	 *
	 * @return void
	 */
	public function handle_resume(): void {
		if ( ! current_user_can( Access::CAP ) || ! Access::can_control_queue() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'tagduck' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );

		( new Manager() )->resume();
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : QueuePage::url() );
		exit;
	}

	/**
	 * Media Library and TagDuck screens other than the queue page.
	 *
	 * @return bool
	 */
	private function on_notice_screen(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( null === $screen ) {
			return false;
		}
		$id = (string) $screen->id;

		return 'upload' === $id || ( false !== strpos( $id, 'tagduck' ) && 'toplevel_page_tagduck' !== $id );
	}
}
