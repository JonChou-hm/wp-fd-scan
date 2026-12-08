<?php
/**
 * Dashboard page.
 *
 * @package Nabitrix
 */

namespace Nabitrix\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Prints the page shell and loads the scripts that fill it from the REST API.
 */
final class Dashboard_Page {

	/**
	 * Prints the page shell. The script renders everything else.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'nabitrix' ), '', array( 'response' => 403 ) );
		}
		?>
		<div class="wrap nabitrix">
			<hr class="wp-header-end">
			<header class="nabitrix-header">
				<div>
					<h1><?php echo esc_html__( 'Nabitrix: AI visibility', 'nabitrix' ); ?></h1>
					<p class="nabitrix-header__status"><?php echo esc_html__( 'Recording', 'nabitrix' ); ?></p>
				</div>
				<div id="nabitrix-range"></div>
			</header>
			<div id="nabitrix-app" class="nabitrix-app">
				<p><?php echo esc_html__( 'Loading…', 'nabitrix' ); ?></p>
			</div>
			<noscript><p><?php echo esc_html__( 'The dashboard needs JavaScript.', 'nabitrix' ); ?></p></noscript>
			<?php About_Card::render(); ?>
		</div>
		<?php
	}

	/**
	 * Enqueues the dashboard assets (called only on this page).
	 *
	 * @return void
	 */
	public function enqueue() {
		wp_enqueue_style( 'nabitrix-admin', NABITRIX_URL . 'assets/css/admin.css', array(), NABITRIX_VERSION );
		wp_enqueue_script( 'nabitrix-chart', NABITRIX_URL . 'assets/js/chart.js', array(), NABITRIX_VERSION, true );
		wp_enqueue_script( 'nabitrix-dashboard', NABITRIX_URL . 'assets/js/dashboard.js', array( 'wp-api-fetch', 'nabitrix-chart' ), NABITRIX_VERSION, true );
		wp_localize_script(
			'nabitrix-dashboard',
			'nabitrixDashboard',
			array(
				'locale' => str_replace( '_', '-', determine_locale() ),
				'ranges' => \Nabitrix\Stats_Repository::ALLOWED_RANGES,
				'i18n'   => self::strings(),
			)
		);
	}

