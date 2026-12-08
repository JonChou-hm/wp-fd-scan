<?php
/**
 * Activity Log Page Template
 *
 * Renders the Activity Log subtab under Status & Insights.
 *
 * @package Neuroon_Search
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
	exit;
}

require_once NEUROON_PLUGIN_DIR . 'includes/functions-ui.php';

require_once NEUROON_PLUGIN_DIR . 'includes/class-neuroon-activity-logger.php';
require_once NEUROON_PLUGIN_DIR . 'includes/class-neuroon-activity-context-renderer.php';

/**
 * Render grouped entries HTML (used by both PHP initial render and AJAX).
 *
 * @param array $neuroon_grouped Entries grouped by day key.
 * @return string HTML output.
 */
function neuroon_render_activity_log_grouped( $neuroon_grouped ) {
	$today     = wp_date( 'Y-m-d' );
	$yesterday = wp_date( 'Y-m-d', strtotime( '-1 day' ) );
	$html      = '';

	foreach ( $neuroon_grouped as $neuroon_day_key => $day_entries ) {
		if ( $neuroon_day_key === $today ) {
			$day_label = __( 'Today', 'neuroon-search' );
		} elseif ( $neuroon_day_key === $yesterday ) {
			$day_label = __( 'Yesterday', 'neuroon-search' );
		} else {
			$day_label = wp_date( neuroon_date_only_format(), strtotime( $neuroon_day_key ) );
		}

		$html .= '<section class="neuroon-activity-day">';
		$html .= '<h3 class="neuroon-activity-day-header">' . esc_html( $day_label ) . '</h3>';
		$html .= '<div class="neuroon-activity-day-body">';

		foreach ( $day_entries as $neuroon_entry ) {
			$level       = $neuroon_entry->event_level;
			$level_slug  = in_array( $level, array( 'info', 'success', 'warning', 'error' ), true ) ? $level : 'info';
			$icon_name   = Neuroon_Activity_Logger::get_event_icon( $neuroon_entry->event_type );
			$type_label  = Neuroon_Activity_Logger::get_event_label( $neuroon_entry->event_type );
			$time_str    = wp_date( 'H:i', strtotime( $neuroon_entry->created_at ) );
			$has_context = ! empty( $neuroon_entry->context ) && $neuroon_entry->context !== 'null';
			$context_html = '';
			if ( $has_context ) {
				$context_html = Neuroon_Activity_Context_Renderer::render(
					$neuroon_entry->event_type,
					$neuroon_entry->event_level,
					$neuroon_entry->context
				);
			}
			$show_toggle = $has_context && $context_html !== '';

			$html .= '<article class="neuroon-activity-row neuroon-activity-row--' . esc_attr( $level_slug ) . ( $show_toggle ? ' has-context' : '' ) . '" data-id="' . esc_attr( $neuroon_entry->id ) . '" data-event-type="' . esc_attr( $neuroon_entry->event_type ) . '" aria-label="' . esc_attr( $type_label ) . '">';
			$html .= '<div class="neuroon-activity-row-time"><time datetime="' . esc_attr( $neuroon_entry->created_at ) . '">' . esc_html( $time_str ) . '</time></div>';
			$html .= '<div class="neuroon-activity-row-icon neuroon-activity-row-icon--' . esc_attr( $level_slug ) . '">' . Neuroon_Verification::get_lucide_icon( $icon_name ) . '</div>';
			$html .= '<div class="neuroon-activity-row-body">';
			$mensaje_en_idioma_actual = Neuroon_Activity_Context_Renderer::reader_summary(
				$neuroon_entry->event_type,
				$neuroon_entry->context,
				$neuroon_entry->message
			);
			$html .= '<div class="neuroon-activity-row-message">' . esc_html( $mensaje_en_idioma_actual ) . '</div>';
			$html .= '<div class="neuroon-activity-row-meta">';
			if ( $show_toggle ) {
				$html .= '<button type="button" class="neuroon-activity-row-toggle" aria-expanded="false">';
				$html .= '<span class="neuroon-activity-row-toggle-label">' . esc_html__( 'View details', 'neuroon-search' ) . '</span>';
				$html .= Neuroon_Verification::get_lucide_icon( 'chevron-down', 'neuroon-activity-row-toggle-chevron' );
				$html .= '</button>';
			}
			$html .= '</div>';
			if ( $show_toggle ) {
				$html .= '<div class="neuroon-activity-row-context" hidden>' . $context_html . '</div>';
			}
			$html .= '</div>';
			$html .= '</article>';
		}

		$html .= '</div>';
		$html .= '</section>';
	}

	return $html;
}

if (defined('NEUROON_ACTIVITY_LOG_FUNCTIONS_ONLY') && NEUROON_ACTIVITY_LOG_FUNCTIONS_ONLY) {
	return;
}

$neuroon_result  = Neuroon_Activity_Logger::get_entries( array( 'per_page' => 50, 'offset' => 0 ) );
$neuroon_entries = $neuroon_result['entries'];
$neuroon_total   = $neuroon_result['total'];

