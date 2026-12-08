<?php
/**
 * Admin screens: conversation inbox, one conversation, settings.
 *
 * @package Magna_Website_Chat
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin.
 */
class Magna_WSC_Admin {

	const SLUG = 'magna-website-chat';

	/**
	 * Capability for the inbox. Filterable so owners can let other staff answer chats.
	 *
	 * @return string
	 */
	public static function cap() {
		/**
		 * Filters the capability needed to read and answer conversations.
		 *
		 * @param string $capability Default manage_options.
		 */
		return (string) apply_filters( 'magna_wsc_capability', 'manage_options' );
	}

	/**
	 * Registers hooks.
	 */
	public static function hooks() {
		require_once MAGNA_WSC_DIR . 'includes/class-magna-wsc-list-table.php';
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_magna_wsc_reply', array( __CLASS__, 'reply' ) );
		add_action( 'admin_post_magna_wsc_status', array( __CLASS__, 'change_status' ) );
		add_action( 'admin_post_magna_wsc_export', array( __CLASS__, 'export_csv' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( MAGNA_WSC_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG . '-settings' ) ) . '">' . esc_html__( 'Settings', 'magna-website-chat' ) . '</a>' );
		return $links;
	}

	/**
	 * Admin menu.
	 */
	public static function menu() {
		$counts = Magna_WSC_DB::status_counts();
		$new    = (int) $counts['new'];
		/**
		 * Filters the admin menu title.
		 *
		 * @param string $title Menu title.
		 */
		$title  = (string) apply_filters( 'magna_wsc_menu_title', __( 'Website Chat', 'magna-website-chat' ) );
		$bubble = $new ? ' <span class="awaiting-mod count-' . $new . '"><span class="pending-count">' . number_format_i18n( $new ) . '</span></span>' : '';

		$hook = add_menu_page( $title, esc_html( $title ) . $bubble, self::cap(), self::SLUG, array( __CLASS__, 'page_inbox' ), 'dashicons-format-chat', 58 );
		add_submenu_page( self::SLUG, __( 'Inbox', 'magna-website-chat' ), __( 'Inbox', 'magna-website-chat' ) . $bubble, self::cap(), self::SLUG, array( __CLASS__, 'page_inbox' ) );
		add_submenu_page( self::SLUG, __( 'Settings', 'magna-website-chat' ), __( 'Settings', 'magna-website-chat' ), 'manage_options', self::SLUG . '-settings', array( __CLASS__, 'page_settings' ) );
		if ( $hook ) {
			add_action( 'load-' . $hook, array( __CLASS__, 'handle_bulk' ) );
		}
	}

