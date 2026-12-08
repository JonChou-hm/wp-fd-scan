<?php
/**
 * REST routes of the Review screen.
 *
 * @package TagDuck
 */

namespace TagDuck\Rest;

use TagDuck\Access;
use TagDuck\Admin\AttachmentPanel;
use TagDuck\Admin\ImportPage;
use TagDuck\Admin\SettingsPage;
use TagDuck\Admin\UploadNudges;
use TagDuck\Db\JobRepository;
use TagDuck\Languages;
use TagDuck\Links;
use TagDuck\Library\Batch;
use TagDuck\Library\Filter;
use TagDuck\Library\LibraryQuery;
use TagDuck\Limits;
use TagDuck\Queue\Gates;
use TagDuck\Queue\Manager;
use TagDuck\Queue\Messages;
use TagDuck\Queue\Review;
use TagDuck\Queue\ReviewList;
use TagDuck\Queue\StartSelection;
use TagDuck\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Routes `tagduck/v1/review/...`. Cookie auth + the standard REST nonce. Every route needs
 * Access::CAP; per image the operations also need `edit_post` (checked by Review, rejected
 * IDs are reported back with a reason). Responses never contain the API key and never the
 * suggested keywords.
 */
class ReviewController {

	/**
	 * Review operations (built lazily).
	 *
	 * @var Review|null
	 */
	private ?Review $review;

	/**
	 * Review list (built lazily).
	 *
	 * @var ReviewList|null
	 */
	private ?ReviewList $list;

	/**
	 * Queue manager (built lazily).
	 *
	 * @var Manager|null
	 */
	private ?Manager $manager;

	/**
	 * Gates (built lazily).
	 *
	 * @var Gates|null
	 */
	private ?Gates $gates;

	/**
	 * Resolver of "select all matching" batches (built lazily).
	 *
	 * @var Batch|null
	 */
	private ?Batch $batch;

	/**
	 * Single-image panel (built lazily).
	 *
	 * @var AttachmentPanel|null
	 */
	private ?AttachmentPanel $panel;

	/**
	 * Constructor.
	 *
	 * @param Review|null          $review      Review operations.
	 * @param ReviewList|null      $review_list Review list.
	 * @param Manager|null         $manager     Queue manager.
	 * @param Gates|null           $gates       Global gates.
	 * @param Batch|null           $batch       Library batch resolver.
	 * @param AttachmentPanel|null $panel Single-image panel.
	 */
	public function __construct( ?Review $review = null, ?ReviewList $review_list = null, ?Manager $manager = null, ?Gates $gates = null, ?Batch $batch = null, ?AttachmentPanel $panel = null ) {
		$this->panel   = $panel;
		$this->batch   = $batch;
		$this->review  = $review;
		$this->list    = $review_list;
		$this->manager = $manager;
		$this->gates   = $gates;
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Registers routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$routes = array(
			''                => array( \WP_REST_Server::READABLE, 'items' ),
			'summary'         => array( \WP_REST_Server::READABLE, 'summary' ),
			'start'           => array( \WP_REST_Server::READABLE, 'start' ),
			'previous'        => array( \WP_REST_Server::READABLE, 'previous' ),
			'reapply-preview' => array( \WP_REST_Server::READABLE, 'reapply_preview' ),
			'panel'           => array( \WP_REST_Server::READABLE, 'panel' ),
			'draft'           => array( \WP_REST_Server::CREATABLE, 'draft' ),
			'accept'          => array( \WP_REST_Server::CREATABLE, 'accept' ),
			'undo'            => array( \WP_REST_Server::CREATABLE, 'undo' ),
			'restore'         => array( \WP_REST_Server::CREATABLE, 'restore' ),
			'reapply'         => array( \WP_REST_Server::CREATABLE, 'reapply' ),
			'remove'          => array( \WP_REST_Server::CREATABLE, 'remove' ),
			'retry'           => array( \WP_REST_Server::CREATABLE, 'retry' ),
			'describe'        => array( \WP_REST_Server::CREATABLE, 'describe' ),
		);
		foreach ( $routes as $route => $config ) {
			register_rest_route(
				'tagduck/v1',
				'/review' . ( '' === $route ? '' : '/' . $route ),
				array(
					'methods'             => $config[0],
					'callback'            => array( $this, $config[1] ),
					'permission_callback' => array( $this, 'can_use' ),
				)
			);
		}
	}

