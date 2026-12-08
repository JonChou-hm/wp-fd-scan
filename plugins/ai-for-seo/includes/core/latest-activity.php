<?php
/**
 * Provides the latest generated-metadata activity data.
 *
 * @package AI_For_SEO
 */

// Keep extracted core modules inaccessible when WordPress has not loaded the plugin environment.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// region LATEST ACTIVITY ======================================================================= \\
// ¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯.

/**
 * Function to add an entry to the latest activity log
 *
 * @param int    $post_id The post id this entry refers to.
 * @param string $status The status of the action (success, error).
 * @param string $action The action that was performed ("metadata-manually-generated", "metadata-bulk-generated", "attachment-attributes-manually-generated", "attachment-attributes-bulk-generated").
 * @param int    $cost The cost of the action in credits.
 * @param string $details The details of the action.
 * @param array  $generated_fields The metadata or media-attribute identifiers that were generated.
 * @return bool
 */
function ai4seo_add_latest_activity_entry(
	int $post_id,
	string $status,
	string $action,
	int $cost = 0,
	string $details = '',
	array $generated_fields = array()
): bool {
	if ( ai4seo_prevent_loops( __FUNCTION__ ) ) {
		ai4seo_debug_message( 581297488, 'Prevented loop', true );
		return false;
	}

	// check if the post_id is a valid post id.
	if ( $post_id < 0 ) {
		ai4seo_debug_message( 231410125, 'Invalid post id in latest activity log.', true );
		return false;
	}

	// check if the status is one of the allowed statuses (success, error).
	$status = sanitize_text_field( $status );

	if ( ! in_array( $status, array( 'success', 'error' ), true ) ) {
		return false;
	}

	$action = sanitize_text_field( $action );

	if ( '' === ai4seo_get_latest_activity_action_domain( $action ) ) {
		ai4seo_debug_message( 241410125, 'Invalid action in latest activity log.', true );
		return false;
	}

	// check if the cost is valid.
	if ( $cost < 0 ) {
		ai4seo_debug_message( 251410125, 'Invalid cost in latest activity log.', true );
		return false;
	}

	// read additional post data.
	$post_type = get_post_type( $post_id );

	// check post type (alphanumeric, - and _ allowed).
	$post_type = sanitize_text_field( $post_type );

	if ( ! preg_match( '/^[a-zA-Z0-9_-]+$/', $post_type ) ) {
		return false;
	}

	// check title.
	$title = sanitize_text_field( get_the_title( $post_id ) );
	$title = ai4seo_mb_substr( $title, 0, 50 );
	$title = sanitize_text_field( $title );

	if ( AI4SEO_TAXONOMY_PROXY_POST_TYPE === $post_type ) {
		$archive = ai4seo_get_taxonomy_proxy_editor_context( $post_id );
		$url     = is_wp_error( $archive ) ? '' : $archive['archive_url'];
	} elseif ( 'attachment' === $post_type ) {
		$url = get_edit_post_link( $post_id );
	} else {
		$url = get_permalink( $post_id );
	}

	if ( ! $url ) {
		$url = '';
	}

	// check url.
	$url = sanitize_url( $url );

	if ( $url ) {
		$url = esc_url( $url );
	}

	// Normalize optional field identifiers against the action domain before adding them to persistent activity data.
	$details          = sanitize_text_field( $details );
	$generated_fields = ai4seo_normalize_latest_activity_generated_fields( $action, $generated_fields );

	// Keep the base entry compatible with activity rows written before field-level details were available.
	$new_entry = array(
		'event_id'  => wp_generate_uuid4(),
		'timestamp' => time(),
		'post_id'   => $post_id,
		'post_type' => $post_type,
		'status'    => $status,
		'action'    => $action,
		'cost'      => $cost,
		'title'     => $title,
		'url'       => $url,
		'details'   => $details,
	);

	// Field-level context belongs only to successful generations; error entries continue to rely on their details.
	if ( 'success' === $status && $generated_fields ) {
		$new_entry['generated_fields'] = $generated_fields;
	}

	$maximum_attempts = 5;

	// Rebuild the bounded log from the latest authoritative row after every concurrent-write conflict.
	for ( $attempt = 1; $attempt <= $maximum_attempts; ++$attempt ) {
		$option_snapshot = ai4seo_get_raw_option_snapshot( AI4SEO_LATEST_ACTIVITY_OPTION_NAME );

		if ( null === $option_snapshot ) {
			return false;
		}

		$latest_activity = $option_snapshot['exists'] && is_array( $option_snapshot['value'] )
			? $option_snapshot['value']
			: array();

		array_unshift( $latest_activity, $new_entry );

		// Preserve the established maximum-log behavior while applying it to the latest snapshot.
		if ( count( $latest_activity ) >= AI4SEO_MAX_LATEST_ACTIVITY_LOGS ) {
			array_pop( $latest_activity );
		}

		$compare_and_swap_result = ai4seo_compare_and_swap_option_snapshot(
			AI4SEO_LATEST_ACTIVITY_OPTION_NAME,
			$option_snapshot,
			$latest_activity,
			false
		);

		if ( null === $compare_and_swap_result || true === $compare_and_swap_result ) {
			return true === $compare_and_swap_result;
		}
	}

	return false;
}


