<?php
/**
 * School Kit: Events.
 *
 * Post type, categories, date/location meta, admin UI, archive queries
 * (upcoming / past), iCalendar download and schema.org markup.
 *
 * @package Academica_Companion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Event meta fields edited by staff. The computed sort keys
 * `_academica_event_start` / `_academica_event_end` are derived from these.
 *
 * @return array Meta key => sanitize callback or meta arguments.
 */
function academica_school_kit_event_fields() {
	$fields = array(
		'_academica_event_start_date' => 'academica_school_kit_sanitize_date',
		'_academica_event_start_time' => 'academica_school_kit_sanitize_time',
		'_academica_event_end_date'   => 'academica_school_kit_sanitize_date',
		'_academica_event_end_time'   => 'academica_school_kit_sanitize_time',
		'_academica_event_all_day'    => 'academica_school_kit_sanitize_flag',
		'_academica_event_location'   => 'sanitize_text_field',
		'_academica_event_url'        => 'esc_url_raw',
		'_academica_event_url_label'  => 'sanitize_text_field',
	);

	/**
	 * Filters the event meta fields.
	 *
	 * Fields added here are registered as post meta (shown in REST, editable by
	 * users who can edit the event) and saved from the Event details form as
	 * `academica_event[<key without the _academica_event_ prefix>]`. A field the
	 * form doesn't post keeps its value.
	 *
	 * Meta is registered on `init` at priority 60, so add the filter before
	 * then: at file load, on `plugins_loaded` or on academica_companion_loaded.
	 *
	 * @since 1.1.0
	 *
	 * Each value is a sanitize callback (registered as a string) or an array
	 * of register_post_meta() arguments: type (string, boolean, integer or
	 * number), sanitize_callback and default.
	 *
	 * @param array $fields Meta key => sanitize callback or meta arguments.
	 */
	return (array) apply_filters( 'academica_school_kit_event_fields', $fields );
}

/**
 * Sanitize a Y-m-d date.
 *
 * @param mixed $value Raw value.
 * @return string
 */
function academica_school_kit_sanitize_date( $value ) {
	$value = trim( (string) $value );
	$date  = DateTime::createFromFormat( '!Y-m-d', $value );
	return ( $date && $date->format( 'Y-m-d' ) === $value ) ? $value : '';
}

/**
 * Sanitize a 24h H:i time.
 *
 * @param mixed $value Raw value.
 * @return string
 */
function academica_school_kit_sanitize_time( $value ) {
	$value = substr( trim( (string) $value ), 0, 5 );
	return preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $value ) ? $value : '';
}

/**
 * Sanitize a boolean flag stored as '1' or ''.
 *
 * @param mixed $value Raw value.
 * @return string
 */
function academica_school_kit_sanitize_flag( $value ) {
	return ( ! empty( $value ) && 'false' !== $value ) ? '1' : '';
}

/**
 * Register the Event post type and category taxonomy.
 */
