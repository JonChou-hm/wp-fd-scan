<?php
/**
 * The review step: edit, accept, undo, restore, remove, retry and describe again.
 *
 * @package TagDuck
 */

namespace TagDuck\Queue;

use TagDuck\KeywordTerms;
use TagDuck\Keywords;

defined( 'ABSPATH' ) || exit;

/**
 * Nothing is written to alt text, description or caption except by accept().
 * Every per-image operation checks that the image exists, that the current user
 * may `edit_post` it and that it is in a state the operation accepts; images
 * that fail a check are reported with a reason, never dropped silently. The
 * route layer checks the plugin capability before calling in here.
 */
class Review {

	/** Most IDs one request may carry. */
	public const MAX_IDS = 100;

	/** Longest edited text. */
	public const MAX_TEXT = 2000;

	/** Most keywords a draft request may carry (before normalisation, which keeps at most Keywords::MAX_COUNT). */
	public const MAX_DRAFT_KEYWORDS = 200;

	public const NOT_FOUND     = 'not_found';
	public const NO_PERMISSION = 'no_permission';
	public const WRONG_STATE   = 'wrong_state';
	public const EMPTY_TEXT    = 'empty_text';
	public const WRITE_FAILED  = 'write_failed';
	public const NO_PREVIOUS   = 'no_previous';
	public const NOT_RETRYABLE = 'not_retryable';

	public const NOTHING_TO_REAPPLY = 'nothing_to_reapply';

	/** Image error codes that may be retried from the Review screen (the others: describe again). */
	public const RETRYABLE = array( 'moderation_rejected', 'stalled' );

	private const META_ALT = '_wp_attachment_image_alt';

	/**
	 * Attachment store.
	 *
	 * @var AttachmentStore
	 */
	private AttachmentStore $attachments;

	/**
	 * Manager (queues images).
	 *
	 * @var Manager|null
	 */
	private ?Manager $manager;

	/**
	 * Clock.
	 *
	 * @var \Closure
	 */
	private \Closure $now;

	/**
	 * Image keyword terms.
	 *
	 * @var KeywordTerms
	 */
	private KeywordTerms $terms;

	/**
	 * Constructor.
	 *
	 * @param AttachmentStore|null $attachments Attachment store.
	 * @param Manager|null         $manager     Queue manager (built lazily).
	 * @param \Closure|null        $now         Clock returning a Unix time.
	 * @param KeywordTerms|null    $terms       Image keyword terms.
	 */
	public function __construct( ?AttachmentStore $attachments = null, ?Manager $manager = null, ?\Closure $now = null, ?KeywordTerms $terms = null ) {
		$this->attachments = $attachments ?? new AttachmentStore();
		$this->manager     = $manager;
		$this->now         = $now ?? static fn(): int => time();
		$this->terms       = $terms ?? new KeywordTerms();
	}

	/**
	 * Accepts suggestions: writes alt + description (+ caption, + image keywords when asked) and keeps the overwritten values.
	 *
	 * Keywords: the image's TagDuck-written terms of an earlier accept are replaced, every other term it has
	 * stays; the exact term set from before goes into the "previous" entry so Undo / Restore bring it back (Undo from the snapshot of the last Accept).
	 *
	 * @param int[] $ids            Attachment IDs.
	 * @param bool  $write_caption  Whether the caption is written too (the setting).
	 * @param bool  $write_keywords Whether the image keywords are written as terms (the setting).
	 * @return array{done:list<int>,rejected:array<int,string>}
	 */
	public function accept( array $ids, bool $write_caption, bool $write_keywords = false ): array {
		// A bulk accept touches many terms: count them once at the end, not after every image.
		$was_deferred = $write_keywords ? wp_defer_term_counting() : false;
		if ( $write_keywords ) {
			wp_defer_term_counting( true );
		}
		try {
			return $this->each(
				$ids,
				array( State::SUGGESTED ),
				function ( int $id ) use ( $write_caption, $write_keywords ): string {
					return $this->accept_one( $id, $write_caption, $write_keywords );
				}
			);
		} finally {
			if ( $write_keywords ) {
				wp_defer_term_counting( (bool) $was_deferred );
			}
		}
	}