/**
 * Identify the generation domain independently of field registry initialization.
 *
 * @param string $action Latest-activity action as normalized by the caller.
 * @return string Generation domain, or an empty string for an unknown action.
 */
function ai4seo_get_latest_activity_action_domain( string $action ): string {
	$domains = array(
		'metadata-manually-generated'              => 'metadata',
		'metadata-bulk-generated'                  => 'metadata',
		'attachment-attributes-manually-generated' => 'attachment_attributes',
		'attachment-attributes-bulk-generated'     => 'attachment_attributes',
	);

	return $domains[ $action ] ?? '';
}


/**
 * Return the generated-field registry that belongs to an activity action.
 *
 * @param string $action Latest-activity action.
 * @return array Field details keyed by identifier.
 */
function ai4seo_get_latest_activity_generated_field_registry( string $action ): array {
	return ai4seo_get_generation_field_descriptors( ai4seo_get_latest_activity_action_domain( sanitize_key( $action ) ) );
}


/**
 * Normalize generated-field identifiers against the registry for an activity action.
 *
 * @param string $action Latest-activity action.
 * @param array  $generated_fields Generated-field identifiers.
 * @return array Valid unique identifiers in the supplied order.
 */
function ai4seo_normalize_latest_activity_generated_fields( string $action, array $generated_fields ): array {
	$field_registry              = ai4seo_get_latest_activity_generated_field_registry( $action );
	$normalized_generated_fields = array();

	// Use identifiers as keys while validating so duplicates collapse without changing first-seen order.
	foreach ( $generated_fields as $this_generated_field ) {
		if ( ! is_string( $this_generated_field ) ) {
			continue;
		}

		$this_generated_field = sanitize_key( $this_generated_field );

		if ( '' === $this_generated_field || ! isset( $field_registry[ $this_generated_field ] ) ) {
			continue;
		}

		$normalized_generated_fields[ $this_generated_field ] = $this_generated_field;
	}

	return array_values( $normalized_generated_fields );
}


/**
 * Resolve the localized names of fields generated by an activity event.
 *
 * @param array $latest_activity_entry Latest-activity entry.
 * @return string[] Generated field names in event order.
 */
function ai4seo_get_latest_activity_generated_field_names( array $latest_activity_entry ): array {
	$action           = sanitize_key( (string) ( $latest_activity_entry['action'] ?? '' ) );
	$generated_fields = is_array( $latest_activity_entry['generated_fields'] ?? null )
		? ai4seo_normalize_latest_activity_generated_fields( $action, $latest_activity_entry['generated_fields'] )
		: array();

	if ( ! $generated_fields ) {
		return array();
	}

	$field_registry = ai4seo_get_latest_activity_generated_field_registry( $action );
	$field_names    = array();

	// Resolve persisted identifiers at render time so translated declaration labels remain authoritative.
	foreach ( $generated_fields as $this_generated_field ) {
		$this_field_name = sanitize_text_field( (string) ( $field_registry[ $this_generated_field ]['name'] ?? '' ) );

		if ( '' !== $this_field_name ) {
			$field_names[] = $this_field_name;
		}
	}

	return $field_names;
}


/**
 * Format the field names shown in the collapsed activity row.
 *
 * @param string[] $field_names Up to three localized names.
 * @return string Localized list.
 */