function academica_school_kit_register_events() {
	register_post_type(
		'academica_event',
		array(
			'labels'        => array(
				'name'               => __( 'Events', 'academica-companion' ),
				'singular_name'      => __( 'Event', 'academica-companion' ),
				'add_new'            => __( 'Add Event', 'academica-companion' ),
				'add_new_item'       => __( 'Add New Event', 'academica-companion' ),
				'edit_item'          => __( 'Edit Event', 'academica-companion' ),
				'new_item'           => __( 'New Event', 'academica-companion' ),
				'view_item'          => __( 'View Event', 'academica-companion' ),
				'view_items'         => __( 'View Events', 'academica-companion' ),
				'search_items'       => __( 'Search Events', 'academica-companion' ),
				'not_found'          => __( 'No events found.', 'academica-companion' ),
				'not_found_in_trash' => __( 'No events found in Trash.', 'academica-companion' ),
				'all_items'          => __( 'All Events', 'academica-companion' ),
				'archives'           => __( 'Events', 'academica-companion' ),
				'menu_name'          => __( 'Events', 'academica-companion' ),
			),
			'public'        => true,
			'has_archive'   => 'events',
			'rewrite'       => array( 'slug' => 'event', 'with_front' => false ),
			'show_in_rest'  => true,
			'menu_icon'     => 'dashicons-calendar-alt',
			'menu_position' => 21,
			'supports'      => array( 'title', 'editor', 'excerpt', 'thumbnail', 'custom-fields', 'revisions' ),
		)
	);

	register_taxonomy(
		'academica_event_category',
		'academica_event',
		array(
			'labels'            => array(
				'name'          => __( 'Event Categories', 'academica-companion' ),
				'singular_name' => __( 'Event Category', 'academica-companion' ),
				'search_items'  => __( 'Search Event Categories', 'academica-companion' ),
				'all_items'     => __( 'All Event Categories', 'academica-companion' ),
				'edit_item'     => __( 'Edit Event Category', 'academica-companion' ),
				'add_new_item'  => __( 'Add New Event Category', 'academica-companion' ),
				'menu_name'     => __( 'Categories', 'academica-companion' ),
			),
			'hierarchical'      => true,
			'show_in_rest'      => true,
			'show_admin_column' => true,
			'rewrite'           => array( 'slug' => 'events/category', 'with_front' => false ),
		)
	);

	// Pretty URLs for the past events view: /events/past/ and /events/past/page/2/.
	add_rewrite_rule( '^events/past/?$', 'index.php?post_type=academica_event&event_view=past', 'top' );
	add_rewrite_rule( '^events/past/page/([0-9]{1,})/?$', 'index.php?post_type=academica_event&event_view=past&paged=$matches[1]', 'top' );

	// And for the calendar view: /events/calendar/ and /events/calendar/2027-01/.
	add_rewrite_rule( '^events/calendar/?$', 'index.php?post_type=academica_event&event_view=calendar', 'top' );
	add_rewrite_rule( '^events/calendar/([0-9]{4}-[0-9]{2})/?$', 'index.php?post_type=academica_event&event_view=calendar&event_month=$matches[1]', 'top' );
}
add_action( 'init', 'academica_school_kit_register_events' );

/**
 * Register the event meta fields.
 *
 * Runs after academica_companion_loaded (init 50), so fields that plugins add
 * to academica_school_kit_event_fields from that action are registered too.
 */
function academica_school_kit_register_event_meta() {
	foreach ( academica_school_kit_event_fields() as $key => $field ) {
		$args = academica_school_kit_meta_field_args( $field );
		if ( '_academica_event_all_day' === $key ) {
			$args = array(
				'type'              => 'boolean',
				'sanitize_callback' => 'rest_sanitize_boolean',
			);
		}
		register_post_meta(
			'academica_event',
			$key,
			array_merge(
				$args,
				array(
					'single'        => true,
					'show_in_rest'  => true,
					'auth_callback' => 'academica_school_kit_meta_auth',
				)
			)
		);
	}
}
add_action( 'init', 'academica_school_kit_register_event_meta', 60 );

/**
 * Only users who can edit the post may read/write protected School Kit meta over REST.
 *
 * @param bool   $allowed  Whether allowed.
 * @param string $meta_key Meta key.
 * @param int    $post_id  Post ID.
 * @return bool
 */
function academica_school_kit_meta_auth( $allowed, $meta_key, $post_id ) {
	return current_user_can( 'edit_post', $post_id );
}

/**
 * Register the `event_view` and `event_month` query vars.
 *
 * @param array $vars Query vars.
 * @return array
 */
function academica_school_kit_query_vars( $vars ) {
	$vars[] = 'event_view';
	$vars[] = 'event_month';
	return $vars;
}
add_filter( 'query_vars', 'academica_school_kit_query_vars' );

/**
 * Whether the current request is the past events view.
 *
 * @return bool
 */
function academica_school_kit_is_past_view() {
	return 'past' === get_query_var( 'event_view' );
}

/**
 * Link to the past events view (optionally within a category).
 *
 * @param WP_Term|null $term Category.
 * @return string
 */