	/**
	 * Admin CSS/JS, only on this plugin's screens.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function assets( $hook ) {
		if ( false === strpos( $hook, self::SLUG ) ) {
			return;
		}
		wp_enqueue_style( 'magna-wsc-admin', MAGNA_WSC_URL . 'assets/css/admin.css', array(), MAGNA_WSC_VERSION );
		wp_enqueue_script( 'magna-wsc-admin', MAGNA_WSC_URL . 'assets/js/admin.js', array( 'wp-api-fetch' ), MAGNA_WSC_VERSION, true );
		if ( false !== strpos( $hook, self::SLUG . '-settings' ) ) {
			wp_enqueue_style( 'wp-color-picker' );
			wp_enqueue_script(
				'magna-wsc-settings',
				MAGNA_WSC_URL . 'assets/js/settings.js',
				array( 'jquery', 'wp-color-picker' ),
				MAGNA_WSC_VERSION,
				true
			);
		}
	}

	/**
	 * One message as admin HTML.
	 *
	 * @param array $row Message row.
	 * @return string
	 */
	public static function message_html( $row ) {
		$labels = array(
			'visitor' => __( 'Visitor', 'magna-website-chat' ),
			'agent'   => __( 'Team', 'magna-website-chat' ),
			'bot'     => __( 'Automatic answer', 'magna-website-chat' ),
		);
		$who    = isset( $labels[ $row['sender'] ] ) ? $labels[ $row['sender'] ] : $row['sender'];
		if ( 'agent' === $row['sender'] && $row['author_id'] ) {
			$user = get_userdata( (int) $row['author_id'] );
			$who  = $user ? $user->display_name : $who;
		}
		if ( 'bot' === $row['sender'] && '' !== $row['source'] ) {
			$who .= ' (' . $row['source'] . ')';
		}
		$ts = (int) strtotime( $row['created_at'] . ' UTC' );
		return sprintf(
			'<div class="magna-wsc-msg magna-wsc-msg--%1$s" data-id="%2$d"><div class="magna-wsc-msg__meta">%3$s · %4$s</div><div class="magna-wsc-msg__body">%5$s</div></div>',
			esc_attr( $row['sender'] ),
			(int) $row['id'],
			esc_html( $who ),
			esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $ts ) ),
			nl2br( esc_html( $row['body'] ) )
		);
	}

	/**
	 * Saves a reply from the conversation screen.
	 */
	public static function reply() {
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'magna-website-chat' ), 403 );
		}
		$id = isset( $_POST['thread'] ) ? absint( $_POST['thread'] ) : 0;
		check_admin_referer( 'magna_wsc_reply_' . $id );
		$text = isset( $_POST['reply'] ) ? trim( sanitize_textarea_field( wp_unslash( $_POST['reply'] ) ) ) : '';
		$done = 0;
		if ( $id && '' !== $text ) {
			$done = Magna_WSC_Chat::agent_reply( $id, mb_substr( $text, 0, 4000 ), get_current_user_id() ) ? 1 : 0;
		}
		if ( $id && ! empty( $_POST['close_after'] ) ) {
			Magna_WSC_DB::set_status( array( $id ), 'closed' );
		}
		wp_safe_redirect( add_query_arg( 'magna_wsc_sent', $done, Magna_WSC_Chat::admin_link( $id ) ) );
		exit;
	}

	/**
	 * Changes status from a row link or a button.
	 */
	public static function change_status() {
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'magna-website-chat' ), 403 );
		}
		check_admin_referer( 'magna_wsc_status' );
		$status = isset( $_REQUEST['status'] ) ? sanitize_key( wp_unslash( $_REQUEST['status'] ) ) : '';
		$ids    = isset( $_REQUEST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_REQUEST['ids'] ) ) : array();
		$done   = Magna_WSC_DB::set_status( $ids, $status );
		$back   = wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=' . self::SLUG );
		wp_safe_redirect( add_query_arg( 'magna_wsc_done', $done, remove_query_arg( array( 'magna_wsc_done', 'magna_wsc_sent' ), $back ) ) );
		exit;
	}

	/**
	 * Bulk actions from the inbox table.
	 */
	public static function handle_bulk() {
		if ( ! isset( $_POST['ids'], $_POST['_wpnonce'] ) ) {
			return;
		}
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'magna-website-chat' ), 403 );
		}
		check_admin_referer( 'bulk-magna_wsc_threads' );
		$action = '';
		foreach ( array( 'action', 'action2' ) as $field ) {
			if ( isset( $_POST[ $field ] ) && '-1' !== $_POST[ $field ] ) {
				$action = sanitize_key( wp_unslash( $_POST[ $field ] ) );
				break;
			}
		}
		$map  = array(
			'mark_open' => 'open',
			'mark_new'  => 'new',
			'close'     => 'closed',
			'hide'      => 'hidden',
			'unhide'    => 'open',
		);
		$done = 0;
		if ( isset( $map[ $action ] ) ) {
			$done = Magna_WSC_DB::set_status( array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ), $map[ $action ] );
		}
		$back = wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=' . self::SLUG );
		wp_safe_redirect( add_query_arg( 'magna_wsc_done', $done, remove_query_arg( 'magna_wsc_done', $back ) ) );
		exit;
	}

	/**
	 * Downloads conversations (not hidden) as CSV.
	 */
	public static function export_csv() {
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'magna-website-chat' ), 403 );
		}
		check_admin_referer( 'magna_wsc_export' );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=chat-conversations-' . gmdate( 'Y-m-d' ) . '.csv' );
		$rows   = array();
		$rows[] = array( 'id', 'started_utc', 'last_activity_utc', 'status', 'name', 'email', 'phone', 'page', 'after_hours', 'messages', 'transcript' );
		$page   = 1;
		do {
			$result = Magna_WSC_DB::query_threads(
				array(
					'status'   => 'all',
					'per_page' => 200,
					'page'     => $page,
				)
			);
			$batch  = count( $result['rows'] );
			foreach ( $result['rows'] as $t ) {
				$lines = array();
				foreach ( Magna_WSC_DB::messages( (int) $t['id'], 0, 500 ) as $m ) {
					$lines[] = '[' . $m['sender'] . '] ' . $m['body'];
				}
				$rows[] = array( $t['id'], $t['created_at'], $t['updated_at'], $t['status'], $t['name'], $t['email'], $t['phone'], $t['page_url'], $t['after_hours'], $t['message_count'], implode( "\n", $lines ) );
			}
			++$page;
		} while ( 200 === $batch && $page < 100 );

		$out = '';
		foreach ( $rows as $row ) {
			$cells = array();
			foreach ( $row as $cell ) {
				$cell = (string) $cell;
				// Stop spreadsheet formula injection.
				if ( '' !== $cell && in_array( $cell[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
					$cell = "'" . $cell;
				}
				$cells[] = '"' . str_replace( '"', '""', $cell ) . '"';
			}
			$out .= implode( ',', $cells ) . "\r\n";
		}
		echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV download, every cell quoted above.
		exit;
	}

	/**
	 * Inbox screen, or one conversation when ?thread= is set.
	 */
	public static function page_inbox() {
		if ( ! current_user_can( self::cap() ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen switch; viewing does not change state.
		$thread_id = isset( $_GET['thread'] ) ? absint( wp_unslash( $_GET['thread'] ) ) : 0;
		if ( $thread_id ) {
			self::page_thread( $thread_id );
			return;
		}
		$s     = Magna_WSC_Settings::get();
		$stats = Magna_WSC_DB::stats( 30 );
		$table = new Magna_WSC_List_Table();
		$table->prepare_items();
		?>
		<div class="wrap magna-wsc-admin">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Chat inbox', 'magna-website-chat' ); ?></h1>
			<a class="page-title-action" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=magna_wsc_export' ), 'magna_wsc_export' ) ); ?>"><?php esc_html_e( 'Download CSV', 'magna-website-chat' ); ?></a>
			<hr class="wp-header-end">
			<?php self::done_notice(); ?>
			<div class="magna-wsc-status-row">
				<?php if ( empty( $s['enabled'] ) ) : ?>
					<span class="magna-wsc-pill magna-wsc-pill--hidden"><?php esc_html_e( 'Chat is off', 'magna-website-chat' ); ?></span>
				<?php elseif ( Magna_WSC_Hours::is_open() ) : ?>
					<span class="magna-wsc-pill magna-wsc-pill--live"><?php esc_html_e( 'Chat is on · Open now', 'magna-website-chat' ); ?></span>
				<?php else : ?>
					<span class="magna-wsc-pill magna-wsc-pill--closed"><?php esc_html_e( 'Chat is on · Outside business hours', 'magna-website-chat' ); ?></span>
				<?php endif; ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG . '-settings' ) ); ?>"><?php esc_html_e( 'Change settings', 'magna-website-chat' ); ?></a>
			</div>
			<div class="magna-wsc-cards">
				<?php
				$cards = array(
					array( $stats['chats'], __( 'Conversations', 'magna-website-chat' ) ),
					array( $stats['leads'], __( 'Left an email or phone', 'magna-website-chat' ) ),
					array( $stats['after_hours'], __( 'Started after hours', 'magna-website-chat' ) ),
					array( $stats['quick'], __( 'Quick answers used', 'magna-website-chat' ) ),
				);
				foreach ( $cards as $card ) :
					?>
					<div class="magna-wsc-card"><span class="magna-wsc-card__n"><?php echo esc_html( number_format_i18n( $card[0] ) ); ?></span><span class="magna-wsc-card__l"><?php echo esc_html( $card[1] ); ?></span></div>
				<?php endforeach; ?>
				<p class="magna-wsc-muted magna-wsc-cards__note"><?php esc_html_e( 'Last 30 days', 'magna-website-chat' ); ?></p>
			</div>
			<?php
			/**
			 * Fires above the inbox table.
			 */
			do_action( 'magna_wsc_inbox_before' );
			?>
			<form method="get">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>">
				<?php
				$table->views();
				$table->search_box( __( 'Search conversations', 'magna-website-chat' ), 'magna-wsc-search' );
				?>
			</form>
			<form method="post">
				<?php $table->display(); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * "Done" notice after actions.
	 */
	private static function done_notice() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display-only flags set by our own redirects.
		if ( isset( $_GET['magna_wsc_done'] ) ) {
			$n = absint( $_GET['magna_wsc_done'] );
			/* translators: %s: number of conversations. */
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( _n( '%s conversation updated.', '%s conversations updated.', $n, 'magna-website-chat' ), number_format_i18n( $n ) ) ) . '</p></div>';
		}
		if ( isset( $_GET['magna_wsc_sent'] ) ) {
			if ( absint( $_GET['magna_wsc_sent'] ) ) {
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Reply sent.', 'magna-website-chat' ) . '</p></div>';
			} else {
				echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'The reply was empty, so nothing was sent.', 'magna-website-chat' ) . '</p></div>';
			}
		}
		// phpcs:enable
	}

	/**
	 * One conversation.
	 *
	 * @param int $thread_id Thread id.
	 */
	private static function page_thread( $thread_id ) {
		$thread = Magna_WSC_DB::get_thread( $thread_id );
		if ( ! $thread ) {
			echo '<div class="wrap"><h1>' . esc_html__( 'Conversation not found', 'magna-website-chat' ) . '</h1></div>';
			return;
		}
		// Viewing is side-effect free. Mark-as-read uses a nonce + capability check (REST POST or the button below).
		$s        = Magna_WSC_Settings::get();
		$messages = Magna_WSC_DB::messages( $thread_id, 0, 500 );
		$last_id  = $messages ? (int) $messages[ count( $messages ) - 1 ]['id'] : 0;
		$name     = '' !== $thread['name'] ? $thread['name'] : __( 'Visitor', 'magna-website-chat' ) . ' #' . $thread_id;
		$labels   = Magna_WSC_List_Table::status_labels();
		$nonce    = wp_create_nonce( 'magna_wsc_status' );
		?>
		<div class="wrap magna-wsc-admin">
			<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ); ?>">&larr; <?php esc_html_e( 'Back to inbox', 'magna-website-chat' ); ?></a></p>
			<h1><?php echo esc_html( $name ); ?> <span class="magna-wsc-pill magna-wsc-pill--<?php echo esc_attr( $thread['status'] ); ?>" data-open-label="<?php echo esc_attr( $labels['open'] ); ?>"><?php echo esc_html( isset( $labels[ $thread['status'] ] ) ? $labels[ $thread['status'] ] : $thread['status'] ); ?></span></h1>
			<?php self::done_notice(); ?>
			<div class="magna-wsc-thread">
				<div class="magna-wsc-thread__main">
					<div class="magna-wsc-log" id="magna-wsc-log" data-thread="<?php echo esc_attr( $thread_id ); ?>" data-last="<?php echo esc_attr( $last_id ); ?>" data-status="<?php echo esc_attr( $thread['status'] ); ?>" aria-live="polite">
						<?php
						foreach ( $messages as $row ) {
							echo self::message_html( $row ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built with esc_* in message_html().
						}
						?>
					</div>
					<form class="magna-wsc-reply" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="magna_wsc_reply">
						<input type="hidden" name="thread" value="<?php echo esc_attr( $thread_id ); ?>">
						<?php wp_nonce_field( 'magna_wsc_reply_' . $thread_id ); ?>
						<label class="screen-reader-text" for="magna-wsc-reply-text"><?php esc_html_e( 'Your reply', 'magna-website-chat' ); ?></label>
						<textarea id="magna-wsc-reply-text" name="reply" rows="4" class="large-text" placeholder="<?php esc_attr_e( 'Write a reply…', 'magna-website-chat' ); ?>" required></textarea>
						<p>
							<?php submit_button( __( 'Send reply', 'magna-website-chat' ), 'primary', 'submit', false ); ?>
							<label class="magna-wsc-inline"><input type="checkbox" name="close_after" value="1"> <?php esc_html_e( 'Close the conversation after sending', 'magna-website-chat' ); ?></label>
						</p>
						<p class="description">
							<?php
							if ( ! empty( $s['email_replies'] ) && is_email( $thread['email'] ) ) {
								/* translators: %s: visitor email. */
								echo esc_html( sprintf( __( 'Your reply shows in the chat window and is also emailed to %s.', 'magna-website-chat' ), $thread['email'] ) );
							} else {
								esc_html_e( 'Your reply shows in the visitor\'s chat window the next time it is open.', 'magna-website-chat' );
							}
							?>
						</p>
					</form>
				</div>
				<aside class="magna-wsc-thread__side">
					<h2><?php esc_html_e( 'Visitor', 'magna-website-chat' ); ?></h2>
					<dl>
						<dt><?php esc_html_e( 'Name', 'magna-website-chat' ); ?></dt><dd><?php echo esc_html( '' !== $thread['name'] ? $thread['name'] : __( 'None', 'magna-website-chat' ) ); ?></dd>
						<dt><?php esc_html_e( 'Email', 'magna-website-chat' ); ?></dt>
						<dd>
							<?php if ( is_email( $thread['email'] ) ) : ?>
								<a href="<?php echo esc_url( 'mailto:' . $thread['email'] ); ?>"><?php echo esc_html( $thread['email'] ); ?></a>
							<?php else : ?>
								<?php esc_html_e( 'None', 'magna-website-chat' ); ?>
							<?php endif; ?>
						</dd>
						<dt><?php esc_html_e( 'Phone', 'magna-website-chat' ); ?></dt>
						<dd>
							<?php if ( '' !== $thread['phone'] ) : ?>
								<a href="<?php echo esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $thread['phone'] ) ); ?>"><?php echo esc_html( $thread['phone'] ); ?></a>
							<?php else : ?>
								<?php esc_html_e( 'None', 'magna-website-chat' ); ?>
							<?php endif; ?>
						</dd>
						<dt><?php esc_html_e( 'Started on', 'magna-website-chat' ); ?></dt>
						<dd>
							<?php if ( '' !== $thread['page_url'] ) : ?>
								<a href="<?php echo esc_url( $thread['page_url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( (string) wp_parse_url( $thread['page_url'], PHP_URL_PATH ) ); ?></a>
							<?php else : ?>
								<?php esc_html_e( 'None', 'magna-website-chat' ); ?>
							<?php endif; ?>
						</dd>
						<dt><?php esc_html_e( 'Started', 'magna-website-chat' ); ?></dt>
						<dd><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) strtotime( $thread['created_at'] . ' UTC' ) ) ); ?><?php echo $thread['after_hours'] ? ' · ' . esc_html__( 'after hours', 'magna-website-chat' ) : ''; ?></dd>
					</dl>
					<?php
					/**
					 * Fires in the conversation sidebar. Add-ons show extra details here.
					 *
					 * @param array $thread Thread row.
					 */
					do_action( 'magna_wsc_thread_sidebar', $thread );
					?>
					<p class="magna-wsc-actions">
						<?php
						if ( 'new' === $thread['status'] ) {
							printf(
								'<a class="button button-primary magna-wsc-mark-read" href="%1$s">%2$s</a> ',
								esc_url( admin_url( 'admin-post.php?action=magna_wsc_status&status=open&ids[]=' . $thread_id . '&_wpnonce=' . $nonce ) ),
								esc_html__( 'Mark as read', 'magna-website-chat' )
							);
						}
						$buttons = array(
							'closed' => __( 'Close', 'magna-website-chat' ),
							'open'   => __( 'Reopen', 'magna-website-chat' ),
							'hidden' => __( 'Hide (spam)', 'magna-website-chat' ),
						);
						foreach ( $buttons as $status => $label ) {
							if ( $status === $thread['status'] || ( 'open' === $status && 'closed' !== $thread['status'] && 'hidden' !== $thread['status'] ) ) {
								continue;
							}
							printf(
								'<a class="button" href="%1$s">%2$s</a> ',
								esc_url( admin_url( 'admin-post.php?action=magna_wsc_status&status=' . $status . '&ids[]=' . $thread_id . '&_wpnonce=' . $nonce ) ),
								esc_html( $label )
							);
						}
						?>
					</p>
				</aside>
			</div>
		</div>
		<?php
	}

	/**
	 * Registers the settings and fields.
	 */
	public static function register_settings() {
		register_setting(
			'magna_wsc',
			Magna_WSC_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'Magna_WSC_Settings', 'sanitize' ),
				'default'           => array(),
			)
		);
		$page     = self::SLUG . '-settings';
		$sections = array(
			'magna_wsc_main'    => __( 'Chat window', 'magna-website-chat' ),
			'magna_wsc_hours'   => __( 'Business hours', 'magna-website-chat' ),
			'magna_wsc_answers' => __( 'Quick answers', 'magna-website-chat' ),
			'magna_wsc_leads'   => __( 'Contact details and email alerts', 'magna-website-chat' ),
			'magna_wsc_privacy' => __( 'Privacy and data', 'magna-website-chat' ),
		);
		foreach ( $sections as $id => $title ) {
			add_settings_section( $id, $title, array( __CLASS__, 'section_intro' ), $page );
		}
		$fields = array(
			array( 'enabled', __( 'Show the chat', 'magna-website-chat' ), 'checkbox', 'magna_wsc_main', __( 'Show the chat bubble on your site.', 'magna-website-chat' ) ),
			array( 'business_name', __( 'Business name', 'magna-website-chat' ), 'text', 'magna_wsc_main', '' ),
			array( 'title', __( 'Window title', 'magna-website-chat' ), 'text', 'magna_wsc_main', '' ),
			array( 'greeting', __( 'Greeting', 'magna-website-chat' ), 'textarea', 'magna_wsc_main', __( 'The first message visitors see.', 'magna-website-chat' ) ),
			array( 'reply_time', __( 'Reply time note', 'magna-website-chat' ), 'text', 'magna_wsc_main', __( 'Shown under the title while you are open.', 'magna-website-chat' ) ),
			array( 'accent', __( 'Main color', 'magna-website-chat' ), 'color', 'magna_wsc_main', '' ),
			array( 'position', __( 'Bubble position', 'magna-website-chat' ), 'position', 'magna_wsc_main', '' ),
			array( 'show_mobile', __( 'Phones and tablets', 'magna-website-chat' ), 'checkbox', 'magna_wsc_main', __( 'Show the chat on small screens. It opens full screen there.', 'magna-website-chat' ) ),
			array( 'phone', __( 'Phone number', 'magna-website-chat' ), 'text', 'magna_wsc_main', __( 'Optional. Shows a "Call us" button in the chat window and fills {phone} in answers.', 'magna-website-chat' ) ),
			array( 'public_email', __( 'Public email', 'magna-website-chat' ), 'email', 'magna_wsc_main', __( 'Optional. Shows an "Email us" button and fills {email} in answers.', 'magna-website-chat' ) ),
			array( 'use_hours', __( 'Use business hours', 'magna-website-chat' ), 'checkbox', 'magna_wsc_hours', __( 'Show "Online" during your hours and "Away" outside them. Turn off to always show "Online".', 'magna-website-chat' ) ),
			array( 'hours', __( 'Hours', 'magna-website-chat' ), 'hours', 'magna_wsc_hours', '' ),
			array( 'offline_mode', __( 'Outside business hours', 'magna-website-chat' ), 'offline', 'magna_wsc_hours', '' ),
			array( 'away_message', __( 'Away message', 'magna-website-chat' ), 'textarea', 'magna_wsc_hours', __( 'Sent after the first message outside business hours.', 'magna-website-chat' ) ),
			array( 'thanks_message', __( 'First reply during hours', 'magna-website-chat' ), 'textarea', 'magna_wsc_hours', __( 'Sent after the first message during business hours when no quick answer fits. Leave empty to send nothing.', 'magna-website-chat' ) ),
			array( 'faqs', __( 'Answers', 'magna-website-chat' ), 'faqs', 'magna_wsc_answers', '' ),
			array( 'contact_mode', __( 'Ask for contact details', 'magna-website-chat' ), 'contact', 'magna_wsc_leads', '' ),
			array( 'ask_phone', __( 'Phone field', 'magna-website-chat' ), 'checkbox', 'magna_wsc_leads', __( 'Also ask for a phone number (always optional).', 'magna-website-chat' ) ),
			array( 'notify', __( 'Email alerts', 'magna-website-chat' ), 'checkbox', 'magna_wsc_leads', __( 'Email me when a visitor sends a message (at most one email per conversation every 10 minutes).', 'magna-website-chat' ) ),
			array( 'notify_email', __( 'Send alerts to', 'magna-website-chat' ), 'email', 'magna_wsc_leads', '' ),
			array( 'email_replies', __( 'Email my replies', 'magna-website-chat' ), 'checkbox', 'magna_wsc_leads', __( 'When a visitor left an email address, also send them your replies by email.', 'magna-website-chat' ) ),
			array( 'consent_note', __( 'Note under the chat', 'magna-website-chat' ), 'textarea', 'magna_wsc_privacy', __( 'Shown at the bottom of the chat window with a link to your privacy policy page (if you have one).', 'magna-website-chat' ) ),
			array( 'hide_paths', __( 'Hide on these pages', 'magna-website-chat' ), 'paths', 'magna_wsc_privacy', __( 'One path per line, for example /checkout/. The chat is hidden on every address that starts with it.', 'magna-website-chat' ) ),
			array( 'retention_days', __( 'Delete old conversations', 'magna-website-chat' ), 'number', 'magna_wsc_privacy', __( 'Days to keep conversations. 0 keeps them until you delete them.', 'magna-website-chat' ) ),
			array( 'delete_on_uninstall', __( 'Remove data on delete', 'magna-website-chat' ), 'checkbox', 'magna_wsc_privacy', __( 'Delete all conversations and settings when the plugin is deleted. Leave this off to keep them if you reinstall.', 'magna-website-chat' ) ),
		);
		foreach ( $fields as $field ) {
			add_settings_field(
				'magna_wsc_' . $field[0],
				$field[1],
				array( __CLASS__, 'field' ),
				$page,
				$field[3],
				array(
					'key'       => $field[0],
					'type'      => $field[2],
					'help'      => $field[4],
					'label_for' => in_array( $field[2], array( 'checkbox', 'position', 'hours', 'faqs', 'offline', 'contact' ), true ) ? '' : 'magna_wsc_' . $field[0],
				)
			);
		}
	}

	/**
	 * Section intros.
	 *
	 * @param array $section Section.
	 */
	public static function section_intro( $section ) {
		$texts = array(
			/* translators: %s: time zone name. */
			'magna_wsc_hours'   => sprintf( __( 'Times use your site time zone (%s), set in Settings > General.', 'magna-website-chat' ), wp_timezone_string() ),
			'magna_wsc_answers' => __( 'Short answers to the questions you hear most. They show as buttons in the chat, and a typed question that contains a keyword gets the answer straight away. You can use {hours}, {phone}, {email} and {business} in answers.', 'magna-website-chat' ),
			'magna_wsc_leads'   => __( 'Every conversation and the details visitors give you are saved in Website Chat > Inbox on your own site.', 'magna-website-chat' ),
		);
		if ( isset( $texts[ $section['id'] ] ) ) {
			echo '<p>' . esc_html( $texts[ $section['id'] ] ) . '</p>';
		}
	}

	/**
	 * Renders one settings field.
	 *
	 * @param array $args key, type, help.
	 */
	public static function field( $args ) {
		$s     = Magna_WSC_Settings::get();
		$key   = $args['key'];
		$name  = Magna_WSC_Settings::OPTION . '[' . $key . ']';
		$id    = 'magna_wsc_' . $key;
		$value = isset( $s[ $key ] ) ? $s[ $key ] : '';

		switch ( $args['type'] ) {
			case 'textarea':
				printf( '<textarea class="large-text" rows="3" id="%1$s" name="%2$s">%3$s</textarea>', esc_attr( $id ), esc_attr( $name ), esc_textarea( $value ) );
				break;
			case 'paths':
				printf( '<textarea class="large-text code" rows="3" id="%1$s" name="%2$s" placeholder="/checkout/">%3$s</textarea>', esc_attr( $id ), esc_attr( $name ), esc_textarea( $value ) );
				break;
			case 'checkbox':
				printf( '<label><input type="checkbox" id="%1$s" name="%2$s" value="1" %3$s> %4$s</label>', esc_attr( $id ), esc_attr( $name ), checked( 1, (int) $value, false ), esc_html( $args['help'] ) );
				return;
			case 'color':
				printf( '<input type="text" class="magna-wsc-color" id="%1$s" name="%2$s" value="%3$s" data-default-color="#1f4fd8">', esc_attr( $id ), esc_attr( $name ), esc_attr( $value ) );
				break;
			case 'number':
				printf( '<input type="number" min="0" max="3650" class="small-text" id="%1$s" name="%2$s" value="%3$s">', esc_attr( $id ), esc_attr( $name ), esc_attr( $value ) );
				break;
			case 'email':
				printf( '<input type="email" class="regular-text" id="%1$s" name="%2$s" value="%3$s">', esc_attr( $id ), esc_attr( $name ), esc_attr( $value ) );
				break;
			case 'position':
				self::radios(
					$name,
					$value,
					array(
						'right' => __( 'Bottom right', 'magna-website-chat' ),
						'left'  => __( 'Bottom left', 'magna-website-chat' ),
					)
				);
				break;
			case 'offline':
				self::radios(
					$name,
					$value,
					array(
						'message' => __( 'Keep the chat on so visitors can leave a message', 'magna-website-chat' ),
						'hide'    => __( 'Hide the chat bubble', 'magna-website-chat' ),
					)
				);
				break;
			case 'contact':
				self::radios(
					$name,
					$value,
					array(
						'optional' => __( 'After the first message (asks politely, visitors can skip it during business hours)', 'magna-website-chat' ),
						'before'   => __( 'Before the chat starts (name and email required)', 'magna-website-chat' ),
					)
				);
				echo '<p class="description">' . esc_html__( 'Outside business hours an email address or phone number is always required, so you can reply.', 'magna-website-chat' ) . '</p>';
				break;
			case 'hours':
				self::field_hours( $s );
				break;
			case 'faqs':
				self::field_faqs( $s );
				break;
			default:
				printf( '<input type="text" class="regular-text" id="%1$s" name="%2$s" value="%3$s">', esc_attr( $id ), esc_attr( $name ), esc_attr( $value ) );
		}
		if ( '' !== $args['help'] ) {
			echo '<p class="description">' . esc_html( $args['help'] ) . '</p>';
		}
	}

	/**
	 * Radio buttons.
	 *
	 * @param string $name    Field name.
	 * @param string $value   Current value.
	 * @param array  $options value => label.
	 */
	private static function radios( $name, $value, $options ) {
		echo '<fieldset>';
		foreach ( $options as $opt => $label ) {
			printf( '<label class="magna-wsc-radio"><input type="radio" name="%1$s" value="%2$s" %3$s> %4$s</label><br>', esc_attr( $name ), esc_attr( $opt ), checked( $value, $opt, false ), esc_html( $label ) );
		}
		echo '</fieldset>';
	}

	/**
	 * Business hours table.
	 *
	 * @param array $s Settings.
	 */
	private static function field_hours( $s ) {
		$names = Magna_WSC_Hours::day_names();
		echo '<table class="magna-wsc-hours"><tbody>';
		foreach ( array( 1, 2, 3, 4, 5, 6, 0 ) as $day ) {
			$row  = $s['hours'][ $day ];
			$base = Magna_WSC_Settings::OPTION . '[hours][' . $day . ']';
			printf(
				'<tr><th scope="row"><label><input type="checkbox" name="%1$s[on]" value="1" %2$s> %3$s</label></th><td><label class="screen-reader-text" for="magna_wsc_open_%4$d">%5$s</label><input type="time" id="magna_wsc_open_%4$d" name="%1$s[open]" value="%6$s"> - <label class="screen-reader-text" for="magna_wsc_close_%4$d">%7$s</label><input type="time" id="magna_wsc_close_%4$d" name="%1$s[close]" value="%8$s"></td></tr>',
				esc_attr( $base ),
				checked( 1, (int) $row['on'], false ),
				esc_html( $names[ $day ] ),
				(int) $day,
				/* translators: %s: day of the week. */
				esc_html( sprintf( __( '%s opening time', 'magna-website-chat' ), $names[ $day ] ) ),
				esc_attr( $row['open'] ),
				/* translators: %s: day of the week. */
				esc_html( sprintf( __( '%s closing time', 'magna-website-chat' ), $names[ $day ] ) ),
				esc_attr( '24:00' === $row['close'] ? '23:59' : $row['close'] )
			);
		}
		echo '</tbody></table>';
		echo '<p class="description">' . esc_html__( 'Tick the days you are open. A closing time earlier than the opening time means you close after midnight.', 'magna-website-chat' ) . '</p>';
	}

	/**
	 * Quick answers editor. Empty rows are ignored when saving.
	 *
	 * @param array $s Settings.
	 */
	private static function field_faqs( $s ) {
		$rows = array_values( (array) $s['faqs'] );
		$show = max( count( $rows ) + 2, 4 );
		$show = min( $show, Magna_WSC_Settings::MAX_FAQS );
		echo '<div class="magna-wsc-faqs" data-max="' . esc_attr( Magna_WSC_Settings::MAX_FAQS ) . '">';
		for ( $i = 0; $i < $show; $i++ ) {
			$row  = isset( $rows[ $i ] ) ? $rows[ $i ] : array(
				'q' => '',
				'a' => '',
				'k' => '',
			);
			$base = Magna_WSC_Settings::OPTION . '[faqs][' . $i . ']';
			?>
			<fieldset class="magna-wsc-faq<?php echo ( $i >= count( $rows ) + 1 && $i > 0 ) ? ' is-spare' : ''; ?>">
				<legend class="screen-reader-text">
					<?php
					/* translators: %d: quick answer number. */
					echo esc_html( sprintf( __( 'Quick answer %d', 'magna-website-chat' ), $i + 1 ) );
					?>
				</legend>
				<p>
					<label for="<?php echo esc_attr( 'magna_wsc_faq_q_' . $i ); ?>"><?php esc_html_e( 'Button text / question', 'magna-website-chat' ); ?></label>
					<input type="text" class="large-text" maxlength="80" id="<?php echo esc_attr( 'magna_wsc_faq_q_' . $i ); ?>" name="<?php echo esc_attr( $base . '[q]' ); ?>" value="<?php echo esc_attr( $row['q'] ); ?>" placeholder="<?php esc_attr_e( 'Do you deliver?', 'magna-website-chat' ); ?>">
				</p>
				<p>
					<label for="<?php echo esc_attr( 'magna_wsc_faq_a_' . $i ); ?>"><?php esc_html_e( 'Answer', 'magna-website-chat' ); ?></label>
					<textarea class="large-text" rows="2" maxlength="1000" id="<?php echo esc_attr( 'magna_wsc_faq_a_' . $i ); ?>" name="<?php echo esc_attr( $base . '[a]' ); ?>"><?php echo esc_textarea( $row['a'] ); ?></textarea>
				</p>
				<p>
					<label for="<?php echo esc_attr( 'magna_wsc_faq_k_' . $i ); ?>"><?php esc_html_e( 'Keywords (comma separated)', 'magna-website-chat' ); ?></label>
					<input type="text" class="large-text" maxlength="200" id="<?php echo esc_attr( 'magna_wsc_faq_k_' . $i ); ?>" name="<?php echo esc_attr( $base . '[k]' ); ?>" value="<?php echo esc_attr( $row['k'] ); ?>" placeholder="<?php esc_attr_e( 'deliver, delivery, shipping', 'magna-website-chat' ); ?>">
				</p>
			</fieldset>
			<?php
		}
		echo '</div>';
		echo '<p><button type="button" class="button magna-wsc-add-faq">' . esc_html__( 'Add another answer', 'magna-website-chat' ) . '</button> <span class="description">';
		/* translators: %d: maximum number of quick answers. */
		echo esc_html( sprintf( __( 'Up to %d answers. Clear a question to remove it.', 'magna-website-chat' ), Magna_WSC_Settings::MAX_FAQS ) );
		echo '</span></p>';
	}

	/**
	 * Settings screen.
	 */
	public static function page_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap magna-wsc-admin">
			<h1><?php esc_html_e( 'Website Chat settings', 'magna-website-chat' ); ?></h1>
			<?php settings_errors(); ?>
			<div class="magna-wsc-settings">
				<form method="post" action="options.php" class="magna-wsc-settings__form">
					<?php
					settings_fields( 'magna_wsc' );
					do_settings_sections( self::SLUG . '-settings' );
					submit_button();
					?>
				</form>
				<?php
				/**
				 * Whether to show the small box about the Pro add-on on the settings screen.
				 *
				 * @param bool $show Show.
				 */
				if ( apply_filters( 'magna_wsc_show_pro_box', true ) ) :
					?>
					<aside class="magna-wsc-pro">
						<h2><?php esc_html_e( 'Website Chat Pro', 'magna-website-chat' ); ?></h2>
						<p><?php esc_html_e( 'A separate add-on for businesses that want AI answers with their own AI key, a VIN decoder for vehicle shops, English and Spanish side by side, departments and several team members, analytics and white label.', 'magna-website-chat' ); ?></p>
						<p><?php esc_html_e( 'This free plugin is complete on its own and does not need Pro.', 'magna-website-chat' ); ?></p>
						<p><a href="https://magnawebworks.com/plugins/website-chat/" target="_blank" rel="noopener"><?php esc_html_e( 'Learn about Pro', 'magna-website-chat' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'magna-website-chat' ); ?></span></a></p>
					</aside>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}
}
