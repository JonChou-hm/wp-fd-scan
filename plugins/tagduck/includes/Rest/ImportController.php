<?php
/**
 * REST routes of the Import screen.
 *
 * @package TagDuck
 */

namespace TagDuck\Rest;

use TagDuck\Access;
use TagDuck\Admin\SettingsPage;
use TagDuck\Import\AddedFeed;
use TagDuck\Import\ImportOverview;
use TagDuck\Import\ImportResults;
use TagDuck\Import\ImportService;
use TagDuck\Import\Prefs;
use TagDuck\Import\UploadUrl;
use TagDuck\Languages;
use TagDuck\Links;
use TagDuck\Queue\Gates;
use TagDuck\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Routes `tagduck/v1/import[/…]`. Cookie auth + the REST nonce; every route needs `tagduck_use` AND
 * `upload_files`, and an import is only visible to the person who started it. The API key never leaves PHP: the
 * browser only gets a short-lived upload token (never cached, never logged).
 */
class ImportController {

	/**
	 * Operations (built lazily).
	 *
	 * @var ImportService|null
	 */
	private ?ImportService $service;

	/**
	 * Remembered settings (built lazily).
	 *
	 * @var Prefs|null
	 */
	private ?Prefs $prefs;

	/**
	 * Gates (built lazily).
	 *
	 * @var Gates|null
	 */
	private ?Gates $gates;

	/**
	 * Previews, edits and adding to the Media Library (built lazily).
	 *
	 * @var ImportResults|null
	 */
	private ?ImportResults $results;

	/**
	 * Unfinished imports and the Review feed (built lazily).
	 *
	 * @var ImportOverview|null
	 */
	private ?ImportOverview $overview;

	/**
	 * The Added feed (built lazily).
	 *
	 * @var AddedFeed|null
	 */
	private ?AddedFeed $added;

	/**
	 * Constructor.
	 *
	 * @param ImportService|null  $service  Operations.
	 * @param Prefs|null          $prefs    Remembered settings.
	 * @param Gates|null          $gates    Global gates.
	 * @param ImportResults|null  $results  Results operations.
	 * @param ImportOverview|null $overview Unfinished imports and Review feed.
	 * @param AddedFeed|null      $added    Added feed.
	 */
	public function __construct( ?ImportService $service = null, ?Prefs $prefs = null, ?Gates $gates = null, ?ImportResults $results = null, ?ImportOverview $overview = null, ?AddedFeed $added = null ) {
		$this->service  = $service;
		$this->prefs    = $prefs;
		$this->gates    = $gates;
		$this->results  = $results;
		$this->overview = $overview;
		$this->added    = $added;
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_filter( 'rest_pre_serve_request', array( $this, 'serve_binary' ), 10, 3 );
	}

	/**
	 * Registers routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$id     = '/import/(?P<id>\d+)';
		$item   = $id . '/items/(?P<item>\d+)';
		$routes = array(
			'/import/summary'    => array( \WP_REST_Server::READABLE, 'summary' ),
			'/import/counters'   => array( \WP_REST_Server::READABLE, 'counters' ),
			'/import/review'     => array( \WP_REST_Server::READABLE, 'review' ),
			'/import/added'      => array( \WP_REST_Server::READABLE, 'added' ),
			'/import'            => array( \WP_REST_Server::CREATABLE, 'create' ),
			$id                  => array( \WP_REST_Server::READABLE, 'detail' ),
			$id . '/refresh'     => array( \WP_REST_Server::CREATABLE, 'refresh' ),
			$id . '/token'       => array( \WP_REST_Server::CREATABLE, 'token' ),
			$id . '/uploaded'    => array( \WP_REST_Server::CREATABLE, 'uploaded' ),
			$id . '/heartbeat'   => array( \WP_REST_Server::CREATABLE, 'heartbeat' ),
			$id . '/reconcile'   => array( \WP_REST_Server::CREATABLE, 'reconcile' ),
			$id . '/submit'      => array( \WP_REST_Server::CREATABLE, 'submit' ),
			$id . '/cancel'      => array( \WP_REST_Server::CREATABLE, 'cancel' ),
			$id . '/dismiss'     => array( \WP_REST_Server::CREATABLE, 'dismiss' ),
			// Photos of an import. The image routes are used as <img src> and take the REST nonce as ?_wpnonce.
			$item                => array( 'POST, PATCH', 'update_item' ),
			$item . '/add'       => array( \WP_REST_Server::CREATABLE, 'add_item' ),
			$item . '/dismiss'   => array( \WP_REST_Server::CREATABLE, 'dismiss_item' ),
			$item . '/thumbnail' => array( \WP_REST_Server::READABLE, 'thumbnail' ),
			$item . '/preview'   => array( \WP_REST_Server::READABLE, 'preview' ),
		);
		foreach ( $routes as $route => $config ) {
			register_rest_route(
				'tagduck/v1',
				$route,
				array(
					'methods'             => $config[0],
					'callback'            => array( $this, $config[1] ),
					'permission_callback' => array( $this, 'can_import' ),
				)
			);
		}
	}

	/**
	 * Permission check.
	 *
	 * @return bool
	 */
	public function can_import(): bool {
		return current_user_can( Access::CAP ) && current_user_can( 'upload_files' );
	}

