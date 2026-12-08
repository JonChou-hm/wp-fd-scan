<?php
/**
 * Lightweight admin status for sidebar badge and admin bar.
 *
 * Reads only stored options. Never runs scans or heavy queries.
 *
 * @package ContentVisibility
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Formats scan health for persistent admin UI surfaces.
 */
final class Content_Visibility_Admin_Status {

	public const STATE_NEEDS_SCAN = 'needs_scan';
	public const STATE_RUNNING    = 'running';
	public const STATE_PAUSED     = 'paused';
	public const STATE_COMPLETE   = 'complete';

	/**
	 * Request-local cache so menu + admin bar share one option read.
	 *
	 * @var array<string, mixed>|null
	 */
	private static ?array $snapshot = null;

	/**
	 * Registers admin-only status surfaces.
	 */
	public static function init(): void {
		add_action( 'admin_bar_menu', array( self::class, 'register_admin_bar_node' ), 100 );
	}

	/**
	 * Returns a lightweight status snapshot from stored options only.
	 *
	 * @return array{
	 *     state: string,
	 *     percent: int|null,
	 *     findings_count: int|null,
	 *     score: int|null,
	 *     menu_badge: string,
	 *     admin_bar_title: string,
	 *     dashboard_url: string
	 * }
	 */
	public static function get_snapshot(): array {
		if ( null !== self::$snapshot ) {
			return self::$snapshot;
		}

		$report = get_option( Content_Visibility_Scan_Results::OPTION_KEY, null );
		$state  = get_option( Content_Visibility_Scan_State::OPTION_KEY, null );

		$report = is_array( $report ) ? $report : null;
		$state  = is_array( $state ) ? $state : null;

		$is_running = null !== $state && Content_Visibility_Scan_State::STATUS_RUNNING === ( $state['status'] ?? '' );
		$is_stale   = $is_running && self::is_state_stale( $state );
		$percent    = $is_running ? self::percent_from_state( $state ) : null;
		$findings   = self::findings_count_from_report( $report );
		$score      = self::score_from_report( $report );

		if ( $is_running && $is_stale ) {
			$status_state = self::STATE_PAUSED;
		} elseif ( $is_running ) {
			$status_state = self::STATE_RUNNING;
		} elseif ( null === $report ) {
			$status_state = self::STATE_NEEDS_SCAN;
		} else {
			$status_state = self::STATE_COMPLETE;
		}

		self::$snapshot = array(
			'state'           => $status_state,
			'percent'         => $percent,
			'findings_count'  => $findings,
			'score'           => $score,
			'menu_badge'      => self::format_menu_badge( $status_state, $percent, $findings ),
			'admin_bar_title' => self::format_admin_bar_title( $status_state, $percent, $findings, $score ),
			'dashboard_url'   => admin_url( 'admin.php?page=content-publicity' ),
		);

		return self::$snapshot;
	}

	/**
	 * Menu title including optional badge HTML.
	 */
	public static function get_menu_title(): string {
		$title = __( 'Content Visibility', 'content-publicity' );
		$badge = self::get_snapshot()['menu_badge'];

		if ( '' === $badge ) {
			return $title;
		}

		return $title . ' ' . $badge;
	}

	/**
	 * Adds the admin-bar node in wp-admin only.
	 *
	 * @param \WP_Admin_Bar $wp_admin_bar Admin bar instance.
	 */
	public static function register_admin_bar_node( WP_Admin_Bar $wp_admin_bar ): void {
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$snapshot = self::get_snapshot();

		$wp_admin_bar->add_node(
			array(
				'id'    => 'content-publicity',
				'title' => esc_html( $snapshot['admin_bar_title'] ),
				'href'  => esc_url( $snapshot['dashboard_url'] ),
				'meta'  => array(
					'title' => esc_attr( $snapshot['admin_bar_title'] ),
				),
			)
		);
	}

	/**
	 * @param array<string, mixed> $state Stored scan state.
	 */
	private static function is_state_stale( array $state ): bool {
		$updated_at = (int) ( $state['updated_at'] ?? $state['started_at'] ?? 0 );
		if ( $updated_at <= 0 ) {
			return true;
		}

		return ( time() - $updated_at ) >= Content_Visibility_Scan_State::STALE_SECONDS;
	}

