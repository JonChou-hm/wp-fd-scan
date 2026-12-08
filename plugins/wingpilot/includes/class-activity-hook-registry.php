<?php

namespace WPPilot;

defined( 'ABSPATH' ) || exit;

/**
 * Registers WordPress hooks for activity monitoring and pushes typed
 * Activity_Event objects to the Event_Batcher for batched delivery.
 *
 * Modernization decisions (Phase 1 research, all documented):
 *
 * 1. Class-based with named callbacks (§4.1) — testable, discoverable, injectable.
 *    WPFort used anonymous closures at file-include time (untestable, no selective
 *    disable).
 *
 * 2. wp_login registered as add_action, not add_filter (§2 critique #6). WPFort
 *    used add_filter and returned $user_login — semantically wrong for monitoring.
 *    This was a real WPFort bug caught during Phase 1 review.
 *
 * 3. Hook-level filtering (Phase 1 feedback note #2): save_post fires only on
 *    publish/pending/draft transitions (not autosaves/revisions). Comment hooks
 *    filter spam pre-event. This prevents feed noise that clustering can't fix.
 *
 * 4. No synchronous purge (§2 critique #2). Events are batched and sent via
 *    Event_Batcher::flush() on shutdown — no per-event DB operations.
 *
 * 5. Structured metadata (§4.2) — every event carries typed metadata, not
 *    free-form description strings.
 *
 * Lite/Core boundary: everything here is read-only detection. No site writes.
 * Firewall and malware-cleanup hooks are not registered (Core Module territory).
 */
final class Activity_Hook_Registry {

	/** @var Event_Batcher */
	private Event_Batcher $batcher;

	public function __construct( Event_Batcher $batcher ) {
		$this->batcher = $batcher;
	}

	/**
	 * Register all activity hooks. Called from wppilot_init() after plugin load.
	 */
	public function register_hooks(): void {
		// Flush any crash-resilient fallback events from prior requests.
		$this->batcher->flush_fallback();

		// --- Authentication events ---
		add_action( 'wp_login', array( $this, 'on_login_success' ), 10, 2 );
		add_action( 'wp_login_failed', array( $this, 'on_login_failed' ), 10, 1 );
		add_action( 'after_password_reset', array( $this, 'on_password_reset' ), 10, 2 );

		// --- User events ---
		add_action( 'set_user_role', array( $this, 'on_role_change' ), 10, 3 );
		add_action( 'user_register', array( $this, 'on_user_created' ), 10, 1 );
		add_action( 'delete_user', array( $this, 'on_user_deleted' ), 10, 1 );
		add_action( 'profile_update', array( $this, 'on_profile_update' ), 10, 2 );

		// --- Content events ---
		add_action( 'save_post', array( $this, 'on_save_post' ), 10, 3 );
		add_action( 'before_delete_post', array( $this, 'on_delete_post' ), 10, 1 );
		add_action( 'wp_insert_comment', array( $this, 'on_new_comment' ), 10, 2 );
		add_action( 'transition_comment_status', array( $this, 'on_comment_status_change' ), 10, 3 );

		// --- Plugin events ---
		add_action( 'activated_plugin', array( $this, 'on_plugin_activated' ), 10, 1 );
		add_action( 'deactivated_plugin', array( $this, 'on_plugin_deactivated' ), 10, 1 );
		add_action( 'upgrader_process_complete', array( $this, 'on_upgrader_complete' ), 10, 2 );
		add_action( 'delete_plugin', array( $this, 'on_plugin_deleted' ), 10, 1 );

		// --- Theme events ---
		add_action( 'switch_theme', array( $this, 'on_theme_switched' ), 10, 2 );

		// --- File events ---
		add_filter( 'wp_handle_upload', array( $this, 'on_file_uploaded' ), 10, 1 );

		// --- Settings events (own plugin options + key WP options) ---
		add_action( 'update_option', array( $this, 'on_option_updated' ), 10, 3 );
	}

	// ---- Authentication callbacks ----

	/**
	 * Successful login.
	 *
	 * @param string   $user_login Username.
	 * @param \WP_User $user       User object.
	 */
	public function on_login_success( string $user_login, \WP_User $user ): void {
		$this->batcher->push( new Activity_Event(
			'login_success',
			'info',
			'authentication',
			array(
				'user_id'  => $user->ID,
				'username' => $user_login,
				'roles'    => $user->roles,
			)
		) );
	}

