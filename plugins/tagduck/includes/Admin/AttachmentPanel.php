<?php
/**
 * TagDuck panel on the single-image screens (grid modal "Attachment details" and "Edit Media").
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
 * PHP only prints an empty container (a field of type `html`: it has no input, so saving the
 * attachment form can never overwrite anything with it). The contents are rendered by
 * `src/components/AttachmentPanel.js` from the state this class builds for the REST route
 * `review/panel`, so both screens share one state and one action code path.
 *
 * The grid modal takes the container from `attachment_fields_to_edit`. The Edit Media page does
 * not print those fields, so it gets the same container in the Publish box.
 */
class AttachmentPanel {

	/** Longest suggestion text sent to the panel. */
	private const TRUNCATE = 160;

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
		add_filter( 'attachment_fields_to_edit', array( $this, 'add_field' ), 10, 2 );
		add_action( 'attachment_submitbox_misc_actions', array( $this, 'render_submitbox' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Adds the container to the attachment details (grid modal).
	 *
	 * @param mixed $fields Form fields.
	 * @param mixed $post   Attachment post.
	 * @return array<string,mixed>
	 */
	public function add_field( $fields, $post ): array {
		$fields = is_array( $fields ) ? $fields : array();
		if ( is_object( $post ) && isset( $post->ID ) && $this->allowed( (int) $post->ID ) ) {
			$fields['tagduck'] = array(
				'label' => __( 'TagDuck', 'tagduck' ),
				'input' => 'html',
				'html'  => self::container( (int) $post->ID ),
			);
		}

		return $fields;
	}

	/**
	 * Prints the container in the Publish box of the Edit Media page.
	 *
	 * @param mixed $post Attachment post.
	 * @return void
	 */
	public function render_submitbox( $post ): void {
		if ( ! is_object( $post ) || ! isset( $post->ID ) || ! $this->allowed( (int) $post->ID ) ) {
			return;
		}
		echo '<div class="misc-pub-section tagduck-panel-section"><strong>' . esc_html__( 'TagDuck', 'tagduck' ) . '</strong>' . self::container( (int) $post->ID ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- container() escapes.
	}

	/**
	 * Loads the script and styles on the Edit Media page (the Media Library screen loads them already).
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public function enqueue( string $hook_suffix ): void {
		if ( 'post.php' !== $hook_suffix || ! current_user_can( Access::CAP ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! is_object( $screen ) || 'attachment' !== $screen->id ) {
			return;
		}
		wp_enqueue_style( 'tagduck-admin', TAGDUCK_URL . 'assets/css/admin.css', array(), TAGDUCK_VERSION );
		Assets::enqueue( 'media', array( 'wp-components' ) );
	}

	/**
	 * The empty container (hidden until the script has taken it over, so a screen without the script shows nothing).
	 *
	 * @param int $id Attachment ID.
	 * @return string
	 */
	public static function container( int $id ): string {
		return sprintf( '<div class="tagduck-panel" data-attachment="%d" style="display:none"></div>', $id );
	}

	/**
	 * Whether the current user gets a panel for this attachment: may use TagDuck, may edit it, and it is an image.
	 *
	 * @param int $id Attachment ID.
	 * @return bool
	 */
	public function allowed( int $id ): bool {
		if ( $id < 1 || ! current_user_can( Access::CAP ) || ! current_user_can( 'edit_post', $id ) ) {
			return false;
		}
		$mime = get_post_mime_type( $id );

		return is_string( $mime ) && str_starts_with( $mime, 'image/' );
	}

	/**
	 * What the panel shows and may do for one image (caller has checked `edit_post`).
	 *
	 * @param int $id Attachment ID.
	 * @return array<string,mixed>|null Null when the attachment does not exist or is not an image.
	 */
	public function state( int $id ): ?array {
		$mime = get_post_mime_type( $id );
		if ( ! $this->store()->exists( $id ) || ! is_string( $mime ) || ! str_starts_with( $mime, 'image/' ) ) {
			return null;
		}
		$store = $this->store();
		$state = $store->state( $id );
		$error = $store->error( $id );
		$out   = array(
			'id'          => $id,
			'state'       => $state,
			'label'       => State::label( $state ),
			'added'       => metadata_exists( 'post', $id, AttachmentStore::META_IMPORT_ITEM ),
			'canDescribe' => in_array( $state, array( '', State::ERROR, State::CANCELED ), true ),
			'canAccept'   => false,
			'canRestore'  => false,
			'edited'      => false,
			'canReapply'  => false,
			'suggestion'  => '',
			'acceptedAt'  => 0,
			'acceptedOn'  => '',
			'message'     => '',
			'reviewUrl'   => add_query_arg( 'focus', $id, QueuePage::review_url() ),
			'current'     => array(
				'alt'         => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
				'description' => (string) get_post_field( 'post_content', $id ),
				'caption'     => (string) get_post_field( 'post_excerpt', $id ),
			),
		);

		if ( State::ERROR === $state ) {
			$out['message'] = null === $error ? '' : $error['message'];
		} elseif ( State::SKIPPED === $state ) {
			$reason         = null === $error ? '' : Messages::skip_reason( $error['code'] );
			$out['message'] = '' !== $reason ? $reason : ( null === $error ? '' : $error['message'] );
		} elseif ( State::SUGGESTED === $state ) {
			$draft = $store->draft( $id );
			$text  = '' !== $draft ? $draft : $this->suggestion_text( $id );

			$out['suggestion'] = self::truncate( $text );
			$out['canAccept']  = '' !== $text;
		} elseif ( State::ACCEPTED === $state ) {
			$at                = $store->accepted_at( $id );
			$out['acceptedAt'] = $at;
			$out['acceptedOn'] = $at > 0 ? (string) wp_date( 'j M', $at ) : '';
			$out['canRestore'] = null !== $store->previous( $id );
			$edit              = EditState::of( $store, $id );
			$out['edited']     = null !== $edit && $edit['edited'];
			$out['canReapply'] = $out['edited'];
		}

		return $out;
	}

	/**
	 * The AI suggestion text.
	 *
	 * @param int $id Attachment ID.
	 * @return string
	 */
	private function suggestion_text( int $id ): string {
		$suggestion = $this->store()->suggestion( $id );

		return null === $suggestion ? '' : $suggestion['description'];
	}

	/**
	 * Shortens a text (multibyte safe).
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