	/**
	 * Everything the screen needs to start.
	 *
	 * @return \WP_REST_Response
	 */
	public function summary(): \WP_REST_Response {
		$is_admin = current_user_can( 'manage_options' );
		$service  = $this->service();
		$caps     = $service->capabilities();
		$closed   = $this->gates()->closed_reason();
		$settings = $this->prefs()->get( get_current_user_id() );
		if ( '' === $settings['language'] || ! Languages::is_valid( (string) $settings['language'] ) ) {
			$settings['language'] = Languages::default_code();
		}

		return $this->respond(
			array(
				'connected'     => Gates::NOT_CONNECTED !== $closed,
				'stopped'       => '' !== $closed,
				'stopReason'    => $is_admin ? $closed : '',
				'capabilities'  => $caps,
				'defaults'      => $settings,
				// "Reset to site default" on the Upload tab: the pre-fill the person would get without a last used location.
				'siteDefaults'  => $this->site_defaults(),
				'languages'     => Languages::choices( (string) $settings['language'] ),
				'imports'       => $service->list_for( get_current_user_id() ),
				'unfinished'    => $this->overview()->unfinished( get_current_user_id() ),
				'counters'      => $this->counter_values(),
				'blocked'       => UploadUrl::admin_host_differs(),
				'isAdmin'       => $is_admin,
				'settingsUrl'   => $is_admin ? SettingsPage::url() : '',
				'pluginsUrl'    => $is_admin ? admin_url( 'plugins.php' ) : '',
				'accountUrl'    => Links::account(),
				'clientHeader'  => 'wordpress/' . TAGDUCK_VERSION,
				// For the processed-photo images: `{restBase}/{importId}/items/{itemId}/thumbnail|preview?_wpnonce={restNonce}`.
				'restBase'      => rest_url( 'tagduck/v1/import' ),
				'restNonce'     => wp_create_nonce( 'wp_rest' ),
				'writeCaption'  => Settings::write_caption(),
				'writeKeywords' => Settings::write_keywords(),
			)
		);
	}

	/**
	 * What the Upload tab's "Reset to site default" buttons go back to: the location, the file-name builder and the
	 * Describe card (Settings → Generation defaults). The same shapes as `defaults`.
	 *
	 * @return array<string,mixed>
	 */
	private function site_defaults(): array {
		$settings = Settings::get();

		return array(
			'location'   => $settings['default_location'],
			'filename'   => array(
				'rename'   => $settings['default_filename']['rename'],
				'template' => Prefs::template_of( $settings['default_filename'] ),
			),
			'generation' => array(
				'context'  => $settings['context'],
				'keywords' => $settings['keywords'],
				'language' => $settings['language'],
			),
		);
	}

	/**
	 * Numbers for the tabs: `{ toAdd, failed, added }` (Review (N) = toAdd, Added (N) = added).
	 *
	 * @return \WP_REST_Response
	 */
	public function counters(): \WP_REST_Response {
		return $this->respond( $this->counter_values() );
	}

