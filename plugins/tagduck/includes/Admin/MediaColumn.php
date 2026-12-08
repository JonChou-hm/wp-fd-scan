<?php
/**
 * Media Library list column "TagDuck".
 *
 * @package TagDuck
 */

namespace TagDuck\Admin;

use TagDuck\Access;
use TagDuck\Queue\AttachmentStore;
use TagDuck\Queue\EditState;
use TagDuck\Queue\Messages;
use TagDuck\Queue\State;

defined( 'ABSPATH' ) || exit;

/**
 * What TagDuck did with the image: queued / processing / suggestion ready (link to the review)
 * / accepted (with "Restore previous") / error / skipped. Accepting itself happens in the Review screen.
 */
class MediaColumn {

	public const COLUMN = 'tagduck';

	private const TRUNCATE = 80;

	/**
	 * Attachment store (lazy).
	 *
	 * @var AttachmentStore|null
	 */
	private ?AttachmentStore $store;

	/**
	 * Constructor.
	 *
	 * @param AttachmentStore|null $store Attachment store.
	 */
	public function __construct( ?AttachmentStore $store = null ) {
		$this->store = $store;
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'manage_media_columns', array( $this, 'add_column' ) );
		add_action( 'manage_media_custom_column', array( $this, 'render' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Adds the column (hidden entirely for people who may not use TagDuck).
	 *
	 * @param mixed $columns Existing columns.
	 * @return array<string,string>
	 */
	public function add_column( $columns ): array {
		$columns = is_array( $columns ) ? $columns : array();
		if ( current_user_can( Access::CAP ) ) {
			$columns[ self::COLUMN ] = __( 'TagDuck', 'tagduck' );
		}

		return $columns;
	}

	/**
	 * Loads the styles and the "Restore previous" dialog on the Media Library screen.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public function enqueue( string $hook_suffix ): void {
		if ( 'upload.php' !== $hook_suffix || ! current_user_can( Access::CAP ) ) {
			return;
		}
		wp_enqueue_style( 'tagduck-admin', TAGDUCK_URL . 'assets/css/admin.css', array(), TAGDUCK_VERSION );
		Assets::enqueue( 'media', array( 'wp-components' ) );
	}

	/**
	 * Prints the cell.
	 *
	 * @param mixed $column  Column name.
	 * @param mixed $post_id Attachment ID.
	 * @return void
	 */
	public function render( $column, $post_id ): void {
		if ( self::COLUMN !== $column ) {
			return;
		}
		echo wp_kses_post( $this->cell( (int) $post_id ) );
	}

	/**
	 * HTML of the cell (escaped).
	 *
	 * @param int $id Attachment ID.
	 * @return string
	 */
	public function cell( int $id ): string {
		$store = $this->store();
		$state = $store->state( $id );
		if ( '' === $state ) {
			return '<span aria-hidden="true">&mdash;</span><span class="screen-reader-text">' . esc_html__( 'Not processed', 'tagduck' ) . '</span>';
		}

		switch ( $state ) {
			case State::ACCEPTED:
				return $this->accepted_cell( $id );
			case State::QUEUED:
				return '<div class="tagduck-cell tagduck-cell--muted">' . esc_html( State::label( $state ) ) . '</div>';
			case State::SENDING:
				return '<div class="tagduck-cell">' . self::spinner() . esc_html__( 'Sending…', 'tagduck' ) . '</div>';
			case State::PROCESSING:
				return '<div class="tagduck-cell">' . self::spinner() . esc_html__( 'Processing…', 'tagduck' ) . '</div>';
			case State::SUGGESTED:
				return $this->suggested_cell( $id );
			case State::ERROR:
				$error = $store->error( $id );

				/* translators: %s: reason. */
				return '<div class="tagduck-cell tagduck-cell--error">' . esc_html( sprintf( __( 'Error: %s', 'tagduck' ), null === $error ? '' : $error['message'] ) ) . '</div>';
			case State::SKIPPED:
				$error  = $store->error( $id );
				$reason = null === $error ? '' : Messages::skip_reason( $error['code'] );
				$reason = '' !== $reason ? $reason : ( null === $error ? '' : $error['message'] );

				/* translators: %s: reason, e.g. "too large (over 5 MB)". */
				return '<div class="tagduck-cell tagduck-cell--muted">' . esc_html( sprintf( __( 'Skipped — %s', 'tagduck' ), $reason ) ) . '</div>';
		}

		return '<div class="tagduck-cell tagduck-cell--muted">' . esc_html( State::label( $state ) ) . '</div>';
	}

	/**
	 * "Accepted ✓ <date>" and, while the overwritten values are still known, "Restore previous".
	 *
	 * @param int $id Attachment ID.
	 * @return string
	 */
	private function accepted_cell( int $id ): string {
		$store = $this->store();
		$at    = $store->accepted_at( $id );
		$html  = '<div class="tagduck-cell">' . esc_html__( 'Accepted', 'tagduck' ) . ' <span class="tagduck-accepted-mark" aria-hidden="true">✓</span>';
		if ( $at > 0 ) {
			$html .= ' ' . esc_html( (string) wp_date( 'j M', $at ) );
		}
		$edit = EditState::of( $store, $id );
		if ( null !== $edit && $edit['edited'] ) {
			$html .= sprintf(
				' <span class="tagduck-edited" title="%1$s">· %2$s<span class="screen-reader-text"> (%1$s)</span></span>',
				/* translators: %s: the alt text TagDuck wrote. */
				esc_attr( sprintf( __( 'TagDuck wrote: “%s”', 'tagduck' ), $edit['text'] ) ),
				esc_html__( 'edited', 'tagduck' )
			);
		}
		$html .= '</div>';
		if ( null !== $edit && $edit['edited'] && current_user_can( 'edit_post', $id ) ) {
			$html .= sprintf(
				'<button type="button" class="button-link tagduck-reapply" data-attachment="%d">%s</button>',
				$id,
				esc_html__( 'Use TagDuck text', 'tagduck' )
			);
		}
		if ( null !== $store->previous( $id ) && current_user_can( 'edit_post', $id ) ) {
			$html .= sprintf(
				'<button type="button" class="button-link tagduck-restore" data-attachment="%d">%s</button>',
				$id,
				esc_html__( 'Restore previous', 'tagduck' )
			);
		}

		return $html;
	}

	/**
	 * "Suggestion ready" with a snippet and the link into the Review screen.
	 *
	 * @param int $id Attachment ID.
	 * @return string
	 */
	private function suggested_cell( int $id ): string {
		$suggestion = $this->store()->suggestion( $id );
		$html       = '<div class="tagduck-cell">' . esc_html__( 'Suggestion ready', 'tagduck' ) . '</div>';
		$link       = sprintf(
			'<a href="%1$s">%2$s</a>',
			esc_url( add_query_arg( 'focus', $id, QueuePage::review_url() ) ),
			esc_html__( 'Review', 'tagduck' )
		);
		if ( null !== $suggestion && '' !== $suggestion['description'] ) {
			return $html . sprintf(
				'<div class="tagduck-cell tagduck-cell--muted"><span class="tagduck-detail" title="%1$s">“%2$s”</span> %3$s</div>',
				esc_attr( $suggestion['description'] ),
				esc_html( self::truncate( $suggestion['description'] ) ),
				$link
			);
		}

		return $html . '<div class="tagduck-cell tagduck-cell--muted">' . $link . '</div>';
	}

	/**
	 * Spinner dot (decorative).
	 *
	 * @return string
	 */
	private static function spinner(): string {
		return '<span class="tagduck-spinner" aria-hidden="true"></span>';
	}

	/**
	 * Shortens a text to TRUNCATE characters (multibyte safe).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function truncate( string $text ): string {
		if ( mb_strlen( $text ) <= self::TRUNCATE ) {
			return $text;
		}

		return rtrim( mb_substr( $text, 0, self::TRUNCATE - 1 ) ) . '…';
	}

	/**
	 * Store.
	 *
	 * @return AttachmentStore
	 */
	private function store(): AttachmentStore {
		if ( null === $this->store ) {
			$this->store = new AttachmentStore();
		}

		return $this->store;
	}
}