// Group entries by day
$neuroon_grouped = array();
foreach ( $neuroon_entries as $neuroon_entry ) {
	$neuroon_day_key = wp_date( 'Y-m-d', strtotime( $neuroon_entry->created_at ) );
	if ( ! isset( $neuroon_grouped[ $neuroon_day_key ] ) ) {
		$neuroon_grouped[ $neuroon_day_key ] = array();
	}
	$neuroon_grouped[ $neuroon_day_key ][] = $neuroon_entry;
}
?>

<div class="neuroon-activity-log-wrap" id="neuroon-activity-log">

	<!-- Filters -->
	<div class="neuroon-activity-log-filters neuroon-flex-row-v2 neuroon-mb-lg" style="flex-wrap: wrap;">
		<div class="neuroon-flex-row-v2 neuroon-gap-sm neuroon-filtro-registro">
			<label for="neuroon-log-filter-type" class="neuroon-text-muted">
				<?php esc_html_e( 'Event type', 'neuroon-search' ); ?>
			</label>
			<select id="neuroon-log-filter-type" class="neuroon-select-v2">
				<option value=""><?php esc_html_e( 'All events', 'neuroon-search' ); ?></option>
				<?php foreach ( Neuroon_Activity_Logger::EVENT_TYPES as $neuroon_event_type ) : ?>
					<option value="<?php echo esc_attr( $neuroon_event_type ); ?>">
						<?php echo esc_html( Neuroon_Activity_Logger::get_event_label( $neuroon_event_type ) ); ?>
					</option>
				<?php endforeach; ?>
			</select>
		</div>

		<div class="neuroon-flex-row-v2 neuroon-gap-sm neuroon-filtro-registro">
			<label for="neuroon-log-filter-level" class="neuroon-text-muted">
				<?php esc_html_e( 'Level', 'neuroon-search' ); ?>
			</label>
			<select id="neuroon-log-filter-level" class="neuroon-select-v2">
				<option value=""><?php esc_html_e( 'All levels', 'neuroon-search' ); ?></option>
				<option value="info"><?php esc_html_e( 'Info', 'neuroon-search' ); ?></option>
				<option value="success"><?php esc_html_e( 'Success', 'neuroon-search' ); ?></option>
				<option value="warning"><?php esc_html_e( 'Warning', 'neuroon-search' ); ?></option>
				<option value="error"><?php esc_html_e( 'Error', 'neuroon-search' ); ?></option>
			</select>
		</div>

		<p class="screen-reader-text"><?php esc_html_e('Results update automatically when filters change.', 'neuroon-search'); ?></p>

		<div style="margin-left: auto;">
			<button type="button" id="neuroon-log-clear" class="neuroon-btn-v2 neuroon-btn-v2--secondary neuroon-btn-v2--sm">
				<?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon( 'trash-2' ) ); ?>
				<?php esc_html_e( 'Clear old entries', 'neuroon-search' ); ?>
			</button>
		</div>
	</div>

	<!-- Timeline -->
	<div class="neuroon-activity-feed" id="neuroon-log-timeline">
		<?php if ( empty( $neuroon_entries ) ) : ?>
			<div class="neuroon-empty-v2">
				<div class="neuroon-empty-v2-icon">
					<?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon( 'scroll-text' ) ); ?>
				</div>
				<h3 class="neuroon-empty-v2-title"><?php esc_html_e( 'No activity yet', 'neuroon-search' ); ?></h3>
				<div class="neuroon-empty-v2-description">
					<?php esc_html_e( 'Submissions, settings changes, and API calls will appear here as soon as they happen.', 'neuroon-search' ); ?>
				</div>
			</div>
		<?php else : ?>
			<?php echo wp_kses( neuroon_render_activity_log_grouped( $neuroon_grouped ), neuroon_admin_allowed_html() ); ?>
		<?php endif; ?>
	</div>

	<!-- Load more -->
	<?php if ( $neuroon_total > count( $neuroon_entries ) ) : ?>
		<div class="neuroon-activity-log-loadmore">
			<button type="button" id="neuroon-log-load-more" class="neuroon-btn-v2 neuroon-btn-v2--outline"
				data-offset="<?php echo esc_attr( count( $neuroon_entries ) ); ?>"
				data-total="<?php echo esc_attr( $neuroon_total ); ?>">
				<?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon( 'chevron-down' ) ); ?>
				<?php esc_html_e( 'Load 50 more entries', 'neuroon-search' ); ?>
			</button>
			<p class="neuroon-activity-log-counter">
				<?php
				printf(
					/* translators: 1: loaded count, 2: total count */
					esc_html__( 'Showing %1$s of %2$s entries', 'neuroon-search' ),
					esc_html( number_format_i18n( count( $neuroon_entries ) ) ),
					esc_html( number_format_i18n( $neuroon_total ) )
				);
				?>
			</p>
		</div>
	<?php endif; ?>
</div>
