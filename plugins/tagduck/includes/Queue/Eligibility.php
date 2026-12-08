<?php
/**
 * Whether an attachment can be queued (spec §4.2).
 *
 * @package TagDuck
 */

namespace TagDuck\Queue;

defined( 'ABSPATH' ) || exit;

/**
 * Pure decision on top of the attachment's type, state and file.
 */
class Eligibility {

	/**
	 * Attachment store.
	 *
	 * @var AttachmentStore
	 */
	private AttachmentStore $attachments;

	/**
	 * File selector.
	 *
	 * @var FileSelector
	 */
	private FileSelector $files;

	/**
	 * Constructor.
	 *
	 * @param AttachmentStore|null $attachments Attachment store.
	 * @param FileSelector|null    $files       File selector.
	 */
	public function __construct( ?AttachmentStore $attachments = null, ?FileSelector $files = null ) {
		$this->attachments = $attachments ?? new AttachmentStore();
		$this->files       = $files ?? new FileSelector();
	}

	/**
	 * Evaluates one attachment.
	 *
	 * @param int $id Attachment ID.
	 * @return array{eligible:bool,reason:string} `reason` is '' when eligible, else a Messages::* code.
	 */
	public function evaluate( int $id ): array {
		if ( 'attachment' !== get_post_type( $id ) ) {
			return $this->no( Messages::NOT_IMAGE );
		}
		$mime = get_post_mime_type( $id );
		if ( ! is_string( $mime ) || ! str_starts_with( $mime, 'image/' ) ) {
			return $this->no( Messages::NOT_IMAGE );
		}
		if ( ! self::can_requeue( $this->attachments->state( $id ) ) ) {
			return $this->no( Messages::ALREADY_QUEUED );
		}
		$file = $this->files->select( $id );
		if ( '' !== $file['reason'] ) {
			return $this->no( $file['reason'] );
		}

		return array(
			'eligible' => true,
			'reason'   => '',
		);
	}

	/**
	 * Whether an image in this state may be queued: not while it is queued,
	 * sending or processing. Never touched, error, skipped, canceled and
	 * suggested (not yet accepted) images can.
	 *
	 * @param string $state Current state ('' = never touched).
	 * @return bool
	 */
	public static function can_requeue( string $state ): bool {
		return ! in_array( $state, State::in_pipeline(), true );
	}

	/**
	 * Reasons that are stored on the image (state `skipped`); the others only appear in the notice.
	 *
	 * @param string $reason Messages::* code.
	 * @return bool
	 */
	public static function is_persisted_skip( string $reason ): bool {
		return in_array( $reason, array( Messages::UNSUPPORTED_FORMAT, Messages::FILE_MISSING, Messages::TOO_LARGE ), true );
	}

	/**
	 * Negative result.
	 *
	 * @param string $reason Reason code.
	 * @return array{eligible:bool,reason:string}
	 */
	private function no( string $reason ): array {
		return array(
			'eligible' => false,
			'reason'   => $reason,
		);
	}
}