	/**
	 * Accepts one image.
	 *
	 * @param int  $id             Attachment ID.
	 * @param bool $write_caption  Caption too.
	 * @param bool $write_keywords Keywords too.
	 * @return string Rejection reason ('' = done).
	 */
	private function accept_one( int $id, bool $write_caption, bool $write_keywords ): string {
		$text = $this->final_text( $id );
		if ( '' === $text ) {
			return self::EMPTY_TEXT;
		}
		$now      = ( $this->now )();
		$previous = array(
			'alt'         => metadata_exists( 'post', $id, self::META_ALT ) ? (string) get_post_meta( $id, self::META_ALT, true ) : null,
			'description' => (string) get_post_field( 'post_content', $id ),
			'caption'     => $write_caption ? (string) get_post_field( 'post_excerpt', $id ) : null,
			'at'          => $now,
		);
		$owned    = array();
		$current  = array();
		if ( $write_keywords ) {
			$current           = $this->terms->ids( $id );
			$owned             = $this->attachments->tagduck_terms( $id );
			$previous['terms'] = $current;
			$previous['owned'] = $owned;
		}

		update_post_meta( $id, self::META_ALT, wp_slash( $text ) );
		$data = array(
			'ID'           => $id,
			'post_content' => $text,
		);
		if ( $write_caption ) {
			$data['post_excerpt'] = $text;
		}
		if ( ! $this->write_post( $data ) ) {
			$this->write_alt( $id, $previous['alt'] );
			return self::WRITE_FAILED;
		}
		if ( $write_keywords && ! $this->write_keywords( $id, $this->final_keywords( $id ), $current, $owned ) ) {
			$this->revert_fields( $id, $previous );
			return self::WRITE_FAILED;
		}
		// Undo goes back to exactly this moment, so a manual edit made between two TagDuck rounds survives it.
		$this->attachments->set_undo_snapshot( $id, $previous );
		// The values from before TagDuck first wrote to this image stay the "previous" ones across later Describe again
		// + Accept rounds; only what an earlier round did not record (caption, keywords) is taken from this one.
		$this->attachments->set_accepted( $id, self::keep_first_previous( $previous, $this->attachments->previous( $id ) ), $now );
		// What the database holds, not what was sent: for people without `unfiltered_html` WordPress filters the
		// description ("&" becomes "&amp;"), and the "edited" check compares with the stored value.
		$this->attachments->set_written( $id, $text, (string) get_post_field( 'post_content', $id ) );

		return '';
	}

	/**
	 * Which "previous" entry to store after an Accept. When the image already has one (it was accepted before, then
	 * described again), that entry holds the person's own text from before TagDuck first wrote to the image, and it
	 * wins: this Accept's `$fresh` values are TagDuck's own earlier text, which must not replace it. Fields the earlier
	 * entry did not record (caption or keywords that were off then, so the image still carries the person's values)
	 * are taken from `$fresh`.
	 *
	 * That entry serves Restore previous only; Undo uses the separate undo snapshot taken right before this Accept.
	 *
	 * @param array<string,mixed>      $fresh Values just read from the image.
	 * @param array<string,mixed>|null $first Entry stored by an earlier Accept, if any.
	 * @return array<string,mixed>
	 */
	private static function keep_first_previous( array $fresh, ?array $first ): array {
		if ( null === $first ) {
			return $fresh;
		}
		$keep = array(
			'alt'         => $first['alt'],
			'description' => $first['description'],
			'caption'     => null !== $first['caption'] ? $first['caption'] : $fresh['caption'],
			'at'          => $first['at'],
		);
		if ( null !== $first['terms'] ) {
			$keep['terms'] = $first['terms'];
			$keep['owned'] = $first['owned'];
		} elseif ( array_key_exists( 'terms', $fresh ) ) {
			$keep['terms'] = $fresh['terms'];
			$keep['owned'] = $fresh['owned'];
		}

		return $keep;
	}

