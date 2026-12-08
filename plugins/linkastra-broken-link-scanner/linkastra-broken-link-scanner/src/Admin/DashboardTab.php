<?php
/**
 * Dashboard tab: scan status and controls, summary cards, insights, trend.
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Admin;

use Linkastra\BrokenLinkScanner\Content\ElementorAdapter;
use Linkastra\BrokenLinkScanner\Content\PostSource;
use Linkastra\BrokenLinkScanner\Reports\ReportRepository;
use Linkastra\BrokenLinkScanner\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dashboard renderer.
 */
final class DashboardTab {

	/** Summary cards in display order. */
	const CARDS = array( 'broken', 'server_error', 'blocked', 'unverified', 'redirect_ok', 'ok', 'skipped', 'ignored' );

	/**
	 * Reports.
	 *
	 * @var ReportRepository
	 */
	private $reports;

	/**
	 * Constructor.
	 *
	 * @param ReportRepository|null $reports Reports.
	 */
	public function __construct( $reports = null ) {
		$this->reports = $reports ? $reports : new ReportRepository();
	}

	/**
	 * Link to the results tab with a status filter.
	 *
	 * @param string $status Status tab.
	 * @param array  $extra  Extra args.
	 * @return string Unescaped URL.
	 */
	public static function results_url( $status = '', array $extra = array() ) {
		return add_query_arg(
			array_merge(
				array(
					'page'   => AdminPage::SLUG,
					'tab'    => 'results',
					'status' => '' === $status || 'all' === $status ? false : $status,
				),
				$extra
			),
			admin_url( 'tools.php' )
		);
	}

	/**
	 * Render the tab.
	 *
	 * @return void
	 */
	public function render() {
		$status = Status::snapshot();
		$job_id = Status::report_job_id( $this->reports );

		$this->render_status( $status );
		$this->render_controls( $status );

		if ( ! $job_id ) {
			echo '<div class="linkastra-empty"><h2>' . esc_html__( 'No results yet', 'linkastra-broken-link-scanner' ) . '</h2><p>' . esc_html__( 'Start your first scan above. Linkastra reads your published content, records every link, and checks each link once — politely, a few at a time.', 'linkastra-broken-link-scanner' ) . '</p></div>';
			$this->render_environment();
			return;
		}

		$partial = $status['active'] && $status['job_id'] === $job_id;
		if ( $partial ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'Your first scan is still running, so the numbers below are partial and will grow until it finishes.', 'linkastra-broken-link-scanner' ) . '</p></div>';
		}