function ai4seo_get_latest_activity_visible_fields_summary( array $field_names ): string {
	$num_field_names = count( $field_names );

	// Keep short lists complete with translatable ordering and punctuation.
	if ( 1 === $num_field_names ) {
		return $field_names[0];
	}

	if ( 2 === $num_field_names ) {
		return sprintf(
			/* translators: 1: First generated field name. 2: Second generated field name. */
			__( '%1$s, %2$s', 'ai-for-seo' ),
			$field_names[0],
			$field_names[1]
		);
	}

	if ( 3 === $num_field_names ) {
		return sprintf(
			/* translators: 1: First generated field name. 2: Second generated field name. 3: Third generated field name. */
			__( '%1$s, %2$s, %3$s', 'ai-for-seo' ),
			$field_names[0],
			$field_names[1],
			$field_names[2]
		);
	}

	return '';
}


/**
 * Return independently renderable message parts for a latest-activity entry.
 *
 * @param array $latest_activity_entry Latest-activity entry.
 * @return array Localized summary, diagnostic detail and, for longer lists, remaining field names.
 */
function ai4seo_get_latest_activity_message_parts( array $latest_activity_entry ): array {
	$action                   = sanitize_key( (string) ( $latest_activity_entry['action'] ?? '' ) );
	$status                   = sanitize_key( (string) ( $latest_activity_entry['status'] ?? '' ) );
	$details                  = sanitize_text_field( (string) ( $latest_activity_entry['details'] ?? '' ) );
	$field_names              = ai4seo_get_latest_activity_generated_field_names( $latest_activity_entry );
	$remaining_fields         = count( $field_names ) > 3 ? array_splice( $field_names, 2 ) : array();
	$generated_fields_summary = ai4seo_get_latest_activity_visible_fields_summary( $field_names );
	$action_message           = '';

	// Preserve the established action labels while moving their selection out of the dashboard template.
	switch ( $action ) {
		case 'metadata-manually-generated':
			$action_message = __( 'Metadata manually generated', 'ai-for-seo' );
			break;
		case 'metadata-bulk-generated':
			$action_message = __( 'Metadata generated (by SEO Autopilot)', 'ai-for-seo' );
			break;
		case 'attachment-attributes-manually-generated':
			$action_message = __( 'Media attributes manually generated', 'ai-for-seo' );
			break;
		case 'attachment-attributes-bulk-generated':
			$action_message = __( 'Media attributes generated (by SEO Autopilot)', 'ai-for-seo' );
			break;
	}

	// Enrich only recognized actions, leaving malformed and legacy entries on the established fallback path.
	if ( '' !== $action_message && '' !== $generated_fields_summary ) {
		$action_message = sprintf(
			/* translators: 1: Activity action. 2: Generated field summary. */
			__( '%1$s: %2$s', 'ai-for-seo' ),
			$action_message,
			$generated_fields_summary
		);
	}

	// Successful entries expose diagnostics separately; error entries preserve the previous detail-first presentation.
	if ( 'success' === $status && '' !== $action_message ) {
		$message_parts = array(
			'summary' => $action_message,
			'details' => $details,
		);

		if ( $remaining_fields ) {
			$message_parts['remaining_fields'] = $remaining_fields;
		}

		return $message_parts;
	}

	return array(
		'summary' => '' === $details ? $action_message : $details,
		'details' => '',
	);
}


/**
 * Filter latest activity entries to objects visible to the current plugin user.
 *
 * Site administrators retain the site-wide operational view. Content users only receive entries
 * for objects they may edit through WordPress's object-level capability mapping.
 *
 * @param array $latest_activity Latest activity entries.
 * @return array Visible latest activity entries in their original order.
 */
function ai4seo_filter_latest_activity_entries_for_current_user( array $latest_activity ): array {
	// Stored options and third-party filters may contain scalar rows; only structured entries can be rendered safely.
	$latest_activity = array_filter(
		$latest_activity,
		'is_array'
	);

	if ( ! ai4seo_can_administer_plugin() ) {
		$latest_activity = array_filter(
			$latest_activity,
			static function ( $latest_activity_entry ): bool {
				return ai4seo_can_edit_post( absint( $latest_activity_entry['post_id'] ?? 0 ) );
			}
		);
	}

	return array_values( $latest_activity );
}


/**
 * Build a membership lookup for an activity action or status filter.
 *
 * @param array $values Requested filter values.
 * @return array Sanitized non-empty values mapped to true.
 */
function ai4seo_build_latest_activity_filter_lookup( array $values ): array {
	$lookup = array();

	foreach ( $values as $value ) {
		$value = sanitize_text_field( (string) $value );

		if ( '' !== $value ) {
			$lookup[ $value ] = true;
		}
	}

	return $lookup;
}


/**
 * Returns latest activity entries keyed by post ID.
 *
 * @param array $actions Optional activity actions to include.
 * @param array $statuses Optional activity statuses to include.
 * @return array Latest activity entries keyed by post ID.
 */