	/**
	 * "Use TagDuck text": puts the alt text and description TagDuck wrote back over the person's later edits.
	 * Needs no quota and no API call. The overwritten values of the first Accept (`previous`) stay as they are, so
	 * Restore previous still goes back to the text from before TagDuck; caption and keywords are not touched.
	 * Like an Accept it records what the image held right before (alt text and description) for Undo.
	 *
	 * @param int[] $ids Attachment IDs.
	 * @return array{done:list<int>,rejected:array<int,string>}
	 */
	public function reapply( array $ids ): array {
		return $this->each(
			$ids,
			array( State::ACCEPTED ),
			function ( int $id ): string {
				$written = $this->attachments->written( $id );
				if ( null === $written ) {
					return self::NOTHING_TO_REAPPLY;
				}
				$field    = $written['alt'];
				$snapshot = array(
					'alt'         => metadata_exists( 'post', $id, self::META_ALT ) ? (string) get_post_meta( $id, self::META_ALT, true ) : null,
					'description' => (string) get_post_field( 'post_content', $id ),
					'caption'     => null,
					'at'          => ( $this->now )(),
				);
				if ( null !== $written['description'] && ! $this->write_post(
					array(
						'ID'           => $id,
						'post_content' => $written['description'],
					)
				) ) {
					return self::WRITE_FAILED;
				}
				$this->write_alt( $id, $field );
				$this->attachments->set_undo_snapshot( $id, $snapshot );

				return '';
			}
		);
	}

	/**
	 * Writes the keyword terms: the terms TagDuck added earlier go, the new ones come, everything else stays.
	 * Provenance (`_tagduck_terms`) becomes the terms this write really added: a keyword the image already had
	 * as a manual term is never TagDuck's, so a later Accept never removes it.
	 *
	 * @param int      $id      Attachment ID.
	 * @param string[] $names   Keywords to write.
	 * @param int[]    $current Term IDs the image has now.
	 * @param int[]    $owned   Term IDs TagDuck added before.
	 * @return bool
	 */
	private function write_keywords( int $id, array $names, array $current, array $owned ): bool {
		$keep = array_values( array_diff( $current, $owned ) );
		$new  = $this->terms->resolve_all( $names );
		if ( null === $new ) {
			// A keyword could not get a term: write nothing rather than a set with a keyword missing.
			return false;
		}
		$final = array_values( array_unique( array_merge( $keep, $new ) ) );
		if ( ! $this->terms->set( $id, $final ) ) {
			$this->terms->set( $id, $current );

			return false;
		}
		$this->attachments->set_tagduck_terms( $id, array_values( array_diff( $new, $keep ) ) );

		return true;
	}

	/**
	 * Undo right after an accept: puts back the values from right before the last Accept / "Use TagDuck text" (the
	 * undo snapshot; entries from before it existed fall back to `previous`); the suggestion and the edit stay and
	 * the image returns to the review list. Undo is one step: it consumes the snapshot, so a second Undo is refused
	 * because the image is no longer accepted. `previous` (the text from before TagDuck first wrote) is kept: it only
	 * serves Restore previous, which is offered for accepted images only, and a later Accept keeps it
	 * (keep_first_previous). An image with neither `previous` nor a suggestion (imported) has nothing to go back to.
	 *
	 * @param int[] $ids Attachment IDs.
	 * @return array{done:list<int>,rejected:array<int,string>}
	 */
	public function undo( array $ids ): array {
		return $this->each(
			$ids,
			array( State::ACCEPTED ),
			function ( int $id ): string {
				if ( null === $this->attachments->previous( $id ) && null === $this->attachments->suggestion( $id ) ) {
					return self::NO_PREVIOUS;
				}
				$reason = $this->revert( $id, $this->attachments->undo_snapshot( $id ) ?? $this->attachments->previous( $id ) );
				if ( '' !== $reason ) {
					return $reason;
				}
				$this->attachments->clear_accepted( $id, true );
				$this->attachments->set_state( $id, State::SUGGESTED );

				return '';
			}
		);
	}

	/**
	 * Restore previous (later, from the Media column): puts the overwritten values back and forgets the suggestion; the image is "not described" again.
	 *
	 * @param int[] $ids Attachment IDs.
	 * @return array{done:list<int>,rejected:array<int,string>}
	 */
	public function restore( array $ids ): array {
		return $this->each(
			$ids,
			array( State::ACCEPTED ),
			function ( int $id ): string {
				$reason = $this->revert( $id, $this->attachments->previous( $id ) );
				if ( '' !== $reason ) {
					return $reason;
				}
				$this->forget( $id );

				return '';
			}
		);
	}

	/**
	 * Remove: discards the suggestion (or the error); the image is "not described" again. The quota is already spent.
	 *
	 * @param int[] $ids Attachment IDs.
	 * @return array{done:list<int>,rejected:array<int,string>}
	 */
	public function remove( array $ids ): array {
		return $this->each(
			$ids,
			array( State::SUGGESTED, State::ERROR, State::SKIPPED, State::CANCELED ),
			function ( int $id ): string {
				$this->forget( $id );

				return '';
			}
		);
	}

