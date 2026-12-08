<?php
/**
 * Owldraft Newsletter → Subscribers: count, search, add by hand, delete, export.
 * Import is its own screen, Owldraft_Newsletter_Import_Admin.
 *
 * Same shape as the settings screen: forms post to admin-post.php and
 * redirect back, so a refresh never resubmits.
 *
 * @package Owldraft_Newsletter
 */

defined( 'ABSPATH' ) || exit;

final class Owldraft_Newsletter_Subscribers_Admin {

	const SLUG = 'owldraft-newsletter-subscribers';

	const ACTION = 'owldraft_newsletter_subscribers';

	const EXPORT = 'owldraft_newsletter_subscribers_export';

	/** Screen Options: rows per page, per user. */
	const PER_PAGE_OPTION = 'owldraft_newsletter_subscribers_per_page';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'admin_menu' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_post' ) );
		add_action( 'admin_post_' . self::EXPORT, array( $this, 'export' ) );
		add_filter( 'set_screen_option_' . self::PER_PAGE_OPTION, array( $this, 'save_per_page' ), 10, 3 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/** @var string This screen's hook, from add_menu_page(). */
	private $hook = '';

	public function enqueue( $hook ) {
		if ( '' === $this->hook || $this->hook !== $hook ) {
			return;
		}

		wp_enqueue_style( 'owldraft-newsletter-subscribers', OWLDRAFT_NEWSLETTER_URL . 'assets/subscribers.css', array(), OWLDRAFT_NEWSLETTER_VERSION );
		wp_enqueue_script( 'owldraft-newsletter-subscribers', OWLDRAFT_NEWSLETTER_URL . 'assets/subscribers.js', array(), OWLDRAFT_NEWSLETTER_VERSION, true );
	}

	/** Top level, right below Newsletter: the list is visited daily, settings once. */
	public function admin_menu() {
		$hook       = add_menu_page(
			__( 'Subscribers', 'owldraft-newsletter' ),
			__( 'Subscribers', 'owldraft-newsletter' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render' ),
			'dashicons-groups',
			'26.1'
		);

		// The first item names the list, not the menu again; Import follows it.
		add_submenu_page( self::SLUG, __( 'Subscribers', 'owldraft-newsletter' ), __( 'All subscribers', 'owldraft-newsletter' ), 'manage_options', self::SLUG, array( $this, 'render' ) );

		$this->hook = $hook;
		add_action( 'load-' . $hook, array( $this, 'load' ) );
	}

	/** @var Owldraft_Newsletter_Subscribers_Table|null The list, built before the page header. */
	private $table = null;

	/**
	 * Before any output: run a bulk or row action and redirect, as Posts
	 * does, and register Screen Options. The table is built here so its
	 * columns show in Screen Options too.
	 */
	public function load() {
		if ( isset( $_GET['edit'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- read-only view.
			return;
		}

		require_once OWLDRAFT_NEWSLETTER_DIR . 'inc/class-owldraft-newsletter-subscribers-table.php';

		add_screen_option(
			'per_page',
			array(
				'label'   => __( 'Subscribers per page', 'owldraft-newsletter' ),
				'default' => 20,
				'option'  => self::PER_PAGE_OPTION,
			)
		);

		$this->table = new Owldraft_Newsletter_Subscribers_Table();
		$action      = $this->table->current_action();

		if ( in_array( $action, array( 'delete', 'unsubscribe' ), true ) ) {
			check_admin_referer( 'bulk-subscribers' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'You are not allowed to change this.', 'owldraft-newsletter' ) );
			}

			$ids = isset( $_REQUEST['subscriber'] ) ? array_filter( array_map( 'absint', (array) $_REQUEST['subscriber'] ) ) : array();
			$this->bulk( $action, $ids );

			$back = wp_get_referer() ? wp_get_referer() : Owldraft_Newsletter_Subscribers_Table::url();
			wp_safe_redirect( remove_query_arg( array( 'action', 'action2', 'subscriber', '_wpnonce', '_wp_http_referer' ), $back ) );
			exit;
		}

		// Like edit.php: a filter or search submit carries the form's nonce
		// and referer; drop them so the address stays clean.
		if ( ! empty( $_GET['_wp_http_referer'] ) && isset( $_SERVER['REQUEST_URI'] ) ) {
			wp_safe_redirect( remove_query_arg( array( '_wp_http_referer', '_wpnonce', 'action', 'action2', 'filter_action' ), wp_unslash( $_SERVER['REQUEST_URI'] ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- only args removed, redirect is validated.
			exit;
		}

		$this->table->prepare_items();
	}

	/** Screen Options: keep the number, within reason. */
	public function save_per_page( $keep, $option, $value ) {
		return min( 999, max( 1, (int) $value ) );
	}

	/** Delete or unsubscribe, one by one: each change reaches Resend on its own. */
	private function bulk( $action, array $ids ) {
		$done = 0;

		foreach ( $ids as $id ) {
			$row = Owldraft_Newsletter_Subscribers::get( $id );

			if ( ! $row ) {
				continue;
			}

			if ( 'delete' === $action ) {
				$done += Owldraft_Newsletter_Subscribers::delete( $id ) ? 1 : 0;
			} elseif ( 'unsubscribed' !== $row->status && in_array( 'unsubscribed', Owldraft_Newsletter_Subscribers::allowed_statuses( $row->status ), true ) ) {
				$done += Owldraft_Newsletter_Subscribers::update( $id, array( 'status' => 'unsubscribed' ) ) ? 1 : 0;
			}
		}

		$this->notice(
			'success',
			'delete' === $action
				/* translators: %s: number of subscribers. */
				? sprintf( _n( '%s subscriber deleted.', '%s subscribers deleted.', $done, 'owldraft-newsletter' ), number_format_i18n( $done ) )
				/* translators: %s: number of subscribers. */
				: sprintf( _n( '%s subscriber unsubscribed.', '%s subscribers unsubscribed.', $done, 'owldraft-newsletter' ), number_format_i18n( $done ) )
		);
	}

	/** @return string This screen, keeping the given filters. */
	private function url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), array_filter( $args ) ), admin_url( 'admin.php' ) );
	}

	/* ---------------------------------------------------------------------
	 * Save.
	 * ------------------------------------------------------------------ */

	public function handle_post() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change this.', 'owldraft-newsletter' ) );
		}