function ai4seo_get_latest_activity_entries_by_post_id( array $actions = array(), array $statuses = array() ): array {
	$latest_activity = ai4seo_get_option( AI4SEO_LATEST_ACTIVITY_OPTION_NAME, array() );

	if ( ! is_array( $latest_activity ) || ! $latest_activity ) {
		return array();
	}

	$allowed_actions  = ai4seo_build_latest_activity_filter_lookup( $actions );
	$allowed_statuses = ai4seo_build_latest_activity_filter_lookup( $statuses );

	$latest_activity_entries_by_post_id = array();

	foreach ( $latest_activity as $this_latest_activity_entry ) {
		if ( ! is_array( $this_latest_activity_entry ) ) {
			continue;
		}

		$this_post_id = absint( $this_latest_activity_entry['post_id'] ?? 0 );

		if ( ! $this_post_id || isset( $latest_activity_entries_by_post_id[ $this_post_id ] ) ) {
			continue;
		}

		$this_action = sanitize_text_field( (string) ( $this_latest_activity_entry['action'] ?? '' ) );
		$this_status = sanitize_text_field( (string) ( $this_latest_activity_entry['status'] ?? '' ) );

		if ( $allowed_actions && ! isset( $allowed_actions[ $this_action ] ) ) {
			continue;
		}

		if ( $allowed_statuses && ! isset( $allowed_statuses[ $this_status ] ) ) {
			continue;
		}

		$latest_activity_entries_by_post_id[ $this_post_id ] = $this_latest_activity_entry;
	}

	return $latest_activity_entries_by_post_id;
}


/**
 * Returns the subtext shown for entries that are present in the latest activity list.
 *
 * @param string $details_onclick JavaScript onclick action that opens the matching editor.
 * @param array  $latest_activity_entry Optional latest activity entry data.
 * @return string HTML.
 */
function ai4seo_get_recent_activity_details_subtext_tag( string $details_onclick, array $latest_activity_entry = array() ): string {
	$details_onclick = trim( $details_onclick );

	if ( '' === $details_onclick || true === ( $latest_activity_entry['warning_resolved'] ?? false ) ) {
		return '';
	}

	$activity_status   = sanitize_key( (string) ( $latest_activity_entry['status'] ?? '' ) );
	$activity_details  = sanitize_text_field( (string) ( $latest_activity_entry['details'] ?? '' ) );
	$message_css_class = 'ai4seo-coverage-status';
	$icon_name         = 'circle';
	$icon_css_class    = 'ai4seo-dark-gray-icon';
	$icon_alt_text     = __( 'Recent activity', 'ai-for-seo' );
	$message_text      = __( 'This entry has recent activity.', 'ai-for-seo' );

	if ( 'success' === $activity_status ) {
		$icon_name      = 'circle-check';
		$icon_css_class = 'ai4seo-dark-green-icon';
		$icon_alt_text  = __( 'Recently processed by SEO Autopilot', 'ai-for-seo' );
		$message_text   = __( 'SEO Autopilot has recently processed this entry.', 'ai-for-seo' );
	} elseif ( 'error' === $activity_status ) {
		$message_css_class = 'ai4seo-coverage-status ai4seo-coverage-status-error';
		$icon_name         = 'circle-xmark';
		$icon_css_class    = 'ai4seo-red-icon';
		$icon_alt_text     = __( 'Recent SEO Autopilot processing failed', 'ai-for-seo' );
		$message_text      = __( 'Recent SEO Autopilot processing failed.', 'ai-for-seo' );
	}

	$activity_token = ai4seo_get_activity_error_token( $latest_activity_entry );
	$output         = "<div class='ai4seo-sub-info " . esc_attr( $message_css_class ) . "' data-ai4seo-activity-token='" . esc_attr( $activity_token ) . "'>";
		$output    .= ai4seo_get_svg_tag( $icon_name, esc_html( $icon_alt_text ), $icon_css_class );
		$output    .= ' ';
		$output    .= esc_html( $message_text );

	if ( 'error' === $activity_status && '' !== $activity_details ) {
		$output .= ' ';
		$output .= esc_html( $activity_details );
	}

		$output .= ' ';
		$output .= ai4seo_get_small_icon_button_tag( '', esc_html__( 'Check details', 'ai-for-seo' ), '', $details_onclick );
	if ( '' !== $activity_token ) {
		$dismiss_onclick = 'ai4seo_dismiss_recent_activity_error(this, ' . (int) $latest_activity_entry['post_id'] . ', '
			. wp_json_encode( $latest_activity_entry['action'] ) . ', ' . wp_json_encode( $activity_token ) . ');';
		$output         .= ' ' . ai4seo_get_small_icon_button_tag( '', esc_html__( 'Dismiss', 'ai-for-seo' ), '', $dismiss_onclick );
	}
	$output .= '</div>';

	return $output;
}