	/**
	 * Review feed across the user's imports: processed photos not yet added (or, with `status=failed`, the failed
	 * ones), newest import first. `import` filters by import id, `page` / `per_page` paginate (1-100, default 20).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function review( $request ) {
		$which = $request->get_param( 'status' );
		if ( null === $which || '' === $which ) {
			$which = 'toAdd';
		}
		if ( ! in_array( $which, array( 'toAdd', 'failed' ), true ) ) {
			return $this->service()->invalid( 'status' );
		}
		$page = $this->paging( $request );
		if ( $page instanceof \WP_Error ) {
			return $page;
		}

		return $this->respond( $this->overview()->review( get_current_user_id(), max( 0, (int) $request->get_param( 'import' ) ), (string) $which, $page['page'], $page['per_page'] ) );
	}

	/**
	 * Added feed: attachments made through TagDuck (own ones; everyone's for users who can edit others' posts),
	 * newest first. `page` / `per_page` paginate (1-100, default 20).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function added( $request ) {
		$page = $this->paging( $request );
		if ( $page instanceof \WP_Error ) {
			return $page;
		}

		return $this->respond( $this->added_feed()->page( get_current_user_id(), $page['page'], $page['per_page'] ) );
	}

	/**
	 * Creates an import.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create( $request ) {
		return $this->respond( $this->service()->create( get_current_user_id(), $request->get_param( 'settings' ), $request->get_param( 'files' ) ) );
	}

	/**
	 * One import with its photos.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function detail( $request ) {
		return $this->respond( $this->service()->detail( get_current_user_id(), (int) $request->get_param( 'id' ) ) );
	}

	/**
	 * Live poll: collects TagDuck's results now when the stored state is stale (throttled and locked on the server), then
	 * returns the import like `detail`. A POST, so a plain page load or a prefetch never makes TagDuck calls.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function refresh( $request ) {
		return $this->respond( $this->service()->refresh( get_current_user_id(), (int) $request->get_param( 'id' ) ) );
	}

	/**
	 * A fresh upload token (never cached).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function token( $request ) {
		return $this->respond( $this->service()->token( get_current_user_id(), (int) $request->get_param( 'id' ) ) );
	}

	/**
	 * Photos the browser finished uploading.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function uploaded( $request ) {
		return $this->respond( $this->service()->mark_uploaded( get_current_user_id(), (int) $request->get_param( 'id' ), $request->get_param( 'items' ) ) );
	}

	/**
	 * "The tab is still open".
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function heartbeat( $request ) {
		return $this->respond( $this->service()->heartbeat( get_current_user_id(), (int) $request->get_param( 'id' ) ) );
	}

	/**
	 * Compares the photos with what TagDuck holds.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function reconcile( $request ) {
		return $this->respond( $this->service()->reconcile( get_current_user_id(), (int) $request->get_param( 'id' ) ) );
	}

	/**
	 * Sends the import to processing.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function submit( $request ) {
		return $this->respond( $this->service()->submit( get_current_user_id(), (int) $request->get_param( 'id' ) ) );
	}

	/**
	 * Cancels an import.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function cancel( $request ) {
		return $this->respond( $this->service()->cancel( get_current_user_id(), (int) $request->get_param( 'id' ) ) );
	}

	/**
	 * Removes an import from the list.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function dismiss( $request ) {
		return $this->respond( $this->service()->dismiss( get_current_user_id(), (int) $request->get_param( 'id' ) ) );
	}

	/**
	 * Edits the description and/or keywords of a finished photo (TagDuck re-embeds them into the file). Both
	 * `POST` and `PATCH` work (some hosts block PATCH). Never the file name.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_item( $request ) {
		return $this->respond( $this->results()->update( get_current_user_id(), (int) $request->get_param( 'id' ), (int) $request->get_param( 'item' ), $request->get_param( 'description' ), $request->get_param( 'keywords' ) ) );
	}

	/**
	 * Adds one photo to the Media Library (idempotent).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function add_item( $request ) {
		return $this->respond( $this->results()->add( get_current_user_id(), (int) $request->get_param( 'id' ), (int) $request->get_param( 'item' ), $request->get_param( 'filename' ) ) );
	}

	/**
	 * Removes a failed or rejected photo from the screen for good (local only; TagDuck is not called).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function dismiss_item( $request ) {
		return $this->respond( $this->results()->dismiss_item( get_current_user_id(), (int) $request->get_param( 'id' ), (int) $request->get_param( 'item' ) ) );
	}

	/**
	 * The small preview (`image/jpeg`, cached privately for 5 minutes).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function thumbnail( $request ) {
		$result = $this->results()->thumbnail( get_current_user_id(), (int) $request->get_param( 'id' ), (int) $request->get_param( 'item' ) );
		if ( $result instanceof \WP_Error ) {
			return $this->failure( $result );
		}

		return $this->image( new BinaryBody( $result['bytes'] ), 'private, max-age=300' );
	}

	/**
	 * The large preview: the processed file, streamed from a temp file that is deleted afterwards (`no-store`).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function preview( $request ) {
		$result = $this->results()->preview( get_current_user_id(), (int) $request->get_param( 'id' ), (int) $request->get_param( 'item' ) );
		if ( $result instanceof \WP_Error ) {
			return $this->failure( $result );
		}

		return $this->image( new BinaryBody( '', $result['path'] ), 'no-store' );
	}

	/**
	 * `rest_pre_serve_request`: writes a BinaryBody as the raw response instead of JSON.
	 *
	 * @param mixed $served  Whether the request was already served.
	 * @param mixed $result  Response.
	 * @param mixed $request Request.
	 * @return mixed
	 */
	public function serve_binary( $served, $result, $request ) {
		if ( $served || ! is_object( $result ) || ! method_exists( $result, 'get_data' ) ) {
			return $served;
		}
		$body = $result->get_data();
		if ( ! $body instanceof BinaryBody ) {
			return $served;
		}
		$body->send( is_object( $request ) && method_exists( $request, 'get_method' ) && 'HEAD' === $request->get_method() );

		return true;
	}

