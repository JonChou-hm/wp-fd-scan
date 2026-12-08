<?php
/**
 * Bookings list screen.
 *
 * Shows the bookings that belong to the workspace the API key was created in,
 * so the site owner can check incoming reservations without leaving wp-admin.
 *
 * @package Skeduvo_Booking
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Skeduvo_Bookings
 */
class Skeduvo_Bookings {

	/**
	 * Rows per page.
	 */
	const PER_PAGE = 20;

	/**
	 * Singleton instance.
	 *
	 * @var Skeduvo_Bookings|null
	 */
	private static $instance = null;

	/**
	 * Get the singleton.
	 *
	 * @return Skeduvo_Bookings
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register hooks.
	 */
	public function hooks() {
		add_action( 'admin_menu', array( $this, 'add_menu' ), 20 );
		add_action( 'admin_post_skeduvo_booking_action', array( $this, 'handle_action' ) );
	}

	/**
	 * Add the Bookings submenu under the Skeduvo menu.
	 */
	public function add_menu() {
		add_submenu_page(
			'skeduvo-booking',
			__( 'Bookings', 'skeduvo-booking' ),
			__( 'Bookings', 'skeduvo-booking' ),
			'manage_options',
			'skeduvo-bookings',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Render the screen.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings = get_option( SKEDUVO_BOOKING_OPTION, array() );

		if ( empty( $settings['api_key'] ) ) {
			$this->render_missing_key();
			return;
		}

		$page    = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter, no data is changed.
		$status  = isset( $_GET['sk_status'] ) ? sanitize_text_field( wp_unslash( $_GET['sk_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter, no data is changed.
		$keyword = isset( $_GET['sk_keyword'] ) ? sanitize_text_field( wp_unslash( $_GET['sk_keyword'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter, no data is changed.

		$query = array(
			'page' => $page,
			'size' => self::PER_PAGE,
		);
		if ( '' !== $status ) {
			$query['status'] = $status;
		}
		if ( '' !== $keyword ) {
			$query['keyword'] = $keyword;
		}

		$result = Skeduvo_Api::from_settings()->request(
			'GET',
			'/api/bookings?' . http_build_query( $query )
		);

		echo '<div class="wrap skeduvo-wrap">';
		echo '<h1>' . esc_html__( 'Bookings', 'skeduvo-booking' ) . '</h1>';

		$this->render_notice();

		if ( is_wp_error( $result ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $result->get_error_message() ) . '</p></div>';
			echo '</div>';
			return;
		}

		$rows  = is_array( $result['data'] ) ? $result['data'] : array();
		$total = null === $result['total'] ? count( $rows ) : (int) $result['total'];

		$this->render_filters( $status, $keyword );
		$this->render_table( $rows );
		$this->render_pagination( $page, $total, $status, $keyword );

		echo '</div>';
	}

	/**
	 * Shown when no API key is stored yet.
	 */
	private function render_missing_key() {
		$url = add_query_arg( 'page', 'skeduvo-booking', admin_url( 'admin.php' ) );

		echo '<div class="wrap skeduvo-wrap">';
		echo '<h1>' . esc_html__( 'Bookings', 'skeduvo-booking' ) . '</h1>';
		echo '<div class="notice notice-warning"><p>';
		printf(
			/* translators: %s: settings page URL. */
			esc_html__( 'Connect your Skeduvo workspace first: paste an API key on the %s page.', 'skeduvo-booking' ),
			'<a href="' . esc_url( $url ) . '">' . esc_html__( 'Skeduvo settings', 'skeduvo-booking' ) . '</a>'
		);
		echo '</p></div>';
		echo '</div>';
	}

	/**
	 * Search box and status filter.
	 *
	 * @param string $status  Current status filter.
	 * @param string $keyword Current keyword.
	 */
	private function render_filters( $status, $keyword ) {
		$statuses = array(
			''          => __( 'All statuses', 'skeduvo-booking' ),
			'pending'   => __( 'Pending', 'skeduvo-booking' ),
			'confirmed' => __( 'Confirmed', 'skeduvo-booking' ),
			'completed' => __( 'Completed', 'skeduvo-booking' ),
			'cancelled' => __( 'Cancelled', 'skeduvo-booking' ),
			'no_show'   => __( 'No-show', 'skeduvo-booking' ),
		);

		echo '<form method="get" class="skeduvo-filters">';
		echo '<input type="hidden" name="page" value="skeduvo-bookings" />';
		echo '<input type="search" name="sk_keyword" value="' . esc_attr( $keyword ) . '" placeholder="' . esc_attr__( 'Name, email or phone', 'skeduvo-booking' ) . '" />';
		echo '<select name="sk_status">';
		foreach ( $statuses as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $status, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
		submit_button( __( 'Filter', 'skeduvo-booking' ), 'secondary', '', false );
		echo '</form>';
	}

	/**
	 * Render the table body.
	 *
	 * @param array $rows Booking rows.
	 */
	private function render_table( $rows ) {
		if ( empty( $rows ) ) {
			echo '<p>' . esc_html__( 'No bookings found.', 'skeduvo-booking' ) . '</p>';
			return;
		}

		echo '<table class="wp-list-table widefat fixed striped">';
		echo '<thead><tr>';
		echo '<th>' . esc_html__( 'When', 'skeduvo-booking' ) . '</th>';
		echo '<th>' . esc_html__( 'Customer', 'skeduvo-booking' ) . '</th>';
		echo '<th>' . esc_html__( 'Service', 'skeduvo-booking' ) . '</th>';
		echo '<th>' . esc_html__( 'Staff', 'skeduvo-booking' ) . '</th>';
		echo '<th>' . esc_html__( 'Source', 'skeduvo-booking' ) . '</th>';
		echo '<th>' . esc_html__( 'Status', 'skeduvo-booking' ) . '</th>';
		echo '<th>' . esc_html__( 'Actions', 'skeduvo-booking' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$status = isset( $row['status'] ) ? (string) $row['status'] : '';

			echo '<tr>';
			echo '<td>' . esc_html( $this->format_time( isset( $row['startTime'] ) ? $row['startTime'] : '' ) );
			$end = $this->format_time( isset( $row['endTime'] ) ? $row['endTime'] : '' );
			if ( '' !== $end ) {
				echo '<br /><span class="skeduvo-muted">' . esc_html__( 'to', 'skeduvo-booking' ) . ' ' . esc_html( $end ) . '</span>';
			}
			echo '</td>';

			echo '<td><strong>' . esc_html( isset( $row['customerName'] ) ? $row['customerName'] : '' ) . '</strong>';
			if ( ! empty( $row['customerEmail'] ) ) {
				echo '<br /><span class="skeduvo-muted">' . esc_html( $row['customerEmail'] ) . '</span>';
			}
			if ( ! empty( $row['customerPhone'] ) ) {
				echo '<br /><span class="skeduvo-muted">' . esc_html( $row['customerPhone'] ) . '</span>';
			}
			echo '</td>';

			echo '<td>' . esc_html( isset( $row['serviceName'] ) ? $row['serviceName'] : '' ) . '</td>';
			echo '<td>' . esc_html( isset( $row['providerName'] ) ? $row['providerName'] : '' ) . '</td>';
			echo '<td>' . esc_html( isset( $row['source'] ) ? $row['source'] : '' ) . '</td>';

			echo '<td><span class="skeduvo-status skeduvo-status--' . esc_attr( $status ) . '">'
				. esc_html( $this->status_label( $status ) ) . '</span></td>';

			echo '<td class="skeduvo-row-actions">';
			$this->render_actions( $row, $status );
			echo '</td>';
			echo '</tr>';
		}

		echo '</tbody></table>';
	}

	/**
	 * Pager below the table.
	 *
	 * @param int    $page    Current page.
	 * @param int    $total   Total rows.
	 * @param string $status  Status filter.
	 * @param string $keyword Keyword.
	 */
	private function render_pagination( $page, $total, $status, $keyword ) {
		$pages = (int) ceil( $total / self::PER_PAGE );

		echo '<p class="skeduvo-muted">';
		printf(
			/* translators: 1: total bookings, 2: current page, 3: total pages. */
			esc_html__( '%1$d bookings · page %2$d of %3$d', 'skeduvo-booking' ),
			(int) $total,
			(int) $page,
			(int) max( 1, $pages )
		);
		echo '</p>';

		if ( $pages < 2 ) {
			return;
		}

		$base = add_query_arg(
			array(
				'page'       => 'skeduvo-bookings',
				'sk_status'  => $status,
				'sk_keyword' => $keyword,
			),
			admin_url( 'admin.php' )
		);

		echo '<p class="skeduvo-pagination">';
		if ( $page > 1 ) {
			$prev = add_query_arg( 'paged', $page - 1, $base );
			echo '<a class="button" href="' . esc_url( $prev ) . '">' . esc_html__( 'Previous', 'skeduvo-booking' ) . '</a> ';
		}
		if ( $page < $pages ) {
			$next = add_query_arg( 'paged', $page + 1, $base );
			echo '<a class="button" href="' . esc_url( $next ) . '">' . esc_html__( 'Next', 'skeduvo-booking' ) . '</a>';
		}
		echo '</p>';
	}

	/**
	 * Turn an API status value into a readable label.
	 *
	 * @param string $status Raw status.
	 * @return string
	 */
	private function status_label( $status ) {
		$map = array(
			'pending'   => __( 'Pending', 'skeduvo-booking' ),
			'confirmed' => __( 'Confirmed', 'skeduvo-booking' ),
			'completed' => __( 'Completed', 'skeduvo-booking' ),
			'cancelled' => __( 'Cancelled', 'skeduvo-booking' ),
			'no_show'   => __( 'No-show', 'skeduvo-booking' ),
		);

		return isset( $map[ $status ] ) ? $map[ $status ] : $status;
	}

	/**
	 * Trim an ISO timestamp to "YYYY-MM-DD HH:MM" for display.
	 *
	 * @param mixed $value Raw value from the API.
	 * @return string
	 */
	private function format_time( $value ) {
		if ( ! is_string( $value ) || '' === $value ) {
			return '';
		}
		return str_replace( 'T', ' ', substr( $value, 0, 16 ) );
	}

	/**
	 * Row action buttons: approve/reject for pending, complete/no-show/reject
	 * for confirmed, Delete always available. Expired rows still show Delete
	 * so old records can be cleaned up.
	 *
	 * @param array  $row    Booking row.
	 * @param string $status Current status.
	 */
	private function render_actions( $row, $status ) {
		if ( empty( $row['id'] ) ) {
			return;
		}

		$buttons = array();

		// Non-terminal, non-expired rows get workflow buttons.
		if ( empty( $row['expired'] ) ) {
			if ( 'pending' === $status ) {
				$buttons[] = array(
					'op'    => 'approve',
					'label' => __( 'Approve', 'skeduvo-booking' ),
					'class' => 'button button-primary button-small',
				);
			} else {
				$buttons[] = array(
					'op'    => 'complete',
					'label' => __( 'Complete', 'skeduvo-booking' ),
					'class' => 'button button-small',
				);
				$buttons[] = array(
					'op'    => 'no_show',
					'label' => __( 'No-show', 'skeduvo-booking' ),
					'class' => 'button button-small',
				);
			}

			if ( in_array( $status, array( 'pending', 'confirmed' ), true ) ) {
				$buttons[] = array(
					'op'    => 'reject',
					'label' => __( 'Reject', 'skeduvo-booking' ),
					'class' => 'button button-small button-link-delete',
				);
			}
		} elseif ( in_array( $status, array( 'pending', 'confirmed' ), true ) ) {
			echo '<span class="skeduvo-muted">' . esc_html__( 'Expired', 'skeduvo-booking' ) . '</span>';
		}

		// Permanent removal is always available; the API handles the release.
		$buttons[] = array(
			'op'      => 'delete',
			'label'   => __( 'Delete', 'skeduvo-booking' ),
			'class'   => 'button button-small button-link-delete',
			'confirm' => __( 'Delete this booking permanently? This cannot be undone.', 'skeduvo-booking' ),
		);

		foreach ( $buttons as $button ) {
			$class = esc_attr( $button['class'] );
			$label = esc_html( $button['label'] );

			if ( isset( $button['confirm'] ) ) {
				$button_html = sprintf(
					'<button type="submit" class="%1$s" data-confirm="%2$s">%3$s</button>',
					$class,
					esc_attr( $button['confirm'] ),
					$label
				);
			} else {
				$button_html = sprintf(
					'<button type="submit" class="%1$s">%2$s</button>',
					$class,
					$label
				);
			}

			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="skeduvo-inline-form">';
			echo '<input type="hidden" name="action" value="skeduvo_booking_action" />';
			echo '<input type="hidden" name="booking_id" value="' . esc_attr( $row['id'] ) . '" />';
			echo '<input type="hidden" name="op" value="' . esc_attr( $button['op'] ) . '" />';
			echo '<input type="hidden" name="redirect_to" value="' . esc_attr( $this->current_url() ) . '" />';
			wp_nonce_field( 'skeduvo_booking_' . $row['id'] );
			echo wp_kses(
				$button_html,
				array(
					'button' => array(
						'type'         => true,
						'class'        => true,
						'data-confirm' => true,
					),
				)
			);
			echo '</form>';
		}
	}

	/**
	 * Handle an approve / reject / complete / no-show action.
	 */
	public function handle_action() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'skeduvo-booking' ) );
		}

		$booking_id = isset( $_POST['booking_id'] ) ? sanitize_text_field( wp_unslash( $_POST['booking_id'] ) ) : '';
		$op         = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';

		if ( '' === $booking_id || '' === $op ) {
			wp_die( esc_html__( 'Missing booking information.', 'skeduvo-booking' ) );
		}

		check_admin_referer( 'skeduvo_booking_' . $booking_id );

		$api          = Skeduvo_Api::from_settings();
		$status_path  = '/api/bookings/' . rawurlencode( $booking_id ) . '/status';
		$approval_path = '/api/admin/bookings/' . rawurlencode( $booking_id );

		switch ( $op ) {
			case 'approve':
				$result = $api->request( 'PUT', $approval_path . '/approve' );
				break;
			case 'reject':
				$result = $api->request( 'PUT', $approval_path . '/reject' );
				break;
			case 'complete':
				$result = $api->request( 'PUT', $status_path, array( 'status' => 'completed' ) );
				break;
			case 'no_show':
				$result = $api->request( 'PUT', $status_path, array( 'status' => 'no_show' ) );
				break;
			case 'delete':
				// Permanent removal; the API releases the slot capacity first.
				$result = $api->request( 'DELETE', '/api/bookings/' . rawurlencode( $booking_id ) );
				break;
			default:
				wp_die( esc_html__( 'Unknown action.', 'skeduvo-booking' ) );
		}

		$fallback = add_query_arg( 'page', 'skeduvo-bookings', admin_url( 'admin.php' ) );
		$redirect = isset( $_POST['redirect_to'] )
			? wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['redirect_to'] ) ), $fallback )
			: $fallback;

		if ( is_wp_error( $result ) ) {
			$redirect = add_query_arg(
				array(
					'sk_result' => 'error',
					'sk_error'  => rawurlencode( $result->get_error_message() ),
				),
				$redirect
			);
		} else {
			$redirect = add_query_arg( 'sk_result', $op, $redirect );
		}

		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Rebuild the list URL with the current filters, so the user lands back where they were.
	 *
	 * @return string
	 */
	private function current_url() {
		$args = array( 'page' => 'skeduvo-bookings' );

		foreach ( array( 'paged', 'sk_status', 'sk_keyword' ) as $key ) {
			if ( isset( $_GET[ $key ] ) && '' !== $_GET[ $key ] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter carried over from the current URL.
				$args[ $key ] = sanitize_text_field( wp_unslash( $_GET[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter carried over from the current URL.
			}
		}

		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Show the result of the last row action.
	 */
	private function render_notice() {
		$result = isset( $_GET['sk_result'] ) ? sanitize_key( wp_unslash( $_GET['sk_result'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice flag.

		if ( '' === $result ) {
			return;
		}

		if ( 'error' === $result ) {
			$message = __( 'The action failed.', 'skeduvo-booking' );

			if ( isset( $_GET['sk_error'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only error text, displayed escaped.
				$message = rawurldecode( sanitize_text_field( wp_unslash( $_GET['sk_error'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only error text, displayed escaped.
			}
			echo '<div class="notice notice-error"><p>' . esc_html( $message ) . '</p></div>';
			return;
		}

		$messages = array(
			'approve'  => __( 'Booking approved.', 'skeduvo-booking' ),
			'reject'   => __( 'Booking rejected and the slot was released.', 'skeduvo-booking' ),
			'complete' => __( 'Booking marked as completed.', 'skeduvo-booking' ),
			'no_show'  => __( 'Booking marked as no-show.', 'skeduvo-booking' ),
			'delete'   => __( 'Booking deleted.', 'skeduvo-booking' ),
		);

		if ( isset( $messages[ $result ] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $messages[ $result ] ) . '</p></div>';
		}
	}
}
