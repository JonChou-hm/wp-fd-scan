<?php
/**
 * Post meta of an attachment: the plugin's own state, never alt/caption/description.
 *
 * @package TagDuck
 */

namespace TagDuck\Queue;

use TagDuck\Keywords;

defined( 'ABSPATH' ) || exit;

/**
 * Every key starts with `_tagduck_` (removed on uninstall). Nothing in here
 * writes alt text, caption or description: that is Review::accept().
 */
class AttachmentStore {

	public const META_STATE      = '_tagduck_state';
	public const META_REQUEST    = '_tagduck_request';
	public const META_JOB        = '_tagduck_job';
	public const META_SUGGESTION = '_tagduck_suggestion';
	public const META_ERROR      = '_tagduck_error';
	public const META_UPLOADED   = '_tagduck_uploaded';
	public const META_REQUEUES   = '_tagduck_requeues';
	public const META_ACCEPTED   = '_tagduck_accepted_at';
	public const META_PREVIOUS   = '_tagduck_previous';
	public const META_DRAFT      = '_tagduck_draft';

	/** What the image held right before the LAST Accept / "Use TagDuck text": the only source for Undo. */
	public const META_UNDO = '_tagduck_undo';

	/** The user's edit of the suggested keywords (a list; an empty list = "all removed"; absent = not edited). */
	public const META_DRAFT_KEYWORDS = '_tagduck_draft_keywords';

	/** IDs of the "Image keywords" terms an Accept / Add actually added to the image (never a term it already had). */
	public const META_TERMS = '_tagduck_terms';

	/** What TagDuck wrote to the image on Accept / Add: `{ alt, description }` (`description` null = not written, not compared). */
	public const META_WRITTEN = '_tagduck_written';

	/** Id of the import photo row an attachment was made from (set right after the sideload). */
	public const META_IMPORT_ITEM = '_tagduck_import_item';

	/** The alt text TagDuck wrote when the photo was added (to tell whether it was edited later). */
	public const META_IMPORT_ORIGINAL_ALT = '_tagduck_import_original_alt';

	/** When the photo was added through TagDuck: Unix time, UTC. */
	public const META_ADDED_AT = '_tagduck_added_at';

	/** The product details (WooCommerce) that went to TagDuck with the image: shown in Review, replaced by the next Describe. */
	public const META_PRODUCT_CONTEXT = '_tagduck_product_context';

	private const MAX_DESCRIPTION = 2000;

	/**
	 * Every meta key the plugin owns.
	 *
	 * @return list<string>
	 */
	public static function meta_keys(): array {
		return array(
			self::META_STATE,
			self::META_REQUEST,
			self::META_JOB,
			self::META_SUGGESTION,
			self::META_ERROR,
			self::META_UPLOADED,
			self::META_REQUEUES,
			self::META_ACCEPTED,
			self::META_PREVIOUS,
			self::META_UNDO,
			self::META_DRAFT,
			self::META_DRAFT_KEYWORDS,
			self::META_TERMS,
			self::META_WRITTEN,
			self::META_IMPORT_ITEM,
			self::META_IMPORT_ORIGINAL_ALT,
			self::META_ADDED_AT,
			self::META_PRODUCT_CONTEXT,
		);
	}

	/**
	 * Whether the attachment exists (it may have been deleted meanwhile).
	 *
	 * @param int $id Attachment ID.
	 * @return bool
	 */
	public function exists( int $id ): bool {
		return 'attachment' === get_post_type( $id );
	}

	/**
	 * Author (user ID) of the attachment; 0 when unknown.
	 *
	 * @param int $id Attachment ID.
	 * @return int
	 */
	public function author( int $id ): int {
		return (int) get_post_field( 'post_author', $id );
	}

	/**
	 * Current state ('' when the plugin never touched the image).
	 *
	 * @param int $id Attachment ID.
	 * @return string
	 */
	public function state( int $id ): string {
		$state = get_post_meta( $id, self::META_STATE, true );

		return is_string( $state ) ? $state : '';
	}

	/**
	 * Sets the state.
	 *
	 * @param int    $id    Attachment ID.
	 * @param string $state One of State::*.
	 * @return void
	 */
	public function set_state( int $id, string $state ): void {
		update_post_meta( $id, self::META_STATE, $state );
	}