		check_admin_referer( self::ACTION );

		// phpcs:disable WordPress.Security.NonceVerification -- checked above.
		$do   = isset( $_POST['owldraft_newsletter_do'] ) ? sanitize_key( wp_unslash( $_POST['owldraft_newsletter_do'] ) ) : '';
		$back = isset( $_POST['owldraft_newsletter_back'] ) ? esc_url_raw( wp_unslash( $_POST['owldraft_newsletter_back'] ) ) : '';

		if ( 'add' === $do ) {
			$email = isset( $_POST['owldraft_newsletter_email'] ) ? wp_unslash( $_POST['owldraft_newsletter_email'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- cleaned by clean_email().
			$first = isset( $_POST['owldraft_newsletter_first_name'] ) ? wp_unslash( $_POST['owldraft_newsletter_first_name'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- cleaned by clean_name().
			$last  = isset( $_POST['owldraft_newsletter_last_name'] ) ? wp_unslash( $_POST['owldraft_newsletter_last_name'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- cleaned by clean_name().
			$this->add( $email, $first, $last );
			$back = $this->url();
		} elseif ( 'save' === $do ) {
			$id   = isset( $_POST['owldraft_newsletter_id'] ) ? absint( $_POST['owldraft_newsletter_id'] ) : 0;
			$back = $this->save( $id ) ? $this->url( array( 'edit' => $id ) ) : $back;
		} elseif ( 'sync' === $do ) {
			$this->sync();
		} elseif ( 'delete' === $do ) {
			$this->delete( isset( $_POST['owldraft_newsletter_id'] ) ? absint( $_POST['owldraft_newsletter_id'] ) : 0 );
		}
		// phpcs:enable

		// wp_validate_redirect() passes '' through, and redirecting to '' does nothing.
		wp_safe_redirect( '' === $back ? $this->url() : wp_validate_redirect( $back, $this->url() ) );
		exit;
	}

	/**
	 * Added by hand means the site owner vouches for the address: active
	 * straight away, no confirmation email.
	 */
	private function add( $email, $first, $last ) {
		$id = Owldraft_Newsletter_Subscribers::add( $email, 'active', 'admin', $first, $last );

		if ( is_wp_error( $id ) ) {
			$this->notice( 'error', $id->get_error_message() );
			return;
		}

		/* translators: %s: email address. */
		$this->notice_synced( sprintf( __( '%s added as an active subscriber.', 'owldraft-newsletter' ), Owldraft_Newsletter_Subscribers::get( $id )->email ) );
	}

	/** @return bool Whether there is still a subscriber to go back to. */
	private function save( $id ) {
		$row = Owldraft_Newsletter_Subscribers::get( $id );

		if ( ! $row ) {
			$this->notice( 'error', __( 'That subscriber no longer exists.', 'owldraft-newsletter' ) );
			return false;
		}

		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- checked in handle_post(); names cleaned by clean_name().
		$fields = array(
			'first_name' => isset( $_POST['owldraft_newsletter_first_name'] ) ? wp_unslash( $_POST['owldraft_newsletter_first_name'] ) : '',
			'last_name'  => isset( $_POST['owldraft_newsletter_last_name'] ) ? wp_unslash( $_POST['owldraft_newsletter_last_name'] ) : '',
		);
		$status = isset( $_POST['owldraft_newsletter_status'] ) ? sanitize_key( wp_unslash( $_POST['owldraft_newsletter_status'] ) ) : $row->status;
		// phpcs:enable

		if ( in_array( $status, Owldraft_Newsletter_Subscribers::allowed_statuses( $row->status ), true ) ) {
			$fields['status'] = $status;
		}

		if ( ! Owldraft_Newsletter_Subscribers::update( $id, $fields ) ) {
			$this->notice( 'error', __( 'The changes could not be saved.', 'owldraft-newsletter' ) );
			return true;
		}

		$this->notice_synced( __( 'Saved.', 'owldraft-newsletter' ) );

		return true;
	}

	/** A success notice that also says what Resend made of the change. */
	private function notice_synced( $message ) {
		$pushed = Owldraft_Newsletter_Sync::pushed();

		if ( is_wp_error( $pushed ) ) {
			/* translators: 1: what was done. 2: Resend's error. */
			$this->notice( 'error', sprintf( __( '%1$s But Resend did not take the change: %2$s. "Sync to Resend now" will try again.', 'owldraft-newsletter' ), $message, $pushed->get_error_message() ) );
			return;
		}

		$this->notice( 'success', true === $pushed ? $message . ' ' . __( 'Synced to Resend.', 'owldraft-newsletter' ) : $message );
	}

	private function sync() {
		$done = Owldraft_Newsletter_Sync::run();

		if ( is_wp_error( $done ) ) {
			$this->notice( 'error', $done->get_error_message() );
			return;
		}

		if ( $done['errors'] ) {
			/* translators: %s: Resend's error messages. */
			$this->notice( 'error', sprintf( __( 'Synced in part. Resend said: %s', 'owldraft-newsletter' ), implode( ' / ', $done['errors'] ) ) );
			return;
		}

		/* translators: 1: contacts created. 2: updated. 3: added to the segment. 4: taken out of it. 5: unsubscribes brought back. */
		$this->notice( 'success', sprintf( __( 'Synced to Resend: %1$d created, %2$d updated, %3$d added to the segment, %4$d taken out, %5$d unsubscribes brought back.', 'owldraft-newsletter' ), $done['created'], $done['updated'], $done['joined'], $done['left'], $done['pulled'] ) );
	}

	/**
	 * Above the list, only when something needs doing: setup not run, or an
	 * import still on its way to Resend.
	 */
	private function sync_alert() {
		if ( ! Owldraft_Newsletter_Setup::is_done() ) {
			printf(
				'<div class="notice notice-warning inline"><p>%s</p></div>',
				sprintf(
					/* translators: %s: link to the setup step. */
					esc_html__( 'Subscribers are not synced to Resend yet: run %s first.', 'owldraft-newsletter' ),
					'<a href="' . esc_url( Owldraft_Newsletter_Admin::url( 'setup', array(), 'owldraft-newsletter-setup' ) ) . '">' . esc_html__( 'Newsletter → Setup', 'owldraft-newsletter' ) . '</a>'
				)
			);
			return;
		}

		$queued = count( Owldraft_Newsletter_Sync::queue() );

		if ( $queued ) {
			printf(
				'<div class="notice notice-warning inline"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
				/* translators: %s: number of subscribers. */
				esc_html( sprintf( _n( '%s imported subscriber is not in Resend yet.', '%s imported subscribers are not in Resend yet.', $queued, 'owldraft-newsletter' ), number_format_i18n( $queued ) ) ),
				esc_url( Owldraft_Newsletter_Import_Admin::url( 'sync' ) ),
				esc_html__( 'Carry on', 'owldraft-newsletter' )
			);
		}
	}

	/** Below the list: where Resend stands, and the button. */
	private function sync_status() {
		if ( ! Owldraft_Newsletter_Setup::is_done() ) {
			return;
		}

		$last = Owldraft_Newsletter_Sync::last();
		?>
		<div class="owldraft-newsletter-sync">
			<?php $this->form_open(); ?>
				<input type="hidden" name="owldraft_newsletter_do" value="sync" />
				<strong><?php esc_html_e( 'Resend', 'owldraft-newsletter' ); ?></strong>
				<span>
					<?php
					if ( ! $last ) {
						esc_html_e( 'Not synced yet.', 'owldraft-newsletter' );
					} else {
						printf(
							/* translators: 1: number of subscribers. 2: segment name. 3: time ago, e.g. "5 mins". */
							esc_html__( '%1$s in the %2$s segment · synced %3$s ago', 'owldraft-newsletter' ),
							esc_html( number_format_i18n( $last['in_segment'] ) ),
							esc_html( Owldraft_Newsletter_Setup::segment_name() ),
							esc_html( human_time_diff( $last['time'] ) )
						);
						if ( ! empty( $last['strangers'] ) ) {
							echo ' · ';
							/* translators: %s: number of contacts. */
							echo esc_html( sprintf( _n( '%s contact at Resend is not a subscriber here', '%s contacts at Resend are not subscribers here', $last['strangers'], 'owldraft-newsletter' ), number_format_i18n( $last['strangers'] ) ) );
						}
					}
					?>
				</span>
				<button type="submit" class="button"><?php esc_html_e( 'Sync to Resend now', 'owldraft-newsletter' ); ?></button>
			</form>
		</div>
		<?php
	}

	private function delete( $id ) {
		$row = Owldraft_Newsletter_Subscribers::get( $id );

		if ( ! $row || ! Owldraft_Newsletter_Subscribers::delete( $id ) ) {
			$this->notice( 'error', __( 'That subscriber could not be deleted. It may already be gone.', 'owldraft-newsletter' ) );
			return;
		}

		/* translators: %s: email address. */
		$this->notice( 'success', sprintf( __( '%s deleted.', 'owldraft-newsletter' ), $row->email ) );
	}

	/* ---------------------------------------------------------------------
	 * Export: every column we keep, as CSV, from the form on Import/Export
	 * (status, and search or source when given). The import reads it back.
	 * ------------------------------------------------------------------ */

	public function export() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'owldraft-newsletter' ) );
		}

		check_admin_referer( self::EXPORT );

		// phpcs:disable WordPress.Security.NonceVerification -- checked above.
		$args = array(
			'search'   => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
			'status'   => isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '',
			'source'   => isset( $_GET['source'] ) ? sanitize_key( wp_unslash( $_GET['source'] ) ) : '',
			'per_page' => 1000,
		);
		// phpcs:enable

		$date = function ( $gmt ) {
			return $gmt ? gmdate( 'Y-m-d\TH:i:s\Z', strtotime( $gmt . ' UTC' ) ) : '';
		};
		// A spreadsheet runs a cell that starts like a formula: a name is never one.
		$cell = function ( $value ) {
			return preg_match( '/^[=+\-@\t\r]/', $value ) ? "'" . $value : $value;
		};

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="subscribers-' . sanitize_file_name( wp_parse_url( home_url(), PHP_URL_HOST ) ) . '-' . gmdate( 'Y-m-d' ) . '.csv"' );

		// phpcs:disable WordPress.WP.AlternativeFunctions -- streaming to the response.
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" ); // So Excel reads names as UTF-8.
		fputcsv( $out, array( 'email', 'first_name', 'last_name', 'status', 'source', 'created_at', 'confirmed_at', 'unsubscribed_at' ), ',', '"', '' );

		for ( $page = 1; ; ++$page ) {
			$result = Owldraft_Newsletter_Subscribers::query( array( 'page' => $page ) + $args );

			foreach ( $result['rows'] as $row ) {
				fputcsv(
					$out,
					array(
						$row->email,
						$cell( $row->first_name ),
						$cell( $row->last_name ),
						$row->status,
						$row->source,
						$date( $row->created_at ),
						$date( $row->confirmed_at ),
						$date( $row->unsubscribed_at ),
					),
					',',
					'"',
					''
				);
			}

			if ( count( $result['rows'] ) < $args['per_page'] ) {
				break;
			}
		}

		fclose( $out );
		// phpcs:enable
		exit;
	}

	/* -- Notices survive the redirect in a short per-user transient. ----- */

	/** Also used by the import screen. */
	public static function notice( $type, $message ) {
		set_transient( 'owldraft_newsletter_notice_' . get_current_user_id(), array( $type, $message ), 60 );
	}

	public static function print_notice() {
		$key    = 'owldraft_newsletter_notice_' . get_current_user_id();
		$notice = get_transient( $key );

		if ( ! is_array( $notice ) ) {
			return;
		}

		delete_transient( $key );

		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( 'error' === $notice[0] ? 'error' : 'success' ),
			esc_html( $notice[1] )
		);
	}