	/**
	 * Permission check.
	 *
	 * @return bool
	 */
	public function can_use(): bool {
		return current_user_can( Access::CAP );
	}

	/**
	 * One page of rows plus the tab counts.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function items( $request ) {
		$tab = $this->string_param( $request, 'tab', ReviewList::TAB_READY );
		if ( ! ReviewList::is_tab( $tab ) ) {
			return $this->invalid( 'tab' );
		}
		$per_page = (int) $request->get_param( 'per_page' );
		if ( 0 === $per_page ) {
			$per_page = ReviewList::PER_PAGE[0];
		}
		if ( ! in_array( $per_page, ReviewList::PER_PAGE, true ) ) {
			return $this->invalid( 'per_page' );
		}
		$page   = max( 1, (int) $request->get_param( 'page' ) );
		$search = mb_substr( trim( sanitize_text_field( $this->string_param( $request, 'search', '' ) ) ), 0, 100 );
		$alt    = filter_var( $request->get_param( 'has_alt' ), FILTER_VALIDATE_BOOLEAN );
		$focus  = (int) $request->get_param( 'focus' );
		if ( $focus > 0 ) {
			// Deep link from the Media Library: open the page that holds the image.
			$page = $this->list()->page_of( $focus, $tab, $alt, $search, $per_page );
		}

		$list = $this->list()->page( $tab, $alt, $search, $page, $per_page );

		return rest_ensure_response( $list + array( 'counts' => $this->list()->tab_counts() ) );
	}

	/**
	 * Connection, quota, queue and the defaults of the Start modal.
	 *
	 * @return \WP_REST_Response
	 */
	public function summary(): \WP_REST_Response {
		$is_admin = current_user_can( 'manage_options' );
		$settings = Settings::get();
		$status   = $this->manager()->status( $is_admin );

		return rest_ensure_response(
			array(
				'connected'       => Gates::NOT_CONNECTED !== $this->gates()->closed_reason(),
				'queue'           => $status,
				'counts'          => $this->list()->tab_counts(),
				'writeCaption'    => $settings['write_caption'],
				'writeKeywords'   => $settings['write_keywords'],
				'defaults'        => array(
					'context'  => $settings['context'],
					'keywords' => $settings['keywords'],
					'language' => $settings['language'],
				),
				'languages'       => Languages::choices( $settings['language'] ),
				'limits'          => Limits::current(),
				'isAdmin'         => $is_admin,
				'settingsUrl'     => $is_admin ? SettingsPage::url() : '',
				'pluginsUrl'      => $is_admin ? admin_url( 'plugins.php' ) : '',
				'accountUrl'      => Links::account(),
				'maxIds'          => Review::MAX_IDS,
				'perPageValues'   => ReviewList::PER_PAGE,
				'importUrl'       => current_user_can( 'upload_files' ) ? ImportPage::url() : '',
				'nudgesDismissed' => UploadNudges::dismissed( get_current_user_id() ),
			)
		);
	}