	/**
	 * Forgets the state (the image is "not described" again).
	 *
	 * @param int $id Attachment ID.
	 * @return void
	 */
	public function clear_state( int $id ): void {
		delete_post_meta( $id, self::META_STATE );
	}

	/**
	 * Request snapshot stored at queue time.
	 *
	 * @param int $id Attachment ID.
	 * @return array{context:string,keywords:list<string>,language:string}|null Language '' means "use the default".
	 */
	public function request( int $id ): ?array {
		$raw = get_post_meta( $id, self::META_REQUEST, true );
		if ( ! is_array( $raw ) ) {
			return null;
		}
		$keywords = array();
		if ( isset( $raw['keywords'] ) && is_array( $raw['keywords'] ) ) {
			foreach ( $raw['keywords'] as $keyword ) {
				if ( is_string( $keyword ) ) {
					$keywords[] = $keyword;
				}
			}
		}

		return array(
			'context'  => isset( $raw['context'] ) && is_string( $raw['context'] ) ? $raw['context'] : '',
			'keywords' => $keywords,
			'language' => isset( $raw['language'] ) && is_string( $raw['language'] ) ? $raw['language'] : '',
		);
	}

	/**
	 * Stores the request snapshot.
	 *
	 * @param int                                                         $id       Attachment ID.
	 * @param array{context:string,keywords:list<string>,language:string} $snapshot Snapshot.
	 * @return void
	 */
	public function set_request( int $id, array $snapshot ): void {
		update_post_meta(
			$id,
			self::META_REQUEST,
			wp_slash(
				array(
					'context'  => $snapshot['context'],
					'keywords' => $snapshot['keywords'],
					'language' => $snapshot['language'],
				)
			)
		);
	}

	/**
	 * Local job row the image currently belongs to (0 = none).
	 *
	 * @param int $id Attachment ID.
	 * @return int
	 */
	public function job_id( int $id ): int {
		return (int) get_post_meta( $id, self::META_JOB, true );
	}

	/**
	 * Attaches the image to a job.
	 *
	 * @param int $id     Attachment ID.
	 * @param int $job_id Local job row id.
	 * @return void
	 */
	public function set_job( int $id, int $job_id ): void {
		update_post_meta( $id, self::META_JOB, $job_id );
		delete_post_meta( $id, self::META_UPLOADED );
	}

	/**
	 * Detaches the image from its job.
	 *
	 * @param int $id Attachment ID.
	 * @return void
	 */
	public function clear_job( int $id ): void {
		delete_post_meta( $id, self::META_JOB );
		delete_post_meta( $id, self::META_UPLOADED );
	}

	/**
	 * Product details that were sent with the image (null = none were sent).
	 *
	 * @param int $id Attachment ID.
	 * @return string|null
	 */
	public function product_context( int $id ): ?string {
		$value = get_post_meta( $id, self::META_PRODUCT_CONTEXT, true );

		return is_string( $value ) && '' !== $value ? $value : null;
	}

	/**
	 * Remembers the product details that were sent with the image; null forgets them (nothing was sent this time).
	 *
	 * @param int         $id      Attachment ID.
	 * @param string|null $context Text sent to TagDuck.
	 * @return void
	 */
	public function set_product_context( int $id, ?string $context ): void {
		if ( null !== $context && '' !== $context ) {
			update_post_meta( $id, self::META_PRODUCT_CONTEXT, wp_slash( $context ) );
		} else {
			delete_post_meta( $id, self::META_PRODUCT_CONTEXT );
		}
	}

	/**
	 * Whether the file of this image reached TagDuck (current job).
	 *
	 * @param int $id Attachment ID.
	 * @return bool
	 */
	public function is_uploaded( int $id ): bool {
		return '' !== (string) get_post_meta( $id, self::META_UPLOADED, true );
	}

	/**
	 * Marks the image as uploaded (or not).
	 *
	 * @param int  $id       Attachment ID.
	 * @param bool $uploaded Flag.
	 * @return void
	 */
	public function set_uploaded( int $id, bool $uploaded ): void {
		if ( $uploaded ) {
			update_post_meta( $id, self::META_UPLOADED, '1' );
		} else {
			delete_post_meta( $id, self::META_UPLOADED );
		}
	}

	/**
	 * How often the image was sent back to the queue because TagDuck lost its job.
	 *
	 * @param int $id Attachment ID.
	 * @return int
	 */
	public function requeues( int $id ): int {
		return (int) get_post_meta( $id, self::META_REQUEUES, true );
	}