	/* ---------------------------------------------------------------------
	 * Render.
	 * ------------------------------------------------------------------ */

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( isset( $_GET['edit'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- read-only view.
			$this->render_edit( absint( $_GET['edit'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}

		$table   = $this->table;
		$filters = Owldraft_Newsletter_Subscribers_Table::filters();
		$counts  = Owldraft_Newsletter_Subscribers::counts();
		?>
		<div class="wrap owldraft-newsletter">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Subscribers', 'owldraft-newsletter' ); ?></h1>
			<?php // Import and export are one-off jobs: they live under Subscribers → Import/Export, not here. ?>
			<a class="page-title-action owldraft-newsletter-add-toggle" href="#owldraft-newsletter-add" aria-controls="owldraft-newsletter-add" aria-expanded="false"><?php esc_html_e( 'Add subscriber', 'owldraft-newsletter' ); ?></a>
			<?php if ( '' !== $filters['search'] ) : ?>
				<span class="subtitle">
					<?php
					/* translators: %s: search keywords. */
					printf( esc_html__( 'Search results for: %s', 'owldraft-newsletter' ), '<strong>' . esc_html( $filters['search'] ) . '</strong>' );
					?>
				</span>
			<?php endif; ?>
			<hr class="wp-header-end" />

			<?php $this->print_notice(); ?>
			<?php $this->sync_alert(); ?>

			<?php // Rarely used, so closed until "Add subscriber" (or :target, without JS); open on an empty list. ?>
			<div id="owldraft-newsletter-add" class="owldraft-newsletter-add-panel <?php echo $counts['all'] ? '' : 'is-open'; ?>">
				<?php $this->form_open(); ?>
					<input type="hidden" name="owldraft_newsletter_do" value="add" />
					<div class="owldraft-newsletter-add-fields">
						<p>
							<label for="owldraft-newsletter-add-email"><?php esc_html_e( 'Email address', 'owldraft-newsletter' ); ?></label>
							<input type="email" id="owldraft-newsletter-add-email" name="owldraft_newsletter_email" placeholder="reader@example.com" required spellcheck="false" />
						</p>
						<p>
							<label for="owldraft-newsletter-add-first"><?php esc_html_e( 'First name', 'owldraft-newsletter' ); ?> <span class="description"><?php esc_html_e( '(optional)', 'owldraft-newsletter' ); ?></span></label>
							<input type="text" id="owldraft-newsletter-add-first" name="owldraft_newsletter_first_name" />
						</p>
						<p>
							<label for="owldraft-newsletter-add-last"><?php esc_html_e( 'Last name', 'owldraft-newsletter' ); ?> <span class="description"><?php esc_html_e( '(optional)', 'owldraft-newsletter' ); ?></span></label>
							<input type="text" id="owldraft-newsletter-add-last" name="owldraft_newsletter_last_name" />
						</p>
						<p>
							<button type="submit" class="button button-primary"><?php esc_html_e( 'Add subscriber', 'owldraft-newsletter' ); ?></button>
						</p>
					</div>
					<p class="description"><?php esc_html_e( 'Added as active, with no confirmation email. Only add people who asked to subscribe.', 'owldraft-newsletter' ); ?></p>
				</form>
			</div>

			<?php $table->views(); ?>

			<form id="owldraft-newsletter-subscribers-filter" method="get">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>" />
				<?php if ( $filters['status'] ) : ?>
					<input type="hidden" name="status" value="<?php echo esc_attr( $filters['status'] ); ?>" />
				<?php endif; ?>
				<?php $table->search_box( __( 'Search Subscribers', 'owldraft-newsletter' ), 'subscriber' ); ?>
				<?php $table->display(); ?>
			</form>

			<?php $this->sync_status(); ?>

			<p class="description owldraft-newsletter-how">
				<?php
				printf(
					/* translators: %s: the [owldraft_newsletter_subscribe] shortcode. */
					esc_html__( 'Readers subscribe with the Subscribe block (or %s) and confirm by email. They sign in with a link, no password, on the Account page that Setup makes.', 'owldraft-newsletter' ),
					'<code>[owldraft_newsletter_subscribe]</code>'
				);
				?>
			</p>
		</div>
		<?php
	}

	/* -- One subscriber ----------------------------------------------- */

	private function render_edit( $id ) {
		$row = Owldraft_Newsletter_Subscribers::get( $id );

		echo '<div class="wrap owldraft-newsletter owldraft-newsletter-edit">';
		echo '<p><a href="' . esc_url( $this->url() ) . '">' . esc_html__( '← All subscribers', 'owldraft-newsletter' ) . '</a></p>';

		if ( ! $row ) {
			echo '<h1>' . esc_html__( 'Subscriber not found', 'owldraft-newsletter' ) . '</h1></div>';
			return;
		}

		$statuses = Owldraft_Newsletter_Subscribers::statuses();
		$allowed  = Owldraft_Newsletter_Subscribers::allowed_statuses( $row->status );
		$date     = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$when     = function ( $gmt ) use ( $date ) {
			return $gmt ? get_date_from_gmt( $gmt, $date ) : '—';
		};
		?>
			<h1><?php echo esc_html( Owldraft_Newsletter_Subscribers::full_name( $row ) ? Owldraft_Newsletter_Subscribers::full_name( $row ) : $row->email ); ?></h1>

			<?php $this->print_notice(); ?>

			<?php $this->form_open(); ?>
				<input type="hidden" name="owldraft_newsletter_do" value="save" />
				<input type="hidden" name="owldraft_newsletter_id" value="<?php echo esc_attr( $row->id ); ?>" />
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Email', 'owldraft-newsletter' ); ?></th>
						<td>
							<code><?php echo esc_html( $row->email ); ?></code>
							<p class="description"><?php esc_html_e( 'The email is how this person is known here and at Resend, so it cannot be changed. To use another address, add it as a new subscriber and delete this one.', 'owldraft-newsletter' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="owldraft-newsletter-first"><?php esc_html_e( 'First name', 'owldraft-newsletter' ); ?></label></th>
						<td><input type="text" id="owldraft-newsletter-first" class="regular-text" name="owldraft_newsletter_first_name" value="<?php echo esc_attr( $row->first_name ); ?>" maxlength="100" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="owldraft-newsletter-last"><?php esc_html_e( 'Last name', 'owldraft-newsletter' ); ?></label></th>
						<td><input type="text" id="owldraft-newsletter-last" class="regular-text" name="owldraft_newsletter_last_name" value="<?php echo esc_attr( $row->last_name ); ?>" maxlength="100" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="owldraft-newsletter-status"><?php esc_html_e( 'Status', 'owldraft-newsletter' ); ?></label></th>
						<td>
							<select id="owldraft-newsletter-status" name="owldraft_newsletter_status" <?php disabled( count( $allowed ) < 2 ); ?>>
								<?php foreach ( $allowed as $key ) : ?>
									<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $row->status, $key ); ?>><?php echo esc_html( $statuses[ $key ] ); ?></option>
								<?php endforeach; ?>
							</select>
							<?php if ( in_array( $row->status, array( 'unsubscribed', 'bounced' ), true ) ) : ?>
								<p class="description"><?php esc_html_e( 'Only the reader can subscribe again, from a subscribe form. That is their consent, not ours to give.', 'owldraft-newsletter' ); ?></p>
							<?php elseif ( 'pending' === $row->status ) : ?>
								<p class="description"><?php esc_html_e( 'Pending means they have not opened their confirmation link yet. Set Active only if they asked you directly.', 'owldraft-newsletter' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'At Resend', 'owldraft-newsletter' ); ?></th>
						<td><?php $this->resend_status( $row ); ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'History', 'owldraft-newsletter' ); ?></th>
						<td class="owldraft-newsletter-history">
							<?php
							/* translators: 1: date. 2: source, e.g. form. */
							echo esc_html( sprintf( __( 'Added %1$s, from %2$s', 'owldraft-newsletter' ), $when( $row->created_at ), $row->source ? $row->source : '—' ) ) . '<br />';
							/* translators: %s: date. */
							echo esc_html( sprintf( __( 'Confirmed %s', 'owldraft-newsletter' ), $when( $row->confirmed_at ) ) ) . '<br />';
							/* translators: %s: date. */
							echo esc_html( sprintf( __( 'Unsubscribed %s', 'owldraft-newsletter' ), $when( $row->unsubscribed_at ) ) );
							?>
						</td>
					</tr>
				</table>
				<?php submit_button( __( 'Save changes', 'owldraft-newsletter' ) ); ?>
			</form>
		</div>
		<?php
	}

	/** What Resend knows about this person, read live. */
	private function resend_status( $row ) {
		if ( ! Owldraft_Newsletter_Sync::ready() ) {
			esc_html_e( 'Not synced: Resend is not connected and set up yet.', 'owldraft-newsletter' );
			return;
		}

		$contact = Owldraft_Newsletter_Resend::contact( $row->email );

		if ( is_wp_error( $contact ) ) {
			echo esc_html( $contact->get_error_message() );
			return;
		}

		if ( ! $contact ) {
			echo esc_html( 'active' === $row->status ? __( 'Not a contact yet. Saving, or Sync to Resend now, adds them.', 'owldraft-newsletter' ) : __( 'Not a contact. Only active subscribers are sent to Resend.', 'owldraft-newsletter' ) );
			return;
		}

		$segments = Owldraft_Newsletter_Resend::request( 'GET', '/contacts/' . rawurlencode( $row->email ) . '/segments' );
		$in       = ! is_wp_error( $segments ) && in_array( Owldraft_Newsletter_Setup::segment_id(), array_column( isset( $segments['data'] ) ? $segments['data'] : array(), 'id' ), true );
		$name     = trim( $contact['first_name'] . ' ' . $contact['last_name'] );

		printf(
			'<span class="owldraft-newsletter-pill %1$s">%2$s</span> %3$s',
			empty( $contact['unsubscribed'] ) && $in ? 'is-ready' : 'is-waiting',
			esc_html( empty( $contact['unsubscribed'] ) ? __( 'Subscribed', 'owldraft-newsletter' ) : __( 'Unsubscribed', 'owldraft-newsletter' ) ),
			esc_html(
				/* translators: 1: segment name. 2: the name Resend has. */
				sprintf( $in ? __( 'in %1$s · name: %2$s', 'owldraft-newsletter' ) : __( 'not in %1$s · name: %2$s', 'owldraft-newsletter' ), Owldraft_Newsletter_Setup::segment_name(), '' !== $name ? $name : '—' )
			)
		);
	}

	private function form_open() {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>" />
			<?php wp_nonce_field( self::ACTION, '_wpnonce', false ); ?>
		<?php
	}
}