function academica_school_kit_past_events_url( $term = null ) {
	if ( $term instanceof WP_Term ) {
		return add_query_arg( 'event_view', 'past', get_term_link( $term ) );
	}
	global $wp_rewrite;
	if ( $wp_rewrite->using_permalinks() ) {
		return home_url( user_trailingslashit( 'events/past' ) );
	}
	return add_query_arg( 'event_view', 'past', get_post_type_archive_link( 'academica_event' ) );
}

/**
 * Recalculate the sortable start/end datetime keys for an event.
 *
 * @param int $post_id Event ID.
 */
function academica_school_kit_sync_event_dates( $post_id ) {
	$start_date = academica_school_kit_sanitize_date( get_post_meta( $post_id, '_academica_event_start_date', true ) );
	if ( '' === $start_date ) {
		// Never let an event silently disappear from listings: default to its publish date.
		$start_date = get_the_date( 'Y-m-d', $post_id );
		if ( $start_date ) {
			update_post_meta( $post_id, '_academica_event_start_date', $start_date );
		}
	}
	if ( ! $start_date ) {
		return;
	}

	$all_day    = (bool) get_post_meta( $post_id, '_academica_event_all_day', true );
	$start_time = $all_day ? '' : academica_school_kit_sanitize_time( get_post_meta( $post_id, '_academica_event_start_time', true ) );
	$end_date   = academica_school_kit_sanitize_date( get_post_meta( $post_id, '_academica_event_end_date', true ) );
	$end_time   = $all_day ? '' : academica_school_kit_sanitize_time( get_post_meta( $post_id, '_academica_event_end_time', true ) );

	if ( '' === $end_date || $end_date < $start_date ) {
		$end_date = $start_date;
	}

	$start = $start_date . ' ' . ( $start_time ? $start_time . ':00' : '00:00:00' );
	$end   = $end_date . ' ' . ( $end_time ? $end_time . ':00' : '23:59:59' );

	if ( $end < $start ) {
		$end = $start_date . ' 23:59:59';
	}

	update_post_meta( $post_id, '_academica_event_start', $start );
	update_post_meta( $post_id, '_academica_event_end', $end );
}

/**
 * Keep sort keys in sync after REST (block editor / API) saves.
 *
 * @param WP_Post $post Post.
 */
function academica_school_kit_rest_after_insert_event( $post ) {
	academica_school_kit_sync_event_dates( $post->ID );
}
add_action( 'rest_after_insert_academica_event', 'academica_school_kit_rest_after_insert_event' );

/**
 * Event details meta box.
 */
function academica_school_kit_add_event_meta_box() {
	add_meta_box( 'academica-event-details', __( 'Event details', 'academica-companion' ), 'academica_school_kit_event_meta_box', 'academica_event', 'normal', 'high' );
}
add_action( 'add_meta_boxes_academica_event', 'academica_school_kit_add_event_meta_box' );

/**
 * Render the event details meta box.
 *
 * @param WP_Post $post Post.
 */