	/**
	 * Sets the requeue counter (0 deletes it).
	 *
	 * @param int $id    Attachment ID.
	 * @param int $count Counter.
	 * @return void
	 */
	public function set_requeues( int $id, int $count ): void {
		if ( $count > 0 ) {
			update_post_meta( $id, self::META_REQUEUES, $count );
		} else {
			delete_post_meta( $id, self::META_REQUEUES );
		}
	}

	/**
	 * Stored suggestion.
	 *
	 * @param int $id Attachment ID.
	 * @return array{description:string,keywords:list<string>,language:string,remoteJobId:string,generatedAt:int}|null
	 */
	public function suggestion( int $id ): ?array {
		$raw = get_post_meta( $id, self::META_SUGGESTION, true );
		if ( ! is_array( $raw ) || ! isset( $raw['description'] ) || ! is_string( $raw['description'] ) ) {
			return null;
		}

		return self::clean_suggestion( $raw );
	}

	/**
	 * Stores a suggestion (sanitised). Replaces an earlier one.
	 *
	 * @param int                 $id         Attachment ID.
	 * @param array<string,mixed> $suggestion Raw values: description, keywords, language, remoteJobId, generatedAt.
	 * @return void
	 */
	public function set_suggestion( int $id, array $suggestion ): void {
		update_post_meta( $id, self::META_SUGGESTION, wp_slash( self::clean_suggestion( $suggestion ) ) );
		// An edit belonged to the old text and keywords.
		$this->clear_draft( $id );
		$this->clear_draft_keywords( $id );
	}

	/**
	 * Removes the suggestion.
	 *
	 * @param int $id Attachment ID.
	 * @return void
	 */
	public function clear_suggestion( int $id ): void {
		delete_post_meta( $id, self::META_SUGGESTION );
	}

	/**
	 * The user's edited text for the suggestion ('' = none).
	 *
	 * @param int $id Attachment ID.
	 * @return string
	 */
	public function draft( int $id ): string {
		$raw = get_post_meta( $id, self::META_DRAFT, true );

		return is_string( $raw ) ? $raw : '';
	}

	/**
	 * Stores the edited text ('' deletes it).
	 *
	 * @param int    $id   Attachment ID.
	 * @param string $text Text (already sanitised).
	 * @return void
	 */
	public function set_draft( int $id, string $text ): void {
		if ( '' === $text ) {
			$this->clear_draft( $id );
		} else {
			update_post_meta( $id, self::META_DRAFT, wp_slash( $text ) );
		}
	}

	/**
	 * Removes the edited text.
	 *
	 * @param int $id Attachment ID.
	 * @return void
	 */
	public function clear_draft( int $id ): void {
		delete_post_meta( $id, self::META_DRAFT );
	}

	/**
	 * The user's edited keywords (null = not edited; an empty list = the user removed them all).
	 *
	 * @param int $id Attachment ID.
	 * @return list<string>|null
	 */
	public function draft_keywords( int $id ): ?array {
		$raw = get_post_meta( $id, self::META_DRAFT_KEYWORDS, true );

		return is_array( $raw ) ? Keywords::normalize( $raw ) : null;
	}

	/**
	 * Stores the edited keywords (null deletes the edit).
	 *
	 * @param int               $id       Attachment ID.
	 * @param list<string>|null $keywords Normalised keywords.
	 * @return void
	 */
	public function set_draft_keywords( int $id, ?array $keywords ): void {
		if ( null === $keywords ) {
			$this->clear_draft_keywords( $id );
		} else {
			update_post_meta( $id, self::META_DRAFT_KEYWORDS, wp_slash( $keywords ) );
		}
	}

	/**
	 * Removes the edited keywords.
	 *
	 * @param int $id Attachment ID.
	 * @return void
	 */
	public function clear_draft_keywords( int $id ): void {
		delete_post_meta( $id, self::META_DRAFT_KEYWORDS );
	}

	/**
	 * IDs of the terms Accept / Add added to this image (provenance; a term the image already had is never listed).
	 *
	 * @param int $id Attachment ID.
	 * @return list<int>
	 */
	public function tagduck_terms( int $id ): array {
		return self::clean_ids( get_post_meta( $id, self::META_TERMS, true ) );
	}