	/**
	 * The images chosen in the Media Library (token from the bulk action): only those the user may edit.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function start( $request ) {
		$ids = StartSelection::load( get_current_user_id(), $this->string_param( $request, 'token', '' ) );
		if ( null === $ids ) {
			return new \WP_Error( 'tagduck_selection_expired', __( 'This selection has expired. Select the images in the Media Library again.', 'tagduck' ), array( 'status' => 404 ) );
		}
		$ids     = array_values(
			array_filter(
				$ids,
				static fn( int $id ): bool => 'attachment' === get_post_type( $id ) && current_user_can( 'edit_post', $id )
			)
		);
		$preview = array();
		foreach ( array_slice( $ids, 0, 5 ) as $id ) {
			$preview[] = array(
				'id'    => $id,
				'thumb' => (string) wp_get_attachment_image_url( $id, 'thumbnail' ),
			);
		}

		return rest_ensure_response(
			array(
				'ids'     => $ids,
				'total'   => count( $ids ),
				'preview' => $preview,
			)
		);
	}

	/**
	 * Current and previous values of an accepted image (for the Restore previous confirmation).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function previous( $request ) {
		$id = (int) $request->get_param( 'id' );
		if ( $id < 1 ) {
			return $this->invalid( 'id' );
		}
		$preview = $this->review()->restore_preview( $id );
		if ( '' !== $preview['reason'] ) {
			return new \WP_Error( 'tagduck_rejected', self::reason_text( $preview['reason'] ), array( 'status' => 409 ) );
		}
		unset( $preview['reason'] );

		return rest_ensure_response( $preview );
	}

	/**
	 * What "Use TagDuck text" would change, for its confirmation dialog.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function reapply_preview( $request ) {
		$id = (int) $request->get_param( 'id' );
		if ( $id < 1 ) {
			return $this->invalid( 'id' );
		}
		$preview = $this->review()->reapply_preview( $id );
		if ( '' !== $preview['reason'] ) {
			return new \WP_Error( 'tagduck_rejected', self::reason_text( $preview['reason'] ), array( 'status' => 409 ) );
		}
		unset( $preview['reason'] );

		return rest_ensure_response( $preview );
	}

	/**
	 * State of one image for the single-image panel (Media Library grid modal, Edit Media page).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function panel( $request ) {
		$id = (int) $request->get_param( 'id' );
		if ( $id < 1 ) {
			return $this->invalid( 'id' );
		}
		if ( ! current_user_can( 'edit_post', $id ) ) {
			return new \WP_Error( 'tagduck_rejected', self::reason_text( Review::NO_PERMISSION ), array( 'status' => 403 ) );
		}
		$state = $this->panel_state()->state( $id );
		if ( null === $state ) {
			return new \WP_Error( 'tagduck_rejected', self::reason_text( Review::NOT_FOUND ), array( 'status' => 404 ) );
		}

		return rest_ensure_response( $state );
	}

	/**
	 * Saves the edit of one suggestion.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function draft( $request ) {
		$id   = (int) $request->get_param( 'id' );
		$text = $request->get_param( 'text' );
		if ( $id < 1 || ! is_string( $text ) || mb_strlen( $text ) > Review::MAX_TEXT ) {
			return $this->invalid( 'text' );
		}
		// Optional (older callers send the text only): the edited keyword list; a missing key leaves the keywords alone.
		$keywords = $request->get_param( 'keywords' );
		if ( null !== $keywords ) {
			if ( ! is_array( $keywords ) || count( $keywords ) > Review::MAX_DRAFT_KEYWORDS ) {
				return $this->invalid( 'keywords' );
			}
			foreach ( $keywords as $keyword ) {
				if ( ! is_string( $keyword ) ) {
					return $this->invalid( 'keywords' );
				}
			}
		}
		$result = $this->review()->save_draft( $id, $text, $keywords );
		if ( ! $result['ok'] ) {
			return new \WP_Error( 'tagduck_rejected', self::reason_text( $result['reason'] ), array( 'status' => 409 ) );
		}

		return rest_ensure_response(
			array(
				'id'             => $id,
				'edited'         => $result['edited'],
				'text'           => $result['text'],
				'keywords'       => $result['keywords'],
				'keywordsEdited' => $result['keywordsEdited'],
			)
		);
	}

	/**
	 * Accepts suggestions (writes alt, description and, if the setting is on, the caption).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function accept( $request ) {
		return $this->operate( $request, fn( array $ids ) => $this->review()->accept( $ids, Settings::write_caption(), Settings::write_keywords() ) );
	}

	/**
	 * Undo.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function undo( $request ) {
		return $this->operate( $request, fn( array $ids ) => $this->review()->undo( $ids ) );
	}

	/**
	 * Restore previous.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function restore( $request ) {
		return $this->operate( $request, fn( array $ids ) => $this->review()->restore( $ids ) );
	}

	/**
	 * "Use TagDuck text": writes TagDuck's alt text and description again over later edits.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function reapply( $request ) {
		return $this->operate( $request, fn( array $ids ) => $this->review()->reapply( $ids ) );
	}

	/**
	 * Remove.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function remove( $request ) {
		return $this->operate( $request, fn( array $ids ) => $this->review()->remove( $ids ) );
	}

	/**
	 * Retry (needs an open gate: it queues work).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function retry( $request ) {
		$closed = $this->closed();
		if ( null !== $closed ) {
			return $closed;
		}

		return $this->operate( $request, fn( array $ids ) => $this->review()->retry( $ids ) );
	}

	/**
	 * Describe again with a request chosen for this batch.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function describe( $request ) {
		$by_filter = null !== $request->get_param( 'filter' );
		if ( $by_filter && null !== $request->get_param( 'ids' ) ) {
			return $this->invalid( 'filter' );
		}
		$ids = array();
		if ( ! $by_filter ) {
			$ids = $this->ids( $request );
			if ( $ids instanceof \WP_Error ) {
				return $ids;
			}
		}
		$context  = $request->get_param( 'context' );
		$context  = is_string( $context ) ? trim( sanitize_textarea_field( $context ) ) : '';
		$language = $request->get_param( 'language' );
		$language = is_string( $language ) ? sanitize_text_field( $language ) : '';
		if ( mb_strlen( $context ) > Limits::context() ) {
			return $this->invalid( 'context' );
		}
		if ( ! Languages::is_valid( $language ) ) {
			return $this->invalid( 'language' );
		}

		$selection = null;
		if ( $by_filter ) {
			$parsed = Filter::normalize( $request->get_param( 'filter' ), LibraryQuery::woo_active() );
			if ( '' !== $parsed['error'] ) {
				return $this->invalid( 'filter.' . $parsed['error'] );
			}
			$exclude = LibraryController::exclude( $request->get_param( 'exclude' ) );
			if ( null === $exclude ) {
				return $this->invalid( 'exclude' );
			}
			$cursor_raw = $request->get_param( 'cursor' );
			if ( null !== $cursor_raw && ( ! is_numeric( $cursor_raw ) || (int) $cursor_raw < 0 ) ) {
				return $this->invalid( 'cursor' );
			}
			$selection = array( $parsed['filter'], $exclude, (int) $cursor_raw );
		}
		$closed = $this->closed();
		if ( null !== $closed ) {
			return $closed;
		}

		$batch = null;
		if ( null !== $selection ) {
			$batch = $this->batch()->next( $selection[0], $selection[1], $selection[2] );
			$ids   = $batch['ids'];
		}
		$snapshot = JobRepository::normalize_snapshot( $context, Settings::parse_keywords( $request->get_param( 'keywords' ) ), $language );
		$result   = array() === $ids
			? array(
				'queued'   => 0,
				'replaced' => 0,
				'skipped'  => array(),
			)
			: $this->review()->describe( $ids, $snapshot );

		$response = array(
			'queued'   => $result['queued'],
			'replaced' => $result['replaced'],
			'skipped'  => $this->skipped_list( $result['skipped'] ),
			'counts'   => $this->list()->tab_counts(),
		);
		if ( null !== $batch ) {
			$response['next_cursor'] = $batch['next_cursor'];
			$response['done']        = $batch['done'];
		}

		return rest_ensure_response( $response );
	}

	/**
	 * Runs a per-image operation and shapes the answer.
	 *
	 * @param \WP_REST_Request $request  Request.
	 * @param callable         $callback Receives the IDs; returns array{done:list<int>,rejected:array<int,string>}.
	 * @return \WP_REST_Response|\WP_Error
	 */
	private function operate( $request, callable $callback ) {
		$ids = $this->ids( $request );
		if ( $ids instanceof \WP_Error ) {
			return $ids;
		}
		$result   = $callback( $ids );
		$rejected = array();
		foreach ( $result['rejected'] as $id => $reason ) {
			$rejected[] = array(
				'id'      => $id,
				'reason'  => $reason,
				'message' => self::reason_text( $reason ),
			);
		}

		return rest_ensure_response(
			array(
				'done'     => $result['done'],
				'rejected' => $rejected,
				'counts'   => $this->list()->tab_counts(),
			)
		);
	}