	/**
	 * Failed login attempt.
	 *
	 * @param string $username Username or email that was attempted.
	 */
	public function on_login_failed( string $username ): void {
		$this->batcher->push( new Activity_Event(
			'login_failed',
			'important',
			'authentication',
			array(
				'username' => $username,
			)
		) );
	}

	/**
	 * Password reset completed.
	 *
	 * @param \WP_User $user     User whose password was reset.
	 * @param string   $new_pass The new password (not logged).
	 */
	public function on_password_reset( \WP_User $user, string $new_pass ): void {
		$this->batcher->push( new Activity_Event(
			'password_reset',
			'notable',
			'authentication',
			array(
				'user_id'  => $user->ID,
				'username' => $user->user_login,
			)
		) );
	}

	// ---- User callbacks ----

	/**
	 * User role changed.
	 *
	 * @param int      $user_id   User ID.
	 * @param string   $new_role  New role.
	 * @param string[] $old_roles Previous roles.
	 */
	public function on_role_change( int $user_id, string $new_role, array $old_roles ): void {
		$user     = get_userdata( $user_id );
		$username = $user ? $user->user_login : 'unknown';
		$old_role = ! empty( $old_roles ) ? implode( ', ', $old_roles ) : 'none';

		$this->batcher->push( new Activity_Event(
			'role_change',
			'important',
			'user',
			array(
				'user_id'  => $user_id,
				'username' => $username,
				'old_role' => $old_role,
				'new_role' => $new_role,
			)
		) );
	}

	/**
	 * New user created.
	 *
	 * @param int $user_id New user's ID.
	 */
	public function on_user_created( int $user_id ): void {
		$user = get_userdata( $user_id );
		$this->batcher->push( new Activity_Event(
			'user_created',
			'notable',
			'user',
			array(
				'user_id'  => $user_id,
				'username' => $user ? $user->user_login : 'unknown',
				'roles'    => $user ? $user->roles : array(),
			)
		) );
	}

	/**
	 * User deleted.
	 *
	 * @param int $user_id Deleted user's ID.
	 */
	public function on_user_deleted( int $user_id ): void {
		$user = get_userdata( $user_id );
		$this->batcher->push( new Activity_Event(
			'user_deleted',
			'important',
			'user',
			array(
				'user_id'  => $user_id,
				'username' => $user ? $user->user_login : 'unknown',
			)
		) );
	}

	/**
	 * User profile updated.
	 *
	 * @param int      $user_id       Updated user's ID.
	 * @param \WP_User $old_user_data User data before the update.
	 */
	public function on_profile_update( int $user_id, \WP_User $old_user_data ): void {
		$user = get_userdata( $user_id );
		$this->batcher->push( new Activity_Event(
			'profile_updated',
			'info',
			'user',
			array(
				'user_id'  => $user_id,
				'username' => $user ? $user->user_login : $old_user_data->user_login,
			)
		) );
	}

	// ---- Content callbacks ----

	/**
	 * Post created or updated. Filtered: only fires on publish, pending, draft
	 * transitions. Skips autosaves, revisions, and auto-drafts.
	 *
	 * Phase 1 feedback note #2: filter at the hook level to prevent feed noise.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post object.
	 * @param bool     $update  Whether this is an update.
	 */
	public function on_save_post( int $post_id, \WP_Post $post, bool $update ): void {
		// Skip autosaves, revisions, and auto-drafts.
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( 'auto-draft' === $post->post_status ) {
			return;
		}
		// A lead's title is a visitor's name or email address. Leads stay on
		// this site; they are never reported to the activity feed.
		if ( Forms::POST_TYPE === $post->post_type ) {
			return;
		}

		// Only fire on meaningful status transitions.
		$trackable_statuses = array( 'publish', 'pending', 'draft', 'private', 'trash' );
		if ( ! in_array( $post->post_status, $trackable_statuses, true ) ) {
			return;
		}

		$author   = get_userdata( $post->post_author );
		$type     = $update ? 'post_updated' : 'post_created';
		$severity = 'publish' === $post->post_status ? 'info' : 'info';

		$this->batcher->push( new Activity_Event(
			$type,
			$severity,
			'content',
			array(
				'post_id'   => $post_id,
				'post_type' => $post->post_type,
				'title'     => $post->post_title,
				'status'    => $post->post_status,
				'author'    => $author ? $author->user_login : 'unknown',
			)
		) );
	}