	/**
	 * Stores the provenance (an empty list deletes it).
	 *
	 * @param int   $id  Attachment ID.
	 * @param int[] $ids Term IDs.
	 * @return void
	 */
	public function set_tagduck_terms( int $id, array $ids ): void {
		if ( array() === $ids ) {
			delete_post_meta( $id, self::META_TERMS );
		} else {
			update_post_meta( $id, self::META_TERMS, array_map( 'intval', $ids ) );
		}
	}

	/**
	 * Cleans a stored list of IDs.
	 *
	 * @param mixed $raw Stored value.
	 * @return list<int>
	 */
	public static function clean_ids( $raw ): array {
		$out = array();
		foreach ( is_array( $raw ) ? $raw : array() as $value ) {
			if ( is_numeric( $value ) && (int) $value > 0 && ! in_array( (int) $value, $out, true ) ) {
				$out[] = (int) $value;
			}
		}

		return $out;
	}

	/**
	 * When the suggestion was accepted (0 = never).
	 *
	 * @param int $id Attachment ID.
	 * @return int
	 */
	public function accepted_at( int $id ): int {
		return (int) get_post_meta( $id, self::META_ACCEPTED, true );
	}

	/**
	 * Values the last accept overwrote. `alt` null = the image had no alt meta; `caption` null = not overwritten.
	 * `terms` = the exact keyword term IDs the image had before (null = keywords were not written, so Restore
	 * leaves terms alone; also every entry stored before keywords existed); `owned` = the provenance (`_tagduck_terms`) before.
	 *
	 * @param int $id Attachment ID.
	 * @return array{alt:string|null,description:string,caption:string|null,at:int,terms:list<int>|null,owned:list<int>}|null
	 */
	public function previous( int $id ): ?array {
		return self::clean_previous( get_post_meta( $id, self::META_PREVIOUS, true ) );
	}

	/**
	 * The values right before the last Accept / "Use TagDuck text" (same shape as `previous()`). Unlike `previous()`
	 * this is overwritten on every Accept, so Undo brings back a manual edit made between two TagDuck rounds.
	 * Null for images accepted before this was recorded: Undo then falls back to `previous()`.
	 *
	 * @param int $id Attachment ID.
	 * @return array{alt:string|null,description:string,caption:string|null,at:int,terms:list<int>|null,owned:list<int>}|null
	 */
	public function undo_snapshot( int $id ): ?array {
		return self::clean_previous( get_post_meta( $id, self::META_UNDO, true ) );
	}

	/**
	 * Stores the pre-Accept snapshot for Undo (overwrites the earlier one).
	 *
	 * @param int                 $id       Attachment ID.
	 * @param array<string,mixed> $snapshot Values before the write.
	 * @return void
	 */
	public function set_undo_snapshot( int $id, array $snapshot ): void {
		update_post_meta( $id, self::META_UNDO, wp_slash( $snapshot ) );
	}

	/**
	 * Cleans a stored "previous" entry.
	 *
	 * @param mixed $raw Stored value.
	 * @return array{alt:string|null,description:string,caption:string|null,at:int,terms:list<int>|null,owned:list<int>}|null
	 */
	public static function clean_previous( $raw ): ?array {
		if ( ! is_array( $raw ) || ! array_key_exists( 'description', $raw ) ) {
			return null;
		}

		return array(
			'alt'         => isset( $raw['alt'] ) && is_string( $raw['alt'] ) ? $raw['alt'] : null,
			'description' => is_string( $raw['description'] ) ? $raw['description'] : '',
			'caption'     => isset( $raw['caption'] ) && is_string( $raw['caption'] ) ? $raw['caption'] : null,
			'at'          => isset( $raw['at'] ) && is_numeric( $raw['at'] ) ? (int) $raw['at'] : 0,
			'terms'       => isset( $raw['terms'] ) && is_array( $raw['terms'] ) ? self::clean_ids( $raw['terms'] ) : null,
			'owned'       => self::clean_ids( $raw['owned'] ?? array() ),
		);
	}