	/**
	 * The `ids` parameter: 1 to MAX_IDS positive integers.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return list<int>|\WP_Error
	 */
	private function ids( $request ) {
		$raw = $request->get_param( 'ids' );
		if ( ! is_array( $raw ) || array() === $raw ) {
			return $this->invalid( 'ids' );
		}
		$ids = array();
		foreach ( $raw as $value ) {
			if ( ! is_int( $value ) && ! ( is_string( $value ) && ctype_digit( $value ) ) ) {
				return $this->invalid( 'ids' );
			}
			$ids[] = (int) $value;
		}
		$ids = array_values( array_unique( $ids ) );
		if ( count( $ids ) > Review::MAX_IDS || min( $ids ) < 1 ) {
			return $this->invalid( 'ids' );
		}

		return $ids;
	}

	/**
	 * 409 when TagDuck cannot take new work (details only for administrators).
	 *
	 * @return \WP_Error|null
	 */
	private function closed(): ?\WP_Error {
		if ( '' === $this->gates()->closed_reason() ) {
			return null;
		}

		return new \WP_Error(
			'tagduck_unavailable',
			current_user_can( 'manage_options' )
				? __( 'TagDuck cannot be used right now. See the notice at the top of the page and the TagDuck settings.', 'tagduck' )
				: __( 'TagDuck is not available right now. Ask a site administrator.', 'tagduck' ),
			array( 'status' => 409 )
		);
	}