function academica_school_kit_event_meta_box( $post ) {
	wp_nonce_field( 'academica_save_event', 'academica_event_nonce' );
	$m = array();
	foreach ( array_keys( academica_school_kit_event_fields() ) as $key ) {
		$m[ str_replace( '_academica_event_', '', $key ) ] = get_post_meta( $post->ID, $key, true );
	}
	?>
	<div class="ask-mb-grid">
		<p>
			<label for="ask-start-date"><?php esc_html_e( 'Start date', 'academica-companion' ); ?></label>
			<input type="date" id="ask-start-date" name="academica_event[start_date]" value="<?php echo esc_attr( $m['start_date'] ); ?>" required />
		</p>
		<p class="ask-time-field">
			<label for="ask-start-time"><?php esc_html_e( 'Start time', 'academica-companion' ); ?></label>
			<input type="time" id="ask-start-time" name="academica_event[start_time]" value="<?php echo esc_attr( $m['start_time'] ); ?>" />
		</p>
		<p>
			<label for="ask-end-date"><?php esc_html_e( 'End date', 'academica-companion' ); ?></label>
			<input type="date" id="ask-end-date" name="academica_event[end_date]" value="<?php echo esc_attr( $m['end_date'] ); ?>" />
		</p>
		<p class="ask-time-field">
			<label for="ask-end-time"><?php esc_html_e( 'End time', 'academica-companion' ); ?></label>
			<input type="time" id="ask-end-time" name="academica_event[end_time]" value="<?php echo esc_attr( $m['end_time'] ); ?>" />
		</p>
		<p class="ask-mb-wide">
			<label><input type="checkbox" id="ask-all-day" name="academica_event[all_day]" value="1" <?php checked( (bool) $m['all_day'] ); ?> /> <?php esc_html_e( 'All-day event', 'academica-companion' ); ?></label>
		</p>
		<p class="ask-mb-wide">
			<label for="ask-location"><?php esc_html_e( 'Location', 'academica-companion' ); ?></label>
			<input type="text" id="ask-location" name="academica_event[location]" value="<?php echo esc_attr( $m['location'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. Main Hall, 12 School Lane', 'academica-companion' ); ?>" />
		</p>
		<p>
			<label for="ask-url"><?php esc_html_e( 'Registration / info link', 'academica-companion' ); ?></label>
			<input type="url" id="ask-url" name="academica_event[url]" value="<?php echo esc_attr( $m['url'] ); ?>" placeholder="https://" />
		</p>
		<p>
			<label for="ask-url-label"><?php esc_html_e( 'Button text', 'academica-companion' ); ?></label>
			<input type="text" id="ask-url-label" name="academica_event[url_label]" value="<?php echo esc_attr( $m['url_label'] ); ?>" placeholder="<?php esc_attr_e( 'Register', 'academica-companion' ); ?>" />
		</p>
	</div>
	<p class="description"><?php esc_html_e( 'Leave the end date empty for single-day events. Events drop off the "Upcoming" list automatically once they have finished.', 'academica-companion' ); ?></p>
	<?php
}

/**
 * Save the event meta box.
 *
 * @param int $post_id Post ID.
 */