	/**
	 * Stores the accepted marker together with the overwritten values (stored as given: Review::accept_one() passes
	 * the values from before TagDuck first wrote to the image when this is a repeat Accept).
	 *
	 * @param int                                                                                                         $id       Attachment ID.
	 * @param array{alt:string|null,description:string,caption:string|null,at:int,terms?:list<int>|null,owned?:list<int>} $previous Values before the write.
	 * @param int                                                                                                         $at       Accept time.
	 * @return void
	 */
	public function set_accepted( int $id, array $previous, int $at ): void {
		update_post_meta( $id, self::META_PREVIOUS, wp_slash( $previous ) );
		update_post_meta( $id, self::META_ACCEPTED, $at );
		$this->set_state( $id, State::ACCEPTED );
	}

	/**
	 * Marks an attachment created by the Import screen as described by TagDuck: state `accepted`, and no
	 * "previous" values (there was nothing to overwrite, so there is nothing to restore).
	 *
	 * @param int $id Attachment ID.
	 * @param int $at Time.
	 * @return void
	 */
	public function set_accepted_without_previous( int $id, int $at ): void {
		delete_post_meta( $id, self::META_PREVIOUS );
		delete_post_meta( $id, self::META_UNDO );
		update_post_meta( $id, self::META_ACCEPTED, $at );
		$this->set_state( $id, State::ACCEPTED );
	}

	/**
	 * Remembers the text TagDuck wrote (the edit when the person changed it in Review, which can differ from the suggestion).
	 *
	 * @param int         $id          Attachment ID.
	 * @param string      $alt         Alt text written.
	 * @param string|null $description Description written; null when only the alt text was written.
	 * @return void
	 */
	public function set_written( int $id, string $alt, ?string $description ): void {
		update_post_meta(
			$id,
			self::META_WRITTEN,
			wp_slash(
				array(
					'alt'         => $alt,
					'description' => $description,
				)
			)
		);
	}

	/**
	 * The text TagDuck wrote; null when unknown (accepted before this was recorded, or never accepted).
	 *
	 * @param int $id Attachment ID.
	 * @return array{alt:string,description:string|null}|null
	 */
	public function written( int $id ): ?array {
		$raw = get_post_meta( $id, self::META_WRITTEN, true );
		if ( ! is_array( $raw ) || ! isset( $raw['alt'] ) || ! is_string( $raw['alt'] ) ) {
			return null;
		}

		return array(
			'alt'         => $raw['alt'],
			'description' => isset( $raw['description'] ) && is_string( $raw['description'] ) ? $raw['description'] : null,
		);
	}

	/**
	 * Drops the accepted marker, the written text and the undo snapshot, and by default the overwritten values too.
	 *
	 * @param int  $id            Attachment ID.
	 * @param bool $keep_previous Keep `previous` (Undo: the text from before TagDuck first wrote stays for a later Accept + Restore).
	 * @return void
	 */
	public function clear_accepted( int $id, bool $keep_previous = false ): void {
		delete_post_meta( $id, self::META_WRITTEN );
		if ( ! $keep_previous ) {
			delete_post_meta( $id, self::META_PREVIOUS );
		}
		delete_post_meta( $id, self::META_UNDO );
		delete_post_meta( $id, self::META_ACCEPTED );
	}

	/**
	 * Sanitises a suggestion.
	 *
	 * @param array<mixed> $raw Raw values.
	 * @return array{description:string,keywords:list<string>,language:string,remoteJobId:string,generatedAt:int}
	 */
	public static function clean_suggestion( array $raw ): array {
		$keywords    = Keywords::normalize( $raw['keywords'] ?? array() );
		$description = isset( $raw['description'] ) && is_string( $raw['description'] ) ? $raw['description'] : '';

		return array(
			'description' => mb_substr( trim( sanitize_text_field( $description ) ), 0, self::MAX_DESCRIPTION ),
			'keywords'    => $keywords,
			'language'    => isset( $raw['language'] ) && is_string( $raw['language'] ) ? sanitize_text_field( $raw['language'] ) : '',
			'remoteJobId' => isset( $raw['remoteJobId'] ) && is_string( $raw['remoteJobId'] ) ? sanitize_text_field( $raw['remoteJobId'] ) : '',
			'generatedAt' => isset( $raw['generatedAt'] ) && is_numeric( $raw['generatedAt'] ) ? (int) $raw['generatedAt'] : 0,
		);
	}