	/**
	 * Retry: re-queues images that failed for a retryable reason, with their original request.
	 *
	 * @param int[] $ids Attachment IDs.
	 * @return array{done:list<int>,rejected:array<int,string>}
	 */
	public function retry( array $ids ): array {
		return $this->each(
			$ids,
			array( State::ERROR, State::SKIPPED, State::CANCELED ),
			function ( int $id ): string {
				$error = $this->attachments->error( $id );
				if ( State::ERROR !== $this->attachments->state( $id ) || null === $error || ! in_array( $error['code'], self::RETRYABLE, true ) ) {
					return self::NOT_RETRYABLE;
				}
				$result = $this->manager()->enqueue( array( $id ), $this->attachments->request( $id ) );
				if ( $result['queued'] < 1 ) {
					$reasons = array_keys( $result['skipped'] );

					return isset( $reasons[0] ) ? (string) $reasons[0] : self::WRONG_STATE;
				}

				return '';
			}
		);
	}

	/**
	 * Describe again: queues the images with a request chosen for this batch.
	 *
	 * @param int[]                                                       $ids      Attachment IDs.
	 * @param array{context:string,keywords:list<string>,language:string} $snapshot Normalised request.
	 * @return array{queued:int,skipped:array<string,int>,replaced:int}
	 */
	public function describe( array $ids, array $snapshot ): array {
		return $this->manager()->enqueue( $ids, $snapshot );
	}

	/**
	 * Saves the user's edit of a suggestion (equal to the AI text or empty = no edit); optionally the edited keywords too.
	 *
	 * @param int               $id       Attachment ID.
	 * @param string            $text     New text.
	 * @param array<mixed>|null $keywords New keyword list (null = keywords unchanged; equal to the suggested ones = no edit).
	 * @return array{ok:bool,reason:string,edited:bool,text:string,keywords:list<string>,keywordsEdited:bool}
	 */
	public function save_draft( int $id, string $text, ?array $keywords = null ): array {
		$reason = $this->guard( $id, array( State::SUGGESTED ) );
		if ( '' !== $reason ) {
			return array(
				'ok'             => false,
				'reason'         => $reason,
				'edited'         => false,
				'text'           => '',
				'keywords'       => array(),
				'keywordsEdited' => false,
			);
		}
		$text       = mb_substr( trim( sanitize_text_field( $text ) ), 0, self::MAX_TEXT );
		$suggestion = $this->attachments->suggestion( $id );
		$edited     = '' !== $text && ( null === $suggestion || $text !== $suggestion['description'] );
		$this->attachments->set_draft( $id, $edited ? $text : '' );
		if ( null !== $keywords ) {
			$list      = Keywords::normalize( $keywords );
			$suggested = null === $suggestion ? array() : $suggestion['keywords'];
			$this->attachments->set_draft_keywords( $id, $suggested === $list ? null : $list );
		}

		return array(
			'ok'             => true,
			'reason'         => '',
			'edited'         => $edited,
			'text'           => $this->final_text( $id ),
			'keywords'       => $this->final_keywords( $id ),
			'keywordsEdited' => null !== $this->attachments->draft_keywords( $id ),
		);
	}