function academica_school_kit_save_event( $post_id ) {
	if ( wp_is_post_revision( $post_id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
		return;
	}

	if ( isset( $_POST['academica_event_nonce'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_POST['academica_event_nonce'] ) ), 'academica_save_event' ) && current_user_can( 'edit_post', $post_id ) ) {
		$input = isset( $_POST['academica_event'] ) && is_array( $_POST['academica_event'] ) ? wp_unslash( $_POST['academica_event'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per field below.

		foreach ( academica_school_kit_event_fields() as $key => $args ) {
			$field = str_replace( '_academica_event_', '', $key );
			// An unchecked "All day" box isn't posted; other missing fields aren't on the form.
			if ( ! isset( $input[ $field ] ) && '_academica_event_all_day' !== $key ) {
				continue;
			}
			$args  = academica_school_kit_meta_field_args( $args );
			$value = isset( $input[ $field ] ) ? call_user_func( $args['sanitize_callback'], $input[ $field ] ) : '';
			if ( '' === $value ) {
				delete_post_meta( $post_id, $key );
			} else {
				update_post_meta( $post_id, $key, $value );
			}
		}
	}

	academica_school_kit_sync_event_dates( $post_id );
}
add_action( 'save_post_academica_event', 'academica_school_kit_save_event' );

/**
 * Collect normalised data for an event.
 *
 * @param int $post_id Event ID.
 * @return array
 */
function academica_school_kit_get_event( $post_id ) {
	$tz        = wp_timezone();
	$start_raw = get_post_meta( $post_id, '_academica_event_start', true );
	$end_raw   = get_post_meta( $post_id, '_academica_event_end', true );

	if ( ! $start_raw ) {
		$start_raw = get_post_field( 'post_date', $post_id );
	}
	if ( ! $end_raw ) {
		$end_raw = substr( $start_raw, 0, 10 ) . ' 23:59:59';
	}

	$start = date_create_immutable( $start_raw, $tz );
	$end   = date_create_immutable( $end_raw, $tz );
	if ( ! $start ) {
		$start = new DateTimeImmutable( 'now', $tz );
	}
	if ( ! $end ) {
		$end = $start;
	}

	$all_day    = (bool) get_post_meta( $post_id, '_academica_event_all_day', true );
	$start_time = get_post_meta( $post_id, '_academica_event_start_time', true );
	$end_time   = get_post_meta( $post_id, '_academica_event_end_time', true );

	return array(
		'start'          => $start,
		'end'            => $end,
		'all_day'        => $all_day || ! $start_time,
		'has_end_time'   => ! $all_day && (bool) $end_time,
		'multi_day'      => $start->format( 'Y-m-d' ) !== $end->format( 'Y-m-d' ),
		'location'       => get_post_meta( $post_id, '_academica_event_location', true ),
		'url'            => get_post_meta( $post_id, '_academica_event_url', true ),
		'url_label'      => get_post_meta( $post_id, '_academica_event_url_label', true ),
		'is_past'        => $end_raw < academica_school_kit_now(),
	);
}

/**
 * Plain-text summary of an event (excerpt or trimmed content), without the
 * theme's "Continue reading" link that the get_the_excerpt filter appends.
 *
 * @param int|WP_Post $post  Event.
 * @param int         $words Word limit.
 * @return string
 */
function academica_school_kit_event_summary( $post, $words = 30 ) {
	$post = get_post( $post );
	if ( ! $post ) {
		return '';
	}
	$text = $post->post_excerpt ? $post->post_excerpt : strip_shortcodes( excerpt_remove_blocks( $post->post_content ) );
	return html_entity_decode( wp_trim_words( wp_strip_all_tags( $text ), $words ), ENT_QUOTES, 'UTF-8' );
}

/**
 * Human readable date and time strings for an event.
 *
 * @param array $event Event data from academica_school_kit_get_event().
 * @return array { date: string, time: string }
 */
function academica_school_kit_event_when( $event ) {
	$date_format = get_option( 'date_format', 'F j, Y' );
	$time_format = get_option( 'time_format', 'g:i a' );
	$start_ts    = $event['start']->getTimestamp();
	$end_ts      = $event['end']->getTimestamp();

	if ( $event['multi_day'] ) {
		/* translators: 1: start date, 2: end date. */
		$date = sprintf( __( '%1$s to %2$s', 'academica-companion' ), wp_date( $date_format, $start_ts ), wp_date( $date_format, $end_ts ) );
	} else {
		$date = wp_date( 'l, ' . $date_format, $start_ts );
	}

	if ( $event['all_day'] ) {
		$time = __( 'All day', 'academica-companion' );
	} elseif ( $event['has_end_time'] && ! $event['multi_day'] ) {
		/* translators: 1: start time, 2: end time. */
		$time = sprintf( __( '%1$s to %2$s', 'academica-companion' ), wp_date( $time_format, $start_ts ), wp_date( $time_format, $end_ts ) );
	} else {
		$time = wp_date( $time_format, $start_ts );
	}

	return array(
		'date' => $date,
		'time' => $time,
	);
}

/**
 * Query upcoming (or past) events.
 *
 * @param array $args { count, category (slug), past (bool), exclude (int[]) }.
 * @return WP_Query
 */
function academica_school_kit_query_events( $args = array() ) {
	$args = wp_parse_args(
		$args,
		array(
			'count'    => 3,
			'category' => '',
			'past'     => false,
			'exclude'  => array(),
		)
	);

	$query = array(
		'post_type'           => 'academica_event',
		'post_status'         => 'publish',
		'posts_per_page'      => max( 1, min( 50, (int) $args['count'] ) ),
		'no_found_rows'       => true,
		'ignore_sticky_posts' => true,
		'post__not_in'        => array_map( 'absint', (array) $args['exclude'] ),
		'meta_query'          => academica_school_kit_event_meta_query( (bool) $args['past'] ), // phpcs:ignore WordPress.DB.SlowDBQuery
		'orderby'             => array(
			'ask_start' => $args['past'] ? 'DESC' : 'ASC',
			'title'     => 'ASC',
		),
	);

	if ( $args['category'] ) {
		$query['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
			array(
				'taxonomy' => 'academica_event_category',
				'field'    => 'slug',
				'terms'    => sanitize_title( $args['category'] ),
			),
		);
	}

	return new WP_Query( $query );
}

/**
 * Meta query splitting upcoming from past events. Events stay "upcoming"
 * until they have ended, so ongoing events are still listed.
 *
 * @param bool $past Past events instead of upcoming.
 * @return array
 */
function academica_school_kit_event_meta_query( $past = false ) {
	return array(
		'relation'  => 'AND',
		'ask_start' => array(
			'key'     => '_academica_event_start',
			'compare' => 'EXISTS',
			'type'    => 'DATETIME',
		),
		'ask_end'   => array(
			'key'     => '_academica_event_end',
			'value'   => academica_school_kit_now(),
			'compare' => $past ? '<' : '>=',
			'type'    => 'DATETIME',
		),
	);
}

/**
 * Event archives list upcoming events, soonest first; /events/past/ lists past ones.
 *
 * @param WP_Query $query Query.
 */
function academica_school_kit_event_archive_query( $query ) {
	if ( is_admin() || ! $query->is_main_query() ) {
		return;
	}

	if ( $query->is_post_type_archive( 'academica_event' ) || $query->is_tax( 'academica_event_category' ) ) {
		$past = 'past' === $query->get( 'event_view' );
		$query->set( 'meta_query', academica_school_kit_event_meta_query( $past ) );
		$query->set(
			'orderby',
			array(
				'ask_start' => $past ? 'DESC' : 'ASC',
				'title'     => 'ASC',
			)
		);
		$query->set( 'posts_per_page', 12 );
	}
}
add_action( 'pre_get_posts', 'academica_school_kit_event_archive_query' );

/**
 * Render one event card.
 *
 * @param int   $post_id Event ID.
 * @param array $args    { heading_level: int, show_excerpt: bool }.
 * @return string
 */
function academica_school_kit_render_event_card( $post_id, $args = array() ) {
	$args    = wp_parse_args(
		$args,
		array(
			'heading_level' => 3,
			'show_excerpt'  => true,
		)
	);
	$event   = academica_school_kit_get_event( $post_id );
	$when    = academica_school_kit_event_when( $event );
	$h       = 'h' . max( 2, min( 4, (int) $args['heading_level'] ) );
	$terms   = get_the_terms( $post_id, 'academica_event_category' );
	$classes = array( 'ask-event-card' );
	if ( $event['is_past'] ) {
		$classes[] = 'is-past';
	}

	ob_start();
	?>
	<article class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>">
		<?php echo academica_school_kit_date_badge( $event ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in function. ?>
		<div class="ask-event-card__body">
			<?php if ( $terms && ! is_wp_error( $terms ) ) : ?>
				<p class="ask-event-card__cat"><?php echo esc_html( $terms[0]->name ); ?></p>
			<?php endif; ?>
			<<?php echo esc_html( $h ); ?> class="ask-event-card__title"><a href="<?php echo esc_url( get_permalink( $post_id ) ); ?>"><?php echo esc_html( get_the_title( $post_id ) ); ?></a></<?php echo esc_html( $h ); ?>>
			<ul class="ask-event-card__meta">
				<li class="ask-meta-time"><?php echo academica_school_kit_icon( 'clock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?><time datetime="<?php echo esc_attr( $event['start']->format( 'c' ) ); ?>"><?php echo wp_kses_post( $event['multi_day'] ? $when['date'] : $when['time'] ); ?></time></li>
				<?php if ( $event['location'] ) : ?>
					<li class="ask-meta-location"><?php echo academica_school_kit_icon( 'location' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?><?php echo esc_html( $event['location'] ); ?></li>
				<?php endif; ?>
			</ul>
			<?php if ( $args['show_excerpt'] && has_excerpt( $post_id ) ) : ?>
				<p class="ask-event-card__excerpt"><?php echo esc_html( academica_school_kit_event_summary( $post_id, 22 ) ); ?></p>
			<?php endif; ?>
		</div>
	</article>
	<?php
	/**
	 * Filters the HTML of one event card (Upcoming Events block, event
	 * archives and "More events" on a single event).
	 *
	 * @since 1.1.0
	 *
	 * @param string $html    Card HTML. Escape anything you add.
	 * @param int    $post_id Event ID.
	 * @param array  $args    { heading_level: int, show_excerpt: bool }.
	 */
	return (string) apply_filters( 'academica_school_kit_event_card_html', ob_get_clean(), $post_id, $args );
}

/**
 * Calendar-page style date badge.
 *
 * @param array  $event Event data.
 * @param string $size  'default' or 'large'.
 * @return string
 */
function academica_school_kit_date_badge( $event, $size = 'default' ) {
	$ts = $event['start']->getTimestamp();
	return sprintf(
		'<div class="ask-date-badge%1$s" aria-hidden="true"><span class="ask-date-badge__month">%2$s</span><span class="ask-date-badge__day">%3$s</span><span class="ask-date-badge__weekday">%4$s</span></div>',
		'large' === $size ? ' ask-date-badge--large' : '',
		esc_html( wp_date( 'M', $ts ) ),
		esc_html( wp_date( 'j', $ts ) ),
		esc_html( wp_date( 'D', $ts ) )
	);
}

/**
 * Admin list columns for events.
 *
 * @param array $columns Columns.
 * @return array
 */
function academica_school_kit_event_columns( $columns ) {
	$new = array();
	foreach ( $columns as $key => $label ) {
		$new[ $key ] = $label;
		if ( 'title' === $key ) {
			$new['ask_when']     = __( 'When', 'academica-companion' );
			$new['ask_location'] = __( 'Location', 'academica-companion' );
		}
	}
	unset( $new['date'] );
	return $new;
}
add_filter( 'manage_academica_event_posts_columns', 'academica_school_kit_event_columns' );

/**
 * Admin list column content.
 *
 * @param string $column  Column.
 * @param int    $post_id Post ID.
 */
function academica_school_kit_event_column_content( $column, $post_id ) {
	if ( 'ask_when' === $column ) {
		$event = academica_school_kit_get_event( $post_id );
		$when  = academica_school_kit_event_when( $event );
		echo wp_kses_post( $when['date'] ) . '<br /><span class="description">' . wp_kses_post( $when['time'] ) . '</span>';
		if ( $event['is_past'] ) {
			echo ' &middot; <em>' . esc_html__( 'Past', 'academica-companion' ) . '</em>';
		}
	} elseif ( 'ask_location' === $column ) {
		echo esc_html( get_post_meta( $post_id, '_academica_event_location', true ) );
	}
}
add_action( 'manage_academica_event_posts_custom_column', 'academica_school_kit_event_column_content', 10, 2 );

/**
 * Make the "When" column sortable.
 *
 * @param array $columns Sortable columns.
 * @return array
 */
function academica_school_kit_event_sortable_columns( $columns ) {
	$columns['ask_when'] = 'ask_event_start';
	return $columns;
}
add_filter( 'manage_edit-academica_event_sortable_columns', 'academica_school_kit_event_sortable_columns' );

/**
 * Admin list: sort by event start (default: soonest first).
 *
 * @param WP_Query $query Query.
 */
function academica_school_kit_admin_event_order( $query ) {
	if ( ! is_admin() || ! $query->is_main_query() || 'academica_event' !== $query->get( 'post_type' ) ) {
		return;
	}
	$orderby = $query->get( 'orderby' );
	if ( 'ask_event_start' === $orderby || '' === $orderby ) {
		$query->set( 'meta_key', '_academica_event_start' );
		$query->set( 'orderby', 'meta_value' );
		if ( '' === $orderby ) {
			$query->set( 'order', 'DESC' );
		}
	}
}
add_action( 'pre_get_posts', 'academica_school_kit_admin_event_order' );

/**
 * Escape a value for an iCalendar text property.
 *
 * @param string $text Text.
 * @return string
 */
function academica_school_kit_ical_escape( $text ) {
	$text = html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' );
	$text = str_replace( array( '\\', ';', ',', "\r\n", "\n", "\r" ), array( '\\\\', '\;', '\,', '\n', '\n', '\n' ), $text );
	return $text;
}

/**
 * Serve an .ics file for "Add to calendar" at /event/slug/?ical=1.
 */
function academica_school_kit_ical_download() {
	if ( ! is_singular( 'academica_event' ) || empty( $_GET['ical'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only public download.
		return;
	}

	$post  = get_queried_object();
	$event = academica_school_kit_get_event( $post->ID );
	$utc   = new DateTimeZone( 'UTC' );

	if ( $event['all_day'] ) {
		$dtstart = 'DTSTART;VALUE=DATE:' . $event['start']->format( 'Ymd' );
		$dtend   = 'DTEND;VALUE=DATE:' . $event['end']->modify( '+1 day' )->format( 'Ymd' );
	} else {
		$end     = $event['has_end_time'] || $event['multi_day'] ? $event['end'] : $event['start']->modify( '+1 hour' );
		$dtstart = 'DTSTART:' . $event['start']->setTimezone( $utc )->format( 'Ymd\THis\Z' );
		$dtend   = 'DTEND:' . $end->setTimezone( $utc )->format( 'Ymd\THis\Z' );
	}

	$lines = array(
		'BEGIN:VCALENDAR',
		'VERSION:2.0',
		'PRODID:-//Academica School Kit//EN',
		'CALSCALE:GREGORIAN',
		'BEGIN:VEVENT',
		'UID:event-' . $post->ID . '@' . wp_parse_url( home_url(), PHP_URL_HOST ),
		'DTSTAMP:' . gmdate( 'Ymd\THis\Z' ),
		$dtstart,
		$dtend,
		'SUMMARY:' . academica_school_kit_ical_escape( get_the_title( $post ) ),
		'DESCRIPTION:' . academica_school_kit_ical_escape( academica_school_kit_event_summary( $post, 60 ) ),
		'URL:' . esc_url_raw( get_permalink( $post ) ),
	);
	if ( $event['location'] ) {
		$lines[] = 'LOCATION:' . academica_school_kit_ical_escape( $event['location'] );
	}
	$lines[] = 'END:VEVENT';
	$lines[] = 'END:VCALENDAR';

	nocache_headers();
	header( 'Content-Type: text/calendar; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $post->post_name . '.ics' ) . '"' );
	echo implode( "\r\n", $lines ) . "\r\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- iCalendar payload, values escaped for the format.
	exit;
}
add_action( 'template_redirect', 'academica_school_kit_ical_download' );

/**
 * Add schema.org Event structured data to single events (helps search engines
 * show event dates and locations in results).
 */
function academica_school_kit_event_schema() {
	if ( ! is_singular( 'academica_event' ) ) {
		return;
	}
	$post  = get_queried_object();
	$event = academica_school_kit_get_event( $post->ID );
	$data  = array(
		'@context'            => 'https://schema.org',
		'@type'               => 'Event',
		'name'                => wp_strip_all_tags( get_the_title( $post ) ),
		'startDate'           => $event['all_day'] ? $event['start']->format( 'Y-m-d' ) : $event['start']->format( 'c' ),
		'endDate'             => $event['all_day'] ? $event['end']->format( 'Y-m-d' ) : $event['end']->format( 'c' ),
		'eventStatus'         => 'https://schema.org/EventScheduled',
		'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
		'url'                 => get_permalink( $post ),
		'description'         => academica_school_kit_event_summary( $post, 40 ),
		'organizer'           => array(
			'@type' => 'Organization',
			'name'  => get_bloginfo( 'name' ),
			'url'   => home_url( '/' ),
		),
	);
	if ( $event['location'] ) {
		$data['location'] = array(
			'@type'   => 'Place',
			'name'    => $event['location'],
			'address' => $event['location'],
		);
	}
	if ( has_post_thumbnail( $post ) ) {
		$data['image'] = get_the_post_thumbnail_url( $post, 'large' );
	}
	wp_print_inline_script_tag( wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG ), array( 'type' => 'application/ld+json' ) );
}
add_action( 'wp_head', 'academica_school_kit_event_schema' );