	/**
	 * Skip reasons as a list for JSON.
	 *
	 * @param array<string,int> $skipped Reason code => count.
	 * @return list<array{reason:string,message:string,count:int}>
	 */
	private function skipped_list( array $skipped ): array {
		$out = array();
		foreach ( $skipped as $code => $count ) {
			$out[] = array(
				'reason'  => $code,
				'message' => ucfirst( Messages::skip_reason( $code ) ),
				'count'   => $count,
			);
		}

		return $out;
	}

	/**
	 * Readable text of a rejection reason.
	 *
	 * @param string $reason Reason code.
	 * @return string
	 */
	public static function reason_text( string $reason ): string {
		switch ( $reason ) {
			case Review::NOT_FOUND:
				return __( 'The image no longer exists.', 'tagduck' );
			case Review::NO_PERMISSION:
				return __( 'You are not allowed to edit this image.', 'tagduck' );
			case Review::WRONG_STATE:
				return __( 'The image changed in the meantime. Reload the list.', 'tagduck' );
			case Review::EMPTY_TEXT:
				return __( 'There is no text to save.', 'tagduck' );
			case Review::WRITE_FAILED:
				return __( 'WordPress could not save the image.', 'tagduck' );
			case Review::NO_PREVIOUS:
				return __( 'There are no previous values to restore.', 'tagduck' );
			case Review::NOTHING_TO_REAPPLY:
				return __( 'TagDuck’s text for this image is not known any more. Describe it again instead.', 'tagduck' );
			case Review::NOT_RETRYABLE:
				return __( 'This image cannot be retried here. Describe it again instead.', 'tagduck' );
		}
		$phrase = Messages::skip_reason( $reason );

		return '' === $phrase ? __( 'The image could not be handled.', 'tagduck' ) : ucfirst( $phrase ) . '.';
	}

	/**
	 * String parameter with a default.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @param string           $name    Parameter.
	 * @param string           $fallback Default.
	 * @return string
	 */
	private function string_param( $request, string $name, string $fallback ): string {
		$value = $request->get_param( $name );

		return is_string( $value ) && '' !== $value ? $value : $fallback;
	}

	/**
	 * 400 for an invalid parameter.
	 *
	 * @param string $param Parameter name.
	 * @return \WP_Error
	 */
	private function invalid( string $param ): \WP_Error {
		return new \WP_Error(
			'tagduck_invalid_param',
			/* translators: %s: parameter name. */
			sprintf( __( 'Invalid value for "%s".', 'tagduck' ), $param ),
			array(
				'status' => 400,
				'param'  => $param,
			)
		);
	}

	/**
	 * Single-image panel.
	 *
	 * @return AttachmentPanel
	 */
	private function panel_state(): AttachmentPanel {
		if ( null === $this->panel ) {
			$this->panel = new AttachmentPanel();
		}

		return $this->panel;
	}

	/**
	 * Library batch resolver.
	 *
	 * @return Batch
	 */
	private function batch(): Batch {
		if ( null === $this->batch ) {
			$this->batch = new Batch();
		}

		return $this->batch;
	}

	/**
	 * Review operations.
	 *
	 * @return Review
	 */
	private function review(): Review {
		if ( null === $this->review ) {
			$this->review = new Review( null, $this->manager() );
		}

		return $this->review;
	}

	/**
	 * Review list.
	 *
	 * @return ReviewList
	 */
	private function list(): ReviewList {
		if ( null === $this->list ) {
			$this->list = new ReviewList();
		}

		return $this->list;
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