/**
 * Check whether an activity action supports Autopilot error acknowledgement.
 *
 * @param mixed $action Action from a request or a stored activity entry.
 * @return bool Whether the action supports Autopilot warnings.
 */
function ai4seo_is_autopilot_warning_action( $action ): bool {
	return in_array( $action, array( 'metadata-bulk-generated', 'attachment-attributes-bulk-generated' ), true );
}


/**
 * Identify one Autopilot failure without including its mutable acknowledgement.
 *
 * @param array $entry Activity entry, including legacy entries without an event ID.
 * @return string Opaque identity, or empty for entries that are not Autopilot errors.
 */
function ai4seo_get_activity_error_token( array $entry ): string {
	if ( 'error' !== ( $entry['status'] ?? '' ) || empty( $entry['post_id'] )
		|| ! ai4seo_is_autopilot_warning_action( $entry['action'] ?? '' ) ) {
		return '';
	}

	unset( $entry['warning_resolved'] );
	$encoded_entry = wp_json_encode( $entry );
	return is_string( $encoded_entry ) ? hash( 'sha256', $encoded_entry ) : '';
}


/**
 * Capture the warning before a manual operation so it cannot resolve a later failure.
 *
 * @param int    $post_id Target post.
 * @param string $action Autopilot action for the editor's domain.
 * @return string Current unresolved error identity, or empty when there is none.
 */
function ai4seo_get_recent_activity_error_token( int $post_id, string $action ): string {
	$entries = ai4seo_get_latest_activity_entries_by_post_id( array( $action ) );
	$entry   = $entries[ $post_id ] ?? array();
	return empty( $entry['warning_resolved'] ) ? ai4seo_get_activity_error_token( $entry ) : '';
}


/**
 * Acknowledge an exact current failure while retaining the complete activity history.
 *
 * @param int    $post_id Target post.
 * @param string $action Autopilot action for the editor's domain.
 * @param string $token Identity captured before saving, generating, or dismissing.
 * @return bool Whether this warning was resolved or expired from history; false covers newer events and storage failures.
 */
function ai4seo_resolve_recent_activity_error( int $post_id, string $action, string $token ): bool {
	if ( $post_id <= 0 || ! preg_match( '/^[a-f0-9]{64}$/D', $token )
		|| ! ai4seo_is_autopilot_warning_action( $action ) ) {
		return false;
	}

	// Retry against fresh snapshots so acknowledgements never overwrite concurrent log appends.
	for ( $attempt = 0; $attempt < 5; ++$attempt ) {
		$snapshot = ai4seo_get_raw_option_snapshot( AI4SEO_LATEST_ACTIVITY_OPTION_NAME );
		if ( null === $snapshot || ! is_array( $snapshot['value'] ) ) {
			return false;
		}

		$entries = $snapshot['value'];
		foreach ( $entries as $index => $entry ) {
			if ( ! is_array( $entry ) || (int) ( $entry['post_id'] ?? 0 ) !== $post_id || ( $entry['action'] ?? '' ) !== $action ) {
				continue;
			}

			// Only the newest event in this domain can be acknowledged, including repeated requests.
			if ( ! hash_equals( $token, ai4seo_get_activity_error_token( $entry ) ) ) {
				return false;
			}
			if ( true === ( $entry['warning_resolved'] ?? false ) ) {
				return true;
			}

			$entries[ $index ]['warning_resolved'] = true;
			$result                                = ai4seo_compare_and_swap_option_snapshot( AI4SEO_LATEST_ACTIVITY_OPTION_NAME, $snapshot, $entries, false );
			if ( null === $result || true === $result ) {
				return true === $result;
			}
			continue 2;
		}

		// A manual generation can evict the old failure from the bounded log before acknowledgement.
		foreach ( $entries as $entry ) {
			if ( is_array( $entry ) && hash_equals( $token, ai4seo_get_activity_error_token( $entry ) ) ) {
				return false;
			}
		}
		return true;
	}

	return false;
}


// endregion
// ___________________________________________________________________________________________.