	/**
	 * Progress percent from stored offsets only.
	 *
	 * @param array<string, mixed> $state Stored scan state.
	 */
	private static function percent_from_state( array $state ): int {
		$phase        = (string) ( $state['phase'] ?? Content_Visibility_Scan_State::PHASE_POSTS );
		$total_posts  = (int) ( $state['total_posts'] ?? 0 );
		$total_media  = (int) ( $state['total_media'] ?? 0 );
		$post_offset  = (int) ( $state['post_offset'] ?? 0 );
		$media_offset = (int) ( $state['media_offset'] ?? 0 );
		$total_items  = max( 1, $total_posts + $total_media + 1 );

		if ( Content_Visibility_Scan_State::PHASE_FINALIZE === $phase ) {
			return 99;
		}

		if ( Content_Visibility_Scan_State::PHASE_MEDIA === $phase ) {
			$processed = $total_posts + $media_offset;
			return max( 0, min( 99, (int) floor( ( $processed / $total_items ) * 100 ) ) );
		}

		return max( 0, min( 99, (int) floor( ( $post_offset / $total_items ) * 100 ) ) );
	}

	/**
	 * @param array<string, mixed>|null $report Stored report.
	 */
	private static function findings_count_from_report( ?array $report ): ?int {
		if ( null === $report ) {
			return null;
		}

		if ( isset( $report['summary']['findings_count'] ) ) {
			return max( 0, (int) $report['summary']['findings_count'] );
		}

		if ( isset( $report['findings'] ) && is_array( $report['findings'] ) ) {
			return count( $report['findings'] );
		}

		return 0;
	}

	/**
	 * Future AI Visibility Score from stored report, when present.
	 *
	 * @param array<string, mixed>|null $report Stored report.
	 */
	private static function score_from_report( ?array $report ): ?int {
		if ( null === $report ) {
			return null;
		}

		if ( isset( $report['summary']['visibility_score'] ) && is_numeric( $report['summary']['visibility_score'] ) ) {
			return max( 0, min( 100, (int) $report['summary']['visibility_score'] ) );
		}

		if ( isset( $report['visibility_score'] ) && is_numeric( $report['visibility_score'] ) ) {
			return max( 0, min( 100, (int) $report['visibility_score'] ) );
		}

		return null;
	}

	private static function format_menu_badge( string $status_state, ?int $percent, ?int $findings ): string {
		if ( self::STATE_NEEDS_SCAN === $status_state ) {
			return '';
		}

		if ( self::STATE_RUNNING === $status_state ) {
			$label = (string) ( $percent ?? 0 ) . '%';
			return self::badge_html( $label, 'content-visibility-menu-badge--running' );
		}

		if ( self::STATE_PAUSED === $status_state ) {
			return self::badge_html( '…', 'content-visibility-menu-badge--paused' );
		}

		$count = (int) ( $findings ?? 0 );
		if ( 0 === $count ) {
			return '';
		}

		return self::badge_html( (string) $count, 'content-visibility-menu-badge--issues' );
	}

	private static function format_admin_bar_title( string $status_state, ?int $percent, ?int $findings, ?int $score ): string {
		$prefix = __( 'Content Visibility', 'content-publicity' );

		if ( self::STATE_RUNNING === $status_state ) {
			return sprintf(
				/* translators: %d: scan progress percentage */
				__( 'Content Visibility: Scan %d%%', 'content-publicity' ),
				(int) ( $percent ?? 0 )
			);
		}

		if ( self::STATE_PAUSED === $status_state ) {
			return __( 'Content Visibility: Scan Paused', 'content-publicity' );
		}

		if ( self::STATE_NEEDS_SCAN === $status_state ) {
			return __( 'Content Visibility: Needs Scan', 'content-publicity' );
		}

		// Future-ready: prefer a real stored visibility score when present.
		if ( null !== $score ) {
			return sprintf(
				/* translators: %d: visibility score from 0 to 100 */
				__( 'Content Visibility: %d', 'content-publicity' ),
				$score
			);
		}

		$count = (int) ( $findings ?? 0 );
		if ( 0 === $count ) {
			return __( 'Content Visibility: No Issues', 'content-publicity' );
		}

		return sprintf(
			/* translators: %d: number of scan findings */
			_n(
				'Content Visibility: %d Issue',
				'Content Visibility: %d Issues',
				$count,
				'content-publicity'
			),
			$count
		);
	}

	private static function badge_html( string $label, string $extra_class ): string {
		return sprintf(
			'<span class="update-plugins content-visibility-menu-badge %1$s"><span class="plugin-count">%2$s</span></span>',
			esc_attr( $extra_class ),
			esc_html( $label )
		);
	}
}