		$this->render_cards( $job_id );
		$this->render_insights( $job_id, $partial );
		$this->render_environment();
	}

	/**
	 * Status panel (values updated live by admin.js; the state line is an aria-live region).
	 *
	 * @param array $s Status snapshot.
	 * @return void
	 */
	private function render_status( array $s ) {
		echo '<section class="linkastra-panel linkastra-status" aria-labelledby="linkastra-status-title">';
		echo '<h2 id="linkastra-status-title">' . esc_html__( 'Scan status', 'linkastra-broken-link-scanner' ) . '</h2>';

		foreach ( $s['issues'] as $issue ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html( $issue ) . '</p></div>';
		}

		echo '<p class="linkastra-state" role="status" aria-live="polite"><span class="linkastra-state-dot linkastra-state--' . esc_attr( $s['state'] ) . '" aria-hidden="true"></span><strong data-linkastra="state_label">' . esc_html( $s['state_label'] ) . '</strong> <span data-linkastra="step">' . esc_html( $s['step'] ) . '</span></p>';

		echo '<div class="linkastra-progress-wrap"' . ( $s['active'] ? '' : ' hidden' ) . '>';
		printf(
			'<progress class="linkastra-progress" max="100" value="%1$d" aria-label="%2$s" data-linkastra="percent">%1$d%%</progress>',
			(int) $s['percent'],
			esc_attr__( 'Scan progress', 'linkastra-broken-link-scanner' )
		);

		echo '<dl class="linkastra-facts">';
		$this->fact( __( 'Content read', 'linkastra-broken-link-scanner' ), 'posts', number_format_i18n( $s['posts_done'] ) . ' / ' . number_format_i18n( $s['posts_total'] ) );
		$this->fact( __( 'Links checked', 'linkastra-broken-link-scanner' ), 'urls', number_format_i18n( $s['urls_done'] ) . ' / ' . number_format_i18n( $s['urls_done'] + $s['due'] ) );
		$this->fact( __( 'Started', 'linkastra-broken-link-scanner' ), 'started', $s['started'] ? $s['started'] : '—' );
		$this->fact( __( 'Elapsed', 'linkastra-broken-link-scanner' ), 'elapsed', $s['elapsed'] ? $s['elapsed'] : '—' );
		$this->fact( __( 'Estimated time left', 'linkastra-broken-link-scanner' ), 'eta', $s['eta'] ? $s['eta'] : __( 'calculating…', 'linkastra-broken-link-scanner' ) );
		echo '</dl>';
		echo '<div class="linkastra-running-note">';
		echo '<p><strong>' . esc_html__( 'You can leave this page.', 'linkastra-broken-link-scanner' ) . '</strong> ' . esc_html__( 'The scan keeps running in the background, and the results will be here when you come back. Keeping this page open just makes it go a little faster.', 'linkastra-broken-link-scanner' ) . '</p>';
		echo '<details><summary>' . esc_html__( 'Why does a scan take a while?', 'linkastra-broken-link-scanner' ) . '</summary><ul class="ul-disc">';
		echo '<li>' . esc_html__( 'Links to other websites are checked a few at a time, with a short pause between batches, so your site stays fast for visitors and no website mistakes the checks for an attack.', 'linkastra-broken-link-scanner' ) . '</li>';
		echo '<li>' . esc_html__( 'Each website receives only a couple of requests per batch, so pages with many links to the same site take a little longer.', 'linkastra-broken-link-scanner' ) . '</li>';
		echo '<li>' . esc_html__( 'Some websites answer slowly; Linkastra waits for them instead of marking them broken too early.', 'linkastra-broken-link-scanner' ) . '</li>';
		echo '<li>' . esc_html__( 'Links to your own site are checked directly inside WordPress, which is much quicker.', 'linkastra-broken-link-scanner' ) . '</li>';
		echo '</ul></details></div>';
		echo '</div>';

		echo '<dl class="linkastra-facts">';
		if ( $s['last'] ) {
			/* translators: 1: date and time, 2: duration, e.g. "5 mins". */
			$last = $s['last']['duration'] ? sprintf( __( '%1$s (took %2$s)', 'linkastra-broken-link-scanner' ), $s['last']['finished'], $s['last']['duration'] ) : $s['last']['finished'];
			$this->fact( __( 'Last completed scan', 'linkastra-broken-link-scanner' ), 'last', $last );
		} else {
			$this->fact( __( 'Last completed scan', 'linkastra-broken-link-scanner' ), 'last', __( 'None yet', 'linkastra-broken-link-scanner' ) );
		}
		$this->fact( __( 'Next automatic scan', 'linkastra-broken-link-scanner' ), 'next_scan', $s['next_scan'] ? $s['next_scan'] : __( 'Automatic scans are off', 'linkastra-broken-link-scanner' ) );
		if ( ! $s['active'] && $s['due'] > 0 ) {
			$this->fact( __( 'Links waiting for a recheck', 'linkastra-broken-link-scanner' ), 'due', number_format_i18n( $s['due'] ) );
		}
		echo '</dl>';

		echo '<details' . ( ! empty( $s['cron_issue'] ) ? ' open' : '' ) . '><summary>' . esc_html__( 'Low-traffic site? Make background scanning reliable', 'linkastra-broken-link-scanner' ) . '</summary>';
		HelpTab::cron_instructions();
		echo '</details>';

		echo '<p class="description hide-if-no-js linkastra-live-note"' . ( $s['active'] ? '' : ' hidden' ) . '>' . esc_html__( 'Scanning continues while this page is open, and in the background after you leave.', 'linkastra-broken-link-scanner' ) . '</p>';
		echo '</section>';
	}

	/**
	 * One fact row.
	 *
	 * @param string $label Label.
	 * @param string $key   data-linkastra key.
	 * @param string $value Value.
	 * @return void
	 */
	private function fact( $label, $key, $value ) {
		echo '<div><dt>' . esc_html( $label ) . '</dt><dd data-linkastra="' . esc_attr( $key ) . '">' . esc_html( $value ) . '</dd></div>';
	}

	/**
	 * Scan controls: POST forms with per-action nonces (work without JavaScript).
	 *
	 * @param array $s Status snapshot.
	 * @return void
	 */
	private function render_controls( array $s ) {
		$buttons = array();

		if ( ! $s['active'] ) {
			$buttons[] = array( 'start', __( 'Start scan', 'linkastra-broken-link-scanner' ), 'button-primary', '' );
		} else {
			if ( 'paused' === $s['state'] ) {
				$buttons[] = array( 'resume', __( 'Resume', 'linkastra-broken-link-scanner' ), 'button-primary', '' );
			} else {
				$buttons[] = array( 'pause', __( 'Pause', 'linkastra-broken-link-scanner' ), '', '' );
			}
			$buttons[] = array( 'cancel', __( 'Cancel scan', 'linkastra-broken-link-scanner' ), 'linkastra-button-danger', __( 'Cancel the running scan? Links found so far are kept until old results are cleaned up; the report keeps showing the last completed scan.', 'linkastra-broken-link-scanner' ) );
		}

		$buttons[] = array( 'recheck_broken', __( 'Recheck broken', 'linkastra-broken-link-scanner' ), '', '' );
		$buttons[] = array( 'recheck_unverified', __( 'Recheck unverified & server errors', 'linkastra-broken-link-scanner' ), '', '' );

		echo '<div class="linkastra-controls" role="group" aria-label="' . esc_attr__( 'Scan controls', 'linkastra-broken-link-scanner' ) . '">';
		foreach ( $buttons as $b ) {
			self::action_form( $b[0], $b[1], $b[2], $b[3] );
		}
		echo '</div>';
	}

	/**
	 * A one-button POST form for a scan-level action.
	 *
	 * @param string $command      Action.
	 * @param string $label        Button text.
	 * @param string $button_class Extra button class.
	 * @param string $confirm      Confirmation question ('' for none).
	 * @return void
	 */
	public static function action_form( $command, $label, $button_class = '', $confirm = '' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( '' !== $confirm ? ' data-linkastra-confirm="' . esc_attr( $confirm ) . '"' : '' ) . '>';
		echo '<input type="hidden" name="action" value="' . esc_attr( Actions::POST_ACTION ) . '">';
		echo '<input type="hidden" name="do" value="' . esc_attr( $command ) . '">';
		echo '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( Actions::nonce_action( $command ) ) ) . '">';
		wp_referer_field();
		echo '<button type="submit" class="button ' . esc_attr( $button_class ) . '">' . esc_html( $label ) . '</button>';
		echo '</form>';
	}

	/**
	 * "used in N places" under a card's unique-link count.
	 *
	 * @param int $links  Unique links.
	 * @param int $places Places (link rows) they are used in.
	 * @return string
	 */
	public static function places_text( $links, $places ) {
		$places = max( $links, $places );

		/* translators: %s: number of places (posts and pages) where the links are used. */
		return sprintf( _n( 'used in %s place', 'used in %s places', $places, 'linkastra-broken-link-scanner' ), number_format_i18n( $places ) );
	}

	/**
	 * Summary cards, totals and sources.
	 *
	 * @param int $job_id Reported scan.
	 * @return void
	 */
	private function render_cards( $job_id ) {
		$counts = $this->reports->counts( $job_id );
		$places = $this->reports->tab_counts( $job_id );
		$totals = $this->reports->totals( $job_id );

		echo '<section aria-labelledby="linkastra-summary-title"><h2 id="linkastra-summary-title">' . esc_html__( 'Summary', 'linkastra-broken-link-scanner' ) . '</h2>';
		echo '<ul class="linkastra-cards">';
		foreach ( self::CARDS as $status ) {
			$n = isset( $counts[ $status ] ) ? (int) $counts[ $status ] : 0;
			$p = isset( $places[ $status ] ) ? (int) $places[ $status ] : 0;
			printf(
				'<li class="linkastra-card linkastra-card--%1$s%2$s"><a href="%3$s"><span class="linkastra-card-count">%4$s</span><span class="linkastra-card-label">%5$s</span>%6$s<span class="linkastra-card-help">%7$s</span></a></li>',
				esc_attr( $status ),
				0 === $n ? ' is-zero' : '',
				esc_url( self::results_url( $status ) ),
				esc_html( number_format_i18n( $n ) ),
				esc_html( Labels::status( $status ) ),
				$n > 0 ? '<span class="linkastra-card-places">' . esc_html( self::places_text( $n, $p ) ) . '</span>' : '',
				esc_html( Labels::status_help( $status ) )
			);
		}
		echo '</ul>';
		echo '<p class="description">' . esc_html__( 'The big number counts unique links (different web addresses). "Places" counts every post or page where those links are used; each place is one row on the Results tab. Select a card to see them.', 'linkastra-broken-link-scanner' ) . '</p>';

		echo '<dl class="linkastra-facts linkastra-totals">';
		$this->fact( __( 'Unique URLs', 'linkastra-broken-link-scanner' ), 'total_urls', number_format_i18n( $totals['unique_urls'] ) );
		$this->fact( __( 'Link occurrences', 'linkastra-broken-link-scanner' ), 'total_occ', number_format_i18n( $totals['occurrences'] ) );
		$this->fact( __( 'Items with links', 'linkastra-broken-link-scanner' ), 'total_posts', number_format_i18n( $totals['posts'] ) );
		$this->fact( __( 'Items with broken links', 'linkastra-broken-link-scanner' ), 'total_posts_broken', number_format_i18n( $totals['posts_with_broken'] ) );

		$sources = $this->reports->by_source( $job_id );
		$parts   = array();
		foreach ( array( 'html', 'block', 'elementor' ) as $src ) {
			if ( ! empty( $sources[ $src ] ) ) {
				$parts[] = Labels::source( $src ) . ': ' . number_format_i18n( (int) $sources[ $src ] );
			}
		}
		$this->fact( __( 'Found in', 'linkastra-broken-link-scanner' ), 'by_source', $parts ? implode( ' · ', $parts ) : '—' );
		echo '</dl></section>';
	}

	/**
	 * Insights: changes, top domains, posts most affected, trend.
	 *
	 * @param int  $job_id  Reported scan.
	 * @param bool $partial Whether the scan is still running.
	 * @return void
	 */
	private function render_insights( $job_id, $partial ) {
		echo '<section aria-labelledby="linkastra-insights-title"><h2 id="linkastra-insights-title">' . esc_html__( 'Insights', 'linkastra-broken-link-scanner' ) . '</h2><div class="linkastra-grid">';

		// Changes since the previous scan.
		echo '<div class="linkastra-panel"><h3>' . esc_html__( 'Since the previous scan', 'linkastra-broken-link-scanner' ) . '</h3>';
		$changes = $partial ? null : $this->reports->changes( $job_id );
		if ( ! $changes || ! $changes['has_previous'] ) {
			echo '<p>' . esc_html__( 'Changes appear after your second completed scan.', 'linkastra-broken-link-scanner' ) . '</p>';
		} else {
			/* translators: 1: number of newly broken links, 2: number of fixed links. */
			echo '<p>' . esc_html( sprintf( __( '%1$s newly broken · %2$s fixed', 'linkastra-broken-link-scanner' ), number_format_i18n( $changes['new_count'] ), number_format_i18n( $changes['fixed_count'] ) ) ) . '</p>';
			$this->url_list( __( 'Newly broken', 'linkastra-broken-link-scanner' ), $changes['new'] );
			$this->url_list( __( 'Fixed', 'linkastra-broken-link-scanner' ), $changes['fixed'] );
		}
		echo '</div>';

		// Top broken domains.
		echo '<div class="linkastra-panel"><h3>' . esc_html__( 'Domains with the most broken links', 'linkastra-broken-link-scanner' ) . '</h3>';
		$domains = $this->reports->top_broken_domains( $job_id, 5 );
		if ( array() === $domains ) {
			echo '<p>' . esc_html__( 'No broken links. Nice!', 'linkastra-broken-link-scanner' ) . '</p>';
		} else {
			echo '<ol class="linkastra-rank">';
			foreach ( $domains as $d ) {
				printf(
					'<li><a href="%1$s">%2$s</a> <span class="count">%3$s</span></li>',
					esc_url( self::results_url( 'broken', array( 'host' => $d['host'] ) ) ),
					esc_html( $d['host'] ),
					esc_html( number_format_i18n( $d['broken'] ) )
				);
			}
			echo '</ol>';
		}
		echo '</div>';

		// Posts with most broken links.
		echo '<div class="linkastra-panel"><h3>' . esc_html__( 'Content with the most broken links', 'linkastra-broken-link-scanner' ) . '</h3>';
		$posts = $this->reports->posts_most_broken( $job_id, 5 );
		if ( array() === $posts ) {
			echo '<p>' . esc_html__( 'No broken links. Nice!', 'linkastra-broken-link-scanner' ) . '</p>';
		} else {
			echo '<ol class="linkastra-rank">';
			foreach ( $posts as $p ) {
				$title = get_the_title( $p['post_id'] );
				/* translators: %d: post ID. */
				$title = '' !== trim( (string) $title ) ? $title : sprintf( __( 'Item #%d', 'linkastra-broken-link-scanner' ), $p['post_id'] );
				$edit  = current_user_can( 'edit_post', $p['post_id'] ) ? get_edit_post_link( $p['post_id'], 'raw' ) : '';
				echo '<li>' . ( $edit ? '<a href="' . esc_url( $edit ) . '">' . esc_html( $title ) . '</a>' : esc_html( $title ) ) . ' <span class="count">' . esc_html( number_format_i18n( $p['broken'] ) ) . '</span></li>';
			}
			echo '</ol>';
		}
		echo '</div>';

		$this->render_trend();

		echo '</div></section>';
	}

	/**
	 * A short list of URLs.
	 *
	 * @param string $title Heading.
	 * @param array  $urls  Rows with url.
	 * @return void
	 */
	private function url_list( $title, array $urls ) {
		if ( array() === $urls ) {
			return;
		}

		echo '<h4>' . esc_html( $title ) . '</h4><ul class="linkastra-urls">';
		foreach ( $urls as $u ) {
			echo '<li><code>' . esc_html( $u['url'] ) . '</code></li>';
		}
		echo '</ul>';
	}

	/**
	 * Broken links per scan: single-series bars with a hover title, plus a table view.
	 *
	 * @return void
	 */
	private function render_trend() {
		$trend = $this->reports->trend( 10 );

		echo '<div class="linkastra-panel linkastra-trend"><h3 id="linkastra-trend-title">' . esc_html__( 'Broken links per scan', 'linkastra-broken-link-scanner' ) . '</h3>';

		if ( count( $trend ) < 2 ) {
			echo '<p>' . esc_html__( 'The trend appears after two completed scans.', 'linkastra-broken-link-scanner' ) . '</p></div>';
			return;
		}

		$max  = max( 1, max( wp_list_pluck( $trend, 'broken' ) ) );
		$date = get_option( 'date_format' );

		echo '<div class="linkastra-bars" aria-hidden="true">';
		foreach ( $trend as $point ) {
			$when = $point['finished_at'] ? wp_date( $date, strtotime( $point['finished_at'] . ' UTC' ) ) : '';
			/* translators: 1: date, 2: number of broken links. */
			$tip = sprintf( __( '%1$s: %2$s broken', 'linkastra-broken-link-scanner' ), $when, number_format_i18n( $point['broken'] ) );
			printf(
				'<span class="linkastra-bar" style="height:%1$s%%" title="%2$s"></span>',
				esc_attr( (string) max( 2, round( 100 * $point['broken'] / $max ) ) ),
				esc_attr( $tip )
			);
		}
		echo '</div>';

		$last = end( $trend );
		/* translators: 1: number of broken links, 2: highest number. */
		echo '<p class="description">' . esc_html( sprintf( __( 'Latest: %1$s · Highest of these scans: %2$s', 'linkastra-broken-link-scanner' ), number_format_i18n( $last['broken'] ), number_format_i18n( $max ) ) ) . '</p>';

		echo '<details><summary>' . esc_html__( 'Show as table', 'linkastra-broken-link-scanner' ) . '</summary><table class="widefat striped" aria-labelledby="linkastra-trend-title"><thead><tr><th scope="col">' . esc_html__( 'Scan finished', 'linkastra-broken-link-scanner' ) . '</th><th scope="col">' . esc_html__( 'Broken links', 'linkastra-broken-link-scanner' ) . '</th></tr></thead><tbody>';
		foreach ( $trend as $point ) {
			$when = $point['finished_at'] ? wp_date( $date, strtotime( $point['finished_at'] . ' UTC' ) ) : '—';
			echo '<tr><td>' . esc_html( $when ) . '</td><td>' . esc_html( number_format_i18n( $point['broken'] ) ) . '</td></tr>';
		}
		echo '</tbody></table></details></div>';
	}

	/**
	 * What is scanned and the rules in effect (collapsed).
	 *
	 * @return void
	 */
	private function render_environment() {
		$settings = Settings::all();
		$source   = new PostSource();
		$names    = array();
		$total    = 0;

		foreach ( $source->post_types() as $type ) {
			if ( 'elementor_library' === $type ) {
				continue;
			}
			$object  = get_post_type_object( $type );
			$count   = wp_count_posts( $type );
			$n       = isset( $count->publish ) ? (int) $count->publish : 0;
			$total  += $n;
			$names[] = ( $object ? $object->labels->name : $type ) . ' (' . number_format_i18n( $n ) . ')';
		}

		echo '<details class="linkastra-panel linkastra-env"><summary>' . esc_html__( 'What is scanned', 'linkastra-broken-link-scanner' ) . '</summary><ul class="ul-disc">';
		/* translators: 1: number of published items, 2: list of content types. */
		echo '<li>' . esc_html( sprintf( _n( '%1$s published item: %2$s', '%1$s published items: %2$s', $total, 'linkastra-broken-link-scanner' ), number_format_i18n( $total ), implode( ', ', $names ) ) ) . '</li>';

		if ( ElementorAdapter::is_active() ) {
			$version = defined( 'ELEMENTOR_VERSION' ) ? (string) ELEMENTOR_VERSION : '';
			/* translators: %s: Elementor version. */
			echo '<li>' . esc_html( sprintf( __( 'Elementor %s detected: links are read from Elementor\'s own data.', 'linkastra-broken-link-scanner' ), $version ) ) . ' ' . esc_html( $settings['elementor_templates'] ? __( 'Templates, Theme Builder parts and popups are included.', 'linkastra-broken-link-scanner' ) : __( 'Templates are not scanned.', 'linkastra-broken-link-scanner' ) ) . '</li>';
		} else {
			echo '<li>' . esc_html__( 'Elementor is not active. Content is read from the WordPress editor (Classic and blocks).', 'linkastra-broken-link-scanner' ) . '</li>';
		}

		echo '<li>' . esc_html( $settings['check_internal'] ? __( 'Links to this site are checked.', 'linkastra-broken-link-scanner' ) : __( 'Links to this site are not checked.', 'linkastra-broken-link-scanner' ) ) . '</li>';
		$domains  = count( $settings['exclude_domains'] );
		$patterns = count( $settings['exclude_patterns'] );
		/* translators: %s: number of excluded domains. */
		$domains_text = sprintf( _n( '%s domain', '%s domains', $domains, 'linkastra-broken-link-scanner' ), number_format_i18n( $domains ) );
		/* translators: %s: number of excluded URL patterns. */
		$patterns_text = sprintf( _n( '%s URL pattern', '%s URL patterns', $patterns, 'linkastra-broken-link-scanner' ), number_format_i18n( $patterns ) );
		/* translators: 1: e.g. "2 domains", 2: e.g. "1 URL pattern". */
		echo '<li>' . esc_html( sprintf( __( 'Excluded: %1$s, %2$s.', 'linkastra-broken-link-scanner' ), $domains_text, $patterns_text ) ) . '</li>';
		echo '</ul><p><a href="' . esc_url( add_query_arg( array( 'page' => AdminPage::SLUG, 'tab' => 'settings' ), admin_url( 'tools.php' ) ) ) . '">' . esc_html__( 'Change what is scanned', 'linkastra-broken-link-scanner' ) . '</a></p></details>'; // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short inline args.
	}
}
