<?php
/**
 * The dashboard widget: newsroom status at a glance. Read-only; the data
 * comes from Falco (cached 10 minutes) and every action links to the panel.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Falco_Dashboard {

	public static function init() {
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'register' ) );
	}

	public static function register() {
		// Not connected yet: only administrators, who can connect, see the box.
		$cap = Falco_Connection::is_connected() ? 'edit_posts' : 'manage_options';
		if ( ! current_user_can( $cap ) ) {
			return;
		}
		wp_add_dashboard_widget( 'falco_newsroom', __( 'Falco newsroom', 'askfalco' ), array( __CLASS__, 'render' ) );
	}

	public static function render() {
		if ( ! Falco_Connection::is_connected() ) {
			echo '<p>' . esc_html__( 'This site is not connected to Falco yet.', 'askfalco' ) . '</p>';
			if ( current_user_can( 'manage_options' ) ) {
				echo '<p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=falco' ) ) . '">' . esc_html__( 'Connect to Falco', 'askfalco' ) . '</a></p>';
			}
			return;
		}

		$s = Falco_Connection::status();
		if ( ! is_array( $s ) || empty( $s['ok'] ) ) {
			echo '<p>' . esc_html__( 'Falco is not reachable right now. The newsroom keeps working; this box tries again in a few minutes.', 'askfalco' ) . '</p>';
			echo '<p><a href="' . esc_url( Falco_Connection::panel_url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open the Falco panel', 'askfalco' ) . ' &rarr;</a></p>';
			return;
		}

		$agent = isset( $s['agent'] ) && is_array( $s['agent'] ) ? $s['agent'] : array();
		$state = isset( $agent['status'] ) ? (string) $agent['status'] : '';
		$state_labels = array(
			'active' => __( 'Active', 'askfalco' ),
			'paused' => __( 'Paused', 'askfalco' ),
			'draft'  => __( 'Not activated yet', 'askfalco' ),
		);
		$state_label = isset( $state_labels[ $state ] ) ? $state_labels[ $state ] : $state;
		$dot = 'active' === $state ? '#00a878' : '#646970';

		echo '<p><span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:' . esc_attr( $dot ) . ';margin-right:6px"></span>';
		echo '<strong>' . esc_html( isset( $agent['name'] ) ? $agent['name'] : '' ) . '</strong> &middot; ' . esc_html( $state_label ) . '</p>';

		if ( ! empty( $s['next_write'] ) && is_array( $s['next_write'] ) ) {
			$n = $s['next_write'];
			$when = isset( $n['data'], $n['ora'] ) ? $n['data'] . ' ' . $n['ora'] : '';
			$tz   = isset( $s['timezone'] ) ? $s['timezone'] : '';
			/* translators: 1: date and time, 2: timezone name */
			echo '<p>' . sprintf( esc_html__( 'Next article: %1$s (%2$s)', 'askfalco' ), esc_html( $when ), esc_html( $tz ) ) . '</p>';
		}

		$total = isset( $s['published_total'] ) ? (int) $s['published_total'] : 0;
		/* translators: %d: number of articles */
		echo '<p>' . sprintf( esc_html( _n( '%d article published by Falco on this site.', '%d articles published by Falco on this site.', $total, 'askfalco' ) ), (int) $total ) . '</p>';

		if ( ! empty( $s['recent'] ) && is_array( $s['recent'] ) ) {
			echo '<ul style="margin-left:1em;list-style:disc">';
			foreach ( $s['recent'] as $r ) {
				$title = isset( $r['title'] ) ? $r['title'] : '';
				$url   = isset( $r['url'] ) ? $r['url'] : '';
				$ts    = ! empty( $r['published_at'] ) ? strtotime( (string) $r['published_at'] ) : false;
				$date  = $ts ? wp_date( get_option( 'date_format' ), $ts ) : '';
				echo '<li>';
				if ( $url ) {
					echo '<a href="' . esc_url( $url ) . '">' . esc_html( $title ) . '</a>';
				} else {
					echo esc_html( $title );
				}
				if ( $date ) {
					echo ' <span style="color:#646970">&middot; ' . esc_html( $date ) . '</span>';
				}
				echo '</li>';
			}
			echo '</ul>';
		}

		echo '<p><a href="' . esc_url( Falco_Connection::panel_url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open the Falco panel', 'askfalco' ) . ' &rarr;</a>';
		// A quiet review link, only once Falco has published something here.
		if ( $total > 0 ) {
			echo ' <span style="color:#646970">&middot;</span> <a href="' . esc_url( FALCO_REVIEW_URL ) . '" target="_blank" rel="noopener">' . esc_html__( 'Leave a review', 'askfalco' ) . '</a>';
		}
		echo '</p>';
	}
}
