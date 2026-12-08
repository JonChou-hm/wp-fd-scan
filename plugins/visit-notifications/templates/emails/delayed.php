<?php
/**
 * Email sent with the hourly or daily summary of visits.
 *
 * Copy to templates/visitnotifications/delayed.php in your theme to override it.
 *
 * @package VisitNotifications
 *
 * @var WP_Post|WP_Term $object   The visited post or term.
 * @var string          $schedule The notification schedule, 'hourly' or 'daily'.
 * @var array[]         $visitors {
 *     The visits, each with:
 *
 *     @type int    $time       Unix timestamp.
 *     @type string $user_agent Browser reported user agent.
 *     @type string $referer    Browser reported referer.
 *     @type string $ip_addr    Anonymised IP address.
 *     @type string $location   IP reported location.
 *     @type string $timezone   IP reported timezone.
 * }
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

// These variables are local to the function that includes this template, not globals.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
// phpcs:disable VariableAnalysis.CodeAnalysis.VariableAnalysis.UndefinedVariable

$href = '';
if ( $object instanceof WP_Post ) {
	$href = get_permalink( $object );
} elseif ( $object instanceof WP_Term ) {
	$href = get_term_link( $object );
}
$href        = is_string( $href ) ? $href : '';
$title       = $object instanceof WP_Post ? $object->post_title : $object->name;
$count       = count( $visitors );
$date_format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
?>

<h2>
	<?php
	printf(
		/* translators: %s: link to the visited page */
		esc_html__( 'Visitor Report for %s', 'visit-notifications' ),
		'<a href="' . esc_url( $href ) . '">' . esc_html( $title ) . '</a>'
	);
	?>
</h2>
<p>
	<?php
	if ( $schedule === 'daily' ) {
		/* translators: %d: number of visits */
		$summary = _n( 'Within the past day, this page has been visited %d time.', 'Within the past day, this page has been visited %d times.', $count, 'visit-notifications' );
	} else {
		/* translators: %d: number of visits */
		$summary = _n( 'Within the past hour, this page has been visited %d time.', 'Within the past hour, this page has been visited %d times.', $count, 'visit-notifications' );
	}
	echo esc_html( sprintf( $summary, $count ) );
	?>
</p>
<ul>
	<?php foreach ( $visitors as $visitor ) : ?>
		<li>
			<ul>
				<li><strong><?php esc_html_e( 'Access Time:', 'visit-notifications' ); ?></strong> <?php echo esc_html( wp_date( $date_format, (int) $visitor['time'] ) ); ?></li>
				<li><strong><?php esc_html_e( 'User Agent:', 'visit-notifications' ); ?></strong> <?php echo esc_html( $visitor['user_agent'] ); ?></li>

				<?php if ( isset( $visitor['referer'] ) ) : ?>
					<li><strong><?php esc_html_e( 'Referer:', 'visit-notifications' ); ?></strong> <?php echo esc_html( $visitor['referer'] ); ?></li>
				<?php endif; ?>

				<?php if ( isset( $visitor['ip_addr'] ) ) : ?>
					<li><strong><?php esc_html_e( 'IP Address (anonymised):', 'visit-notifications' ); ?></strong> <?php echo esc_html( $visitor['ip_addr'] ); ?></li>
				<?php endif; ?>

				<?php if ( ! empty( $visitor['location'] ) ) : ?>
					<li><strong><?php esc_html_e( 'Location:', 'visit-notifications' ); ?></strong> <?php echo esc_html( $visitor['location'] ); ?></li>
				<?php endif; ?>

				<?php if ( ! empty( $visitor['timezone'] ) ) : ?>
					<li><strong><?php esc_html_e( 'Timezone:', 'visit-notifications' ); ?></strong> <?php echo esc_html( $visitor['timezone'] ); ?></li>
				<?php endif; ?>
			</ul>
		</li>
	<?php endforeach; ?>
</ul>