	/**
	 * A raw image response.
	 *
	 * @param BinaryBody $body          Body.
	 * @param string     $cache_control Cache-Control value.
	 * @return \WP_REST_Response
	 */
	private function image( BinaryBody $body, string $cache_control ): \WP_REST_Response {
		$response = new \WP_REST_Response( $body );
		$response->header( 'Content-Type', 'image/jpeg' );
		$response->header( 'Content-Disposition', 'inline' );
		$response->header( 'X-Content-Type-Options', 'nosniff' );
		$response->header( 'Cache-Control', $cache_control );
		if ( 'no-store' !== $cache_control ) {
			// WordPress adds an "expired" Expires header to signed-in requests; max-age wins, but keep them consistent.
			$response->header( 'Expires', gmdate( 'D, d M Y H:i:s', time() + 300 ) . ' GMT' );
		}

		return $response;
	}

	/**
	 * An error as a response; a 429 carries `Retry-After`.
	 *
	 * @param \WP_Error $error Error.
	 * @return \WP_REST_Response|\WP_Error
	 */
	private function failure( \WP_Error $error ) {
		$data   = $error->get_error_data();
		$data   = is_array( $data ) ? $data : array();
		$status = isset( $data['status'] ) ? (int) $data['status'] : 500;
		if ( 429 !== $status || ! isset( $data['retryAfter'] ) || ! is_numeric( $data['retryAfter'] ) || (int) $data['retryAfter'] < 1 ) {
			return $error;
		}
		$response = new \WP_REST_Response(
			array(
				'code'    => $error->get_error_code(),
				'message' => $error->get_error_message(),
				'data'    => $data,
			)
		);
		$response->set_status( 429 );
		$response->header( 'Retry-After', (string) (int) $data['retryAfter'] );
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	/**
	 * Results operations.
	 *
	 * @return ImportResults
	 */
	private function results(): ImportResults {
		if ( null === $this->results ) {
			$this->results = new ImportResults( null, null, $this->service );
		}

		return $this->results;
	}

	/**
	 * Wraps a result; nothing of the Import screen is ever cached (tokens, file names).
	 *
	 * @param array<string,mixed>|\WP_Error $result Result.
	 * @return \WP_REST_Response|\WP_Error
	 */
	private function respond( $result ) {
		if ( $result instanceof \WP_Error ) {
			return $this->failure( $result );
		}
		$response = rest_ensure_response( $result );
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	/**
	 * Validated `page` / `per_page`.
	 *
	 * @param object $request Request.
	 * @return array{page:int,per_page:int}|\WP_Error
	 */
	private function paging( $request ) {
		$page     = $request->get_param( 'page' );
		$per_page = $request->get_param( 'per_page' );
		$page     = null === $page || '' === $page ? 1 : $page;
		$per_page = null === $per_page || '' === $per_page ? 20 : $per_page;
		if ( ! is_numeric( $page ) || (int) $page < 1 ) {
			return $this->service()->invalid( 'page' );
		}
		if ( ! is_numeric( $per_page ) || (int) $per_page < 1 || (int) $per_page > AddedFeed::MAX_PER_PAGE ) {
			return $this->service()->invalid( 'per_page' );
		}

		return array(
			'page'     => (int) $page,
			'per_page' => (int) $per_page,
		);
	}

	/**
	 * Tab counters.
	 *
	 * @return array{toAdd:int,failed:int,added:int}
	 */
	private function counter_values(): array {
		$user_id = get_current_user_id();

		return $this->overview()->counters( $user_id ) + array( 'added' => $this->added_feed()->count( $user_id ) );
	}

	/**
	 * Unfinished imports and Review feed.
	 *
	 * @return ImportOverview
	 */
	private function overview(): ImportOverview {
		if ( null === $this->overview ) {
			$this->overview = new ImportOverview( $this->service() );
		}

		return $this->overview;
	}

	/**
	 * Added feed.
	 *
	 * @return AddedFeed
	 */
	private function added_feed(): AddedFeed {
		if ( null === $this->added ) {
			$this->added = new AddedFeed();
		}

		return $this->added;
	}

	/**
	 * Operations.
	 *
	 * @return ImportService
	 */
	private function service(): ImportService {
		if ( null === $this->service ) {
			$this->service = new ImportService();
		}

		return $this->service;
	}

	/**
	 * Remembered settings.
	 *
	 * @return Prefs
	 */
	private function prefs(): Prefs {
		if ( null === $this->prefs ) {
			$this->prefs = new Prefs();
		}

		return $this->prefs;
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