	/**
	 * Every user-visible string of the dashboard script. `%s` and `%d` are filled in by the script, in order.
	 *
	 * @return array
	 */
	private static function strings() {
		return array(
			/* translators: %d: number of days. */
			'range'          => __( 'Last %d days', 'nabitrix' ),
			'rangeLabel'     => __( 'Period', 'nabitrix' ),
			'loading'        => __( 'Loading…', 'nabitrix' ),
			'loadError'      => __( 'Could not load the data. Check that the WordPress REST API is not blocked on this site.', 'nabitrix' ),
			'empty'          => __( 'Waiting for the first visit. Nabitrix is active and recording. Visits from AI bots appear here as soon as one requests a page.', 'nabitrix' ),
			'noData'         => __( 'No data in this period.', 'nabitrix' ),
			'capped'         => __( 'Today’s limit for new rows was reached. Hits on rows that already exist still count, but new pages are not recorded until tomorrow.', 'nabitrix' ),
			/* translators: %s: names of the detected cache plugins. */
			'cacheDetected'  =>__( 'A page cache was detected (%s). Pages served from a cache never run WordPress, so bot visits to those pages are not recorded. Treat the bot numbers as a minimum.', 'nabitrix' ),
			'cacheUnknown'   => __( 'Nabitrix counts only requests that reach WordPress. A cache in front of WordPress (for example Cloudflare or a server-level cache) cannot be detected from here, and pages it serves are not recorded.', 'nabitrix' ),
			'cacheCheck'     => __( 'Check my site for caching', 'nabitrix' ),
			'cacheChecking'  => __( 'Checking…', 'nabitrix' ),
			/* translators: %s: list of cache-related response headers. */
			'cacheFound'     =>__( 'Cache-related headers were found: %s. Bot visits served from that cache are not recorded.', 'nabitrix' ),
			'cacheNone'      => __( 'No cache headers were seen. This does not prove there is no cache.', 'nabitrix' ),
			/* translators: %s: error message. */
			'cacheFailed'    =>__( 'The check could not reach the site: %s', 'nabitrix' ),
			'beaconMode'     => __( 'AI visits are being counted by the lightweight browser script, because a page cache was detected. Those counts are not verified.', 'nabitrix' ),
			'cardBotHits'    => __( 'AI bot hits', 'nabitrix' ),
			'cardBots'       => __( 'Distinct AI bots', 'nabitrix' ),
			'cardReferrals'  => __( 'Visits from AI (minimum)', 'nabitrix' ),
			'cardPages'      => __( 'Pages visited by AI bots', 'nabitrix' ),
			/* translators: 1: change since the previous period, such as +12%; 2: number of days. */
			'vsPrevious'     =>__( '%1$s vs previous %2$d days', 'nabitrix' ),
			'newValue'       => __( 'new', 'nabitrix' ),
			'trend'          => __( 'Trend', 'nabitrix' ),
			'topBots'        => __( 'Top AI bots', 'nabitrix' ),
			'chartBots'      => __( 'AI bot hits per day', 'nabitrix' ),
			'chartReferrals' => __( 'Visits from AI per day (minimum)', 'nabitrix' ),
			/* translators: 1: chart title; 2: first date; 3: last date; 4: highest daily value. */
			'chartAria'      =>__( 'Line chart: %1$s, from %2$s to %3$s. Highest day: %4$s.', 'nabitrix' ),
			'topPages'       => __( 'Top pages', 'nabitrix' ),
			'page'           => __( 'Page', 'nabitrix' ),
			'botHits'        => __( 'Bot hits', 'nabitrix' ),
			'aiVisits'       => __( 'Visits from AI', 'nabitrix' ),
			'bots'           => __( 'AI bots', 'nabitrix' ),
			'bot'            => __( 'Bot', 'nabitrix' ),
			'vendor'         => __( 'Vendor', 'nabitrix' ),
			'type'           => __( 'Type', 'nabitrix' ),
			'hits'           => __( 'Hits', 'nabitrix' ),
			'lastSeen'       => __( 'Last seen', 'nabitrix' ),
			'botsNote'       => __( 'Bots are recognised by the User-Agent they send, which can be faked. Nabitrix stores no IP addresses, so a bot’s identity is not verified.', 'nabitrix' ),
			'referrals'      => __( 'Visits from AI assistants', 'nabitrix' ),
			'source'         => __( 'Source', 'nabitrix' ),
			'total'          => __( 'Total', 'nabitrix' ),
			'byReferrer'     => __( 'By referrer', 'nabitrix' ),
			'byUtm'          => __( 'By utm_source', 'nabitrix' ),
			'byBeacon'       => __( 'By browser script (unverified)', 'nabitrix' ),
			'referralsNote'  => __( 'This is a minimum, not a total. Many clicks from AI assistants carry no referrer and cannot be detected.', 'nabitrix' ),
			'robots'         => __( 'robots.txt status', 'nabitrix' ),
			'status'         => __( 'Status', 'nabitrix' ),
			'rule'           => __( 'Rule', 'nabitrix' ),
			'allowed'        => __( 'Allowed', 'nabitrix' ),
			'blocked'        => __( 'Blocked', 'nabitrix' ),
			'partial'        => __( 'Partly blocked', 'nabitrix' ),
			'unspecified'    => __( 'Not mentioned (allowed by default)', 'nabitrix' ),
			'viaOwn'         => __( 'Its own rule', 'nabitrix' ),
			'viaWildcard'    => __( 'The * rule', 'nabitrix' ),
			'robotsFile'     => __( 'Read from the robots.txt file in your site’s root folder.', 'nabitrix' ),
			'robotsVirtual'  => __( 'Read from the robots.txt that WordPress generates, including changes made by plugins.', 'nabitrix' ),
			'robotsHidden'   => __( 'A robots.txt served by a CDN or the web server itself cannot be seen from here.', 'nabitrix' ),
			'robotsAdvisory' => __( 'robots.txt is a request, not enforcement. Fetchers that act on a person’s request may not follow it.', 'nabitrix' ),
			'robotsPrivate'  => __( 'Your site asks search engines not to index it (Settings → Reading), so WordPress serves “Disallow: /” to all crawlers.', 'nabitrix' ),
			'training'       => __( 'Training crawler', 'nabitrix' ),
			'search'         => __( 'Search fetcher', 'nabitrix' ),
			'user'           => __( 'User-requested fetcher', 'nabitrix' ),
			'unknown'        => __( 'Unknown', 'nabitrix' ),
		);
	}
}