	/**
	 * What "Restore previous" would change: the values now on the image next to the ones TagDuck overwrote.
	 *
	 * `keywords`: the image keywords now / before (null = not recorded: the entry is older than keywords or keywords were not written, so Restore leaves them alone).
	 *
	 * @param int $id Attachment ID.
	 * @return array{reason:string,file:string,accepted_at:int,current:array{alt:string,description:string,caption:string,keywords:list<string>},previous:array{alt:string|null,description:string,caption:string|null,keywords:list<string>|null}}
	 */
	public function restore_preview( int $id ): array {
		$empty    = array(
			'reason'      => '',
			'file'        => '',
			'accepted_at' => 0,
			'current'     => array(
				'alt'         => '',
				'description' => '',
				'caption'     => '',
				'keywords'    => array(),
			),
			'previous'    => array(
				'alt'         => null,
				'description' => '',
				'caption'     => null,
				'keywords'    => null,
			),
		);
		$reason   = $this->guard( $id, array( State::ACCEPTED ) );
		$previous = '' === $reason ? $this->attachments->previous( $id ) : null;
		if ( '' !== $reason || null === $previous ) {
			$empty['reason'] = '' !== $reason ? $reason : self::NO_PREVIOUS;

			return $empty;
		}
		$file = get_attached_file( $id );

		return array(
			'reason'      => '',
			'file'        => is_string( $file ) ? wp_basename( $file ) : '',
			'accepted_at' => $this->attachments->accepted_at( $id ),
			'current'     => array(
				'alt'         => (string) get_post_meta( $id, self::META_ALT, true ),
				'description' => (string) get_post_field( 'post_content', $id ),
				'caption'     => (string) get_post_field( 'post_excerpt', $id ),
				'keywords'    => $this->terms->names( $id ),
			),
			'previous'    => array(
				'alt'         => $previous['alt'],
				'description' => $previous['description'],
				'caption'     => $previous['caption'],
				'keywords'    => null === $previous['terms'] ? null : $this->terms->names_for_ids( $previous['terms'] ),
			),
		);
	}

	/**
	 * What "Use TagDuck text" would change: the alt text and description now on the image next to the ones TagDuck wrote
	 * (`description` null = TagDuck wrote only the alt text, so the description is not touched).
	 *
	 * @param int $id Attachment ID.
	 * @return array{reason:string,file:string,current:array{alt:string,description:string},tagduck:array{alt:string,description:string|null}}
	 */
	public function reapply_preview( int $id ): array {
		$reason  = $this->guard( $id, array( State::ACCEPTED ) );
		$written = '' === $reason ? $this->attachments->written( $id ) : null;
		if ( null === $written ) {
			return array(
				'reason'  => '' === $reason ? self::NOTHING_TO_REAPPLY : $reason,
				'file'    => '',
				'current' => array(
					'alt'         => '',
					'description' => '',
				),
				'tagduck' => array(
					'alt'         => '',
					'description' => null,
				),
			);
		}
		$file = get_attached_file( $id );

		return array(
			'reason'  => '',
			'file'    => is_string( $file ) ? wp_basename( $file ) : '',
			'current' => array(
				'alt'         => (string) get_post_meta( $id, self::META_ALT, true ),
				'description' => (string) get_post_field( 'post_content', $id ),
			),
			'tagduck' => $written,
		);
	}

	/**
	 * Text that would be written: the edit when there is one, else the AI text.
	 *
	 * @param int $id Attachment ID.
	 * @return string
	 */
	public function final_text( int $id ): string {
		$draft = $this->attachments->draft( $id );
		if ( '' !== $draft ) {
			return $draft;
		}
		$suggestion = $this->attachments->suggestion( $id );

		return null === $suggestion ? '' : $suggestion['description'];
	}

	/**
	 * Keywords that would be written: the edit when there is one, else the suggested ones.
	 *
	 * @param int $id Attachment ID.
	 * @return list<string>
	 */
	public function final_keywords( int $id ): array {
		$draft = $this->attachments->draft_keywords( $id );
		if ( null !== $draft ) {
			return $draft;
		}
		$suggestion = $this->attachments->suggestion( $id );

		return null === $suggestion ? array() : $suggestion['keywords'];
	}

	/**
	 * Puts the given values back.
	 *
	 * @param int                      $id       Attachment ID.
	 * @param array<string,mixed>|null $previous Values to restore (null = none recorded).
	 * @return string Rejection reason ('' = done).
	 */
	private function revert( int $id, ?array $previous ): string {
		if ( null === $previous ) {
			return self::NO_PREVIOUS;
		}
		// Terms first: if they cannot be put back nothing has changed. If the text fields then fail, the terms and
		// the provenance go back to what they were before this call, so a failed revert changes nothing at all.
		// Entries from before keywords existed (terms null) leave the terms alone. A keyword added by hand after
		// the accept is overwritten here: the Restore dialog shows the keywords now and before.
		$now_terms = array();
		$now_owned = array();
		$touched   = null !== $previous['terms'];
		if ( $touched ) {
			$now_terms = $this->terms->ids( $id );
			$now_owned = $this->attachments->tagduck_terms( $id );
			if ( ! $this->terms->set( $id, $previous['terms'] ) ) {
				return self::WRITE_FAILED;
			}
			$this->attachments->set_tagduck_terms( $id, $previous['owned'] );
		}
		if ( $this->revert_fields( $id, $previous ) ) {
			return '';
		}
		if ( $touched ) {
			$this->terms->set( $id, $now_terms );
			$this->attachments->set_tagduck_terms( $id, $now_owned );
		}

		return self::WRITE_FAILED;
	}