	/**
	 * Last error.
	 *
	 * @param int $id Attachment ID.
	 * @return array{code:string,message:string,at:int}|null
	 */
	public function error( int $id ): ?array {
		$raw = get_post_meta( $id, self::META_ERROR, true );
		if ( ! is_array( $raw ) ) {
			return null;
		}

		return array(
			'code'    => isset( $raw['code'] ) && is_string( $raw['code'] ) ? $raw['code'] : '',
			'message' => isset( $raw['message'] ) && is_string( $raw['message'] ) ? $raw['message'] : '',
			'at'      => isset( $raw['at'] ) && is_numeric( $raw['at'] ) ? (int) $raw['at'] : 0,
		);
	}

	/**
	 * Stores an error (message sanitised).
	 *
	 * @param int    $id      Attachment ID.
	 * @param string $code    Machine code.
	 * @param string $message Readable message.
	 * @param int    $at      Time.
	 * @return void
	 */
	public function set_error( int $id, string $code, string $message, int $at ): void {
		update_post_meta(
			$id,
			self::META_ERROR,
			wp_slash(
				array(
					'code'    => sanitize_text_field( $code ),
					'message' => sanitize_text_field( $message ),
					'at'      => $at,
				)
			)
		);
	}

	/**
	 * Removes the error.
	 *
	 * @param int $id Attachment ID.
	 * @return void
	 */
	public function clear_error( int $id ): void {
		delete_post_meta( $id, self::META_ERROR );
	}

	/**
	 * Attachments in any of the states, oldest first.
	 *
	 * @param string[] $states States.
	 * @param int      $limit  Maximum number of IDs.
	 * @param int|null $author Only attachments of this author (null = everyone's).
	 * @return list<int>
	 */
	public function ids_in_states( array $states, int $limit, ?int $author = null ): array {
		$args = array(
			'post_type'              => 'attachment',
			'post_status'            => 'any',
			'fields'                 => 'ids',
			'posts_per_page'         => $limit,
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Looking up images by plugin state is the purpose of this class.
				array(
					'key'     => self::META_STATE,
					'value'   => $states,
					'compare' => 'IN',
				),
			),
		);
		if ( null !== $author ) {
			$args['author'] = $author;
		}
		$ids = get_posts( $args );

		return array_values( array_map( 'intval', $ids ) );
	}

	/**
	 * Attachments that belong to a job.
	 *
	 * @param int      $job_id Local job row id.
	 * @param string[] $states Only these states (empty = any).
	 * @return list<int>
	 */
	public function ids_for_job( int $job_id, array $states = array() ): array {
		$ids = get_posts(
			array(
				'post_type'              => 'attachment',
				'post_status'            => 'any',
				'fields'                 => 'ids',
				'posts_per_page'         => -1,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'meta_key'               => self::META_JOB, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Looking up images by job is the purpose of this class.
				'meta_value'             => (string) $job_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Same.
			)
		);
		$out = array();
		foreach ( $ids as $id ) {
			$id = (int) $id;
			if ( array() === $states || in_array( $this->state( $id ), $states, true ) ) {
				$out[] = $id;
			}
		}

		return $out;
	}

	/**
	 * Number of images per state. Attachments in the trash are not counted (the queue never touches them).
	 *
	 * @param int|null $author Count only attachments of this author (null = everyone's).
	 * @return array<string,int> state => count (every known state present).
	 */
	public function counts( ?int $author = null ): array {
		global $wpdb;

		$counts = array_fill_keys( State::all(), 0 );
		$mine   = null === $author ? '' : ' AND p.post_author = %d';
		$args   = null === $author ? array( self::META_STATE ) : array( self::META_STATE, $author );
		$rows   = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Aggregate over the plugin's own meta key.
			$wpdb->prepare(
				"SELECT pm.meta_value AS state, COUNT(*) AS total FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND p.post_type = 'attachment' AND p.post_status <> 'trash'{$mine} GROUP BY pm.meta_value", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- Core table names; the optional condition is a fixed fragment.
				...$args
			),
			ARRAY_A
		);
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( is_array( $row ) && isset( $row['state'], $counts[ $row['state'] ] ) ) {
				$counts[ $row['state'] ] = (int) ( $row['total'] ?? 0 );
			}
		}

		return $counts;
	}

	/**
	 * Deletes every plugin meta key from every post of the current site (uninstall).
	 * Alt text, caption and description are never touched.
	 *
	 * @return void
	 */
	public static function delete_all(): void {
		foreach ( self::meta_keys() as $key ) {
			delete_post_meta_by_key( $key );
		}
	}
}