	/**
	 * Post about to be deleted.
	 *
	 * @param int $post_id Post ID.
	 */
	public function on_delete_post( int $post_id ): void {
		$post = get_post( $post_id );
		if ( ! $post || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( Forms::POST_TYPE === $post->post_type ) {
			return;
		}

		$this->batcher->push( new Activity_Event(
			'post_deleted',
			'notable',
			'content',
			array(
				'post_id'   => $post_id,
				'post_type' => $post->post_type,
				'title'     => $post->post_title,
			)
		) );
	}

	/**
	 * New comment inserted. Filters spam before event generation.
	 *
	 * @param int         $comment_id Comment ID.
	 * @param \WP_Comment $comment    Comment object.
	 */
	public function on_new_comment( int $comment_id, \WP_Comment $comment ): void {
		// Phase 1 feedback #2: filter spam pre-event.
		if ( 'spam' === $comment->comment_approved ) {
			return;
		}

		$this->batcher->push( new Activity_Event(
			'comment_created',
			'info',
			'content',
			array(
				'comment_id' => $comment_id,
				'post_id'    => (int) $comment->comment_post_ID,
				'author'     => $comment->comment_author,
				'status'     => $comment->comment_approved,
			)
		) );
	}

	/**
	 * Comment status transitioned (approve, unapprove, spam, trash).
	 *
	 * @param string      $new_status New status.
	 * @param string      $old_status Old status.
	 * @param \WP_Comment $comment    Comment object.
	 */
	public function on_comment_status_change( string $new_status, string $old_status, \WP_Comment $comment ): void {
		// Don't fire on spam transitions — noise.
		if ( 'spam' === $new_status || 'spam' === $old_status ) {
			return;
		}

		$this->batcher->push( new Activity_Event(
			'comment_status_changed',
			'info',
			'content',
			array(
				'comment_id' => (int) $comment->comment_ID,
				'post_id'    => (int) $comment->comment_post_ID,
				'old_status' => $old_status,
				'new_status' => $new_status,
			)
		) );
	}

	// ---- Plugin callbacks ----

	/**
	 * Plugin activated.
	 *
	 * @param string $plugin Plugin basename (e.g. 'foo/foo.php').
	 */
	public function on_plugin_activated( string $plugin ): void {
		$data = $this->get_plugin_info( $plugin );
		$this->batcher->push( new Activity_Event(
			'plugin_activated',
			'notable',
			'plugin',
			array(
				'plugin_file' => $plugin,
				'plugin_name' => $data['name'],
				'version'     => $data['version'],
			)
		) );
	}

	/**
	 * Plugin deactivated.
	 *
	 * @param string $plugin Plugin basename.
	 */
	public function on_plugin_deactivated( string $plugin ): void {
		$data = $this->get_plugin_info( $plugin );
		$this->batcher->push( new Activity_Event(
			'plugin_deactivated',
			'notable',
			'plugin',
			array(
				'plugin_file' => $plugin,
				'plugin_name' => $data['name'],
				'version'     => $data['version'],
			)
		) );
	}

	/**
	 * Plugin/theme/core upgrade completed.
	 *
	 * @param \WP_Upgrader $upgrader Upgrader instance.
	 * @param array<string,mixed> $options Upgrade options.
	 */
	public function on_upgrader_complete( \WP_Upgrader $upgrader, array $options ): void {
		$action = $options['action'] ?? '';
		$type   = $options['type'] ?? '';

		if ( 'install' === $action && 'plugin' === $type ) {
			$name = isset( $upgrader->skin ) && isset( $upgrader->skin->api ) && isset( $upgrader->skin->api->name )
				? $upgrader->skin->api->name
				: 'Unknown plugin';
			$this->batcher->push( new Activity_Event(
				'plugin_installed',
				'notable',
				'plugin',
				array( 'plugin_name' => $name )
			) );
			return;
		}

		if ( 'update' !== $action ) {
			return;
		}

		if ( 'plugin' === $type && ! empty( $options['plugins'] ) ) {
			foreach ( (array) $options['plugins'] as $plugin_file ) {
				$data = $this->get_plugin_info( $plugin_file );
				$this->batcher->push( new Activity_Event(
					'plugin_updated',
					'info',
					'plugin',
					array(
						'plugin_file' => $plugin_file,
						'plugin_name' => $data['name'],
						'new_version' => $data['version'],
					)
				) );
			}
		} elseif ( 'theme' === $type && ! empty( $options['themes'] ) ) {
			foreach ( (array) $options['themes'] as $theme_slug ) {
				$theme = wp_get_theme( $theme_slug );
				$this->batcher->push( new Activity_Event(
					'theme_updated',
					'info',
					'theme',
					array(
						'theme_slug' => $theme_slug,
						'theme_name' => $theme->get( 'Name' ),
						'new_version' => $theme->get( 'Version' ),
					)
				) );
			}
		} elseif ( 'core' === $type ) {
			$this->batcher->push( new Activity_Event(
				'core_updated',
				'notable',
				'system',
				array( 'new_version' => get_bloginfo( 'version' ) )
			) );
		}
	}

	/**
	 * Plugin about to be deleted.
	 *
	 * @param string $plugin_file Plugin basename.
	 */
	public function on_plugin_deleted( string $plugin_file ): void {
		$data = $this->get_plugin_info( $plugin_file );
		$this->batcher->push( new Activity_Event(
			'plugin_deleted',
			'important',
			'plugin',
			array(
				'plugin_file' => $plugin_file,
				'plugin_name' => $data['name'],
			)
		) );
	}

	// ---- Theme callbacks ----

	/**
	 * Theme switched.
	 *
	 * @param string    $new_name New theme name.
	 * @param \WP_Theme $new_theme New theme object.
	 */
	public function on_theme_switched( string $new_name, \WP_Theme $new_theme ): void {
		$this->batcher->push( new Activity_Event(
			'theme_switched',
			'notable',
			'theme',
			array(
				'new_theme'  => $new_name,
				'stylesheet' => $new_theme->get_stylesheet(),
			)
		) );
	}

	// ---- File callbacks ----

	/**
	 * File uploaded via WordPress media uploader. Returns $file unmodified (filter
	 * hook). Escalates to critical for executable uploads — same heuristic as
	 * WPFort's activity-hooks.php:173, preserved deliberately.
	 *
	 * @param array<string,string> $file Upload data with 'file', 'url', 'type' keys.
	 * @return array<string,string> Unmodified $file.
	 */
	public function on_file_uploaded( array $file ): array {
		$file_path     = $file['file'] ?? '';
		$file_type     = $file['type'] ?? '';
		$relative_path = defined( 'ABSPATH' ) ? str_replace( ABSPATH, '', $file_path ) : $file_path;

		$severity = 'info';
		if ( preg_match( '/\.(php|phtml|php[3-7]|sh|exe|bat|cmd)$/i', $file_path ) ) {
			$severity = 'critical';
		}

		$this->batcher->push( new Activity_Event(
			'file_uploaded',
			$severity,
			'file',
			array(
				'file_path' => $relative_path,
				'file_type' => $file_type,
			)
		) );

		return $file;
	}

	// ---- Settings callbacks ----

	/**
	 * WordPress option updated. Monitors WPPilot's own options and key WP settings
	 * that affect security posture.
	 *
	 * @param string $option    Option name.
	 * @param mixed  $old_value Previous value.
	 * @param mixed  $value     New value.
	 */
	public function on_option_updated( string $option, $old_value, $value ): void {
		// Monitor WPPilot's own options.
		$is_own = strpos( $option, 'wppilot_' ) === 0;

		// Monitor key WP options that affect security posture.
		$monitored_wp = array(
			'users_can_register',
			'default_role',
			'permalink_structure',
			'blogname',
			'siteurl',
			'home',
		);
		$is_monitored = in_array( $option, $monitored_wp, true );

		if ( ! $is_own && ! $is_monitored ) {
			return;
		}

		// Skip internal state options that change frequently.
		$skip = array( 'wppilot_callback_token', 'wppilot_event_buffer' );
		if ( in_array( $option, $skip, true ) ) {
			return;
		}

		$this->batcher->push( new Activity_Event(
			'option_updated',
			$is_own ? 'info' : 'notable',
			'system',
			array(
				'option' => $option,
			)
		) );
	}

	// ---- Helpers ----

	/**
	 * Get plugin name and version from its file header.
	 *
	 * @param string $plugin_file Plugin basename (e.g. 'foo/foo.php').
	 * @return array{name: string, version: string}
	 */
	private function get_plugin_info( string $plugin_file ): array {
		if ( ! function_exists( 'get_plugin_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$path = WP_PLUGIN_DIR . '/' . $plugin_file;
		if ( ! file_exists( $path ) ) {
			return array(
				'name'    => basename( $plugin_file, '.php' ),
				'version' => 'unknown',
			);
		}
		$data = get_plugin_data( $path );
		return array(
			'name'    => $data['Name'] ?? basename( $plugin_file, '.php' ),
			'version' => $data['Version'] ?? 'unknown',
		);
	}
}