	/**
	 * Puts alt, description and caption back.
	 *
	 * @param int                                                                                      $id       Attachment ID.
	 * @param array{alt:string|null,description:string,caption:string|null,at:int}|array<string,mixed> $previous Overwritten values.
	 * @return bool
	 */
	private function revert_fields( int $id, array $previous ): bool {
		$data = array(
			'ID'           => $id,
			'post_content' => $previous['description'],
		);
		if ( null !== $previous['caption'] ) {
			$data['post_excerpt'] = $previous['caption'];
		}
		// The user's earlier text must come back exactly as it was, whatever their role's HTML filtering.
		kses_remove_filters();
		try {
			$written = $this->write_post( $data );
		} finally {
			kses_init_filters();
		}
		if ( ! $written ) {
			return false;
		}
		$this->write_alt( $id, $previous['alt'] );

		return true;
	}

	/**
	 * Back to "not described": suggestion, edit, error, job and accepted marker are gone.
	 *
	 * @param int $id Attachment ID.
	 * @return void
	 */
	private function forget( int $id ): void {
		$this->attachments->clear_suggestion( $id );
		$this->attachments->clear_draft( $id );
		$this->attachments->clear_draft_keywords( $id );
		$this->attachments->clear_error( $id );
		$this->attachments->clear_job( $id );
		$this->attachments->clear_accepted( $id );
		$this->attachments->clear_state( $id );
		$this->attachments->set_product_context( $id, null );
	}

	/**
	 * Sets (or, for null, deletes) the alt text.
	 *
	 * @param int         $id  Attachment ID.
	 * @param string|null $alt Alt text; null = the image had none.
	 * @return void
	 */
	private function write_alt( int $id, ?string $alt ): void {
		if ( null === $alt ) {
			delete_post_meta( $id, self::META_ALT );
		} else {
			update_post_meta( $id, self::META_ALT, wp_slash( $alt ) );
		}
	}

	/**
	 * Updates post fields.
	 *
	 * @param array<string,mixed> $data Fields including ID.
	 * @return bool
	 */
	private function write_post( array $data ): bool {
		$result = wp_update_post( wp_slash( $data ), true );

		return ! is_wp_error( $result );
	}

	/**
	 * Runs an operation over the IDs.
	 *
	 * @param int[]    $ids      Attachment IDs.
	 * @param string[] $states   States the operation accepts.
	 * @param callable $callback Receives the ID, returns a rejection reason ('' = done).
	 * @return array{done:list<int>,rejected:array<int,string>}
	 */
	private function each( array $ids, array $states, callable $callback ): array {
		$done     = array();
		$rejected = array();
		foreach ( array_values( array_unique( array_map( 'intval', $ids ) ) ) as $id ) {
			$reason = $id < 1 ? self::NOT_FOUND : $this->guard( $id, $states );
			if ( '' === $reason ) {
				$reason = (string) $callback( $id );
			}
			if ( '' === $reason ) {
				$done[] = $id;
			} else {
				$rejected[ $id ] = $reason;
			}
		}

		return array(
			'done'     => $done,
			'rejected' => $rejected,
		);
	}

	/**
	 * Existence, permission and state check.
	 *
	 * @param int      $id     Attachment ID.
	 * @param string[] $states Allowed states.
	 * @return string Rejection reason ('' = fine).
	 */
	private function guard( int $id, array $states ): string {
		if ( ! $this->attachments->exists( $id ) ) {
			return self::NOT_FOUND;
		}
		if ( ! current_user_can( 'edit_post', $id ) ) {
			return self::NO_PERMISSION;
		}
		if ( ! in_array( $this->attachments->state( $id ), $states, true ) ) {
			return self::WRONG_STATE;
		}

		return '';
	}

	/**
	 * Manager.
	 *
	 * @return Manager
	 */
	private function manager(): Manager {
		if ( null === $this->manager ) {
			$this->manager = new Manager();
		}

		return $this->manager;
	}
}
