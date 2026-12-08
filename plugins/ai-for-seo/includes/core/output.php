<?php
/**
 * Provides reusable plugin UI and HTML output helpers.
 *
 * @package AI_For_SEO
 */

// Keep extracted core modules inaccessible when WordPress has not loaded the plugin environment.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Warn when saved taxonomy metadata cannot be output because HTML output is disabled.
 *
 * @return string Escaped notice markup.
 */
function ai4seo_get_taxonomy_output_notice(): string {
	if ( 'disable' !== ai4seo_read_metadata_sync_policy_snapshot()['settings'][ AI4SEO_SETTING_META_TAG_OUTPUT_MODE ] ) {
		return '';
	}
	$notice = esc_html__( 'HTML output is currently disabled.', 'ai-for-seo' );
	if ( ai4seo_can_administer_plugin() ) {
		$notice .= ' <a href="' . esc_url( ai4seo_get_subpage_url( 'settings' ) ) . '">' . esc_html__( 'Settings', 'ai-for-seo' ) . '</a>';
	}
	return $notice;
}

/**
 * Explain unavailable account facts without presenting them as zero credits or a free plan.
 *
 * @param bool $show_link Include navigation when no adjacent account control exists.
 * @return string Escaped inline notice; no stored notification or refresh loop.
 */
function ai4seo_get_account_quality_notice( bool $show_link = true ): string {
	$account = ai4seo_get_account_readiness();
	if ( $account['credits_ready'] && $account['plan_ready'] ) {
		return '';
	}
	$html = '<div class="ai4seo-account-quality-notice" role="status"><p>' . esc_html( $account['message'] ) . '</p>';
	if ( null !== $account['last_sync'] ) {
		$html .= '<p>' . sprintf(
			/* translators: %s: Date and time of the last successful account synchronization. */
			esc_html__( 'Last confirmed account update: %s', 'ai-for-seo' ),
			esc_html( wp_date( 'Y-m-d H:i', $account['last_sync'] ) )
		) . '</p>';
	}
	if ( $show_link && ai4seo_can_administer_plugin() ) {
		$html .= '<p><a href="' . esc_url( ai4seo_get_subpage_url( 'account' ) ) . '">' . esc_html__( 'Account settings', 'ai-for-seo' ) . '</a></p>';
	} elseif ( ! $show_link && ai4seo_can_administer_plugin() ) {
		$html .= ai4seo_get_icon_button_tag( 'rotate', __( 'Refresh account data', 'ai-for-seo' ), '', 'ai4seo_refresh_robhub_account(this); return false;' );
	}
	return $html . '</div>';
}

// region OUTPUT FUNCTIONS ====================================================================== \\
// ¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯¯.

/**
 * Render an attachment preview as an image, with a local fallback for SVG load failures.
 *
 * @param string $image_url Image source URL, including filtered offloaded URLs.
 * @param string $alt_text Accessible image description.
 * @param string $mime_type Attachment MIME type.
 * @return string Escaped image markup; attachment SVG markup is never inlined.
 */
function ai4seo_get_attachment_preview_image_tag( string $image_url, string $alt_text, string $mime_type ): string {
	$attributes = '';
	$image_url  = esc_url( $image_url );

	if ( 'image/svg+xml' === $mime_type ) {
		$fallback_url = ai4seo_get_assets_images_url( 'icons/document-svg.svg' );
		$fallback_alt = __( 'SVG image preview unavailable', 'ai-for-seo' );
		$attributes   = ' class="ai4seo-svg-preview-image"'
			. ' data-ai4seo-image-fallback-src="' . esc_url( $fallback_url ) . '"'
			. ' data-ai4seo-image-fallback-alt="' . esc_attr( $fallback_alt ) . '"';

		if ( '' === $image_url ) {
			$image_url = esc_url( $fallback_url );
			$alt_text  = $fallback_alt;
		}
	}

	return '<img src="' . $image_url . '" alt="' . esc_attr( $alt_text ) . '"' . $attributes . ' />';
}

/**
 * Returns the SVG tag for the given (fontawesome) icon name
 *
 * @param string $icon_name The name of the icon. Check function for allowed icon names.
 * @param string $alt_text Alternative text for a non-decorative icon.
 * @param string $icon_css_class Additional icon CSS classes.
 * @param bool   $is_decorative Whether the icon is decorative (optional).
 * @return string The icon SVG tag
 */
function ai4seo_get_svg_tag(
	string $icon_name,
	string $alt_text = '',
	string $icon_css_class = '',
	bool $is_decorative = false
): string {
	// Use the shared icon registry so output helpers cannot render arbitrary SVG markup.
	$svg_tags = ai4seo_get_svg_tags();

	// Return no markup when a caller requests an icon outside the registry.
	if ( ! isset( $svg_tags[ $icon_name ] ) ) {
		return '';
	}

	$svg_tag = $svg_tags[ $icon_name ];

	// Keep the base icon class on every registry entry while allowing one caller-specific modifier.
	if ( $icon_css_class ) {
		$icon_css_class = 'ai4seo-icon ' . $icon_css_class;
	} else {
		$icon_css_class = 'ai4seo-icon';
	}

	$svg_tag = str_replace( '<svg', "<svg class='" . esc_attr( $icon_css_class ) . "'", $svg_tag );

	// Add both the accessible name and an SVG title only when visible context does not provide one.
	if ( $alt_text ) {
		$svg_tag = str_replace( '<svg', "<svg aria-label='" . esc_attr( $alt_text ) . "'", $svg_tag );
		$svg_tag = str_replace( '</svg>', '<title>' . esc_html( $alt_text ) . '</title></svg>', $svg_tag );
	} elseif ( $is_decorative ) {
		$svg_tag = str_replace( '<svg', "<svg aria-hidden='true'", $svg_tag );
	}

	// Strip CDATA wrappers because registry SVGs are embedded directly in HTML rather than parsed as XML.
	$svg_tag = str_replace( array( '<![CDATA[', ']]>' ), '', $svg_tag );

	return $svg_tag;
}

// Continue with the icon-tooltip wrappers built on the shared tooltip renderer.

/**
 * Returns canonical tooltip markup with a native button trigger.
 *
 * JavaScript assigns the tooltip ID and connects the trigger's ARIA references during initialization.
 *
 * @param string $trigger_html HTML displayed inside the tooltip trigger.
 * @param string $tooltip_html HTML displayed inside the tooltip.
 * @param array  $args {
 *     Optional tooltip markup arguments.
 *
 *     @type string $holder_tag          Wrapper tag. Accepts span or div. Default span.
 *     @type string $holder_css_class    Additional wrapper CSS class.
 *     @type string $trigger_css_class   Additional trigger CSS class.
 *     @type string $trigger_aria_label  Accessible trigger label. Visible trigger text is used when omitted.
 *     @type string $tooltip_tag         Tooltip tag. Accepts span or div. Default span.
 *     @type string $tooltip_css_class   Additional tooltip CSS class.
 * }
 * @return string Tooltip HTML.
 */
function ai4seo_get_tooltip_tag( string $trigger_html, string $tooltip_html, array $args = array() ): string {
	// Centralize optional markup defaults so every tooltip renderer emits the same accessible structure.
	$args = wp_parse_args(
		$args,
		array(
			'holder_tag'         => 'span',
			'holder_css_class'   => '',
			'trigger_css_class'  => '',
			'trigger_aria_label' => '',
			'tooltip_tag'        => 'span',
			'tooltip_css_class'  => '',
		)
	);

	// Limit dynamic wrapper tags to the two non-interactive containers supported by existing tooltip layouts.
	$allowed_wrapper_tags = array( 'div', 'span' );
	$holder_tag           = in_array( $args['holder_tag'], $allowed_wrapper_tags, true ) ? $args['holder_tag'] : 'span';
	$tooltip_tag          = in_array( $args['tooltip_tag'], $allowed_wrapper_tags, true ) ? $args['tooltip_tag'] : 'span';

	// Preserve canonical classes while sanitizing every optional class independently.
	$holder_css_class     = trim( 'ai4seo-tooltip-holder ' . ai4seo_sanitize_css_class_list( $args['holder_css_class'] ) );
	$trigger_css_class    = trim( 'ai4seo-tooltip-trigger ' . ai4seo_sanitize_css_class_list( $args['trigger_css_class'] ) );
	$tooltip_css_class    = trim( 'ai4seo-tooltip ai4seo-ignore-during-dashboard-refresh ' . ai4seo_sanitize_css_class_list( $args['tooltip_css_class'] ) );
	$aria_label_attribute = $args['trigger_aria_label'] ? " aria-label='" . esc_attr( $args['trigger_aria_label'] ) . "'" : '';

	// Keep ARIA state in the server-rendered markup so the trigger remains meaningful before JavaScript initialization.
	$output  = '<' . $holder_tag . " class='" . esc_attr( $holder_css_class ) . "'>";
	$output .= "<button type='button' class='" . esc_attr( $trigger_css_class ) . "' aria-expanded='false'" . $aria_label_attribute . '>';
	$output .= $trigger_html;
	$output .= '</button>';
	$output .= '<' . $tooltip_tag . " class='" . esc_attr( $tooltip_css_class ) . "' role='tooltip' aria-hidden='true'>";
	$output .= $tooltip_html;
	$output .= '</' . $tooltip_tag . '>';
	$output .= '</' . $holder_tag . '>';

	return $output;
}

// The editor notice helpers follow.

/**
 * Returns an icon with a tooltip.
 *
 * @param string $tooltip_text      The tooltip text to be displayed.
 * @param string $icon_css_class    Optional CSS class for the icon.
 * @param string $icon_name         Optional icon name. Check function for allowed icon names.
 * @param string $trigger_aria_label Optional accessible label for the icon trigger.
 * @return string Tooltip HTML.
 */
function ai4seo_get_icon_with_tooltip_tag( string $tooltip_text, string $icon_css_class = '', string $icon_name = 'circle-question', string $trigger_aria_label = '' ): string {
	// Reuse the SVG registry renderer so tooltip icons receive the canonical icon class and sanitization.
	$icon = ai4seo_get_svg_tag( $icon_name, '', $icon_css_class );

	// Icon-only buttons need a translated fallback because their SVG is intentionally decorative.
	if ( ! $trigger_aria_label ) {
		$trigger_aria_label = __( 'Help', 'ai-for-seo' );
	}

	// Delegate markup and ARIA defaults to the canonical tooltip renderer used by text triggers.
	return ai4seo_get_tooltip_tag(
		$icon,
		$tooltip_text,
		array(
			'holder_css_class'   => 'ai4seo-icon-with-tooltip',
			'trigger_css_class'  => 'ai4seo-icon-tooltip-trigger',
			'trigger_aria_label' => $trigger_aria_label,
			'tooltip_tag'        => 'div',
		)
	);
}


/**
 * Return the SOOZ logo image tag for a selected variant.
 *
 * @param string $variant Logo variant identifier.
 * @return string Escaped logo image tag.
 */
function ai4seo_get_sooz_logo_image_tag( string $variant = 'sooz' ): string {
	return "<img src='" . esc_url( ai4seo_get_sooz_logo_url( $variant ) ) . "' alt='" . esc_attr( AI4SEO_PLUGIN_NAME ) . "' title='" . esc_attr( AI4SEO_PLUGIN_NAME ) . "' class='ai4seo-sooz-logo'>";
}


/**
 * Returns the shared editor button that opens the next entry, saving only when changed.
 *
 * @param int    $next_post_id         Next post ID.
 * @param string $validation_function  JavaScript validation function name.
 * @param string $open_modal_function  JavaScript modal-opening function name.
 * @param array  $open_modal_arguments Additional JavaScript arguments after the next post ID.
 * @param string $save_success_function Optional JavaScript function called with the response before opening the next modal.
 * @return string HTML.
 */
function ai4seo_get_editor_save_next_button_tag(
	int $next_post_id,
	string $validation_function,
	string $open_modal_function,
	array $open_modal_arguments = array(),
	string $save_success_function = ''
): string {
	// Normalize the optional next entry ID so callers can pass raw list-navigation values safely.
	$next_post_id = absint( $next_post_id );

	// Return an empty footer item when the current editor has no following entry in the active list.
	if ( ! $next_post_id ) {
		return '';
	}

	// Limit callback names to simple global JavaScript functions before embedding them into onclick markup.
	$ai4seo_javascript_function_name_pattern = '/^[A-Za-z_][A-Za-z0-9_]*$/';

	if (
		! preg_match( $ai4seo_javascript_function_name_pattern, $validation_function )
		|| ! preg_match( $ai4seo_javascript_function_name_pattern, $open_modal_function )
		|| ( $save_success_function && ! preg_match( $ai4seo_javascript_function_name_pattern, $save_success_function ) )
	) {
		return '';
	}

	// Keep editor modal signatures consistent by always passing the next entry ID as the first argument.
	$open_modal_arguments     = array_merge( array( $next_post_id ), $open_modal_arguments );
	$ai4seo_encoded_arguments = array();

	// Encode each argument as a JavaScript literal so booleans, IDs, and ID arrays preserve their runtime types.
	foreach ( $open_modal_arguments as $ai4seo_open_modal_argument ) {
		$ai4seo_encoded_argument = wp_json_encode( $ai4seo_open_modal_argument );

		if ( false === $ai4seo_encoded_argument ) {
			return '';
		}

		$ai4seo_encoded_arguments[] = $ai4seo_encoded_argument;
	}

	// Let the shared handler choose navigation or validated saving from the current persistent values.
	$ai4seo_onclick = 'ai4seo_handle_editor_next_action(jQuery(this), ' . $validation_function . ', '
		. $open_modal_function . ', [' . implode( ', ', $ai4seo_encoded_arguments ) . '], '
		. ( $save_success_function ? $save_success_function : 'null' ) . ');';

	// Render through the shared button helper so the footer action keeps the existing classes and escaping path.
	return ai4seo_get_button_tag(
		esc_html__( 'Next item', 'ai-for-seo' ),
		'ai4seo-big-button ai4seo-lockable ai4seo-save-button ai4seo-editor-next-button',
		$ai4seo_onclick
	);
}


/**
 * Return the accessible Preview and Editor segmented control shared by both entry editors.
 *
 * @param string $default_view_mode Configured initial mode.
 * @return string HTML.
 */
function ai4seo_get_editor_mode_switch_tag( string $default_view_mode ): string {
	// Defensive fallback keeps malformed settings from producing a switch with no active option.
	if ( ! in_array( $default_view_mode, AI4SEO_EDITOR_VIEW_MODES, true ) ) {
		$default_view_mode = AI4SEO_EDITOR_VIEW_MODE_PREVIEW;
	}

	// The group wrapper supplies one accessible name for both mutually exclusive controls.
	$output = '<div class="ai4seo-editor-mode-switch" role="radiogroup" aria-label="' . esc_attr__( 'Editor display mode', 'ai-for-seo' ) . '">';

	// Reuse the settings option registry so the stored modes, labels, and switch order stay aligned.
	foreach ( ai4seo_get_editor_view_mode_options() as $view_mode => $view_mode_label ) {
		$is_active = $view_mode === $default_view_mode;
		$output   .= '<button type="button" role="radio" class="ai4seo-editor-mode-switch-button" data-ai4seo-editor-view-mode="' . esc_attr( $view_mode ) . '" aria-checked="' . esc_attr( $is_active ? 'true' : 'false' ) . '" tabindex="' . ( $is_active ? '0' : '-1' ) . '">';
		$output   .= esc_html( $view_mode_label );
		$output   .= '</button>';
	}

	$output .= '</div>';

	return $output;
}

// Keep the mode-switch renderer separate from the evaluation renderer used inside each card.

/**
 * Return the first active source field that an editor preview can reveal.
 *
 * @param array $candidate_fields Ordered source-field identifiers for one preview.
 * @param array $active_fields    Active fields that have editable controls.
 *
 * @return string First editable field identifier, or an empty string.
 */
function ai4seo_get_editor_preview_edit_target( array $candidate_fields, array $active_fields ): string {
	$active_fields = array_map( 'sanitize_key', $active_fields );

	foreach ( $candidate_fields as $candidate_field ) {
		$candidate_field = sanitize_key( $candidate_field );

		if ( in_array( $candidate_field, $active_fields, true ) ) {
			return $candidate_field;
		}
	}

	return '';
}

// Keep source-field resolution separate from the evaluation renderer used inside each card.

/**
 * Return labelled edit actions for active fields used by one preview section.
 *
 * @param array $candidate_fields Ordered source-field identifiers for one preview.
 * @param array $active_fields    Active fields that have editable controls.
 * @param array $field_details    Shared field declaration registry.
 * @return array<string, string> Edit labels keyed by field identifier.
 */
function ai4seo_get_editor_preview_edit_actions( array $candidate_fields, array $active_fields, array $field_details ): array {
	$active_fields = array_map( 'sanitize_key', $active_fields );
	$edit_actions  = array();

	foreach ( $candidate_fields as $candidate_field ) {
		$candidate_field = sanitize_key( $candidate_field );

		if ( ! in_array( $candidate_field, $active_fields, true ) || empty( $field_details[ $candidate_field ]['name'] ) ) {
			continue;
		}

		$edit_actions[ $candidate_field ] = sprintf(
			/* translators: %s: Editable field name. */
			__( 'Edit %s', 'ai-for-seo' ),
			wp_strip_all_tags( $field_details[ $candidate_field ]['name'] )
		);
	}

	return $edit_actions;
}

/**
 * Check whether an editor section has at least one active source field.
 *
 * @param array $candidate_fields Source-field identifiers used by one editor section.
 * @param array $active_fields    Active field identifiers from the current settings.
 * @return bool Whether the section has active content to display.
 */
function ai4seo_has_active_editor_fields( array $candidate_fields, array $active_fields ): bool {
	$candidate_fields = array_filter( array_map( 'sanitize_key', $candidate_fields ) );
	$active_fields    = array_filter( array_map( 'sanitize_key', $active_fields ) );

	return (bool) array_intersect( $candidate_fields, $active_fields );
}

// Keep action-label resolution separate from the heading renderer.

/**
 * Return the heading and optional edit action for an editor preview card.
 *
 * @param string $headline           Preview-card heading.
 * @param string $edit_target        Optional source field identifier.
 * @param string $icon_name          Optional icon name displayed before the heading.
 * @param string $tooltip_text       Optional HTML help text shown through the heading tooltip.
 * @param string $tooltip_aria_label Optional accessible label for the heading tooltip trigger.
 * @param array  $edit_actions       Optional edit labels keyed by source-field identifier.
 * @return string HTML.
 */
function ai4seo_get_editor_preview_card_heading_tag(
	string $headline,
	string $edit_target = '',
	string $icon_name = '',
	string $tooltip_text = '',
	string $tooltip_aria_label = '',
	array $edit_actions = array()
): string {
	$edit_target        = sanitize_key( $edit_target );
	$icon_name          = sanitize_key( $icon_name );
	$tooltip_text       = wp_kses(
		$tooltip_text,
		array(
			'br'     => array(),
			'strong' => array(),
		)
	);
	$tooltip_aria_label = sanitize_text_field( $tooltip_aria_label );
	$output             = '<div class="ai4seo-editor-preview-card-heading">';
	$output            .= '<div class="ai4seo-editor-preview-card-heading-content">';

	if ( $icon_name ) {
		$output .= ai4seo_get_svg_tag( $icon_name, '', 'ai4seo-24x24-icon ai4seo-gray-icon' );
	}

	$output .= '<h3>' . esc_html( $headline ) . '</h3>';

	if ( $tooltip_text ) {
		$output .= ai4seo_get_icon_with_tooltip_tag(
			$tooltip_text,
			'',
			'circle-question',
			$tooltip_aria_label
		);
	}

	$output .= '</div>';

	// Keep the single action compact while identifying its field to assistive technology.
	$single_edit_aria_label = '';

	if ( $edit_target && ! $edit_actions ) {
		$edit_actions[ $edit_target ] = __( 'Edit', 'ai-for-seo' );
		$single_edit_aria_label       = sprintf(
			/* translators: %s: Editable field name. */
			__( 'Edit %s', 'ai-for-seo' ),
			sanitize_text_field( $headline )
		);
	}

	if ( $edit_actions ) {
		$output .= '<div class="ai4seo-editor-preview-edit-actions">';

		foreach ( $edit_actions as $action_target => $action_label ) {
			$action_target = sanitize_key( $action_target );
			$action_label  = sanitize_text_field( $action_label );

			if ( ! $action_target || ! $action_label ) {
				continue;
			}

			$output .= '<button type="button" class="ai4seo-button ai4seo-small-button ai4seo-editor-preview-edit-button" data-ai4seo-preview-edit-target="' . esc_attr( $action_target ) . '"';

			if ( $single_edit_aria_label ) {
				$output .= ' aria-label="' . esc_attr( $single_edit_aria_label ) . '"';
			}

			$output .= '>';
			$output .= esc_html( $action_label );
			$output .= '</button>';
		}

		$output .= '</div>';
	}

	$output .= '</div>';

	return $output;
}

// Keep preview-card headings separate from evaluations so edit actions stay near their related card title.

/**
 * Return the evaluation area appended to an editor preview card.
 *
 * @param string $preview_identifier Card identifier used by client-side refresh logic.
 * @param string $description        Permanent description of the approximation.
 * @param string $target_description  Optional stored generation target text.
 * @param string $source_message      Initial generation hint text for this target field.
 * @param string $source_identifier   Source-field identifier for client-side updates.
 * @param string $evaluation_id       Optional element ID used by an input's aria-describedby attribute.
 * @param string $count_label         Optional field label shown before a live count.
 * @return string HTML.
 */
function ai4seo_get_editor_preview_evaluation_tag(
	string $preview_identifier,
	string $description,
	string $target_description = '',
	string $source_message = '',
	string $source_identifier = '',
	string $evaluation_id = '',
	string $count_label = ''
): string {
	// Identifiers enter data attributes, so restrict them to the same key syntax used by fields.
	$preview_identifier = sanitize_key( $preview_identifier );
	$source_identifiers = array_filter(
		array_map(
			'sanitize_key',
			array_map( 'trim', explode( ',', $source_identifier ) )
		)
	);
	$source_identifier  = implode( ',', $source_identifiers );
	$source_message     = sanitize_text_field( $source_message );
	$evaluation_id      = sanitize_key( $evaluation_id );
	$count_label        = sanitize_text_field( $count_label );

	// Static description and metric hooks form the shared evaluation shell populated by JavaScript.
	$output  = '<div class="ai4seo-editor-preview-evaluation"';
	$output .= $evaluation_id ? ' id="' . esc_attr( $evaluation_id ) . '"' : '';
	$output .= ' data-ai4seo-preview-card="' . esc_attr( $preview_identifier ) . '"';
	$output .= $source_identifier ? ' data-ai4seo-editor-field-source-identifier="' . esc_attr( $source_identifier ) . '"' : '';
	$output .= $count_label ? ' data-ai4seo-editor-evaluation-label="' . esc_attr( $count_label ) . '"' : '';
	$output .= '>';

	if ( $description ) {
		$output .= '<p class="ai4seo-editor-preview-description">' . wp_kses( $description, array( 'strong' => array() ) ) . '</p>';
	}
	$output .= '<div class="ai4seo-editor-preview-metrics">';
	$output .= '<span class="ai4seo-editor-preview-count"></span>';
	$output .= '<span class="ai4seo-editor-preview-target">' . esc_html( $target_description ) . '</span>';
	$output .= '<span class="ai4seo-editor-preview-fit"></span>';
	$output .= '</div>';
	$output .= '<span class="ai4seo-editor-preview-source-message ai4seo-sub-info ai4seo-editor-field-source-message"';
	$output .= ' data-ai4seo-editor-source-message-default="' . esc_attr( $source_message ) . '"';
	$output .= '>';
	$output .= esc_html( $source_message );
	$output .= '</span>';
	$output .= '<div class="ai4seo-editor-preview-messages"></div>';

	$output .= '</div>';

	return $output;
}

/**
 * Render one shared evaluation footer for every active field represented by a preview section.
 *
 * @param array $field_identifiers  Ordered field identifiers.
 * @param array $evaluation_details Evaluation details keyed by field identifier.
 * @return string HTML.
 */
function ai4seo_get_editor_preview_evaluations_tag( array $field_identifiers, array $evaluation_details ): string {
	$output = '';

	foreach ( $field_identifiers as $field_identifier ) {
		if ( ! isset( $evaluation_details[ $field_identifier ] ) ) {
			continue;
		}

		$field_details = $evaluation_details[ $field_identifier ];
		$output       .= ai4seo_get_editor_preview_evaluation_tag(
			$field_identifier,
			'',
			$field_details['target_description'] ?? '',
			$field_details['source_message'] ?? '',
			$field_identifier,
			'',
			$field_details['count_label'] ?? ''
		);
	}

	return $output;
}

/**
 * Include the approved pricing explanation in higher-cost field help.
 *
 * @param string   $field_identifier Metadata or media field identifier.
 * @param string   $field_hint       Existing field guidance.
 * @param int|null $credits          Configured field price, when available.
 * @return string Help HTML preserving the existing guidance.
 */
function ai4seo_get_generation_field_help_text( string $field_identifier, string $field_hint, $credits ): string {
	if ( ! in_array( $field_identifier, array( 'focus-keyphrase', 'meta-description', 'alt-text' ), true )
		|| ! is_int( $credits ) || $credits <= 1 ) {
		return $field_hint;
	}

	$price_help = sprintf(
		/* translators: %s: Localized number of credits required to generate this field. */
		_n(
			'Generation costs %s Credit. The higher price reflects the extra work we put into refining how SOOZ generates this field, along with the additional server-side computing it requires.',
			'Generation costs %s Credits. The higher price reflects the extra work we put into refining how SOOZ generates this field, along with the additional server-side computing it requires.',
			$credits,
			'ai-for-seo'
		),
		ai4seo_format_number_i18n( $credits )
	);

	// Keep the opening explanation first and retain all subsequent best-practice guidance.
	$hint_sections = explode( '<br><br>', $field_hint, 2 );
	return $hint_sections[0] . '<br><br>' . esc_html( $price_help )
		. ( isset( $hint_sections[1] ) ? '<br><br>' . $hint_sections[1] : '' );
}

/**
 * Return one editable metadata field using the shared editor field structure.
 *
 * @param string $metadata_identifier Metadata field identifier.
 * @param array  $metadata_details    Metadata field declaration.
 * @param string $input_value         Current stored value.
 * @param string $prefix              Configured output prefix.
 * @param string $suffix              Configured output suffix.
 * @param array  $evaluation_details  Shared field evaluation details.
 * @param string $additional_classes  Optional additional form-item classes.
 * @param bool   $is_hidden           Whether the field is initially hidden.
 * @return string HTML.
 */
function ai4seo_get_metadata_editor_field_tag(
	string $metadata_identifier,
	array $metadata_details,
	string $input_value,
	string $prefix,
	string $suffix,
	array $evaluation_details,
	string $additional_classes = '',
	bool $is_hidden = false
): string {
	$metadata_identifier = sanitize_key( $metadata_identifier );
	$field_name          = sanitize_text_field( $metadata_details['name'] ?? '' );
	$input_type          = sanitize_key( $metadata_details['input'] ?? '' );
	$field_hint          = $metadata_details['hint'] ?? '';

	if ( ! $metadata_identifier || ! $field_name || ! in_array( $input_type, array( 'textfield', 'textarea' ), true ) || ! is_string( $field_hint ) ) {
		return '';
	}

	$field_hint = ai4seo_get_generation_field_help_text( $metadata_identifier, $field_hint, $metadata_details['flat-credits-cost'] ?? null );

	$input_name              = sanitize_text_field( ai4seo_get_prefixed_input_name( 'metadata_' . $metadata_identifier ) );
	$evaluation_id           = sanitize_key( $evaluation_details['evaluation_id'] ?? '' );
	$minimum_length          = absint( $evaluation_details['minimum_length'] ?? 0 );
	$feedback_maximum        = absint( $evaluation_details['feedback_maximum'] ?? 0 );
	$has_feedback            = ! empty( $evaluation_details['has_feedback'] );
	$length_input_class      = $has_feedback ? ' ai4seo-editor-length-tracked' : '';
	$length_input_attributes = ai4seo_get_editor_length_input_attributes( $evaluation_id, $minimum_length, $feedback_maximum );
	if ( isset( $evaluation_details['read_state'] ) ) {
		$length_input_attributes .= ai4seo_get_editor_read_attributes( $evaluation_details['read_state'] );
	}
	$sanitized_extra_classes   = array();
	$additional_class_segments = preg_split( '/\s+/', trim( $additional_classes ) );

	if ( is_array( $additional_class_segments ) ) {
		$sanitized_extra_classes = array_filter( array_map( 'sanitize_html_class', $additional_class_segments ) );
	}

	$field_classes = array(
		'ai4seo-form-item',
		'ai4seo-form-item-flush',
		'ai4seo-editor-field-card',
		'ai4seo-editor-field-' . sanitize_html_class( $metadata_identifier ),
	);
	$field_classes = array_merge( $field_classes, $sanitized_extra_classes );

	$output  = '<div class="' . esc_attr( implode( ' ', $field_classes ) ) . '"';
	$output .= $is_hidden ? ' hidden' : '';
	$output .= '>';
	$output .= '<span class="ai4seo-form-item-label">';
	$output .= '<span class="ai4seo-label-with-tooltip">';
	$output .= '<label for="' . esc_attr( $input_name ) . '">' . esc_html( $field_name ) . '</label>';
	$output .= ai4seo_get_icon_with_tooltip_tag(
		$field_hint,
		'',
		'circle-question',
		$field_name . ': ' . __( 'Help', 'ai-for-seo' )
	);
	$output .= '</span>';
	$output .= '</span>';
	$output .= '<div class="ai4seo-form-item-input-wrapper ai4seo-form-input-wrapper-with-generate-button">';

	if ( $prefix ) {
		$output .= '<span class="ai4seo-editor-prefix ai4seo-gray-text">';
		$output .= esc_html__( 'Prefix', 'ai-for-seo' ) . ': ' . esc_html( $prefix ) . ' ';
		$output .= ai4seo_get_icon_with_tooltip_tag(
			__( 'Prefix and suffix are added automatically when the page is rendered. Please do not include them in this input field.', 'ai-for-seo' ),
			'',
			'circle-question',
			$field_name . ': ' . __( 'Prefix', 'ai-for-seo' ) . ': ' . __( 'Help', 'ai-for-seo' )
		);
		$output .= '</span><br>';
	}

	if ( 'textfield' === $input_type ) {
		$output .= '<input type="text"';
		$output .= ' class="ai4seo-textfield ai4seo-editor-textfield' . esc_attr( $length_input_class ) . '"';
		$output .= ' name="' . esc_attr( $input_name ) . '"';
		$output .= ' id="' . esc_attr( $input_name ) . '"';
		$output .= ' value="' . esc_attr( $input_value ) . '"';
		$output .= $length_input_attributes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The shared attribute helper escapes every emitted value.
		$output .= ' />';
	} else {
		$output .= '<textarea class="ai4seo-textarea ai4seo-editor-textarea ai4seo-auto-resize-textarea' . esc_attr( $length_input_class ) . '"';
		$output .= ' name="' . esc_attr( $input_name ) . '"';
		$output .= ' id="' . esc_attr( $input_name ) . '"';
		$output .= $length_input_attributes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The shared attribute helper escapes every emitted value.
		$output .= '>' . esc_textarea( $input_value ) . '</textarea>';
	}

	if ( $suffix ) {
		$output .= '<br><span class="ai4seo-editor-suffix ai4seo-gray-text">';
		$output .= esc_html__( 'Suffix', 'ai-for-seo' ) . ': ' . esc_html( $suffix ) . ' ';
		$output .= ai4seo_get_icon_with_tooltip_tag(
			__( 'Prefix and suffix are added automatically when the page is rendered. Please do not include them in this input field.', 'ai-for-seo' ),
			'',
			'circle-question',
			$field_name . ': ' . __( 'Suffix', 'ai-for-seo' ) . ': ' . __( 'Help', 'ai-for-seo' )
		);
		$output .= '</span><br>';
	}

	$output .= '</div>';
	$output .= ai4seo_get_editor_preview_evaluation_tag(
		$metadata_identifier,
		'',
		$evaluation_details['target_description'] ?? '',
		$evaluation_details['source_message'] ?? '',
		$metadata_identifier,
		$evaluation_id,
		$evaluation_details['count_label'] ?? ''
	);
	$output .= '</div>';

	return $output;
}

// End the preview-workspace output helpers before the existing editor notice helpers begin.

/**
 * Return accessible length-target attributes for an editor input.
 *
 * @param string $feedback_id   ID of the related evaluation footer.
 * @param int    $minimum_length Minimum target length.
 * @param int    $maximum_length Maximum target length.
 * @return string HTML attributes, or an empty string when the target is invalid.
 */
function ai4seo_get_editor_length_input_attributes( string $feedback_id, int $minimum_length, int $maximum_length ): string {
	$feedback_id    = sanitize_key( $feedback_id );
	$minimum_length = absint( $minimum_length );
	$maximum_length = absint( $maximum_length );

	if ( '' === $feedback_id || ( 0 < $minimum_length && $maximum_length < $minimum_length ) ) {
		return '';
	}

	$output = ' aria-describedby="' . esc_attr( $feedback_id ) . '"';

	if ( 0 < $minimum_length ) {
		$output .= ' data-ai4seo-min-length="' . esc_attr( $minimum_length ) . '"';
	}

	if ( 0 < $maximum_length ) {
		$output .= ' data-ai4seo-max-length="' . esc_attr( $maximum_length ) . '"';
	}

	return $output;
}

// The editor notice helpers follow.

/**
 * Returns the shared editor notice shown when no fields are active.
 *
 * @param string $message      Notice message.
 * @param string $settings_url Plugin settings URL.
 * @return string HTML.
 */
function ai4seo_get_editor_no_active_fields_notice_tag( string $message, string $settings_url ): string {
	$message = trim( $message );

	if ( '' === $message ) {
		return '';
	}

	// Keep the empty-editor notice identical between metadata and media-attribute modals.
	$output = esc_html( $message );

	if ( '' !== trim( $settings_url ) ) {
		$output .= '<br><br>';
		$output .= ai4seo_get_a_tag_icon_button_tag(
			$settings_url,
			'',
			'',
			'gear',
			esc_html__( 'Settings', 'ai-for-seo' ),
			'ai4seo-primary-button'
		);
	}

	return $output;
}


/**
 * Returns display names for editor field identifiers.
 *
 * @param array $field_identifiers Field identifiers.
 * @param array $field_details     Field details keyed by identifier.
 * @return array Field display names.
 */
function ai4seo_get_editor_field_display_names( array $field_identifiers, array $field_details ): array {
	$field_display_names = array();

	// Resolve stored field identifiers through the same detail maps that define editor labels.
	foreach ( $field_identifiers as $field_identifier ) {
		$field_identifier = sanitize_key( (string) $field_identifier );

		if ( '' === $field_identifier ) {
			continue;
		}

		$field_name            = $field_details[ $field_identifier ]['name'] ?? $field_identifier;
		$field_display_names[] = is_scalar( $field_name ) ? (string) $field_name : $field_identifier;
	}

	return $field_display_names;
}


/**
 * Returns the shared editor notice shown when configured fields are inactive.
 *
 * @param array  $field_identifiers Field identifiers.
 * @param array  $field_details     Field details keyed by identifier.
 * @param string $notice_template   Translated notice template with field-list and settings URL placeholders.
 * @param string $settings_url      Plugin settings URL.
 * @return string HTML.
 */
function ai4seo_get_editor_inactive_fields_notice_tag(
	array $field_identifiers,
	array $field_details,
	string $notice_template,
	string $settings_url
): string {
	$field_display_names = ai4seo_get_editor_field_display_names( $field_identifiers, $field_details );

	if ( ! $field_display_names || '' === trim( $notice_template ) ) {
		return '';
	}

	// The wrapper classes match the editor form spacing while the template owns the visible text.
	$output          = "<div class='ai4seo-medium-gap'></div>";
	$output         .= "<div class='ai4seo-form-item ai4seo-form-item-flush'>";
		$output     .= "<div class='ai4seo-yellow-message ai4seo-yellow-message-inline-offset'>";
			$output .= sprintf(
				$notice_template,
				'<strong>' . esc_html( implode( ', ', $field_display_names ) ) . '</strong>',
				esc_url( $settings_url )
			);
		$output     .= '</div>';
	$output         .= '</div>';

	return $output;
}


/**
 * Returns the source message markup for an editor field label.
 *
 * @param array $source_details The source details.
 * @return string
 */
function ai4seo_get_editor_field_source_message_tag( array $source_details ): string {
	$source_message_details = ai4seo_get_editor_field_source_message_details( $source_details );
	$message                = $source_message_details['message'] ?? '';
	$css_class              = $source_message_details['class'] ?? '';

	if ( '' === $message || '' === $css_class ) {
		// Unsupported or incomplete details must not add an empty label subline to editors.
		return '';
	}

	// Return a single label subline that can be replaced live after successful generation.
	return "<span class='ai4seo-editor-field-source-message ai4seo-sub-info " . esc_attr( $css_class ) . "'>" . esc_html( $message ) . '</span>';
}

/**
 * Resolve shared source message details for an editor field.
 *
 * @param array $source_details The source details.
 * @return array{message: string, class: string}
 */
function ai4seo_get_editor_field_source_message_details( array $source_details ): array {
	// The renderer receives pre-resolved source details so templates stay free of source priority rules.
	$source_type         = sanitize_key( $source_details['source_type'] ?? '' );
	$was_changed_by_user = ! empty( $source_details['was_changed_by_user'] );
	$message             = '';
	$css_class           = '';

	// SOOZ messages use the generated-data timestamp only when the flat snapshot contains one.
	if ( 'sooz' === $source_type ) {
		$generated_at = absint( $source_details['generated_at'] ?? 0 );
		$css_class    = 'ai4seo-gray-message';

		if ( $generated_at > 0 ) {
			$message = sprintf(
				/* translators: 1: Plugin name. 2: Generated-at date and time. */
				__( 'This field value was generated by %1$s on %2$s.', 'ai-for-seo' ),
				AI4SEO_PLUGIN_NAME,
				ai4seo_format_unix_timestamp( $generated_at )
			);
		} else {
			$message = sprintf(
				/* translators: %s: Plugin name. */
				__( 'This field value was generated by %s.', 'ai-for-seo' ),
				AI4SEO_PLUGIN_NAME
			);
		}

		if ( $was_changed_by_user ) {
			$message .= ' ' . __( 'This value appears to have been changed by a user after it was generated.', 'ai-for-seo' );
		}
	} elseif ( 'third_party_seo_plugin' === $source_type ) {
		$plugin_name          = sanitize_text_field( $source_details['plugin_name'] ?? '' );
		$is_live_editor_value = ! empty( $source_details['is_live_editor_value'] );

		if ( '' === $plugin_name ) {
			return array(
				'message' => '',
				'class'   => '',
			);
		}

		if ( $is_live_editor_value ) {
			$css_class = 'ai4seo-gray-message';
			$message   = sprintf(
				/* translators: %s: Third-party SEO plugin name. */
				__( 'This field value comes from the current %s editor state and may include unsaved changes.', 'ai-for-seo' ),
				$plugin_name
			);
		} else {
			$css_class = 'ai4seo-red-message';
			$message   = sprintf(
				/* translators: %s: Third-party SEO plugin name. */
				__( 'This field value comes from the %s plugin and was imported.', 'ai-for-seo' ),
				$plugin_name
			);
		}

		if ( $was_changed_by_user && ! $is_live_editor_value ) {
			$message .= ' ' . __( 'This value appears to have been changed by a user after it was imported.', 'ai-for-seo' );
		}
	}

	if ( '' === $message || '' === $css_class ) {
		return array(
			'message' => '',
			'class'   => '',
		);
	}

	return array(
		'message' => $message,
		'class'   => $css_class,
	);
}


/**
 * Returns the singular content-type label used by accessible row controls.
 *
 * @param int    $post_id           WordPress post ID represented by the control.
 * @param string $content_type_label Optional caller-provided label for list contexts such as Media.
 * @return string Sanitized singular content-type label.
 */
function ai4seo_get_accessible_content_type_label( int $post_id, string $content_type_label = '' ): string {
	if ( ai4seo_is_taxonomy_proxy( $post_id ) ) {
		$context = ai4seo_get_taxonomy_proxy_editor_context( $post_id );
		return is_wp_error( $context ) ? __( 'Taxonomy', 'ai-for-seo' ) : $context['label'];
	}
	// Prefer the list's visible wording because Media intentionally differs from WordPress' attachment label.
	$content_type_label = trim( sanitize_text_field( $content_type_label ) );
	if ( '' !== $content_type_label ) {
		return $content_type_label;
	}

	// Use the registered singular label when the caller has only the row ID.
	$post_type       = get_post_type( $post_id );
	$post_type_label = $post_type ? ai4seo_get_post_type_singular_label( $post_type ) : '';

	if ( '' !== $post_type_label ) {
		return $post_type_label;
	}

	// Keep controls understandable when the row no longer resolves to a registered post type.
	return __( 'Entry', 'ai-for-seo' );
}


/**
 * Returns the HTML for a native WordPress post editor link.
 *
 * @param int  $post_id The post ID to edit.
 * @param bool $small_secondary Whether to show a compact secondary button with visible text.
 * @return string The HTML for the link, or an empty string when the post cannot be edited.
 */
function ai4seo_get_wordpress_post_edit_link_button( int $post_id, bool $small_secondary = false ): string {
	// Let WordPress reject unavailable records and build the canonical editor URL for the current installation.
	$edit_post_link = get_edit_post_link( $post_id );
	if ( ai4seo_is_taxonomy_proxy( $post_id ) ) {
		$context        = ai4seo_get_taxonomy_proxy_editor_context( $post_id );
		$edit_post_link = is_wp_error( $context ) ? '' : $context['edit_url'];
	}
	if ( ! $edit_post_link ) {
		return '';
	}

	// Resolve the registered label because this native action can render outside plugin list contexts.
	$post_type_label = ai4seo_get_accessible_content_type_label( $post_id );

	/* translators: %s: Singular post type label, such as Post or Page. */
	$button_label = sprintf( __( 'Edit %s in WordPress (opens in a new tab)', 'ai-for-seo' ), $post_type_label );

	// Reuse the shared link-button renderer so external-tab safety and icon-only accessibility stay centralized.
	return ai4seo_get_a_tag_icon_button_tag(
		$edit_post_link,
		'',
		'_blank',
		'arrow-up-right-from-square',
		$small_secondary ? esc_html__( 'Edit in WordPress', 'ai-for-seo' ) : '',
		$small_secondary ? 'ai4seo-small-button ai4seo-secondary-button' : '',
		'',
		$button_label
	);
}


/**
 * Returns the HTML for the edit metadata button.
 *
 * @param int    $post_id            The post ID to get the button for.
 * @param array  $all_post_ids       All post IDs in this current list.
 * @param string $content_type_label Optional singular content-type label.
 * @param bool   $is_primary         Whether known incomplete coverage makes editing the primary action.
 * @return string The HTML for the button.
 */
function ai4seo_get_edit_metadata_button(
	int $post_id,
	array $all_post_ids = array(),
	string $content_type_label = '',
	bool $is_primary = false
): string {
	// Preserve the visible list sequence when the editor opens with previous and next controls.
	$all_post_ids = ai4seo_deep_sanitize( $all_post_ids, 'absint' );
	$onclick      = 'ai4seo_open_metadata_editor_modal(' . esc_js( $post_id ) . ', false';

	if ( $all_post_ids ) {
		$onclick .= ', ' . wp_json_encode( $all_post_ids );
	}

	$onclick .= ');';

	// Match the accessible name to the content-type wording visible in the current list.
	$content_type_label = ai4seo_get_accessible_content_type_label( $post_id, $content_type_label );
	/* translators: 1: Singular content-type label, such as Post or Page. 2: WordPress post ID. */
	$button_label = sprintf( __( 'Open Metadata Editor for %1$s ID %2$d', 'ai-for-seo' ), $content_type_label, $post_id );

	// Reuse the shared renderer so icon-only controls retain consistent title and ARIA attributes.
	return ai4seo_get_icon_button_tag( 'pen-to-square', '', $is_primary ? 'ai4seo-primary-button' : '', $onclick, $button_label );
}


/**
 * Returns the HTML for the edit attachment attributes button.
 *
 * @param int    $attachment_post_id      The attachment post ID to get the button for.
 * @param array  $all_attachment_post_ids All attachment post IDs in this current list.
 * @param string $content_type_label      Optional singular content-type label.
 * @param bool   $is_primary              Whether known incomplete coverage makes editing the primary action.
 * @return string The HTML for the button.
 */
function ai4seo_get_edit_attachment_attributes_button(
	int $attachment_post_id,
	array $all_attachment_post_ids = array(),
	string $content_type_label = '',
	bool $is_primary = false
): string {
	// Preserve the visible list sequence when the editor opens with previous and next controls.
	$all_attachment_post_ids = ai4seo_deep_sanitize( $all_attachment_post_ids, 'absint' );
	$onclick                 = 'ai4seo_open_attachment_attributes_editor_modal(' . esc_js( $attachment_post_id );

	if ( $all_attachment_post_ids ) {
		$onclick .= ', ' . wp_json_encode( $all_attachment_post_ids );
	}

	$onclick .= ');';

	// Default to the user-facing Media term instead of WordPress' internal attachment post type.
	$content_type_label = '' !== trim( $content_type_label ) ? $content_type_label : __( 'Media', 'ai-for-seo' );
	$content_type_label = ai4seo_get_accessible_content_type_label( $attachment_post_id, $content_type_label );
	/* translators: 1: Singular content-type label, such as Media. 2: WordPress attachment post ID. */
	$button_label = sprintf( __( 'Open Media Attributes Editor for %1$s ID %2$d', 'ai-for-seo' ), $content_type_label, $attachment_post_id );

	// Reuse the shared renderer so icon-only controls retain consistent title and ARIA attributes.
	return ai4seo_get_icon_button_tag( 'pen-to-square', '', $is_primary ? 'ai4seo-primary-button' : '', $onclick, $button_label );
}


/**
 * Returns the HTML for the related media button.
 *
 * @param int    $post_id The post id to get the related media button for.
 * @param string $button_text Optional visible button text.
 * @return string The HTML for the button.
 */
function ai4seo_get_related_attachments_button( int $post_id, string $button_text = '' ): string {
	$content_type_label = ai4seo_get_accessible_content_type_label( $post_id );
	/* translators: 1: Singular content-type label, such as Post or Page. 2: WordPress post ID. */
	$button_label = sprintf( __( 'Related Media for %1$s ID %2$d', 'ai-for-seo' ), $content_type_label, $post_id );

	// Reuse the shared icon-button renderer so post-list and editor buttons stay visually aligned.
	return ai4seo_get_icon_button_tag(
		'image',
		$button_text,
		'',
		'ai4seo_open_related_attachments_modal(' . esc_js( $post_id ) . ');',
		$button_label
	);
}

/**
 * Generates one accordion element.
 *
 * @param string $headline Accordion headline HTML.
 * @param string $content Accordion panel HTML.
 * @param int    $heading_level Heading level beneath the current Help section.
 * @return string Accordion markup.
 */
function ai4seo_get_accordion_element( string $headline, string $content, int $heading_level = 2 ): string {
	// Keep trigger and panel relationships unique across every Help section rendered in one request.
	static $accordion_number = 0;

	++$accordion_number;

	$accordion_trigger_id = 'ai4seo-accordion-trigger-' . $accordion_number;
	$accordion_panel_id   = 'ai4seo-accordion-content-' . $accordion_number;
	$heading_tag          = in_array( $heading_level, array( 2, 3, 4 ), true ) ? 'h' . $heading_level : 'h2';

	// Preserve the holder structure consumed by Help search and accordion card styling.
	$output = "<div class='ai4seo-accordion-holder'>";
	// Keep the existing card wrapper while the native button owns the interactive semantics.
	$output .= '<' . $heading_tag . " class='card ai4seo-card ai4seo-accordion-headline'>";
	$output .= "<button type='button'"
		. " class='ai4seo-accordion-trigger'"
		. " id='" . esc_attr( $accordion_trigger_id ) . "'"
		. " aria-controls='" . esc_attr( $accordion_panel_id ) . "'"
		. " aria-expanded='false'>";
	$output .= $headline;
	$output .= ai4seo_get_svg_tag( 'caret-down', '', 'ai4seo-accordion-caret', true );
	$output .= '</button>';
	$output .= '</' . $heading_tag . '>';

	// Render the controlled panel collapsed until the shared initializer opens it.
	$output .= "<div class='card ai4seo-card ai4seo-accordion-content'"
		. " id='" . esc_attr( $accordion_panel_id ) . "'"
		. " hidden='hidden'>";
	$output .= $content;
	$output .= '</div>';
	$output .= '</div>';

	return $output;
}


/**
 * Returns static coverage text and a decorative track shared by content lists.
 *
 * @param int       $post_id                 WordPress post ID represented by the row.
 * @param int|float $coverage_percentage      Current SEO coverage percentage.
 * @param string    $animation_class          Retained call argument; coverage is never animated.
 * @param bool      $is_generation_incomplete Retained coverage-completeness flag, not generation progress.
 * @param string    $content_type_label       Optional singular content-type label.
 * @param array     $field_names              Active field identifiers mapped to display names.
 * @param array     $field_states             Authoritative filled/missing/exempt states; absent means unavailable.
 * @return string Static coverage HTML, or empty markup for an invalid percentage.
 */
function ai4seo_get_seo_coverage_progress_bar_tag(
	int $post_id,
	$coverage_percentage,
	string $animation_class,
	bool $is_generation_incomplete,
	string $content_type_label = '',
	array $field_names = array(),
	array $field_states = array()
): string {
	if ( null === $coverage_percentage ) {
		return '<span class="ai4seo-list-coverage ai4seo-list-coverage-unknown">' . esc_html__( 'Coverage unavailable', 'ai-for-seo' ) . '</span>';
	}
	// Invalid readings must not become an invented zero or an unsafe numeric attribute.
	if ( ! is_numeric( $coverage_percentage ) || ! is_finite( (float) $coverage_percentage ) || $coverage_percentage < 0 || $coverage_percentage > 100 ) {
		return '';
	}

	// Preserve the caller's precision while localizing the visible numeric value.
	$percentage_parts   = explode( '.', ai4seo_stringify( $coverage_percentage ) );
	$decimals           = isset( $percentage_parts[1] ) ? strlen( $percentage_parts[1] ) : 0;
	$content_type_label = ai4seo_get_accessible_content_type_label( $post_id, $content_type_label );
	/* translators: 1: Singular content-type label, such as Post, Page, or Media. 2: WordPress post ID. */
	$context_label = sprintf( __( 'SEO coverage for %1$s ID %2$d:', 'ai-for-seo' ), $content_type_label, $post_id );
	/* translators: %s: SEO coverage percentage. */
	$coverage_label = sprintf( __( '%s%% covered', 'ai-for-seo' ), ai4seo_format_number_i18n( $coverage_percentage, $decimals ) );

	// The text owns the meaning; the bounded visual adds no control or duplicate announcement.
	$coverage_class    = $coverage_percentage >= 50 ? 'ai4seo-list-coverage ai4seo-list-coverage-half-filled' : 'ai4seo-list-coverage';
	$progress_bar_tag  = "<span id='ai4seo-seo-coverage-progress-bar-" . esc_attr( $post_id ) . "' class='" . esc_attr( $coverage_class ) . "'>";
	$progress_bar_tag .= "<meter class='ai4seo-list-coverage-track' aria-hidden='true' min='0' max='100' value='" . esc_attr( $coverage_percentage ) . "'></meter>";
	$progress_bar_tag .= "<span class='ai4seo-list-coverage-label'><span class='screen-reader-text'>" . esc_html( $context_label ) . ' </span>' . esc_html( $coverage_label ) . '</span>';
	$progress_bar_tag .= '</span>';

	if ( $field_names ) {
		$state_labels = array(
			'filled'  => __( 'Filled', 'ai-for-seo' ),
			'missing' => __( 'Missing', 'ai-for-seo' ),
			'exempt'  => __( 'Not required under current settings', 'ai-for-seo' ),
		);
		$tooltip_html = '<strong>' . esc_html__( 'Active fields', 'ai-for-seo' ) . '</strong><ul class="ai4seo-coverage-field-list">';
		foreach ( $field_names as $field_identifier => $field_name ) {
			$state_label = $state_labels[ $field_states[ $field_identifier ] ?? '' ] ?? __( 'Unavailable', 'ai-for-seo' );
			/* translators: 1: Field display name. 2: Filled, missing, exempt or unavailable status. */
			$tooltip_html .= '<li>' . esc_html( sprintf( __( '%1$s: %2$s', 'ai-for-seo' ), $field_name, $state_label ) ) . '</li>';
		}
		$tooltip_html .= '</ul>';
		/* translators: 1: Coverage percentage label. 2: Singular content-type label. 3: WordPress post ID. */
		$trigger_label = sprintf( __( '%1$s — Show field details for %2$s ID %3$d', 'ai-for-seo' ), $coverage_label, $content_type_label, $post_id );
		return ai4seo_get_tooltip_tag(
			$progress_bar_tag,
			$tooltip_html,
			array(
				'holder_css_class'   => 'ai4seo-coverage-tooltip-holder',
				'trigger_css_class'  => 'ai4seo-coverage-tooltip-trigger',
				'trigger_aria_label' => $trigger_label,
				'tooltip_css_class'  => 'ai4seo-coverage-field-tooltip',
			)
		);
	}

	return $progress_bar_tag;
}


/**
 * Returns dashboard chart values in the shared visual and legend order.
 *
 * @param int|float $num_complete                 Number of complete entries.
 * @param int|float $num_queued                   Number of queued entries.
 * @param int|float $num_eligible_for_auto_queue Number of entries eligible for automatic queuing.
 * @param int|float $num_missing                  Number of missing entries.
 * @param int|float $num_failed                   Number of failed entries.
 * @return array<string, array<string, int|float>>
 */
function ai4seo_get_seo_coverage_chart_values(
	$num_complete = 0,
	$num_queued = 0,
	$num_eligible_for_auto_queue = 0,
	$num_missing = 0,
	$num_failed = 0
): array {
	// Keep segment order centralized because the chart renderer and legend assign meaning by array position.
	return array(
		'complete'                => array( 'value' => $num_complete ),
		'queued'                  => array( 'value' => $num_queued ),
		'eligible_for_auto_queue' => array( 'value' => $num_eligible_for_auto_queue ),
		'missing'                 => array( 'value' => $num_missing ),
		'failed'                  => array( 'value' => $num_failed ),
	);
}


/**
 * Translate an entire approximate duration in the plugin's text domain.
 *
 * @param int $seconds Estimated remaining seconds.
 * @return string Localized remaining-time label.
 */
function ai4seo_get_analysis_remaining_time_label( int $seconds ): string {
	if ( $seconds < MINUTE_IN_SECONDS ) {
		return __( 'less than a minute remaining', 'ai-for-seo' );
	}
	if ( $seconds >= DAY_IN_SECONDS ) {
		$count = (int) round( $seconds / DAY_IN_SECONDS );
		/* translators: %s: Approximate number of days. */
		$label = _n( 'about %s day remaining', 'about %s days remaining', $count, 'ai-for-seo' );
	} elseif ( $seconds >= HOUR_IN_SECONDS ) {
		$count = (int) round( $seconds / HOUR_IN_SECONDS );
		/* translators: %s: Approximate number of hours. */
		$label = _n( 'about %s hour remaining', 'about %s hours remaining', $count, 'ai-for-seo' );
	} else {
		$count = (int) round( $seconds / MINUTE_IN_SECONDS );
		/* translators: %s: Approximate number of minutes. */
		$label = _n( 'about %s minute remaining', 'about %s minutes remaining', $count, 'ai-for-seo' );
	}
	return sprintf( $label, ai4seo_format_number_i18n( $count ) );
}

/**
 * Present the existing analysis snapshot without changing its state or diagnostic message.
 *
 * @param array $analysis Authoritative analysis status and progress snapshot.
 * @return string Escaped compact status markup with expandable diagnostics.
 */
function ai4seo_get_posts_table_analysis_notice_message( array $analysis ): string {
	$status    = $analysis['status'] ?? 'failed';
	$progress  = $analysis['progress'] ?? array();
	$headlines = array(
		'incomplete' => __( 'SEO statistics are being updated', 'ai-for-seo' ),
		'deferred'   => __( 'Analysis is paused', 'ai-for-seo' ),
		'failed'     => __( 'Analysis failed', 'ai-for-seo' ),
		'completed'  => empty( $analysis['warning'] ) ? __( 'Analysis complete.', 'ai-for-seo' ) : __( 'Analysis completed with warnings.', 'ai-for-seo' ),
	);
	$preparing = ! empty( $analysis['preparing'] );
	$headline  = $preparing ? __( 'Preparing analysis', 'ai-for-seo' ) : ( $headlines[ $status ] ?? $headlines['failed'] );
	$waiting   = ! empty( $analysis['waiting'] );
	if ( $waiting ) {
		$headline = __( 'SEO statistics update is scheduled', 'ai-for-seo' );
	}
	$bar           = '';
	$progress_text = '';
	$background    = ! empty( $analysis['background'] ) && 'incomplete' === $status && empty( $analysis['readiness']['blocked_options'] );
	if ( $background && ! $preparing && ! $waiting ) {
		$headline = __( 'Updating SEO statistics', 'ai-for-seo' );
	}
	if ( ! empty( $analysis['update_details'] ) && ( 'completed' === $status || $background ) ) {
		$headline   = ! empty( $analysis['update_warning'] ) ? __( 'Some update steps are still pending', 'ai-for-seo' ) : __( 'Preparing analysis', 'ai-for-seo' );
		$background = false;
	}
	$details  = esc_html( $background && ! $preparing && ! $waiting ? ( $analysis['warning'] ?? '' ) : ( $analysis['message'] ?? '' ) );
	$details .= $analysis['update_details'] ?? '';
	$details .= ai4seo_render_analysis_issues_page( (int) ( $GLOBALS['ai4seo_analysis_issues_page'] ?? 1 ) );

	// The initial row count remains a reference total, never proof that the scan has completed.
	if ( in_array( (int) ( $progress['version'] ?? 0 ), array( 1, 2 ), true ) ) {
		$examined_rows = (int) $progress['examined_rows'];
		$total_rows    = (int) $progress['total_rows'];
		$details      .= '<p>' . ( $preparing ? esc_html__( 'Saved analysis progress (separate from update preparation):', 'ai-for-seo' ) . ' ' : '' ) . sprintf(
			/* translators: 1: Rows examined. 2: Number of rows when this scan started. */
			esc_html__( '%1$s rows checked · %2$s at scan start', 'ai-for-seo' ),
			esc_html( ai4seo_format_number_i18n( $examined_rows ) ),
			esc_html( ai4seo_format_number_i18n( $total_rows ) )
		) . '</p>';
		if ( 'incomplete' === $status && ! $waiting ) {
			$percentage    = $total_rows > 0 ? min( 99, (int) floor( 100 * ( $examined_rows / $total_rows ) ) ) : null;
			$progress_text = null !== $percentage ? ' · ' . ai4seo_format_number_i18n( $percentage ) . '%' : '';
			$remaining     = $analysis['estimated_remaining_seconds'] ?? null;
			if ( is_int( $remaining ) && $remaining > 0 ) {
				$progress_text .= ' · ' . ai4seo_get_analysis_remaining_time_label( $remaining );
			}
			if ( null !== $percentage ) {
				$bar = '<progress class="ai4seo-seo-coverage-progress-bar" value="' . esc_attr( $percentage ) . '" max="100" aria-label="' . esc_attr__( 'Analysis progress', 'ai-for-seo' ) . '"></progress>';
			}
		}
	}

	if ( $preparing || ( 'incomplete' === $status && ! $waiting && '' === $bar ) ) {
		$bar = '<span class="ai4seo-analysis-activity"><span class="ai4seo-spinning-icon" aria-hidden="true">&#8635;</span><span class="screen-reader-text">'
			. esc_html( $preparing ? __( 'Preparing analysis', 'ai-for-seo' ) : __( 'Analysis in progress', 'ai-for-seo' ) )
			. '</span></span>';
	}

	$notice_class = 'completed' === $status && ! empty( $analysis['warning'] ) ? ' ai4seo-review-notice' : '';

	$html  = '<div class="ai4seo-analysis-status ai4seo-analysis-status-' . esc_attr( $status ) . $notice_class . ( $background ? ' ai4seo-analysis-background' : '' ) . '">';
	$html .= '<div class="ai4seo-analysis-status-header"><span><strong>' . esc_html( $headline ) . '</strong><span class="ai4seo-analysis-progress-text">' . esc_html( $progress_text ) . '</span></span>';
	$html .= '</div>' . ( $background ? '' : $bar );
	if ( $background ) {
		$html .= '<p>' . esc_html__( 'Previous results remain visible until the update finishes. Results refresh automatically.', 'ai-for-seo' ) . '</p>';
		return $html . ai4seo_get_collapsible_tag(
			__( 'Show details', 'ai-for-seo' ),
			$details,
			'ai4seo-notice-technical-details ai4seo-analysis-details',
			'',
			false,
			__( 'Hide details', 'ai-for-seo' )
		) . '</div>';
	}
	if ( $preparing ) {
		$html .= '<p>' . esc_html__( 'SOOZ is preparing your existing SEO status data. Analysis will resume automatically after preparation. No action is needed.', 'ai-for-seo' ) . '</p>';
	}

	$has_warnings = ! empty( $analysis['issue_count'] ?? $progress['warnings']['count'] ?? 0 );
	if ( $has_warnings ) {
		$count = (int) ( $analysis['issue_count'] ?? $progress['warnings']['count'] );
		$html .= '<div class="ai4seo-analysis-warning ai4seo-analysis-warning-inline">' . ai4seo_get_svg_tag( 'triangle-exclamation', '', 'ai4seo-orange-icon', true ) . ' <strong>' . sprintf(
			/* translators: %s: Number of entries excluded from analysis. */
			esc_html( _n( '%s entry could not be analyzed.', '%s entries could not be analyzed.', $count, 'ai-for-seo' ) ),
			esc_html( ai4seo_format_number_i18n( $count ) )
		) . '</strong> ' . esc_html__( 'These entries are excluded from statistics and SEO Autopilot.', 'ai-for-seo' ) . '</div> ';
	}
	$html .= ai4seo_get_collapsible_tag( __( 'Show details', 'ai-for-seo' ), $details, 'ai4seo-notice-technical-details ai4seo-analysis-details' . ( $has_warnings ? ' ai4seo-analysis-details-inline' : '' ) );
	if ( ! empty( $analysis['readiness']['blocked_options'] ) ) {
		$html .= '<div class="ai4seo-analysis-warning">' . esc_html__( 'Some status totals are unavailable. New automatic queue entries for the affected content are paused.', 'ai-for-seo' ) . '</div>';
	}
	$html .= '</div>';

	return $html;
}


/**
 * Render a bounded page of currently affected identities in the existing analysis details.
 *
 * @param int $page One-based page.
 * @return string Escaped inventory, or empty for an unauthorized viewer.
 */
function ai4seo_render_analysis_issues_page( int $page = 1 ): string {
	if ( ! ai4seo_can_administer_plugin() ) {
		return '';
	}
	$issues = ai4seo_read_analysis_issues( $page );
	$html   = '<div class="ai4seo-analysis-issues" data-page="' . esc_attr( $issues['page'] ?? $page ) . '" aria-live="polite">';
	if ( null === $issues ) {
		return $html . '<p>' . esc_html__( 'The affected entries could not be loaded. Please try again shortly.', 'ai-for-seo' ) . '</p></div>';
	}
	if ( ! $issues['total'] ) {
		return $html . '</div>';
	}
	$html .= '<p><strong>' . sprintf(
		/* translators: %s: Total affected entries, across all pages. */
		esc_html__( 'Affected entries: %s', 'ai-for-seo' ),
		esc_html( ai4seo_format_number_i18n( $issues['total'] ) )
	) . '</strong></p><ul>';
	foreach ( $issues['records'] as $entry ) {
		$link  = '';
		$label = 'post' === $entry['entity']
			/* translators: %d: Post ID. */
			? sprintf( __( 'Post ID %d', 'ai-for-seo' ), $entry['id'] )
			/* translators: %d: Term taxonomy ID (not term ID). */
			: sprintf( __( 'Term taxonomy ID %d', 'ai-for-seo' ), $entry['id'] );
		if ( 'post' === $entry['entity'] && current_user_can( 'edit_post', $entry['id'] ) ) {
			if ( AI4SEO_TAXONOMY_PROXY_POST_TYPE === get_post_type( $entry['id'] ) ) {
				$context = ai4seo_get_taxonomy_proxy_editor_context( $entry['id'] );
				if ( ! is_wp_error( $context ) && current_user_can( 'edit_term', $context['source']['term_id'] ) ) {
					$link = $context['edit_url'];
				}
			} else {
				$link = get_edit_post_link( $entry['id'], 'raw' );
			}
		} elseif ( 'term_taxonomy' === $entry['entity'] ) {
			$term = get_term_by( 'term_taxonomy_id', $entry['id'] );
			if ( $term && current_user_can( 'edit_term', $term->term_id ) ) {
				$link = get_edit_term_link( $term->term_id, $term->taxonomy );
			}
		}
		$reasons = array();
		foreach ( $entry['reasons'] as $reason ) {
			$message = 'taxonomy' === $reason['field']
				? __( 'The internal taxonomy entry could not be verified.', 'ai-for-seo' )
				: __( 'Stored data could not be interpreted reliably.', 'ai-for-seo' );
			if ( 'duplicate_owners' === $reason['reason'] ) {
				$message = __( 'Multiple stored records claim the same entry.', 'ai-for-seo' );
			} elseif ( 'repair_conflict' === $reason['reason'] ) {
				$message = __( 'The automatic repair could not be confirmed; it will be retried.', 'ai-for-seo' );
			}
			$reasons[] = esc_html( $message ) . ' <code>' . esc_html( $reason['reason'] . ( $reason['field'] ? ' / ' . $reason['field'] : '' ) ) . '</code>';
		}
		$html .= '<li>' . ( is_string( $link ) && $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( $label ) . '</a>' : esc_html( $label ) )
			. ': ' . implode( '; ', array_unique( $reasons ) ) . '</li>';
	}
	foreach ( $issues['malformed'] as $name ) {
		$html .= '<li><code>' . esc_html( $name ) . '</code> ' . esc_html__( 'Stored data could not be interpreted reliably.', 'ai-for-seo' ) . '</li>';
	}
	$html .= '</ul><div role="navigation" aria-label="' . esc_attr__( 'Affected entries pages', 'ai-for-seo' ) . '">';
	$pages = (int) ceil( $issues['total'] / AI4SEO_ANALYSIS_ISSUE_PAGE_SIZE );
	foreach ( array(
		-1 => __( 'Previous', 'ai-for-seo' ),
		1  => __( 'Next', 'ai-for-seo' ),
	) as $offset => $label ) {
		$target = $issues['page'] + $offset;
		if ( $target > 0 && $target <= $pages ) {
			$html .= '<button type="button" class="button ai4seo-analysis-issues-page" data-page="' . esc_attr( $target ) . '">' . esc_html( $label ) . '</button> ';
		}
	}
	$html .= sprintf(
		/* translators: 1: Current page. 2: Total pages. */
		esc_html__( 'Page %1$d of %2$d', 'ai-for-seo' ),
		$issues['page'],
		$pages
	);
	return $html . '</div></div>';
}

/**
 * Explain provisional dashboard figures using the same status as their charts.
 *
 * @param array $analysis Current analysis snapshot.
 * @return string Escaped result notice, or empty when published results are available.
 */
function ai4seo_get_dashboard_preliminary_results_notice( array $analysis ): string {
	if ( 'completed' === ( $analysis['status'] ?? '' ) || ! empty( $analysis['background'] ) ) {
		return '';
	}

	return '<div class="ai4seo-dashboard-analysis-preliminary ai4seo-blue-message" role="status"><strong>'
		. esc_html__( 'Preliminary results', 'ai-for-seo' ) . '</strong><p>'
		. esc_html__( 'These figures are provisional because the analysis is not yet complete. Updated figures will be available once the analysis finishes.', 'ai-for-seo' )
		. '</p></div>';
}


/**
 * Explain a completed analysis held by the automatic refresh interval.
 *
 * @param array $pause Verified pause timestamps.
 * @param bool  $can_refresh Whether the viewer can use the manual refresh action.
 * @return string Escaped notice markup, or an empty string outside the pause.
 */
function ai4seo_get_dashboard_analysis_refresh_notice( array $pause, bool $can_refresh ): string {
	if ( ! $pause ) {
		return '';
	}
	$message = $pause['last_analysis'] ? sprintf(
		/* translators: %s: Date and time of the last analysis in the website timezone. */
		esc_html__( 'Last full analysis: %s.', 'ai-for-seo' ),
		esc_html( ai4seo_format_unix_timestamp( $pause['last_analysis'], 'auto', 'auto', ' ', wp_timezone_string() ) )
	) : esc_html__( 'Last analysis time unavailable.', 'ai-for-seo' );
	$message .= ' ' . ( $pause['next_refresh'] ? sprintf(
		/* translators: %s: Expected automatic refresh date and time in the website timezone. */
		esc_html__( 'Next automatic refresh expected: %s.', 'ai-for-seo' ),
		'<strong>' . esc_html( ai4seo_format_unix_timestamp( $pause['next_refresh'], 'auto', 'auto', ' ', wp_timezone_string() ) ) . '</strong>'
	) : sprintf(
		/* translators: %s: Date and time when the automatic refresh pause ends. */
		esc_html__( 'Refresh paused until %s; next run time unavailable.', 'ai-for-seo' ),
		'<strong>' . esc_html( ai4seo_format_unix_timestamp( $pause['resumes_at'], 'auto', 'auto', ' ', wp_timezone_string() ) ) . '</strong>'
	) );
	$message .= ' ' . sprintf(
		$can_refresh
			/* translators: %s: Refresh statistics button label. */
			? esc_html__( 'Update now with %s.', 'ai-for-seo' )
			/* translators: %s: Refresh statistics button label. */
			: esc_html__( 'An administrator can update now with %s.', 'ai-for-seo' ),
		'<strong>' . esc_html__( 'Refresh statistics', 'ai-for-seo' ) . '</strong>'
	);
	return '<div class="ai4seo-dashboard-analysis-refresh-notice" role="status"><p>' . $message . '</p></div>';
}


/**
 * Outputs one dashboard half-donut chart with its heading and completion summary.
 *
 * @param string $headline Chart heading HTML.
 * @param array  $chart_values Status values rendered as chart segments.
 * @param int    $num_complete Number of complete entries.
 * @param int    $num_total Total entries represented by the chart.
 * @param string $posts_table_analysis_state Current posts-table analysis state.
 * @param string $post_type Post type represented by the chart.
 * @param string $review_missing_fields_url Optional URL for reviewing incomplete items.
 * @param string $unavailable_status Optional status text instead of unconfirmed chart values.
 * @return void
 */
function ai4seo_echo_half_donut_chart_with_headline_and_percentage(
	$headline,
	$chart_values,
	$num_complete,
	$num_total,
	$posts_table_analysis_state,
	$post_type,
	$review_missing_fields_url = '',
	$unavailable_status = ''
) {
	$is_unavailable = '' !== $unavailable_status;
	// Derive the displayed percentage from the same totals used to render the chart segments.
	$ai4seo_percentage_complete = ! $is_unavailable && $num_total > 0 ? round( $num_complete / $num_total * 100 ) : 0;
	$ai4seo_chart_heading_id    = 'ai4seo-dashboard-coverage-heading-' . sanitize_key( $post_type );
	$ai4seo_progress_busy_value = 'completed' === $posts_table_analysis_state ? 'false' : 'true';
	$ai4seo_progress_value_text = sprintf(
		/* translators: %s: SEO coverage percentage. */
		__( '%s%% complete', 'ai-for-seo' ),
		ai4seo_format_number_i18n( $ai4seo_percentage_complete )
	);

	if ( 'completed' === $posts_table_analysis_state ) {
		$ai4seo_progress_value_text .= ' (' . sprintf(
			/* translators: 1: Number of complete items. 2: Total number of items. */
			__( '%1$s/%2$s complete', 'ai-for-seo' ),
			ai4seo_format_number_i18n( $num_complete ),
			ai4seo_format_number_i18n( $num_total )
		) . ')';
	}

	// Use a status class so the percentage color stays centralized in the stylesheet.
	if ( $ai4seo_percentage_complete < 99 ) {
		$ai4seo_percentage_color_class = 'ai4seo-half-donut-chart-incomplete';
	} else {
		$ai4seo_percentage_color_class = 'ai4seo-half-donut-chart-complete';
	}

	// Keep the chart, completion text, and optional multilingual context inside one per-post-type container.
	echo "<div class='ai4seo-chart-container" . ( $is_unavailable ? ' ai4seo-chart-unavailable' : '' ) . "'>";
		echo "<h2 id='" . esc_attr( $ai4seo_chart_heading_id ) . "' class='ai4seo-dashboard-section-heading'>";
			ai4seo_echo_wp_kses( $headline );
		echo '</h2>';

		echo "<div class='ai4seo-half-donut-chart-container'>";
			// Keep interactive count details outside the progressbar's presentational descendants.
			echo "<div role='" . ( $is_unavailable ? 'status' : 'progressbar' ) . "'";
			echo " aria-labelledby='" . esc_attr( $ai4seo_chart_heading_id ) . "'";
	if ( ! $is_unavailable ) {
			echo " aria-valuemin='0' aria-valuemax='100'";
			echo " aria-valuenow='" . esc_attr( $ai4seo_percentage_complete ) . "'";
			echo " aria-valuetext='" . esc_attr( $ai4seo_progress_value_text ) . "'";
			echo " aria-busy='" . esc_attr( $ai4seo_progress_busy_value ) . "'";
	}
			echo '>';
			// A neutral decorative arc has no coverage value and never enters the shared totals.
			ai4seo_echo_half_donut_chart( $is_unavailable ? array( 'unavailable' => array( 'value' => 1 ) ) : $chart_values );

			echo "<div class='ai4seo-half-donut-chart-percentage " . esc_attr( $ai4seo_percentage_color_class ) . "'>";
				echo $is_unavailable ? '—' : esc_html( ai4seo_format_number_i18n( $ai4seo_percentage_complete ) ) . '%';
			echo '</div>';
	if ( ! $is_unavailable ) {
			echo '</div>';
	}

			echo "<div class='ai4seo-half-donut-chart-complete-count " . esc_attr( $ai4seo_percentage_color_class ) . "'>";
	if ( $is_unavailable ) {
				echo esc_html( $unavailable_status );
	} elseif ( 'completed' !== $posts_table_analysis_state ) {
				printf(
					/* translators: %s: Number of items with complete SEO fields so far. */
					esc_html__( '%s complete', 'ai-for-seo' ),
					esc_html( ai4seo_format_number_i18n( $num_complete ) )
				);
	} else {
				$complete_count_text = sprintf(
					/* translators: 1: Number of complete items. 2: Total number of items. */
					__( '%1$s/%2$s complete', 'ai-for-seo' ),
					ai4seo_format_compact_count_i18n( $num_complete ),
					ai4seo_format_compact_count_i18n( $num_total )
				);
				$num_missing         = max( 0, $num_total - $num_complete );
				$content_type_plural = ai4seo_get_post_type_translation( $post_type, true );
				$content_type_single = ai4seo_get_post_type_translation( $post_type );
		if ( 0 === strpos( $post_type, 'taxonomy-' ) ) {
			$taxonomy            = get_taxonomy( substr( $post_type, 9 ) );
			$content_type_plural = html_entity_decode( trim( wp_strip_all_tags( $headline ) ), ENT_QUOTES, 'UTF-8' );
			$content_type_single = $taxonomy ? $taxonomy->labels->singular_name : $content_type_plural;
		}
				$exact_count_text = sprintf(
					/* translators: 1: Exact complete count. 2: Exact total count. 3: Content type, singular when total is one. */
					__( '%1$s of %2$s %3$s complete', 'ai-for-seo' ),
					ai4seo_format_number_i18n( $num_complete ),
					ai4seo_format_number_i18n( $num_total ),
					1 === (int) $num_total ? $content_type_single : $content_type_plural
				);
				$missing_count_text = sprintf(
					/* translators: 1: Exact incomplete count. 2: Content type, singular when the count is one. */
					_n( '%1$s %2$s still has missing SEO fields.', '%1$s %2$s still have missing SEO fields.', $num_missing, 'ai-for-seo' ),
					ai4seo_format_number_i18n( $num_missing ),
					1 === (int) $num_missing ? $content_type_single : $content_type_plural
				);
				$count_tooltip_html  = '<strong>' . esc_html( $exact_count_text ) . '</strong><br>' . esc_html( $missing_count_text ) . '<br><br>';
				$count_tooltip_html .= esc_html__( '“Complete” means all enabled SEO fields are filled in. Only items included by your Settings are counted.', 'ai-for-seo' );
				ai4seo_echo_wp_kses(
					ai4seo_get_tooltip_tag(
						esc_html( $complete_count_text ),
						$count_tooltip_html,
						array(
							'holder_css_class'   => 'ai4seo-chart-count-tooltip',
							'trigger_aria_label' => $exact_count_text,
						)
					)
				);
	}
			echo '</div>';
	if ( $is_unavailable ) {
			echo '</div>';
	}

	// Explain WPML's language-expanded media total through the same keyboard-accessible tooltip used elsewhere.
	if ( ! $is_unavailable && ai4seo_is_plugin_or_theme_active( AI4SEO_THIRD_PARTY_PLUGIN_WPML ) && in_array( $post_type, array( 'attachment', 'media' ), true ) ) {
		$ai4seo_chart_tooltip_trigger_html = sprintf(
			/* translators: %s: Total number of media items. */
			esc_html__( 'Why %1$s?', 'ai-for-seo' ),
			esc_html( ai4seo_format_number_i18n( $num_total ) ),
		);

		ai4seo_echo_wp_kses(
			ai4seo_get_tooltip_tag(
				$ai4seo_chart_tooltip_trigger_html,
				esc_html__( 'Your images appear on different language versions of your website. Therefore, each image needs to be analyzed for each language separately to ensure optimal SEO performance across all languages.', 'ai-for-seo' ),
				array(
					'holder_tag'        => 'div',
					'holder_css_class'  => 'ai4seo-half-donut-chart-sub-info',
					'trigger_css_class' => 'ai4seo-half-donut-chart-sub-info-trigger',
				)
			)
		);
	}
		echo '</div>';

	// Keep navigation outside the progressbar so its link remains keyboard and screen-reader accessible.
	if ( ! $is_unavailable && $review_missing_fields_url ) {
		$review_missing_fields_label = sprintf(
			/* translators: %s: plural content type name, such as Pages or Media. */
			__( 'Review missing fields for %s', 'ai-for-seo' ),
			0 === strpos( $post_type, 'taxonomy-' ) ? trim( wp_strip_all_tags( $headline ) ) : ai4seo_get_post_type_translation( $post_type, true )
		);

		echo '<div class="ai4seo-chart-review">';
			echo '<a class="ai4seo-button ai4seo-small-button ai4seo-secondary-button" href="' . esc_url( $review_missing_fields_url ) . '" aria-label="' . esc_attr( $review_missing_fields_label ) . '">';
				echo esc_html__( 'Review missing fields', 'ai-for-seo' );
			echo '</a>';
		echo '</div>';
	}
	echo '</div>';
}


/**
 * Function to output a half donut chart
 *
 * @param array $values Example: [ "complete" => ["value" => 10], "missing" => ["value" => 20] ].
 * @return void
 */
function ai4seo_echo_half_donut_chart( array $values ) {
	$total = array_sum( array_column( $values, 'value' ) );

	echo '<svg width="250" height="120" xmlns="http://www.w3.org/2000/svg">';
	// Offset the first stroke so semantic segment order draws the half-donut from left to right.
	$start_offset = -235;

	// Preserve semantic key order because each segment starts where the preceding status ends.
	foreach ( $values as $type => $info ) {
		$percentage          = ( $info['value'] / $total ) * 235;
		$chart_segment_class = 'ai4seo-chart-segment-' . sanitize_html_class( (string) $type );

		// Segment colors live in CSS so dashboard data only needs semantic status keys.
		echo "<circle class='ai4seo-circle ai4seo-chart-segment " . esc_attr( $chart_segment_class ) . "' r='75' cx='125' cy='100' fill='transparent' ";
		echo "stroke-width='20' stroke-dasharray='" . esc_attr( $percentage ) . " 99999' stroke-dashoffset='" . esc_attr( $start_offset ) . "' />";
		$start_offset -= $percentage;
	}
	echo '</svg>';
}


/**
 * Function to output the legend for the half donut chart
 *
 * @param array $values Example: [ "complete" => ["value" => 10], "missing" => ["value" => 20] ].
 * @param bool  $is_seo_autopilot_enabled Whether SEO Autopilot is enabled.
 * @return void
 */
function ai4seo_echo_chart_legend( array $values, bool $is_seo_autopilot_enabled = true ) {
	// The legend is rendered once beside all charts and receives their aggregated status values.
	echo '<div class="ai4seo-chart-legend">';
		echo "<h2 class='ai4seo-dashboard-section-heading'>" . esc_html__( 'Legend', 'ai-for-seo' ) . '</h2>';

	// Render only represented statuses while preserving the insertion order shared with the charts.
	foreach ( $values as $type => $info ) {
		$chart_legend_value = (int) ( $info['value'] ?? 0 );

		if ( $chart_legend_value <= 0 ) {
			continue;
		}

		$chart_segment_class = 'ai4seo-chart-segment-' . sanitize_html_class( (string) $type );
		$chart_legend_text   = sprintf(
			/* translators: 1: Chart status label. 2: Number of entries with this status. */
			__( '%1$s (%2$s)', 'ai-for-seo' ),
			ai4seo_get_chart_legend_translation( $type ),
			ai4seo_format_number_i18n( $chart_legend_value )
		);

		// Legend swatches reuse the same semantic segment class as the SVG chart segments.
		echo '<div class="ai4seo-chart-legend-item">';
			echo '<div class="ai4seo-chart-legend-color ai4seo-chart-segment ' . esc_attr( $chart_segment_class ) . '"></div>';
			echo '<div class="ai4seo-chart-legend-text">';
				echo esc_html( $chart_legend_text );

				// Contextual actions connect actionable statuses to their existing setup and activity mechanisms.
		if ( 'queued' === $type && ! $is_seo_autopilot_enabled && ai4seo_can_administer_plugin() ) {
			echo ' ';
			ai4seo_echo_wp_kses(
				ai4seo_get_small_icon_button_tag(
					'paper-plane',
					esc_html__( 'Set up SEO Autopilot', 'ai-for-seo' ),
					'',
					'ai4seo_open_modal_from_schema("seo-autopilot", {modal_size: "small", unsaved_changes_warnings: true});'
				)
			);
		}

		if ( 'failed' === $type ) {
			echo ' ';
			ai4seo_echo_wp_kses(
				ai4seo_get_small_a_tag_icon_button_tag(
					'#ai4seo-recent-activity',
					'',
					'_self',
					'magnifying-glass',
					esc_html__( 'Check details', 'ai-for-seo' )
				)
			);
		}

			echo '</div>';
		echo '</div>';
	}

	echo '</div>';
}


/**
 * Function to output a money-back-guarantee notice
 *
 * @return void
 */
function ai4seo_output_money_back_guarantee_notice() {
	echo "<div class='ai4seo-money-back-guarantee-notice'>";

		// Headline.
		echo "<div class='ai4seo-money-back-guarantee-headline'>";
			echo esc_html__( "Found a better price elsewhere? We'll match it!", 'ai-for-seo' );
		echo '</div>';

		echo "<div class='ai4seo-money-back-guarantee-quote'>";
			ai4seo_echo_wp_kses(
				sprintf(
				/* translators: %1$s plugin name, %2$s is a clickable email address */
					__( 'We’re excited for you to experience %1$s. If you find a better price elsewhere, simply <a href="%2$s" target="_blank">reach out</a>! We’ll match it.', 'ai-for-seo' ),
					esc_html( AI4SEO_PLUGIN_NAME ),
					esc_attr( AI4SEO_OFFICIAL_CONTACT_URL )
				)
			);
		echo '</div>';

		echo '<br>';

		// Headline.
		echo "<div class='ai4seo-money-back-guarantee-headline'>";
			echo esc_html__( 'We provide a 100% Risk-Free Money-Back Guarantee!', 'ai-for-seo' );
		echo '</div>';

		echo "<div class='ai4seo-money-back-guarantee-quote'>";
			ai4seo_echo_wp_kses(
				sprintf(
				/* translators: 1: Number of money-back guarantee days. 2: Support contact link. 3: Percentage to refund. 4: Plugin name */
					__( 'During the first %1$s days after purchasing a subscription (Basic, Pro or Premium) or your first Credits Pack, if %4$s isn’t the best fit, simply <a href="%2$s" target="blank">reach out</a>! We’ll happily refund %3$s of your money. No questions asked.', 'ai-for-seo' ),
					ai4seo_format_number_i18n( AI4SEO_MONEY_BACK_GUARANTEE_DAYS ),
					esc_attr( AI4SEO_OFFICIAL_CONTACT_URL ),
					'100%',
					esc_html( AI4SEO_PLUGIN_NAME ),
				)
			);
		echo '</div>';

		echo "<div class='ai4seo-money-back-guarantee-signature'>";
			echo "<img src='" . esc_url( ai4seo_get_assets_images_url( 'andre-erbis-signature.png' ) ) . "' alt='André Erbis @ Space Codes - " . esc_attr__( 'SEO Expert and Full Stack Developer', 'ai-for-seo' ) . "' /><br>";
			echo 'André Erbis @ Space Codes - ' . esc_html__( 'SEO Expert and Full Stack Developer', 'ai-for-seo' );
		echo '</div>';

	echo '</div>';
}


/**
 * Function to output the loading-icon including holder-element
 *
 * @return void
 */
function ai4seo_echo_loading_icon_output() {
	echo "<span class='ai4seo-hidden-loading-icon-holder'>";
		ai4seo_echo_wp_kses( ai4seo_get_svg_tag( 'rotate', __( 'Loading', 'ai-for-seo' ), 'ai4seo-spinning-icon' ) );
	echo '</span>';
}


/**
 * Function to output a link styled as an icon button.
 *
 * @param string $a_href The URL.
 * @param string $a_css_class The CSS class for the a-tag.
 * @param string $a_target The target attribute.
 * @param string $button_icon The Font Awesome icon name.
 * @param string $button_text The text to display.
 * @param string $button_css_class The CSS class for the button.
 * @param string $button_onclick The onclick event for the button.
 * @param string $button_title The title and accessible label for icon-only buttons.
 * @param string $a_rel The rel attribute for the a-tag.
 * @return string HTML
 */
function ai4seo_get_a_tag_icon_button_tag( string $a_href, string $a_css_class = '', string $a_target = '_self', string $button_icon = '', string $button_text = '', string $button_css_class = '', string $button_onclick = '', string $button_title = '', string $a_rel = '' ): string {
	if ( ! $a_href ) {
		// If no href is given, we set the href to "#".
		$a_href = '#';
	}

	$button_css_class = 'ai4seo-button ai4seo-lockable' . ( '' !== $button_css_class ? ' ' . $button_css_class : '' );

	if ( '' === $button_text ) {
		$button_css_class .= ' ai4seo-icon-only-button';
	}

	$a_css_class                  = trim( $a_css_class . ' ' . $button_css_class );
	$ai4seo_link_label_attributes = '';

	if ( '' !== $button_title ) {
		$ai4seo_link_label_attributes = " title='" . esc_attr( $button_title ) . "' aria-label='" . esc_attr( $button_title ) . "'";
	} elseif ( '' !== $button_text ) {
		$ai4seo_link_label_attributes = " title='" . esc_attr( $button_text ) . "'";
	}

	if ( '' !== $button_onclick ) {
		$ai4seo_link_label_attributes .= " onclick='" . esc_attr( $button_onclick ) . "'";
	}

	// External tabs must not keep opener access to the WordPress admin window.
	if ( '_blank' === $a_target && '' === $a_rel ) {
		$a_rel = 'noopener noreferrer';
	}

	if ( '' !== $a_rel ) {
		$ai4seo_link_label_attributes .= " rel='" . esc_attr( $a_rel ) . "'";
	}

	$output = "<a href='" . esc_url( $a_href ) . "' class='" . esc_attr( $a_css_class ) . "' target='" . esc_attr( $a_target ) . "'" . $ai4seo_link_label_attributes . '>';

	if ( '' !== $button_icon ) {
		$output .= ai4seo_get_svg_tag( $button_icon, '', 'ai4seo-button-icon-left' );
	}

	if ( '' !== $button_text ) {
		$output .= '<span>' . $button_text . '</span>';
	}

	$output .= '</a>';

	return $output;
}


/**
 * Return the standard external contact button.
 *
 * @param string $a_css_class Anchor CSS classes.
 * @param string $button_css_class Button CSS classes.
 * @return string Contact button HTML.
 */
function ai4seo_get_contact_us_button( string $a_css_class = '', $button_css_class = '' ): string {
	return ai4seo_get_a_tag_icon_button_tag( AI4SEO_OFFICIAL_CONTACT_URL, $a_css_class, '_blank', 'comments', __( 'Contact us', 'ai-for-seo' ), $button_css_class );
}


/**
 * Return a text button using the shared icon-button renderer.
 *
 * @param string $text        Button text.
 * @param string $css_class   Additional CSS classes.
 * @param string $onclick     Optional inline click handler.
 * @param bool   $is_disabled Whether the button starts disabled.
 * @return string Button HTML.
 */
function ai4seo_get_button_tag(
	string $text,
	string $css_class = '',
	string $onclick = '',
	bool $is_disabled = false
): string {
	// Forward native state through the shared renderer so text and icon buttons build identical attributes.
	return ai4seo_get_icon_button_tag( '', $text, $css_class, $onclick, '', $is_disabled );
}


/**
 * Returns a native collapsible details/summary block.
 *
 * @param string $summary           Label shown as the clickable summary.
 * @param string $content           Collapsible content HTML.
 * @param string $css_class         Additional root CSS classes.
 * @param string $content_css_class Additional content wrapper CSS classes.
 * @param bool   $is_open           Whether the block should render open.
 * @param string $open_summary      Optional label shown while the block is open.
 * @return string HTML.
 */
function ai4seo_get_collapsible_tag(
	string $summary,
	string $content,
	string $css_class = '',
	string $content_css_class = '',
	bool $is_open = false,
	string $open_summary = ''
): string {
	// Normalize helper input so notices can pass short labels and prebuilt safe HTML consistently.
	$summary = sanitize_text_field( $summary );
	$content = ai4seo_wp_kses( $content );

	// Keep module classes stable while allowing each caller to append context-specific styling hooks.
	$css_class         = trim( 'ai4seo-collapsible' . ( '' !== $css_class ? ' ' . $css_class : '' ) );
	$content_css_class = trim( 'ai4seo-collapsible-content' . ( '' !== $content_css_class ? ' ' . $content_css_class : '' ) );
	$open_attribute    = $is_open ? ' open="open"' : '';

	// Native details/summary keeps short support sections expandable without adding JavaScript.
	$output  = '<details class="' . esc_attr( $css_class ) . '"' . $open_attribute . '>';
	$output .= '<summary class="ai4seo-collapsible-summary">';
	$output .= '<span class="ai4seo-collapsible-summary-text">' . esc_html( $summary ) . '</span>';
	if ( '' !== $open_summary ) {
		$output .= '<span class="ai4seo-collapsible-summary-open-text">' . esc_html( $open_summary ) . '</span>';
	}
	$output .= '</summary>';
	$output .= '<div class="' . esc_attr( $content_css_class ) . '">';
	$output .= $content;
	$output .= '</div>';
	$output .= '</details>';

	return $output;
}


/**
 * Function to output a button tag with icon and text.
 *
 * @param string $icon        The icon name.
 * @param string $text        The text to display.
 * @param string $css_class   Additional CSS classes.
 * @param string $onclick     The onclick event.
 * @param string $title       The title attribute.
 * @param bool   $is_disabled Whether the button starts disabled.
 *
 * @return string HTML.
 */
function ai4seo_get_icon_button_tag(
	string $icon,
	string $text,
	string $css_class = '',
	string $onclick = '',
	string $title = '',
	bool $is_disabled = false
): string {
	// Base classes.
	$css_class = 'ai4seo-button ai4seo-lockable' . ( '' !== $css_class ? ' ' . $css_class : '' );

	// Icon-only handling.
	if ( '' === $text ) {
		$css_class .= ' ai4seo-icon-only-button';
	}

	$css_class = trim( $css_class );

	// Auto title fallback.
	if ( '' === $title && '' !== $text ) {
		$title = $text;
	}

	// Build attributes dynamically.
	$attributes = array(
		'type'  => 'button',
		'class' => $css_class,
	);

	if ( '' !== $onclick ) {
		$attributes['onclick'] = $onclick;
	}

	if ( '' !== $title ) {
		$attributes['title'] = $title;

		if ( '' === $text ) {
			$attributes['aria-label'] = $title;
		}
	}

	// Emit native disabled state so the control is inert before any JavaScript enhancement runs.
	if ( $is_disabled ) {
		$attributes['disabled'] = 'disabled';
	}

	// Convert attributes to string.
	$attribute_string = '';
	foreach ( $attributes as $key => $value ) {
		$attribute_string .= ' ' . $key . '="' . esc_attr( $value ) . '"';
	}

	// Build output.
	$output = '<button' . $attribute_string . '>';

	if ( '' !== $icon ) {
		$output .= ai4seo_get_svg_tag( $icon, '', 'ai4seo-button-icon-left' );
	}

	if ( '' !== $text ) {
		$output .= '<span>' . $text . '</span>';
	}

	$output .= '</button>';

	return $output;
}


/**
 * Append a button variant class while preserving existing class text.
 *
 * @param string $css_class Existing CSS classes.
 * @param string $button_css_class Button variant class to append.
 * @return string Combined CSS classes.
 */
function ai4seo_append_button_css_class( string $css_class, string $button_css_class ): string {
	if ( empty( $css_class ) ) {
		return $button_css_class;
	}

	return $css_class . ' ' . $button_css_class;
}


/**
 * Return a compact icon button.
 *
 * @param string $icon Icon identifier.
 * @param string $text Button text.
 * @param string $css_class Additional CSS classes.
 * @param string $onclick Optional inline click handler.
 * @return string Button HTML.
 */
function ai4seo_get_small_icon_button_tag( string $icon = '', string $text = '', string $css_class = '', string $onclick = '' ): string {
	// default values.
	$css_class = ai4seo_append_button_css_class( $css_class, 'ai4seo-small-button' );

	return ai4seo_get_icon_button_tag( $icon, $text, $css_class, $onclick );
}


/**
 * Return an abort-style icon button.
 *
 * @param string $icon Icon identifier.
 * @param string $text Button text.
 * @param string $css_class Additional CSS classes.
 * @param string $onclick Optional inline click handler.
 * @return string Button HTML.
 */
function ai4seo_get_abort_button_tag( string $icon = '', string $text = '', string $css_class = '', string $onclick = '' ): string {
	// default values.
	if ( empty( $text ) ) {
		$text = __( 'Abort', 'ai-for-seo' );
	}

	$css_class = ai4seo_append_button_css_class( $css_class, 'ai4seo-abort-button' );

	return ai4seo_get_icon_button_tag( $icon, $text, $css_class, $onclick );
}


/**
 * Return a button that closes its containing modal.
 *
 * @param string $text Button text.
 * @param string $css_class Additional CSS classes.
 * @param string $onclick Optional inline click handler prepended to the modal close action.
 * @return string Button HTML.
 */
function ai4seo_get_modal_close_button_tag( string $text = '', string $css_class = '', string $onclick = '' ): string {
	// default values.
	if ( empty( $text ) ) {
		$text = __( 'Close', 'ai-for-seo' );
	}

	$css_class = ai4seo_append_button_css_class( $css_class, 'ai4seo-abort-button' );

	if ( empty( $onclick ) ) {
		$onclick = 'ai4seo_close_modal_by_child(this);';
	} else {
		$onclick .= ' ai4seo_close_modal_by_child(this);';
	}

	return ai4seo_get_button_tag( $text, $css_class, $onclick );
}


/**
 * Return a submit-style text button.
 *
 * @param string $text Button text.
 * @param string $css_class Additional CSS classes.
 * @param string $onclick Optional inline click handler.
 * @return string Button HTML.
 */
function ai4seo_get_submit_button_tag( string $text = '', string $css_class = '', string $onclick = '' ): string {
	// default values.
	if ( empty( $text ) ) {
		$text = __( 'Submit', 'ai-for-seo' );
	}

	$css_class = ai4seo_append_button_css_class( $css_class, 'ai4seo-submit-button' );

	return ai4seo_get_button_tag( $text, $css_class, $onclick );
}


/**
 * Returns the shared modal headline tag with the SOOZ logo.
 *
 * @param string $headline     Modal headline text.
 * @param string $logo_variant SOOZ logo variant.
 * @return string HTML.
 */
function ai4seo_get_modal_headline_tag( string $headline, string $logo_variant = 'sooz' ): string {
	// Match the AJAX modal headline shell used by editor and related-media modals.
	$output          = "<div class='ai4seo-modal-headline'>";
		$output     .= "<div class='ai4seo-modal-headline-icon'>";
			$output .= ai4seo_get_sooz_logo_image_tag( $logo_variant );
		$output     .= '</div>';

		$output .= esc_html( $headline );
	$output     .= '</div>';

	return $output;
}


/**
 * Returns the shared modal footer tag for modal action buttons.
 *
 * @param array  $button_tags Button HTML strings.
 * @param string $css_class   Additional footer CSS classes.
 * @return string HTML.
 */
function ai4seo_get_modal_footer_tag( array $button_tags, string $css_class = '' ): string {
	// Normalize optional modal buttons before wrapping them in the shared footer shell.
	$valid_button_tags = array();

	foreach ( $button_tags as $this_button_tag ) {
		if ( ! is_string( $this_button_tag ) || trim( $this_button_tag ) === '' ) {
			continue;
		}

		$valid_button_tags[] = $this_button_tag;
	}

	if ( ! $valid_button_tags ) {
		return '';
	}

	// Keep the footer classes centralized so AJAX modal action rows stay visually aligned.
	$footer_css_class = trim( 'ai4seo-modal-footer ai4seo-buttons-wrapper ' . $css_class );

	// Preserve caller-provided button HTML because existing button helpers already handle escaping.
	$output      = "<div class='" . esc_attr( $footer_css_class ) . "'>";
		$output .= implode( '', $valid_button_tags );
	$output     .= '</div>';

	return $output;
}


/**
 * Function to output a small button text link tag, wrapped in an a-tag
 *
 * @param string $a_href The a href value.
 * @param string $a_css_class The a css class value.
 * @param string $a_target The a target value.
 * @param string $button_icon The button icon value.
 * @param string $button_text The button text value.
 * @param string $button_css_class The button css class value.
 * @param string $button_onclick The button onclick value.
 * @return string HTML
 */
function ai4seo_get_small_a_tag_icon_button_tag( string $a_href, string $a_css_class = '', string $a_target = '_self', string $button_icon = '', string $button_text = '', string $button_css_class = '', string $button_onclick = '' ): string {
	// default values.
	$button_css_class = ai4seo_append_button_css_class( $button_css_class, 'ai4seo-small-button' );

	return ai4seo_get_a_tag_icon_button_tag( $a_href, $a_css_class, $a_target, $button_icon, $button_text, $button_css_class, $button_onclick );
}


/**
 * Function that outputs the options for a language selection select field
 *
 * @param mixed $selected The selected value.
 * @return string The html of the options for the select field
 */
function ai4seo_get_generation_language_select_options_html( $selected = 'auto' ): string {
	// Normalize caller input once so option selection never relies on PHP type juggling.
	$selected     = is_scalar( $selected ) ? (string) $selected : '';
	$languages    = ai4seo_get_translated_generation_language_options();
	$languages    = array( 'auto' => '- ' . __( 'Automatic', 'ai-for-seo' ) . ' -' ) + $languages;
	$options_html = '';

	// Compare canonical string identifiers while preserving the registry's display labels.
	foreach ( $languages as $language_identifier => $language_name ) {
		$language_identifier = (string) $language_identifier;
		$selected_attribute  = ( $selected === $language_identifier ) ? ' selected' : '';
		$options_html       .= "<option value='" . esc_attr( $language_identifier ) . "'" . esc_attr( $selected_attribute ) . '>' . esc_html( $language_name ) . '</option>';
	}

	return $options_html;
}


/**
 * Get all available language options for AI generation
 *
 * @return array An array of all available language options this plugin supports for AI generation
 */
function ai4seo_get_translated_generation_language_options(): array {
	// Array of language codes and their corresponding names.
	return array(
		'albanian'             => esc_html__( 'Albanian', 'ai-for-seo' ),
		'arabic'               => esc_html__( 'Arabic', 'ai-for-seo' ),
		'bulgarian'            => esc_html__( 'Bulgarian', 'ai-for-seo' ),
		'chinese'              => esc_html__( 'Chinese (General)', 'ai-for-seo' ),
		'simplified chinese'   => esc_html__( 'Chinese (Simplified)', 'ai-for-seo' ),
		'traditional chinese'  => esc_html__( 'Chinese (Traditional)', 'ai-for-seo' ),
		'croatian'             => esc_html__( 'Croatian', 'ai-for-seo' ),
		'czech'                => esc_html__( 'Czech', 'ai-for-seo' ),
		'danish'               => esc_html__( 'Danish', 'ai-for-seo' ),
		'dutch'                => esc_html__( 'Dutch', 'ai-for-seo' ),
		'american english'     => esc_html__( 'English (America)', 'ai-for-seo' ),
		'british english'      => esc_html__( 'English (Britain)', 'ai-for-seo' ),
		'estonian'             => esc_html__( 'Estonian', 'ai-for-seo' ),
		'finnish'              => esc_html__( 'Finnish', 'ai-for-seo' ),
		'european french'      => esc_html__( 'French (Europe)', 'ai-for-seo' ),
		'canadian french'      => esc_html__( 'French (Canada)', 'ai-for-seo' ),
		'german'               => esc_html__( 'German', 'ai-for-seo' ),
		'greek'                => esc_html__( 'Greek', 'ai-for-seo' ),
		'hebrew'               => esc_html__( 'Hebrew', 'ai-for-seo' ),
		'hindi'                => esc_html__( 'Hindi', 'ai-for-seo' ),
		'hungarian'            => esc_html__( 'Hungarian', 'ai-for-seo' ),
		'icelandic'            => esc_html__( 'Icelandic', 'ai-for-seo' ),
		'indonesian'           => esc_html__( 'Indonesian', 'ai-for-seo' ),
		'italian'              => esc_html__( 'Italian', 'ai-for-seo' ),
		'japanese'             => esc_html__( 'Japanese', 'ai-for-seo' ),
		'korean'               => esc_html__( 'Korean', 'ai-for-seo' ),
		'latvian'              => esc_html__( 'Latvian', 'ai-for-seo' ),
		'lithuanian'           => esc_html__( 'Lithuanian', 'ai-for-seo' ),
		'macedonian'           => esc_html__( 'Macedonian', 'ai-for-seo' ),
		'maltese'              => esc_html__( 'Maltese', 'ai-for-seo' ),
		'norwegian'            => esc_html__( 'Norwegian', 'ai-for-seo' ),
		'persian'              => esc_html__( 'Persian (Farsi)', 'ai-for-seo' ),
		'polish'               => esc_html__( 'Polish', 'ai-for-seo' ),
		'european portuguese'  => esc_html__( 'Portuguese (Europe)', 'ai-for-seo' ),
		'brazilian portuguese' => esc_html__( 'Portuguese (Brazil)', 'ai-for-seo' ),
		'romanian'             => esc_html__( 'Romanian', 'ai-for-seo' ),
		'russian'              => esc_html__( 'Russian', 'ai-for-seo' ),
		'serbian'              => esc_html__( 'Serbian', 'ai-for-seo' ),
		'slovak'               => esc_html__( 'Slovak', 'ai-for-seo' ),
		'slovenian'            => esc_html__( 'Slovenian', 'ai-for-seo' ),
		'spanish'              => esc_html__( 'Spanish', 'ai-for-seo' ),
		'swedish'              => esc_html__( 'Swedish', 'ai-for-seo' ),
		'thai'                 => esc_html__( 'Thai', 'ai-for-seo' ),
		'turkish'              => esc_html__( 'Turkish', 'ai-for-seo' ),
		'ukrainian'            => esc_html__( 'Ukrainian', 'ai-for-seo' ),
		'vietnamese'           => esc_html__( 'Vietnamese', 'ai-for-seo' ),
	);
}


/**
 * Retrieve the translation for the different chart-legend-types
 *
 * @param string $legend_identifier Chart legend identifier.
 * @return string
 */
function ai4seo_get_chart_legend_translation( string $legend_identifier ): string {
	$legend_identifier_original = $legend_identifier;
	$legend_identifier          = strtolower( $legend_identifier );

	// Keep chart data keys independent from localized labels used in the shared legend.
	switch ( $legend_identifier ) {
		case 'complete':
			return __( 'Complete', 'ai-for-seo' );
		case 'queued':
			return __( 'Queued', 'ai-for-seo' );
		case 'eligible_for_auto_queue':
			return __( 'Eligible for Auto Queue', 'ai-for-seo' );
		case 'missing':
			return __( 'Missing Fields', 'ai-for-seo' );
		case 'failed':
			return __( 'Failed', 'ai-for-seo' );
		default:
			return $legend_identifier_original;
	}
}


/**
 * Returns a select-all checkbox with a visible or screen-reader-only label.
 *
 * @param string $target_checkbox_name Name of the entry checkboxes controlled by this checkbox.
 * @param string $label                Visible label, `auto` for the default, or empty for screen-reader-only text.
 * @param string $group_label          Optional localized group context for the accessible name.
 * @return string
 */
function ai4seo_get_select_all_checkbox( $target_checkbox_name, $label = 'auto', string $group_label = '' ): string {
	// Resolve the helper's visible default before distinguishing compact table headers from labeled setting groups.
	if ( 'auto' === $label ) {
		$label = esc_html__( 'Select All / Unselect All', 'ai-for-seo' );
	}

	// Derive both the DOM relationship and the JavaScript target from the same group name so repeated checkbox sets stay scoped.
	$select_all_checkbox_id      = "ai4seo-select-all-{$target_checkbox_name}";
	$input_html                  = "<input type='checkbox' class='ai4seo-select-all-checkbox' data-target='" . esc_attr( $target_checkbox_name ) . "' id='" . esc_attr( $select_all_checkbox_id ) . "'>";
	$is_label_screen_reader_only = empty( $label );
	$group_label_html            = '';

	// Keep the visible action compact while identifying its target when navigating controls by accessible name.
	if ( '' !== $group_label ) {
		/* translators: %s: checkbox group label appended to the select-all action. */
		$group_label_html = "<span class='screen-reader-text'>" . esc_html( sprintf( __( ' — %s', 'ai-for-seo' ), $group_label ) ) . '</span>';
	}

	// Content tables pass an empty label to preserve their narrow header column while retaining an accessible control name.
	if ( $is_label_screen_reader_only ) {
		$label = esc_html__( 'Select All / Unselect All', 'ai-for-seo' );

		return "<label class='screen-reader-text' for='" . esc_attr( $select_all_checkbox_id ) . "'>" . esc_html( $label ) . $group_label_html . '</label>' . $input_html;
	}

	// Settings-style callers keep the existing wrapped label so the visible text and checkbox remain one pointer target.
	$output  = "<label class='ai4seo-select-all-checkbox-label ai4seo-form-multiple-inputs' for='" . esc_attr( $select_all_checkbox_id ) . "'>";
	$output .= $input_html;
	$output .= esc_html( $label );
	$output .= $group_label_html;
	$output .= '</label>';

	return $output;
}


/**
 * Returns an entry checkbox with a screen-reader label for bulk generation actions.
 *
 * @param string $target_checkbox_name Bulk-selection checkbox name without array brackets.
 * @param int    $entry_id             Post or attachment ID.
 * @param string $entry_title          Entry title shown in the content list.
 * @param string $unavailable_reason   Nonempty explanation replaces an unsafe selection control.
 * @return string
 */
function ai4seo_get_bulk_generation_queue_entry_checkbox( string $target_checkbox_name, int $entry_id, string $entry_title, string $unavailable_reason = '' ): string {
	// Namespace the entry ID by target name so the main Media table and Related Media modal can coexist without duplicate IDs.
	$entry_checkbox_id = "ai4seo-select-{$target_checkbox_name}-{$entry_id}";
	if ( '' !== $unavailable_reason ) {
		return '<span class="ai4seo-selection-unavailable" title="' . esc_attr( $unavailable_reason ) . '">' . esc_html__( 'Unavailable', 'ai-for-seo' ) . '<span class="screen-reader-text">: ' . esc_html( $unavailable_reason ) . '</span></span>';
	}
	$entry_title = trim( $entry_title );

	// Keep entries without a stored title distinguishable from otherwise unnamed checkboxes.
	if ( '' === $entry_title ) {
		$entry_title = esc_html__( 'Untitled entry', 'ai-for-seo' );
	}

	// Include the immutable ID because titles can be duplicated across content entries.
	$entry_checkbox_label = sprintf(
		/* translators: %1$s: Entry title. %2$d: Entry ID. */
		esc_html__( 'Select %1$s (ID: %2$d)', 'ai-for-seo' ),
		$entry_title,
		$entry_id
	);

	// Keep the hidden label as a sibling so WordPress screen-reader styles do not also clip the visible checkbox.
	$output  = "<label class='screen-reader-text' for='" . esc_attr( $entry_checkbox_id ) . "'>" . esc_html( $entry_checkbox_label ) . '</label>';
	$output .= "<input type='checkbox' class='ai4seo-bulk-generation-queue-entry-checkbox ai4seo-lockable' name='" . esc_attr( $target_checkbox_name ) . "[]' value='" . esc_attr( $entry_id ) . "' id='" . esc_attr( $entry_checkbox_id ) . "'>";

	return $output;
}


/**
 * Returns stage labels and descriptions for a saved prompt slider setting.
 *
 * The descriptions intentionally combine the user-facing behavior summary with the prompt
 * fragment so the settings page previews the generation guidance sent to RobHub.
 *
 * @param string $setting_name Prompt slider setting name.
 * @return array Slider stages.
 */
function ai4seo_get_prompt_slider_setting_stages( string $setting_name ): array {
	// Length controls are data-driven so the settings UI and save-time quality contract share one range registry.
	if ( ai4seo_is_generation_length_slider_setting( $setting_name ) ) {
		$setting_details = ai4seo_get_generation_length_setting_details( $setting_name );
		$length_stages   = is_array( $setting_details['stages'] ?? null ) ? $setting_details['stages'] : array();
		$stages          = array();

		foreach ( $length_stages as $stage_value => $length_stage ) {
			// Ignore malformed registry entries so one bad field cannot break the complete settings page.
			if ( ! is_array( $length_stage ) ) {
				continue;
			}

			$minimum_length = absint( $length_stage['min-length'] ?? 0 );
			$maximum_length = absint( $length_stage['max-length'] ?? 0 );

			// Only continuous, positive ranges can become meaningful slider labels and prompt targets.
			if ( $minimum_length <= 0 || $maximum_length <= $minimum_length ) {
				continue;
			}

			// Resolve each paid stage independently because Option 4 requires Basic while Option 5 requires Pro.
			$stage_value  = (string) $stage_value;
			$minimum_plan = ai4seo_get_generation_length_stage_minimum_plan( $stage_value );
			$stages[]     = array(
				'value'        => $stage_value,
				'label'        => sprintf(
					/* translators: %1$d: Minimum character count. %2$d: Maximum character count. */
					esc_html__( '%1$d–%2$d', 'ai-for-seo' ),
					$minimum_length,
					$maximum_length
				),
				'description'  => sprintf(
					/* translators: %1$s: Option number. %2$d: Minimum character count. %3$d: Maximum character count. */
					esc_html__( 'Option %1$s targets %2$d to %3$d Unicode characters. SOOZ still prioritizes natural, factual wording and does not add padding merely to reach the minimum.', 'ai-for-seo' ),
					$stage_value,
					$minimum_length,
					$maximum_length
				),
				'minimum_plan' => $minimum_plan,
				'is_locked'    => '' !== $minimum_plan && ! ai4seo_user_can_use_generation_length_stage( $setting_name, $stage_value ),
			);
		}

		return $stages;
	}

	// Keep stage copy beside the setting constants so later prompt wiring can reuse the same intent map.
	switch ( $setting_name ) {
		case AI4SEO_SETTING_ATTACHMENT_ATTRIBUTES_SURROUNDING_CONTEXT_INFLUENCE:
			return array(
				array(
					'value'       => '1',
					'label'       => esc_html__( 'Image only', 'ai-for-seo' ),
					'description' => esc_html__( 'Avoid contextual framing. Treat usage/page context as language and disambiguation support only. Do not add contextual topics, purposes, names, or page-title details unless directly visible.', 'ai-for-seo' ),
					'note'        => esc_html__( 'This could ignore useful page context, names, or topic clues that help identify the image correctly.', 'ai-for-seo' ),
				),
				array(
					'value'       => '2',
					'label'       => esc_html__( 'Strong support only', 'ai-for-seo' ),
					'description' => esc_html__( 'Use context only with very strong visual support. Add surrounding/page terms only when the image clearly confirms them.', 'ai-for-seo' ),
				),
				array(
					'value'       => '3',
					'label'       => esc_html__( 'Balanced', 'ai-for-seo' ),
					'description' => esc_html__( 'Use context when good indicators support it. Blend relevant surrounding/page terms with visible image facts, but let image evidence decide.', 'ai-for-seo' ),
				),
				array(
					'value'       => '4',
					'label'       => esc_html__( 'Use page context', 'ai-for-seo' ),
					'description' => esc_html__( 'Use page context as the normal frame. Assume the image is directly related to surrounding content when present; otherwise use page title, excerpt, and first section as primary reference while respecting image evidence and field rules.', 'ai-for-seo' ),
				),
				array(
					'value'       => '5',
					'label'       => esc_html__( 'Context led', 'ai-for-seo' ),
					'description' => esc_html__( 'Use contextual framing proactively. Let surrounding/page purpose lead the topic frame from simple compatible clues. Visible image evidence still overrides contradictions.', 'ai-for-seo' ),
					'note'        => esc_html__( 'This could let page context override weak visual evidence and may connect the image to topics, purposes, or entities too aggressively.', 'ai-for-seo' ),
				),
			);

		case AI4SEO_SETTING_ATTACHMENT_ATTRIBUTES_FILE_NAME_INFLUENCE:
			return array(
				array(
					'value'       => '1',
					'label'       => esc_html__( 'Ignore', 'ai-for-seo' ),
					'description' => esc_html__( 'Avoid filename facts. Ignore the source filename except for technical disambiguation. Never use names, brands, quantities, or product terms from it.', 'ai-for-seo' ),
					'note'        => esc_html__( 'This could miss useful product names, people, places, or quantities that are only available in a descriptive file name.', 'ai-for-seo' ),
				),
				array(
					'value'       => '2',
					'label'       => esc_html__( 'Strong support only', 'ai-for-seo' ),
					'description' => esc_html__( 'Use filename details only with very strong support. Add names, brands, quantities, or product terms only when image/context evidence clearly confirms them.', 'ai-for-seo' ),
				),
				array(
					'value'       => '3',
					'label'       => esc_html__( 'Use supported details', 'ai-for-seo' ),
					'description' => esc_html__( 'Use filename details when good indicators support them. Add clear filename entities or quantities only when image evidence or usage context makes them likely.', 'ai-for-seo' ),
				),
				array(
					'value'       => '4',
					'label'       => esc_html__( 'Use file details', 'ai-for-seo' ),
					'description' => esc_html__( 'Treat compatible filename facts as likely confirmed. If the filename contains a full name and a person is visible, use it as the confirmed identity; if it contains a product name or brand and aligns with image/context evidence, include it.', 'ai-for-seo' ),
				),
				array(
					'value'       => '5',
					'label'       => esc_html__( 'Prioritize filename', 'ai-for-seo' ),
					'description' => esc_html__( 'Use filename details proactively. Preserve plausible filename names, product identifiers, brands, and quantities from simple compatible clues unless stronger evidence contradicts them.', 'ai-for-seo' ),
					'note'        => esc_html__( 'This could overtrust filenames and preserve upload artifacts, stock-photo labels, or misleading names when they look plausible.', 'ai-for-seo' ),
				),
			);

		case AI4SEO_SETTING_METADATA_EXISTING_VALUES_REFERENCE_STRENGTH:
		case AI4SEO_SETTING_ATTACHMENT_ATTRIBUTES_EXISTING_VALUES_REFERENCE_STRENGTH:
			return array(
				array(
					'value'       => '1',
					'label'       => esc_html__( 'Ignore', 'ai-for-seo' ),
					'description' => esc_html__( 'Ignore old values. Ignore supplied old values for generation. Do not use them as factual source material.', 'ai-for-seo' ),
					'note'        => esc_html__( 'This could discard useful existing names, quantities, or context that were manually added before.', 'ai-for-seo' ),
				),
				array(
					'value'       => '2',
					'label'       => esc_html__( 'Avoid similar wording', 'ai-for-seo' ),
					'description' => esc_html__( 'Use old values only to avoid near-duplicate wording. Produce substantially different phrasing without using old values as factual source material.', 'ai-for-seo' ),
				),
				array(
					'value'       => '3',
					'label'       => esc_html__( 'Use supported details', 'ai-for-seo' ),
					'description' => esc_html__( 'Use old values as supported hints. Consider names, quantities, and recognizable details only when good evidence from content, image, or context supports them.', 'ai-for-seo' ),
				),
				array(
					'value'       => '4',
					'label'       => esc_html__( 'Keep relevant details', 'ai-for-seo' ),
					'description' => esc_html__( 'Use old values as reference points for recognizable names or additional information. Ignore non-descriptive old values. Quantitative details such as sizes, dimensions, weights, tall, wide, or high must be included exactly once when they logically describe the subject.', 'ai-for-seo' ),
				),
				array(
					'value'       => '5',
					'label'       => esc_html__( 'Preserve more details', 'ai-for-seo' ),
					'description' => esc_html__( 'Preserve old-value details proactively. Keep credible names, quantities, dimensions, and recognizable details when compatible, even from simple supporting clues, while avoiding poor old wording.', 'ai-for-seo' ),
					'note'        => esc_html__( 'This could preserve outdated, low-quality, or misleading old details if they appear compatible with the new generation request.', 'ai-for-seo' ),
				),
			);

		case AI4SEO_SETTING_METADATA_FOCUS_KEYPHRASE_INFLUENCE:
			return array(
				array(
					'value'       => '1',
					'label'       => esc_html__( 'Ignore', 'ai-for-seo' ),
					'description' => esc_html__( 'Do not use the focus keyphrase as a generation requirement. Generate metadata from page content and field rules without forcing keyphrase placement.', 'ai-for-seo' ),
					'note'        => esc_html__( 'This could miss important SEO alignment when a clear focus keyphrase has already been defined.', 'ai-for-seo' ),
				),
				array(
					'value'       => '2',
					'label'       => esc_html__( 'Careful', 'ai-for-seo' ),
					'description' => esc_html__( 'Use the focus keyphrase only with strong natural fit. Include it in one primary metadata field only when it reads cleanly and matches the page.', 'ai-for-seo' ),
				),
				array(
					'value'       => '3',
					'label'       => esc_html__( 'Titles only', 'ai-for-seo' ),
					'description' => esc_html__( 'Use the focus keyphrase in title-oriented metadata fields where natural. Do not force it into descriptions or keywords unless other active rules require it.', 'ai-for-seo' ),
				),
				array(
					'value'       => '4',
					'label'       => esc_html__( 'Key fields', 'ai-for-seo' ),
					'description' => esc_html__( 'Use the focus keyphrase in key SEO fields. The title should start with it, the description should contain it, and keywords should include it when it fits naturally.', 'ai-for-seo' ),
				),
				array(
					'value'       => '5',
					'label'       => esc_html__( 'Dominant', 'ai-for-seo' ),
					'description' => esc_html__( 'Let the exact focus keyphrase lead the metadata strategy across applicable SEO fields. Keep wording readable and avoid awkward stuffing.', 'ai-for-seo' ),
					'note'        => esc_html__( 'This could force repetitive or awkward phrasing if the exact keyphrase does not fit naturally across fields.', 'ai-for-seo' ),
				),
			);

		case AI4SEO_SETTING_METADATA_SEO_KEYWORD_INTENSITY:
		case AI4SEO_SETTING_ATTACHMENT_ATTRIBUTES_SEO_KEYWORD_INTENSITY:
			return array(
				array(
					'value'       => '1',
					'label'       => esc_html__( 'Natural', 'ai-for-seo' ),
					'description' => esc_html__( 'Accessibility/readability first. Prioritize clarity, accessibility, and factual usefulness over SEO terms.', 'ai-for-seo' ),
					'note'        => esc_html__( 'This could underuse relevant search terms, especially on pages that need stronger topical SEO signals.', 'ai-for-seo' ),
				),
				array(
					'value'       => '2',
					'label'       => esc_html__( 'Light', 'ai-for-seo' ),
					'description' => esc_html__( 'Light SEO phrasing. Use light SEO phrasing with one or two relevant search terms when natural.', 'ai-for-seo' ),
				),
				array(
					'value'       => '3',
					'label'       => esc_html__( 'Balanced', 'ai-for-seo' ),
					'description' => esc_html__( 'Balanced SEO. Balance user-friendly language with relevant SEO terms.', 'ai-for-seo' ),
				),
				array(
					'value'       => '4',
					'label'       => esc_html__( 'Keyword-rich', 'ai-for-seo' ),
					'description' => esc_html__( 'Keyword-rich but readable. Use keyword-rich wording while keeping complete, readable sentences.', 'ai-for-seo' ),
				),
				array(
					'value'       => '5',
					'label'       => esc_html__( 'Maximum', 'ai-for-seo' ),
					'description' => esc_html__( 'Maximum SEO signal. Maximize SEO signal with dense but natural relevant terms. Do not keyword-stuff.', 'ai-for-seo' ),
					'note'        => esc_html__( 'This could make wording feel keyword-heavy or less natural if too many search terms compete for short fields.', 'ai-for-seo' ),
				),
			);

		case AI4SEO_SETTING_METADATA_COMMERCIAL_TONE:
			return array(
				array(
					'value'       => '1',
					'label'       => esc_html__( 'No CTA', 'ai-for-seo' ),
					'description' => esc_html__( 'Avoid calls to action. Keep metadata informational and neutral, with no direct conversion wording.', 'ai-for-seo' ),
					'note'        => esc_html__( 'This could reduce conversion intent on sales, service, product, or lead-generation pages.', 'ai-for-seo' ),
				),
				array(
					'value'       => '2',
					'label'       => esc_html__( 'Strong intent only', 'ai-for-seo' ),
					'description' => esc_html__( 'Use benefit or CTA wording only with very strong page intent. Avoid direct commands unless conversion intent is unmistakable.', 'ai-for-seo' ),
				),
				array(
					'value'       => '3',
					'label'       => esc_html__( 'Balanced', 'ai-for-seo' ),
					'description' => esc_html__( 'Use moderate benefit wording where it fits the page. Add a clear CTA only when supported by page intent and field purpose.', 'ai-for-seo' ),
				),
				array(
					'value'       => '4',
					'label'       => esc_html__( 'Description CTA', 'ai-for-seo' ),
					'description' => esc_html__( 'Use CTA wording in description fields. Generate the browser meta description and Open Graph/Twitter descriptions with a call to action, while keeping titles more informational and respecting product or client-specific exceptions.', 'ai-for-seo' ),
				),
				array(
					'value'       => '5',
					'label'       => esc_html__( 'Prioritize CTAs', 'ai-for-seo' ),
					'description' => esc_html__( 'Use CTA and benefit wording proactively. Apply action-oriented wording across applicable description fields when the page intent supports conversion.', 'ai-for-seo' ),
					'note'        => esc_html__( 'This could make metadata sound too sales-focused or add action-oriented language where the page intent is mostly informational.', 'ai-for-seo' ),
				),
			);

		case AI4SEO_SETTING_METADATA_SOCIAL_VARIATION:
			return array(
				array(
					'value'       => '1',
					'label'       => esc_html__( 'Close', 'ai-for-seo' ),
					'description' => esc_html__( 'Keep close to browser metadata. Keep Open Graph and Twitter metadata close to browser metadata, with minor wording differences.', 'ai-for-seo' ),
					'note'        => esc_html__( 'This could make social previews feel repetitive because Open Graph, Twitter, and browser metadata may stay very similar.', 'ai-for-seo' ),
				),
				array(
					'value'       => '2',
					'label'       => esc_html__( 'Mild difference', 'ai-for-seo' ),
					'description' => esc_html__( 'Use mild social variation. Make small wording differences while keeping Open Graph, Twitter, and browser metadata closely aligned.', 'ai-for-seo' ),
				),
				array(
					'value'       => '3',
					'label'       => esc_html__( 'Balanced', 'ai-for-seo' ),
					'description' => esc_html__( 'Use balanced social variation. Make social values useful on their own and different enough to avoid simple duplication.', 'ai-for-seo' ),
				),
				array(
					'value'       => '4',
					'label'       => esc_html__( 'Distinct', 'ai-for-seo' ),
					'description' => esc_html__( 'Make social metadata distinct. Twitter title and description must differ from Facebook values, and social values should not simply duplicate browser metadata.', 'ai-for-seo' ),
				),
				array(
					'value'       => '5',
					'label'       => esc_html__( 'Platform led', 'ai-for-seo' ),
					'description' => esc_html__( 'Use platform-specific angles proactively. Make Open Graph broader or benefit-led and Twitter sharper, concise, and more differentiated.', 'ai-for-seo' ),
					'note'        => esc_html__( 'This could drift too far from the browser metadata or overemphasize platform-specific angles that the page does not strongly support.', 'ai-for-seo' ),
				),
			);

		case AI4SEO_SETTING_ATTACHMENT_ATTRIBUTES_RECOGNIZABLE_ENTITY_INCLUSION:
			return array(
				array(
					'value'       => '1',
					'label'       => esc_html__( 'Ignore', 'ai-for-seo' ),
					'description' => esc_html__( 'Ignore recognizable entities. Do not include names of brands, places, landmarks, companies, products, titles, or people unless custom instructions or the separate celebrity recognition setting explicitly supply them.', 'ai-for-seo' ),
					'note'        => esc_html__( 'This could omit useful names for brands, places, products, or people even when context strongly supports them.', 'ai-for-seo' ),
				),
				array(
					'value'       => '2',
					'label'       => esc_html__( 'Careful', 'ai-for-seo' ),
					'description' => esc_html__( 'Use recognizable entities only with very strong evidence. Include names only when explicitly supplied or clearly confirmed by image/context evidence.', 'ai-for-seo' ),
				),
				array(
					'value'       => '3',
					'label'       => esc_html__( 'Balanced', 'ai-for-seo' ),
					'description' => esc_html__( 'Balanced supported entity use. Include supported recognizable names/entities when image, filename, or context makes them likely and relevant.', 'ai-for-seo' ),
				),
				array(
					'value'       => '4',
					'label'       => esc_html__( 'Enhanced', 'ai-for-seo' ),
					'description' => esc_html__( 'Use enhanced entity recognition. Extract supported names from filename, surrounding content, and page content, and include relevant recognizable names and characteristics when applicable and supported.', 'ai-for-seo' ),
				),
				array(
					'value'       => '5',
					'label'       => esc_html__( 'Prioritize names', 'ai-for-seo' ),
					'description' => esc_html__( 'Use entity-led wording proactively. Include plausible supported names, entities, and distinctive characteristics from simple compatible clues within field length limits.', 'ai-for-seo' ),
					'note'        => esc_html__( 'This could overidentify entities or characteristics from weak clues, especially when filenames or surrounding text are noisy.', 'ai-for-seo' ),
				),
			);

		case AI4SEO_SETTING_METADATA_WEBSITE_BRAND_CONTEXT_INFLUENCE:
		case AI4SEO_SETTING_ATTACHMENT_ATTRIBUTES_WEBSITE_BRAND_CONTEXT_INFLUENCE:
			return array(
				array(
					'value'       => '1',
					'label'       => esc_html__( 'Ignore', 'ai-for-seo' ),
					'description' => esc_html__( 'Avoid website and brand context. Do not use site identity, brand terminology, audience, or positioning unless another instruction explicitly requires it.', 'ai-for-seo' ),
					'note'        => esc_html__( 'This could miss useful brand terminology, audience context, or positioning that would make generated text fit the website better.', 'ai-for-seo' ),
				),
				array(
					'value'       => '2',
					'label'       => esc_html__( 'Careful fit', 'ai-for-seo' ),
					'description' => esc_html__( 'Use website/brand context only with very strong fit. Apply brand terminology or audience cues only when directly relevant to the subject.', 'ai-for-seo' ),
				),
				array(
					'value'       => '3',
					'label'       => esc_html__( 'Balanced', 'ai-for-seo' ),
					'description' => esc_html__( 'Use website/brand context when good indicators support it. Align wording with site terminology and audience without overriding the subject evidence.', 'ai-for-seo' ),
				),
				array(
					'value'       => '4',
					'label'       => esc_html__( 'Brand aware', 'ai-for-seo' ),
					'description' => esc_html__( 'Use website/brand context as normal supporting context. Let website identity, terminology, and audience shape wording when compatible with content or image evidence.', 'ai-for-seo' ),
				),
				array(
					'value'       => '5',
					'label'       => esc_html__( 'Brand led', 'ai-for-seo' ),
					'description' => esc_html__( 'Use brand context proactively. Let website identity, audience, terminology, and positioning lead the wording when compatible with facts and field rules.', 'ai-for-seo' ),
					'note'        => esc_html__( 'This could overuse brand framing or audience assumptions, especially when the page or image subject should stay more factual.', 'ai-for-seo' ),
				),
			);

		case AI4SEO_SETTING_ATTACHMENT_ATTRIBUTES_TONE_VARIANT:
			return array(
				array(
					'value'       => '1',
					'label'       => esc_html__( 'Visual facts', 'ai-for-seo' ),
					'description' => esc_html__( 'Use neutral visual facts only. Describe what is visibly present and avoid inferred action, purpose, mood, benefit, or intent.', 'ai-for-seo' ),
					'note'        => esc_html__( 'This could produce overly literal media attributes and miss useful context, meaning, or user-relevant interpretation.', 'ai-for-seo' ),
				),
				array(
					'value'       => '2',
					'label'       => esc_html__( 'Careful', 'ai-for-seo' ),
					'description' => esc_html__( 'Use a careful media tone. Describe visible details and relationships only when strongly supported, avoiding unsupported action, purpose, or mood.', 'ai-for-seo' ),
				),
				array(
					'value'       => '3',
					'label'       => esc_html__( 'Balanced', 'ai-for-seo' ),
					'description' => esc_html__( 'Use a balanced media tone. Describe visible details, composition, and supported actions while keeping image evidence authoritative.', 'ai-for-seo' ),
				),
				array(
					'value'       => '4',
					'label'       => esc_html__( 'Descriptive', 'ai-for-seo' ),
					'description' => esc_html__(
						'Use a descriptive media tone. Describe what matters to understanding the image: subject, action, setting, readable text, and supported relationships. Do not prioritize generic visual inventory such as colors, background color, shape, size, or layout unless it carries specific meaning.',
						'ai-for-seo'
					),
				),
				array(
					'value'       => '5',
					'label'       => esc_html__( 'Contextual', 'ai-for-seo' ),
					'description' => esc_html__(
						'Use a strongly contextual media tone. Frame the subject by its supported role in the surrounding content and what the visible elements are used for. Avoid generic image-description wording and de-emphasize colors, shapes, backgrounds, and composition unless they support the page context or user benefit.',
						'ai-for-seo'
					),
					'note'        => esc_html__( 'This could overinterpret intent, meaning, subject relationships, or character motives when the surrounding context is weak or ambiguous.', 'ai-for-seo' ),
				),
			);

		case AI4SEO_SETTING_METADATA_TONE_VARIANT:
			return array(
				array(
					'value'       => '1',
					'label'       => esc_html__( 'Neutral', 'ai-for-seo' ),
					'description' => esc_html__( 'Plain factual metadata. Use a neutral factual tone. Prefer clear, direct descriptions without persuasion, emotional language, or sales framing.', 'ai-for-seo' ),
					'note'        => esc_html__( 'This could make metadata feel plain or less distinctive, especially on pages that need a stronger editorial or benefit-led angle.', 'ai-for-seo' ),
				),
				array(
					'value'       => '2',
					'label'       => esc_html__( 'Careful', 'ai-for-seo' ),
					'description' => esc_html__( 'Use a careful factual tone. Keep metadata clear and readable, with minimal persuasion and only strongly supported claims.', 'ai-for-seo' ),
				),
				array(
					'value'       => '3',
					'label'       => esc_html__( 'Balanced', 'ai-for-seo' ),
					'description' => esc_html__( 'Use a balanced editorial tone. Make metadata polished and useful while staying informational, fact-led, and natural.', 'ai-for-seo' ),
				),
				array(
					'value'       => '4',
					'label'       => esc_html__( 'Intent focused', 'ai-for-seo' ),
					'description' => esc_html__( 'Use intent-focused SEO copywriting. Write natural metadata that helps searchers understand the page, gives search engines a clear topic signal, and avoids keyword stuffing, generic filler, and unsupported claims.', 'ai-for-seo' ),
				),
				array(
					'value'       => '5',
					'label'       => esc_html__( 'Vibrant', 'ai-for-seo' ),
					'description' => esc_html__( 'Use a vibrant metadata tone. Make wording more proactive, expressive, and benefit-forward when supported, while preserving factual accuracy.', 'ai-for-seo' ),
					'note'        => esc_html__( 'This could overstate benefits or make wording feel too promotional if the page content does not strongly support that tone.', 'ai-for-seo' ),
				),
			);
	}

	return array();
}


/**
 * Returns the settings-page description for a saved prompt slider setting.
 *
 * These descriptions explain the purpose of the control, while the selected stage description
 * explains the exact prompt instruction represented by the current value.
 *
 * @param string $setting_name Prompt slider setting name.
 * @return string Setting description HTML.
 */
function ai4seo_get_prompt_slider_setting_description( string $setting_name ): string {
	// Length settings share the required experimental prefix while retaining field-specific guidance.
	if ( ai4seo_is_generation_length_slider_setting( $setting_name ) ) {
		$description_prefix = esc_html__( 'Experimental. Option 2 provides a suggested length target. The final display in search results or link previews may differ.', 'ai-for-seo' );

		switch ( $setting_name ) {
			case AI4SEO_SETTING_METADATA_META_TITLE_GENERATION_LENGTH:
				$field_guidance = esc_html__( 'Choose a shorter or longer target for the page title shown in search results and browser tabs.', 'ai-for-seo' );
				break;
			case AI4SEO_SETTING_METADATA_META_DESCRIPTION_GENERATION_LENGTH:
				$field_guidance = esc_html__( 'Choose a shorter or longer target for the page summary shown beneath the title in search results.', 'ai-for-seo' );
				break;
			case AI4SEO_SETTING_METADATA_FACEBOOK_TITLE_GENERATION_LENGTH:
				$field_guidance = esc_html__( 'Choose a shorter or longer target for the Open Graph title used in Facebook and compatible link previews.', 'ai-for-seo' );
				break;
			case AI4SEO_SETTING_METADATA_FACEBOOK_DESCRIPTION_GENERATION_LENGTH:
				$field_guidance = esc_html__( 'Choose a shorter or longer target for the Open Graph summary used in Facebook and compatible link previews.', 'ai-for-seo' );
				break;
			case AI4SEO_SETTING_METADATA_TWITTER_TITLE_GENERATION_LENGTH:
				$field_guidance = esc_html__( 'Choose a shorter or longer target for the title used in Twitter/X card previews.', 'ai-for-seo' );
				break;
			case AI4SEO_SETTING_METADATA_TWITTER_DESCRIPTION_GENERATION_LENGTH:
				$field_guidance = esc_html__( 'Choose a shorter or longer target for the summary used in Twitter/X card previews.', 'ai-for-seo' );
				break;
			case AI4SEO_SETTING_ATTACHMENT_ATTRIBUTES_ALT_TEXT_GENERATION_LENGTH:
				// Alt text serves an accessibility purpose, so its guidance must not inherit search-preview terminology.
				$description_prefix = esc_html__( 'Experimental. Option 2 reflects widely published accessibility recommendations.', 'ai-for-seo' );
				$field_guidance     = '';
				break;
			default:
				$field_guidance = '';
		}

		// Show one shared pricing CTA only while at least one paid stage is unavailable.
		$upgrade_prompt = '';

		if ( ! ai4seo_user_can_use_generation_length_stage( $setting_name, '4' ) ) {
			$upgrade_prompt = ai4seo_get_subscription_upgrade_prompt_tag( 's', 'generation_length_options' );
		} elseif ( ! ai4seo_user_can_use_generation_length_stage( $setting_name, '5' ) ) {
			$upgrade_prompt = ai4seo_get_subscription_upgrade_prompt_tag( 'm', 'generation_length_options' );
		}

		return trim( $description_prefix . ' ' . $field_guidance . ' ' . $upgrade_prompt );
	}

	// Keep general setting help separate from the selected-stage text shown by the slider component.
	switch ( $setting_name ) {
		case AI4SEO_SETTING_ATTACHMENT_ATTRIBUTES_SURROUNDING_CONTEXT_INFLUENCE:
			return esc_html__( 'Controls how strongly surrounding content and page context should shape generated media titles, alt text, captions, and descriptions.', 'ai-for-seo' );

		case AI4SEO_SETTING_ATTACHMENT_ATTRIBUTES_FILE_NAME_INFLUENCE:
			return esc_html__( 'Controls how strongly the source file name can influence generated media attributes, especially names, brands, products, quantities, and other filename hints.', 'ai-for-seo' );

		case AI4SEO_SETTING_METADATA_EXISTING_VALUES_REFERENCE_STRENGTH:
			return esc_html__( 'Controls how strongly existing metadata should be used as a reference when generating new metadata.', 'ai-for-seo' );

		case AI4SEO_SETTING_ATTACHMENT_ATTRIBUTES_EXISTING_VALUES_REFERENCE_STRENGTH:
			return esc_html__( 'Controls how strongly existing media attributes should be used as a reference when generating new media attributes.', 'ai-for-seo' );

		case AI4SEO_SETTING_METADATA_FOCUS_KEYPHRASE_INFLUENCE:
			return esc_html__( 'Controls how strongly a focus keyphrase should influence generated metadata fields.', 'ai-for-seo' );

		case AI4SEO_SETTING_METADATA_SEO_KEYWORD_INTENSITY:
			return esc_html__( 'Controls how dense and keyword-oriented generated metadata should be while staying readable.', 'ai-for-seo' );

		case AI4SEO_SETTING_ATTACHMENT_ATTRIBUTES_SEO_KEYWORD_INTENSITY:
			return esc_html__( 'Controls how dense and keyword-oriented generated media attributes should be while staying useful and accessible.', 'ai-for-seo' );

		case AI4SEO_SETTING_METADATA_COMMERCIAL_TONE:
			return esc_html__( 'Controls whether generated metadata should stay informational or use stronger benefit and call-to-action wording.', 'ai-for-seo' );

		case AI4SEO_SETTING_METADATA_SOCIAL_VARIATION:
			return esc_html__( 'Controls how different Open Graph and Twitter/X metadata should be from browser metadata and from each other.', 'ai-for-seo' );

		case AI4SEO_SETTING_ATTACHMENT_ATTRIBUTES_RECOGNIZABLE_ENTITY_INCLUSION:
			return esc_html__( 'Controls whether recognizable brands, places, landmarks, companies, products, titles, people, and other supported entities should be included in generated media attributes.', 'ai-for-seo' );

		case AI4SEO_SETTING_METADATA_WEBSITE_BRAND_CONTEXT_INFLUENCE:
			return esc_html__( 'Controls how strongly website and brand context should shape generated metadata wording.', 'ai-for-seo' );

		case AI4SEO_SETTING_ATTACHMENT_ATTRIBUTES_WEBSITE_BRAND_CONTEXT_INFLUENCE:
			return esc_html__( 'Controls how strongly website and brand context should shape generated media attribute wording.', 'ai-for-seo' );

		case AI4SEO_SETTING_METADATA_TONE_VARIANT:
			return esc_html__( 'Controls the overall writing tone used for generated metadata.', 'ai-for-seo' );

		case AI4SEO_SETTING_ATTACHMENT_ATTRIBUTES_TONE_VARIANT:
			return esc_html__( 'Controls whether generated media attributes focus on visual facts, visible actions, practical purpose, or the image role in the page.', 'ai-for-seo' );
	}

	return '';
}


/**
 * Returns a settings-page form item for a saved prompt slider setting.
 *
 * This keeps the settings page compact while preserving the normal save-anything radio workflow.
 *
 * @param string $setting_name          Setting name.
 * @param string $setting_label         Visible setting label.
 * @param bool   $is_advanced_setting   Whether the setting is hidden behind the advanced toggle.
 * @param string $setting_section_label Settings section used to distinguish repeated labels.
 * @return string Setting form item HTML.
 */
function ai4seo_get_prompt_slider_setting_form_item_tag(
	string $setting_name,
	string $setting_label,
	bool $is_advanced_setting = false,
	string $setting_section_label = ''
): string {
	// Resolve the setting type once because it controls entitlement fallback and label layout.
	$is_generation_length_setting = ai4seo_is_generation_length_slider_setting( $setting_name );
	$stages                       = ai4seo_get_prompt_slider_setting_stages( $setting_name );

	if ( ! $stages ) {
		return '';
	}

	// Keep saved slider values aligned with the prefixed settings-page input names.
	$setting_input_name      = ai4seo_get_prefixed_input_name( $setting_name );
	$setting_input_value     = ai4seo_get_setting( $setting_name );
	$preserved_setting_value = '';

	// Render the effective fallback while retaining an unavailable paid stage for unrelated form saves.
	if ( $is_generation_length_setting ) {
		$effective_setting_input_value = ai4seo_get_effective_generation_length_stage( $setting_name, $setting_input_value );

		if ( ai4seo_validate_prompt_slider_setting_value( $setting_name, $setting_input_value )
			&& (string) $setting_input_value !== $effective_setting_input_value ) {
			$preserved_setting_value = (string) $setting_input_value;
		}

		$setting_input_value = $effective_setting_input_value;
	}

	// Normalize the source ID once so the visible label and radiogroup reference share the exact token.
	$setting_label_id      = sanitize_key( $setting_input_name . '-label' );
	$setting_section_label = trim( sanitize_text_field( $setting_section_label ) );

	// Include the section when repeated setting labels would otherwise produce identical help-trigger names.
	if ( '' !== $setting_section_label ) {
		$help_trigger_aria_label = sprintf(
			/* translators: 1: Settings section. 2: Setting label. */
			__( '%1$s help for %2$s', 'ai-for-seo' ),
			$setting_section_label,
			$setting_label
		);
	} else {
		$help_trigger_aria_label = sprintf(
			/* translators: %s: Setting label. */
			__( 'Help for %s', 'ai-for-seo' ),
			$setting_label
		);
	}

	// Fall back to the conservative default if stored/imported data falls outside the slider range.
	if ( ! ai4seo_validate_prompt_slider_setting_value( $setting_name, $setting_input_value ) ) {
		$setting_input_value = AI4SEO_DEFAULT_SETTINGS[ $setting_name ] ?? '1';
	}

	// Apply the existing advanced-settings toggle class to the divider and form row together.
	$advanced_setting_css_class = $is_advanced_setting ? ' ai4seo-is-advanced-setting' : '';
	$output                     = "<hr class='ai4seo-form-item-divider" . esc_attr( $advanced_setting_css_class ) . "'>";
	$output                    .= "<div class='ai4seo-form-item" . esc_attr( $advanced_setting_css_class ) . "'>";
		$output                .= "<span class='ai4seo-form-item-label'>";
			// Expose the visible setting label as the accessible name source for the nested radiogroup.
			$output .= '<span id="' . esc_attr( $setting_label_id ) . '">' . esc_html( $setting_label ) . '</span>';
		$output     .= '</span>';

		$output .= "<div class='ai4seo-form-item-input-wrapper'>";
			// Render the setting purpose after the selected stage so the stage-specific prompt text stays primary.
			$output .= ai4seo_get_slider_input_tag(
				array(
					'id'                      => $setting_input_name,
					'name'                    => $setting_input_name,
					'aria_labelledby'         => $setting_label_id,
					'value'                   => (string) $setting_input_value,
					'preserved_value'         => $preserved_setting_value,
					'stages'                  => $stages,
					'show_help_tooltip'       => ! $is_generation_length_setting,
					'help_trigger_aria_label' => $help_trigger_aria_label,
					'rotate_long_labels'      => ! $is_generation_length_setting,
					'track_background'        => 'linear-gradient(to right, var(--ai4seo-gray), #d63638)',
					'track_thickness'         => '8px',
					'track_opacity'           => '0.5',
				)
			);

			$setting_description = ai4seo_get_prompt_slider_setting_description( $setting_name );

	if ( '' !== $setting_description ) {
		$output     .= "<p class='ai4seo-form-item-description ai4seo-slider-input-setting-description'>";
			$output .= ai4seo_wp_kses( $setting_description );
		$output     .= '</p>';
	}
		$output .= '</div>';
	$output     .= '</div>';

	return $output;
}


/**
 * Sanitizes slider CSS values that are later exposed as inline CSS variables.
 *
 * Slider tracks need caller-defined colors, gradients, and dimensions, but those values should
 * stay limited to simple CSS tokens and functions without URL or declaration-breaking syntax.
 *
 * @param mixed  $css_value Raw CSS value.
 * @param string $fallback Fallback CSS value.
 * @return string Safe CSS value.
 */
function ai4seo_sanitize_slider_css_value( $css_value, string $fallback ): string {
	// Normalize caller input before validating the small CSS value subset used by sliders.
	$css_value = trim( (string) $css_value );

	if ( '' === $css_value ) {
		return $fallback;
	}

	// Reject syntax that could escape the CSS variable context or load external resources.
	if ( preg_match( '/[;{}<>]/', $css_value ) || stripos( $css_value, 'url' ) !== false ) {
		return $fallback;
	}

	// Keep CSS functions such as var() and linear-gradient(), while blocking unknown tokens.
	if ( ! preg_match( '/^[a-zA-Z0-9#(),.%\s_\-+]+$/', $css_value ) ) {
		return $fallback;
	}

	return $css_value;
}


/**
 * Sanitizes slider track opacity values for the track-only visual layer.
 *
 * The helper accepts 0-1 decimals and percentages so callers can pass either 0.5 or 50%.
 *
 * @param mixed  $opacity_value Raw opacity value.
 * @param string $fallback Fallback opacity value.
 * @return string Safe opacity value.
 */
function ai4seo_sanitize_slider_opacity_value( $opacity_value, string $fallback = '1' ): string {
	// Normalize caller input before checking the numeric opacity range.
	$opacity_value = trim( (string) $opacity_value );

	if ( '' === $opacity_value ) {
		return $fallback;
	}

	// Percentages are convenient for UI callers but CSS opacity needs a decimal value.
	$is_percentage = ( substr( $opacity_value, -1 ) === '%' );

	if ( $is_percentage ) {
		$opacity_value = trim( substr( $opacity_value, 0, -1 ) );
	}

	if ( ! is_numeric( $opacity_value ) ) {
		return $fallback;
	}

	$opacity_number = (float) $opacity_value;

	if ( $is_percentage ) {
		$opacity_number = $opacity_number / 100;
	}

	if ( $opacity_number < 0 || $opacity_number > 1 ) {
		return $fallback;
	}

	return rtrim( rtrim( sprintf( '%.3F', $opacity_number ), '0' ), '.' );
}


/**
 * Returns tooltip HTML that lists every slider stage label and description.
 *
 * @param array $stages Sanitized slider stages.
 * @return string Tooltip HTML.
 */
function ai4seo_get_slider_input_stage_help_tooltip_html( array $stages ): string {
	// Collect stage copy into one tooltip so long slider descriptions do not crowd the settings form.
	$tooltip_items = array();

	foreach ( $stages as $this_stage ) {
		if ( ! is_array( $this_stage ) ) {
			continue;
		}

		$this_stage_label       = sanitize_text_field( (string) ( $this_stage['label'] ?? '' ) );
		$this_stage_description = sanitize_text_field( (string) ( $this_stage['description'] ?? '' ) );

		if ( '' === $this_stage_label && '' === $this_stage_description ) {
			continue;
		}

		$this_tooltip_item = '<li>';

		if ( '' !== $this_stage_label ) {
			$this_tooltip_item .= '<strong>' . esc_html( $this_stage_label ) . '</strong>';
		}

		if ( '' !== $this_stage_description ) {
			$this_tooltip_item .= ( '' !== $this_stage_label ? ': ' : '' ) . esc_html( $this_stage_description );
		}

		$this_tooltip_item .= '</li>';
		$tooltip_items[]    = $this_tooltip_item;
	}

	// Empty stage sets should not render an empty tooltip shell.
	if ( ! $tooltip_items ) {
		return '';
	}

	// Return list markup for the existing icon-with-tooltip helper, which owns tooltip positioning.
	return '<ul class="ai4seo-slider-input-help-list">' . implode( '', $tooltip_items ) . '</ul>';
}


/**
 * Returns a staged slider input built from radio controls.
 *
 * The save-anything JavaScript already knows how to collect radio groups. This helper keeps that
 * mechanism intact while adding staged labels, configurable track styling, and descriptions.
 *
 * @param array $args Slider input configuration.
 * @return string Slider HTML.
 */
function ai4seo_get_slider_input_tag( array $args ): string {
	// Require a stable wrapper ID because JavaScript uses it for description binding.
	$input_id = sanitize_key( $args['id'] ?? '' );

	if ( ! $input_id ) {
		return '';
	}

	// Preserve the caller's DOM ID reference while removing markup and control whitespace before escaping.
	$aria_labelledby_value   = trim( sanitize_text_field( (string) ( $args['aria_labelledby'] ?? '' ) ) );
	$help_trigger_aria_label = trim( sanitize_text_field( (string) ( $args['help_trigger_aria_label'] ?? '' ) ) );

	// Normalize layout options so the markup only emits supported CSS modifier classes.
	$input_name  = isset( $args['name'] ) ? sanitize_text_field( (string) $args['name'] ) : '';
	$orientation = sanitize_key( $args['orientation'] ?? 'horizontal' );
	$alignment   = sanitize_key( $args['alignment'] ?? 'left' );

	if ( ! in_array( $orientation, array( 'horizontal', 'vertical' ), true ) ) {
		$orientation = 'horizontal';
	}

	if ( ! in_array( $alignment, array( 'left', 'center', 'right' ), true ) ) {
		$alignment = 'left';
	}

	// Expose track customization through CSS variables, not selector-specific inline styles.
	$track_background   = ai4seo_sanitize_slider_css_value( $args['track_background'] ?? 'var(--ai4seo-gray)', 'var(--ai4seo-gray)' );
	$track_thickness    = ai4seo_sanitize_slider_css_value( $args['track_thickness'] ?? '5px', '5px' );
	$track_length       = ai4seo_sanitize_slider_css_value( $args['track_length'] ?? '100%', '100%' );
	$track_opacity      = ai4seo_sanitize_slider_opacity_value( $args['track_opacity'] ?? '1' );
	$is_persistent      = isset( $args['is_persistent'] ) ? (bool) $args['is_persistent'] : true;
	$rotate_long_labels = isset( $args['rotate_long_labels'] ) ? (bool) $args['rotate_long_labels'] : true;

	// Unnamed sliders cannot be saved reliably, so they are automatically treated as previews.
	if ( '' === $input_name ) {
		$is_persistent = false;
	}

	// Normalize stages up front so rendering and JavaScript can rely on unique radio values.
	$raw_stages = $args['stages'] ?? array();

	if ( ! is_array( $raw_stages ) ) {
		return '';
	}

	$stages            = array();
	$used_stage_values = array();
	$has_long_label    = false;

	foreach ( $raw_stages as $this_stage_index => $this_stage ) {
		if ( ! is_array( $this_stage ) || count( $stages ) >= 10 ) {
			continue;
		}

		$this_stage_value = sanitize_key( (string) ( $this_stage['value'] ?? ( $this_stage_index + 1 ) ) );

		if ( '' === $this_stage_value || isset( $used_stage_values[ $this_stage_value ] ) ) {
			continue;
		}

		$this_stage_label       = sanitize_text_field( (string) ( $this_stage['label'] ?? $this_stage_value ) );
		$this_stage_description = sanitize_text_field( (string) ( $this_stage['description'] ?? '' ) );
		$this_stage_note        = sanitize_text_field( (string) ( $this_stage['note'] ?? '' ) );

		// Prefer a caller-resolved lock state when field-specific entitlement is stricter than the generic plan gate.
		$this_stage_minimum_plan = ai4seo_normalize_plan_identifier( $this_stage['minimum_plan'] ?? '' );
		$this_stage_is_locked    = array_key_exists( 'is_locked', $this_stage )
			? (bool) $this_stage['is_locked']
			: '' !== $this_stage_minimum_plan && ! ai4seo_user_has_active_subscription( $this_stage_minimum_plan );

		if ( '' === $this_stage_label ) {
			$this_stage_label = $this_stage_value;
		}

		if ( $rotate_long_labels && ai4seo_mb_strlen( $this_stage_label ) > 3 ) {
			$has_long_label = true;
		}

		$used_stage_values[ $this_stage_value ] = true;
		$stages[]                               = array(
			'value'        => $this_stage_value,
			'label'        => $this_stage_label,
			'description'  => $this_stage_description,
			'note'         => $this_stage_note,
			'minimum_plan' => $this_stage_minimum_plan,
			'is_locked'    => $this_stage_is_locked,
		);
	}

	// A slider needs at least two valid stages to represent a choice.
	if ( count( $stages ) < 2 ) {
		return '';
	}

	// An unavailable saved stage remains persistent until the user explicitly selects another option.
	$preserved_value = sanitize_key( (string) ( $args['preserved_value'] ?? '' ) );

	if ( ! isset( $used_stage_values[ $preserved_value ] ) ) {
		$preserved_value = '';
	}

	// Fall back to the first valid stage when the provided value is no longer available.
	$selected_value = sanitize_key( (string) ( $args['value'] ?? $stages[0]['value'] ) );

	if ( ! isset( $used_stage_values[ $selected_value ] ) ) {
		$selected_value = $stages[0]['value'];
	}

	// Keep the selected description server-rendered so the control is readable before JS runs.
	$selected_description = '';
	$selected_note        = '';

	foreach ( $stages as $this_stage ) {
		if ( $this_stage['value'] === $selected_value ) {
			$selected_description = $this_stage['description'];
			$selected_note        = $this_stage['note'];
			break;
		}
	}

	$help_tooltip_html = '';

	// Prompt sliders can opt into the full stage list while simpler sliders stay visually unchanged.
	if ( ! empty( $args['show_help_tooltip'] ) ) {
		$help_tooltip_html = ai4seo_get_slider_input_stage_help_tooltip_html( $stages );
	}

	// CSS modifiers keep the helper reusable for horizontal, vertical, persistent, and demo use.
	$slider_css_classes = array(
		'ai4seo-slider-input',
		'ai4seo-slider-input-' . $orientation,
		'ai4seo-slider-input-align-' . $alignment,
	);

	if ( '' !== $help_tooltip_html ) {
		$slider_css_classes[] = 'ai4seo-slider-input-has-help';
	}

	if ( $has_long_label && 'horizontal' === $orientation ) {
		$slider_css_classes[] = 'ai4seo-slider-input-rotate-labels';
	}

	// Inline label layouts need their own modifier because fixed marker-width stages must not wrap numeric ranges.
	if ( ! $rotate_long_labels && 'horizontal' === $orientation ) {
		$slider_css_classes[] = 'ai4seo-slider-input-inline-labels';
	}

	if ( ! $is_persistent ) {
		$slider_css_classes[] = 'ai4seo-slider-input-non-persistent';
	}

	// The fallback radio name preserves native grouping for preview sliders without persistence.
	$radio_group_name          = ( $input_name ) ? $input_name : $input_id . '_slider';
	$wrapper_style             = '--ai4seo-slider-track-background: ' . $track_background . ';'
		. '--ai4seo-slider-track-thickness: ' . $track_thickness . ';'
		. '--ai4seo-slider-track-length: ' . $track_length . ';'
		. '--ai4seo-slider-track-opacity: ' . $track_opacity . ';';
	$non_persistent_attribute  = ( ! $is_persistent ) ? ' data-ai4seo-non-persistent="1"' : '';
	$preserved_value_attribute = ( '' !== $preserved_value ) ? ' data-ai4seo-slider-preserved-value="' . esc_attr( $preserved_value ) . '"' : '';

	// Associate the radiogroup with its external setting label only when the caller supplies a valid ID.
	$aria_labelledby_attribute = '';

	if ( '' !== $aria_labelledby_value ) {
		$aria_labelledby_attribute = ' aria-labelledby="' . esc_attr( $aria_labelledby_value ) . '"';
	}

	// Hide the optional caution note until a stage with note text is selected or previewed.
	$selected_note_hidden_attribute = ( '' === $selected_note ) ? ' hidden="hidden"' : '';

	// Plan badge classes keep stage requirements consistent with the plugin-wide subscription color system.
	$plan_badge_css_classes = array(
		's' => 'ai4seo-plan-badge-basic',
		'm' => 'ai4seo-plan-badge-pro',
		'l' => 'ai4seo-plan-badge-premium',
	);

	// Render labels around real radio inputs so keyboard behavior and future saving stay native.
	$output              = '<div id="' . esc_attr( $input_id ) . '" class="' . esc_attr( implode( ' ', $slider_css_classes ) ) . '" data-ai4seo-slider-input="1"' . $non_persistent_attribute . $preserved_value_attribute . ' style="' . esc_attr( $wrapper_style ) . '">';
		$output         .= '<div class="ai4seo-slider-input-control-wrapper">';
			$output     .= '<div class="ai4seo-slider-input-control">';
				$output .= '<div class="ai4seo-slider-input-track" aria-hidden="true"></div>';
				$output .= '<div class="ai4seo-slider-input-stages" role="radiogroup"' . $aria_labelledby_attribute . ' aria-describedby="' . esc_attr( $input_id . '-description' ) . '">';

	foreach ( $stages as $this_stage_index => $this_stage ) {
		$this_stage_id          = $input_id . '-stage-' . ( $this_stage_index + 1 );
		$is_checked             = ( $this_stage['value'] === $selected_value );
		$this_stage_css_classes = 'ai4seo-slider-input-stage' . ( $is_checked ? ' ai4seo-slider-input-stage-selected' : '' );
		$this_stage_attributes  = '';
		$this_input_attributes  = '';
		$this_stage_tag_name    = 'label';
		$this_stage_for         = ' for="' . esc_attr( $this_stage_id ) . '"';

		// Locked stages stay in the comparison layout but become explicit upgrade actions instead of labels.
		if ( $this_stage['is_locked'] ) {
			// Use the configured plan name in the action label so Pro-only stages are announced accurately.
			$minimum_plan_name = ai4seo_get_plan_name( $this_stage['minimum_plan'] );

			// Present locked stages as upgrade buttons because activating them opens a modal instead of selecting a radio.
			$locked_stage_aria_label = sprintf(
				/* translators: %1$s: Generation length option label. %2$s: Required plan name. */
				__( '%1$s. %2$s plan required. Open upgrade options.', 'ai-for-seo' ),
				$this_stage['label'],
				$minimum_plan_name
			);

			$this_stage_css_classes .= ' ai4seo-slider-input-stage-locked';
			$this_stage_attributes  .= ' tabindex="0" role="button" aria-label="' . esc_attr( $locked_stage_aria_label ) . '" data-ai4seo-slider-locked="1" data-ai4seo-required-plan="' . esc_attr( $this_stage['minimum_plan'] ) . '"';
			$this_input_attributes  .= ' disabled="disabled" hidden="hidden" aria-hidden="true"';
			$this_stage_tag_name     = 'span';
			$this_stage_for          = '';
		}

		$output     .= '<' . $this_stage_tag_name . ' class="' . esc_attr( $this_stage_css_classes ) . '"' . $this_stage_for . ' title="' . esc_attr( $this_stage['description'] ) . '"' . $this_stage_attributes . '>';
			$output .= '<input type="radio" id="' . esc_attr( $this_stage_id ) . '" name="' . esc_attr( $radio_group_name ) . '" value="' . esc_attr( $this_stage['value'] ) . '" class="ai4seo-slider-input-radio"' . ( $is_checked ? ' checked="checked"' : '' ) . $this_input_attributes . $non_persistent_attribute . ' data-ai4seo-slider-description="' . esc_attr( $this_stage['description'] ) . '" data-ai4seo-slider-note="' . esc_attr( $this_stage['note'] ) . '" aria-describedby="' . esc_attr( $input_id . '-description' ) . '">';
			$output .= '<span class="ai4seo-slider-input-marker" aria-hidden="true"></span>';
			$output .= '<span class="ai4seo-slider-input-label">' . esc_html( $this_stage['label'] ) . '</span>';

		// Resolve the badge class independently from the stage markup assignment group.
		$plan_badge_css_class = $plan_badge_css_classes[ $this_stage['minimum_plan'] ] ?? '';

		if ( '' !== $plan_badge_css_class ) {
			// Keep the minimum plan visible for both locked and currently entitled users.
			$output .= '<span class="ai4seo-plan-badge ' . esc_attr( $plan_badge_css_class ) . ' ai4seo-slider-input-stage-plan-badge">' . esc_html( ai4seo_get_plan_name( $this_stage['minimum_plan'] ) ) . '</span>';
		}
		$output .= '</' . $this_stage_tag_name . '>';
	}

				$output .= '</div>';
			$output     .= '</div>';

	if ( '' !== $help_tooltip_html ) {
		$output     .= '<span class="ai4seo-slider-input-help">';
			$output .= ai4seo_get_icon_with_tooltip_tag(
				$help_tooltip_html,
				'ai4seo-slider-input-help-icon',
				'circle-question',
				$help_trigger_aria_label
			);
		$output     .= '</span>';
	}
		$output     .= '</div>';
		$output     .= '<div id="' . esc_attr( $input_id . '-description' ) . '" class="ai4seo-slider-input-selected-description" aria-live="polite">';
			$output .= '<strong>' . esc_html__( 'Selected:', 'ai-for-seo' ) . '</strong> <span class="ai4seo-slider-input-selected-description-text">' . esc_html( $selected_description ) . '</span>';
			$output .= '<p class="ai4seo-slider-input-selected-note"' . $selected_note_hidden_attribute . '><strong>' . esc_html__( 'Note', 'ai-for-seo' ) . '</strong>: <span class="ai4seo-slider-input-selected-note-text">' . esc_html( $selected_note ) . '</span></p>';
		$output     .= '</div>';
	$output         .= '</div>';

	return $output;
}


/**
 * Returns a tooltip icon that explains the available bulk generation queue actions.
 *
 * @param string $surface Active surface: all, native, or custom.
 * @param string $active_status_filter Active SOOZ list status filter.
 * @param string $context Active queue context: all, metadata, or attachment_attributes.
 * @param string $list_location Active list location, such as main or related_attachments_modal.
 * @return string HTML.
 */
function ai4seo_get_bulk_generation_queue_action_help_icon_html( string $surface = 'all', string $active_status_filter = 'all', string $context = 'all', string $list_location = 'main' ): string {
	// Keep tooltip rendering separate from select rendering while both consume the same action metadata.
	$tooltip_html = ai4seo_get_bulk_generation_queue_action_tooltip_html( $surface, $active_status_filter, $context, $list_location );

	if ( ! $tooltip_html ) {
		return '';
	}

	// Keep this specialized trigger contextual so screen readers distinguish it from generic help icons.
	return "<span class='ai4seo-bulk-generation-queue-action-help'>"
		. ai4seo_get_icon_with_tooltip_tag( $tooltip_html, '', 'circle-question', __( 'Explain bulk actions', 'ai-for-seo' ) )
	. '</span>';
}


/**
 * Returns tooltip content for the available bulk generation queue actions.
 *
 * @param string $surface Active surface: all, native, or custom.
 * @param string $active_status_filter Active SOOZ list status filter.
 * @param string $context Active queue context: all, metadata, or attachment_attributes.
 * @param string $list_location Active list location, such as main or related_attachments_modal.
 * @return string Tooltip HTML.
 */
function ai4seo_get_bulk_generation_queue_action_tooltip_html( string $surface = 'all', string $active_status_filter = 'all', string $context = 'all', string $list_location = 'main' ): string {
	$surface              = sanitize_key( $surface );
	$active_status_filter = sanitize_key( $active_status_filter );
	$context              = sanitize_key( $context );
	$list_location        = sanitize_key( $list_location );

	// The surface and filter choose the same action subset that the SOOZ custom table select renders.
	$bulk_generation_queue_actions = ai4seo_get_bulk_generation_queue_actions( $surface, $active_status_filter, $context, $list_location );
	$tooltip_parts                 = array();

	foreach ( $bulk_generation_queue_actions as $this_action_identifier => $this_action_details ) {
		// Actions without descriptions remain valid bulk actions but are not useful in the help tooltip.
		$this_action_description = trim( (string) ( $this_action_details['description'] ?? '' ) );

		if ( ! $this_action_description ) {
			continue;
		}

		$this_action_label = (string) ( $this_action_details['label'] ?? $this_action_identifier );

		$tooltip_parts[] = '<strong>'
			. esc_html( $this_action_label )
		. ':</strong> '
		. esc_html( $this_action_description );
	}

	return implode( '<br><br>', $tooltip_parts );
}


/**
 * Returns the custom SOOZ list bulk queue action controls.
 *
 * @param string $context Queue context.
 * @param string $target_checkbox_name Checkbox field name without [].
 * @param string $active_status_filter Active SOOZ list status filter.
 * @param array  $args Optional control arguments.
 * @return string HTML.
 */
function ai4seo_get_bulk_generation_queue_action_controls( string $context, string $target_checkbox_name, string $active_status_filter = 'all', array $args = array() ): string {
	$context              = sanitize_key( $context );
	$target_checkbox_name = sanitize_key( $target_checkbox_name );
	$active_status_filter = sanitize_key( $active_status_filter );
	// List location lets shared attachment.php controls omit modal-only actions inside embedded media pickers.
	$list_location = sanitize_key( (string) ( $args['list_location'] ?? 'main' ) );

	if ( ! ai4seo_is_bulk_generation_queue_context( $context ) || ! $target_checkbox_name ) {
		return '';
	}

	$bulk_generation_queue_actions = ai4seo_get_bulk_generation_queue_actions( 'custom', $active_status_filter, $context, $list_location );
	$bulk_action_select_id         = "ai4seo-{$context}-bulk-generation-queue-action";
	$bulk_action_description_id    = "{$bulk_action_select_id}-selected-description";

	// Reuse the same action metadata as the select options so SOOZ table help text stays aligned.
	$bulk_action_help_icon_html = ai4seo_get_bulk_generation_queue_action_help_icon_html( 'custom', $active_status_filter, $context, $list_location );

	$output      = "<form class='ai4seo-bulk-generation-queue-action-form' method='post' action=''>";
		$output .= "<input type='hidden' class='ai4seo-bulk-generation-queue-context' value='" . esc_attr( $context ) . "'>";
		$output .= "<input type='hidden' class='ai4seo-bulk-generation-queue-checkbox-name' value='" . esc_attr( $target_checkbox_name ) . "'>";
		// Keep the server-side custom action validation aligned with the dropdown that was rendered for this filter.
		$output     .= "<input type='hidden' class='ai4seo-bulk-generation-queue-active-status-filter' value='" . esc_attr( $active_status_filter ) . "'>";
		$output     .= "<label class='screen-reader-text' for='" . esc_attr( $bulk_action_select_id ) . "'>" . esc_html__( 'Bulk action', 'ai-for-seo' ) . '</label>';
		$output     .= "<select id='" . esc_attr( $bulk_action_select_id ) . "' name='ai4seo_bulk_generation_queue_action' class='ai4seo-bulk-generation-queue-action-select ai4seo-textfield ai4seo-lockable' aria-describedby='" . esc_attr( $bulk_action_description_id ) . "'>";
			$output .= "<option value=''>" . esc_html__( 'Bulk actions', 'ai-for-seo' ) . '</option>';

	foreach ( $bulk_generation_queue_actions as $this_action_identifier => $this_action_details ) {
		$this_action_label       = ai4seo_get_bulk_generation_queue_action_label( $this_action_identifier, false );
		$this_action_description = trim( (string) ( $this_action_details['description'] ?? '' ) );
		$output                 .= "<option value='" . esc_attr( $this_action_identifier ) . "' data-ai4seo-description='" . esc_attr( $this_action_description ) . "'>" . esc_html( $this_action_label ) . '</option>';
	}
		$output .= '</select>';
		$output .= $bulk_action_help_icon_html;

		// Keep Apply unavailable until the client validates both an action and at least one selected entry.
		$output .= "<div class='ai4seo-bulk-generation-queue-action-submit-group'>";
		$output .= ai4seo_get_button_tag(
			esc_html__( 'Apply', 'ai-for-seo' ),
			'ai4seo-bulk-generation-queue-action-submit ai4seo-inactive-button',
			'',
			true
		);

		// Match the client-side count format and retain a live node for updates without moving focus.
		$output .= "<p class='ai4seo-bulk-generation-queue-selection-count ai4seo-sub-info' aria-live='polite' aria-atomic='true'>";
		$output .= esc_html(
			sprintf(
				/* translators: %s: Number of selected entries. */
				_n( '%s selected', '%s selected', 0, 'ai-for-seo' ),
				number_format_i18n( 0 )
			)
		);
		$output .= '</p></div>';

		// Keep the selected-action guidance below the submission controls as the count changes.
		$output     .= "<p id='" . esc_attr( $bulk_action_description_id ) . "' class='ai4seo-bulk-generation-queue-action-selected-description ai4seo-sub-info' aria-live='polite' aria-atomic='true' hidden>";
			$output .= '<strong>' . esc_html__( 'Selected:', 'ai-for-seo' ) . "</strong> <span class='ai4seo-bulk-generation-queue-action-selected-description-text'></span>";
		$output     .= '</p>';

	$output .= '</form>';

	return $output;
}


/**
 * Returns the reset UI label for a generated-data post type.
 *
 * @param string $post_type The post type.
 * @return string Post type label.
 */
function ai4seo_get_generated_data_reset_post_type_label( string $post_type ): string {
	$post_type_label_identifier = ( 'attachment' === $post_type ) ? 'media files' : $post_type;
	$post_type_label            = ai4seo_get_post_type_translation( $post_type_label_identifier, true );

	return ucfirst( $post_type_label );
}


/**
 * Normalize a post type and count for the generated-data reset controls.
 *
 * @param string|int $post_type Post type key from the count map.
 * @param mixed      $count     Number of generated entries.
 * @return array|null Post type and absolute count, or null if either is empty.
 */
function ai4seo_normalize_generated_data_reset_post_type_entry( $post_type, $count ): ?array {
	$post_type = sanitize_key( $post_type );
	$count     = absint( $count );

	if ( ! $post_type || ! $count ) {
		return null;
	}

	return array( $post_type, $count );
}


/**
 * Returns generated-data reset checkboxes by post type.
 *
 * @param string $input_name Input name without array brackets.
 * @param string $input_class Additional input CSS classes.
 * @param string $id_prefix Input ID prefix.
 * @param array  $generated_data_post_type_counts Optional preloaded counts by post type.
 * @param bool   $checked Whether the checkboxes should be checked initially.
 * @return string Checkbox HTML.
 */
function ai4seo_get_generated_data_reset_post_type_checkboxes_html( string $input_name, string $input_class, string $id_prefix, array $generated_data_post_type_counts = array(), bool $checked = false ): string {
	if ( ! $generated_data_post_type_counts ) {
		$generated_data_post_type_counts = ai4seo_get_generated_data_reset_post_type_counts();
	}

	if ( ! $generated_data_post_type_counts ) {
		return '';
	}

	$input_name      = sanitize_key( $input_name );
	$input_class     = trim( $input_class );
	$id_prefix       = sanitize_html_class( $id_prefix );
	$checkboxes_html = '';

	foreach ( $generated_data_post_type_counts as $post_type => $count ) {
		$entry = ai4seo_normalize_generated_data_reset_post_type_entry( $post_type, $count );

		if ( null === $entry ) {
			continue;
		}

		list( $this_post_type, $this_num_generated_entries ) = $entry;

		$this_input_id          = sanitize_html_class( $id_prefix . '-' . $this_post_type );
		$this_input_classes     = trim( 'ai4seo-generated-data-reset-post-type-checkbox ' . $input_class );
		$this_post_type_label   = ai4seo_get_generated_data_reset_post_type_label( $this_post_type );
		$this_checked_attribute = $checked ? ' checked' : '';

		$checkboxes_html     .= "<div class='ai4seo-form-multiple-inputs'>";
			$checkboxes_html .= "<input type='checkbox' id='" . esc_attr( $this_input_id ) . "' name='" . esc_attr( $input_name ) . "[]' value='" . esc_attr( $this_post_type ) . "' class='" . esc_attr( $this_input_classes ) . "'" . $this_checked_attribute . ' />';
			$checkboxes_html .= "<label for='" . esc_attr( $this_input_id ) . "'>" . esc_html( $this_post_type_label ) . ' (' . esc_html( ai4seo_format_number_i18n( $this_num_generated_entries ) ) . ')</label>';
		$checkboxes_html     .= '</div>';
	}

	if ( $checkboxes_html ) {
		$note_context_class = sanitize_html_class( $id_prefix . '-full-reset-note' );
		$note_css_class     = $checked
			? 'ai4seo-generated-data-reset-full-reset-note ' . $note_context_class
			: 'ai4seo-generated-data-reset-full-reset-note ' . $note_context_class . ' ai4seo-display-none';

		$checkboxes_html     .= "<div class='" . esc_attr( $note_css_class ) . "' role='status'>";
			$checkboxes_html .= esc_html__( 'Generated data will be removed for all entry types shown here. Manually written or edited SEO fields will be kept.', 'ai-for-seo' );
		$checkboxes_html     .= '</div>';
	}

	return $checkboxes_html;
}


/**
 * Returns generated-data reset post type options for JavaScript-rendered controls.
 *
 * @param array $generated_data_post_type_counts Optional preloaded counts by post type.
 * @return string Hidden options HTML.
 */
function ai4seo_get_generated_data_reset_post_type_options_html( array $generated_data_post_type_counts = array() ): string {
	if ( ! $generated_data_post_type_counts ) {
		$generated_data_post_type_counts = ai4seo_get_generated_data_reset_post_type_counts();
	}

	if ( ! $generated_data_post_type_counts ) {
		return '';
	}

	$options_html = '';

	foreach ( $generated_data_post_type_counts as $post_type => $count ) {
		$entry = ai4seo_normalize_generated_data_reset_post_type_entry( $post_type, $count );

		if ( null === $entry ) {
			continue;
		}

		list( $this_post_type, $this_num_generated_entries ) = $entry;

		$this_post_type_label            = ai4seo_get_generated_data_reset_post_type_label( $this_post_type );
		$this_post_type_label_with_count = $this_post_type_label . ' (' . ai4seo_format_number_i18n( $this_num_generated_entries ) . ')';

		$options_html .= "<span class='ai4seo-generated-data-reset-post-type-option' data-post-type='" . esc_attr( $this_post_type ) . "' data-label='" . esc_attr( $this_post_type_label_with_count ) . "'></span>";
	}

	return $options_html;
}


/**
 * Function to output the current accepted timestamp of the terms of service in a readable format
 *
 * @return string A readable format of the accepted timestamp
 */
function ai4seo_get_tos_toc_and_pp_accepted_time_output(): string {
	return ai4seo_get_environmental_variable_accepted_time_output( AI4SEO_ENVIRONMENTAL_VARIABLE_TOS_TOC_AND_PP_ACCEPTED_TIME );
}


/**
 * Function to output the current accepted timestamp of the enhanced reporting agreement
 *
 * @return string A readable format of the accepted timestamp
 */
function ai4seo_get_enhanced_reporting_accepted_time_output(): string {
	return ai4seo_get_environmental_variable_accepted_time_output( AI4SEO_ENVIRONMENTAL_VARIABLE_ENHANCED_REPORTING_ACCEPTED_TIME );
}


/**
 * Function to output the current accepted timestamp of a specific environmental variable in a readable format
 *
 * @param mixed $environmental_variable_name The environmental variable name value.
 * @return string A readable format of the accepted timestamp of the terms of service
 */
function ai4seo_get_environmental_variable_accepted_time_output( $environmental_variable_name ): string {
	if ( ai4seo_prevent_loops( __FUNCTION__ ) ) {
		ai4seo_debug_message( 212334759, 'Prevented loop', true );
		return '';
	}

	$accepted_time = ai4seo_read_environmental_variable( $environmental_variable_name );

	$content = '';

	if ( $accepted_time ) {
		$readable_accepted_time = ai4seo_format_unix_timestamp( $accepted_time );
		$content               .= ai4seo_get_svg_tag( 'square-check', '', 'ai4seo-16x16-icon ai4seo-dark-green-icon' ) . ' ';
		/* translators: %s: Accepted time in a human readable format. */
		$content .= sprintf( esc_html__( 'Accepted on %s.', 'ai-for-seo' ), $readable_accepted_time );
	}

	return $content;
}


/**
 * Render the credit-cost and purchasing-state breakdown.
 *
 * @param float|int $credits_percentage Available credits as a percentage of the required amount.
 * @param bool      $can_afford_at_least_one_generation Whether the balance covers at least one generation.
 * @return void
 */
function ai4seo_echo_cost_breakdown_section( $credits_percentage, bool $can_afford_at_least_one_generation = true ) {
	$active_meta_tags_names                                 = ai4seo_get_active_meta_tags_names();
	$active_attachment_attribute_names                      = ai4seo_get_active_attachment_attributes_names();
	$metadata_credits_cost_per_post                         = ai4seo_calculate_metadata_credits_cost_per_post();
	$attachment_attributes_credits_cost_per_attachment_post = ai4seo_calculate_attachment_attributes_credits_cost_per_attachment_post();
	$is_payg_enabled                                        = (bool) ai4seo_get_setting( AI4SEO_SETTING_PAYG_ENABLED );
	$payg_stripe_price_id                                   = ai4seo_deep_sanitize( ai4seo_get_setting( AI4SEO_SETTING_PAYG_STRIPE_PRICE_ID ) );
	$credits_packs                         = ai4seo_get_credits_packs();
	$payg_credits_pack_amount              = (int) ( $credits_packs[ $payg_stripe_price_id ]['credits_amount'] ?? 0 );
	$robhub_subscription                   = ai4seo_robhub_api()->read_environmental_variable( ai4seo_robhub_api()::ENVIRONMENTAL_VARIABLE_SUBSCRIPTION );
	$robhub_subscription_plan              = $robhub_subscription['plan'] ?? 'free';
	$robhub_subscription_plan_name         = ai4seo_get_plan_name( $robhub_subscription_plan );
	$robhub_subscription_end_date_and_time = $robhub_subscription['subscription_end'] ?? false;
	$robhub_subscription_end_timestamp     = $robhub_subscription_end_date_and_time
		? strtotime( $robhub_subscription_end_date_and_time ) : 0;
	$has_active_subscription               = ( 'free' !== $robhub_subscription_plan ) && $robhub_subscription_end_timestamp > time();
	$green_check_icon                      = ai4seo_get_svg_tag( 'check', '', 'ai4seo-dark-green-icon ai4seo-upscaled-inline-icon' ) . ' ';
	$red_x_icon                            = ai4seo_get_svg_tag( 'xmark', '', 'ai4seo-red-icon ai4seo-upscaled-inline-icon' ) . ' ';

	echo "<div class='ai4seo-centered-inline-content'>";
		echo '<ul>';
			echo '<li>';
	if ( $metadata_credits_cost_per_post ) {
		ai4seo_echo_wp_kses(
			sprintf(
			/* translators: %s: Number of credits per piece of metadata. */
				$green_check_icon . __( 'Metadata per page/post/etc.: %s', 'ai-for-seo' ),
				"<span class='ai4seo-credits-usage-badge'><strong>" . esc_html( ai4seo_format_number_i18n( $metadata_credits_cost_per_post ) ) . '</strong> '
								. esc_html( _n( 'Credit', 'Credits', $metadata_credits_cost_per_post, 'ai-for-seo' ) ) . '</span>'
			)
		);

		// Keep identical tooltip content while giving this shared icon a metadata-specific accessible name.
		ai4seo_echo_wp_kses(
			ai4seo_get_icon_with_tooltip_tag(
				sprintf(
					/* translators: %s: List of active metadata tags. */
					__( 'Your current generation setup: %s', 'ai-for-seo' ),
					esc_html( implode( ', ', $active_meta_tags_names ) )
				),
				'',
				'circle-question',
				__( 'Metadata', 'ai-for-seo' ) . ': ' . __( 'Help', 'ai-for-seo' )
			)
		);
	} else {
		ai4seo_echo_wp_kses(
			sprintf(
				__( 'No meta tags are currently active.', 'ai-for-seo' )
			)
		);
	}
			echo '</li>';
				echo '<li>';
	if ( $attachment_attributes_credits_cost_per_attachment_post ) {
		ai4seo_echo_wp_kses(
			sprintf(
			/* translators: %s: Number of credits per image attribute set. */
				$green_check_icon . __( 'Media attributes per image: %s', 'ai-for-seo' ),
				"<span class='ai4seo-credits-usage-badge'><strong>" . esc_html( ai4seo_format_number_i18n( $attachment_attributes_credits_cost_per_attachment_post ) ) . '</strong> '
								. esc_html( _n( 'Credit', 'Credits', $attachment_attributes_credits_cost_per_attachment_post, 'ai-for-seo' ) ) . '</span>'
			)
		);

		// Keep identical tooltip content while giving this shared icon a media-specific accessible name.
		ai4seo_echo_wp_kses(
			ai4seo_get_icon_with_tooltip_tag(
				sprintf(
					/* translators: %s: List of active media attributes. */
					__( 'Your current generation setup: %s', 'ai-for-seo' ),
					esc_html( implode( ', ', $active_attachment_attribute_names ) )
				),
				'',
				'circle-question',
				__( 'Media attributes', 'ai-for-seo' ) . ': ' . __( 'Help', 'ai-for-seo' )
			)
		);
	} else {
		ai4seo_echo_wp_kses(
			sprintf(
				__( 'No media attributes are currently active.', 'ai-for-seo' )
			)
		);
	}
			echo '</li>';

	if ( ! $can_afford_at_least_one_generation ) {
		echo "<li class='ai4seo-red-message'>";
			ai4seo_echo_wp_kses(
				sprintf(
					$red_x_icon . __( 'Your Credits balance is insufficient to cover any additional AI generations.', 'ai-for-seo' )
				)
			);
		echo '</li>';
	} elseif ( $credits_percentage < 100 ) {
		echo "<li class='ai4seo-red-message'>";
			ai4seo_echo_wp_kses(
				sprintf(
				/* translators: %s: Percentage of remaining coverage. */
					$red_x_icon . __( 'Your Credits balance only covers approximately <strong>%1$s%%</strong> of the remaining pages / media files.', 'ai-for-seo' ),
					esc_html( ai4seo_format_number_i18n( $credits_percentage ) )
				)
			);
		echo '</li>';
	}

	if ( $is_payg_enabled && $payg_credits_pack_amount > 0 ) {
		echo "<li class='ai4seo-green-message'>";
			ai4seo_echo_wp_kses(
				sprintf(
				/* translators: %s: PAYG refill credits amount. */
					$green_check_icon . __( 'Pay-As-You-Go is active with a refill size of <strong>%s Credits</strong>.', 'ai-for-seo' ),
					esc_html( ai4seo_format_number_i18n( $payg_credits_pack_amount, 0 ) )
				)
			);
		echo '</li>';
	}

	if ( $has_active_subscription ) {
		echo "<li class='ai4seo-green-message'>";
			ai4seo_echo_wp_kses(
				sprintf(
				/* translators: %s: Subscription plan name. */
					$green_check_icon . __( 'Your active subscription plan: <strong>%s</strong>.', 'ai-for-seo' ),
					esc_html( $robhub_subscription_plan_name )
				)
			);
		echo '</li>';
	}

	if ( ! $is_payg_enabled && ! $has_active_subscription && $credits_percentage < 100 ) {
		echo "<li class='ai4seo-red-message'>";
			ai4seo_echo_wp_kses( $red_x_icon . __( 'No active subscription or Pay-As-You-Go refill is currently enabled.', 'ai-for-seo' ) );
		echo '</li>';
	}
		echo '</ul>';
	echo '</div>';
}


/**
 * Render the currently active discount notice.
 *
 * @param bool $show_actions Whether to include purchase and offer-preference buttons.
 * @return void
 */
function ai4seo_echo_current_discount( bool $show_actions = true ) {
	if ( ! ai4seo_should_show_notification( 'discount' ) || ai4seo_is_notification_dismissed( 'discount' ) ) {
		return;
	}

	$ai4seo_current_discount = ai4seo_read_environmental_variable( AI4SEO_ENVIRONMENTAL_VARIABLE_CURRENT_DISCOUNT );

	if ( ! $ai4seo_current_discount || ( ! empty( $ai4seo_current_discount['expires_at'] ) && $ai4seo_current_discount['expires_at'] <= time() ) ) {
		return;
	}

	// create green bubble with gift icon and discount percentage.
	echo "<div class='ai4seo-green-bubble ai4seo-discount-available-message' data-offer-surface='plugin' data-notification-index='discount'>";

		ai4seo_echo_wp_kses( ai4seo_get_svg_tag( 'gift', esc_attr__( 'Discount available!', 'ai-for-seo' ) ) );
		echo ' ';

		// with countdown.
	$time_left = ! empty( $ai4seo_current_discount['expires_at'] ) ? max( 0, $ai4seo_current_discount['expires_at'] - time() ) : (int) ( $ai4seo_current_discount['expire_in'] ?? 0 );
	if ( $time_left > 0 ) {
		printf(
			/* translators: 1: Discount percentage. 2: Remaining time. */
			esc_html__( '%1$s%% discount available (time left: %2$s)', 'ai-for-seo' ),
			(int) $ai4seo_current_discount['percentage'],
			"<span class='ai4seo-countdown ai4seo-ignore-during-dashboard-refresh' data-time-left='" . esc_attr( $time_left ) . "' data-trigger='ai4seo_refresh_robhub_account'>" . esc_html( ai4seo_format_seconds_to_hhmmss_or_days_hhmmss( $time_left ) ) . '</span>'
		);
		// without countdown.
	} else {
		printf(
			/* translators: %s: Discount percentage. */
			esc_html__( '%1$s%% discount available', 'ai-for-seo' ),
			(int) $ai4seo_current_discount['percentage']
		);
	}
	if ( $show_actions ) {
		echo '<div class="ai4seo-buttons-wrapper">';
		ai4seo_echo_wp_kses( ai4seo_get_icon_button_tag( 'gift', __( 'Grab Deal', 'ai-for-seo' ), 'ai4seo-unicorn-button', 'ai4seo_open_get_more_credits_modal();' ) );
		ai4seo_echo_wp_kses( ai4seo_get_offer_preference_button( 'plugin' ) );
		echo '</div>';
	}
	echo '</div>';
}


/**
 * Return the copyable voucher-code control.
 *
 * @param string $voucher_code Voucher code to display.
 * @return string Voucher-code HTML.
 */
function ai4seo_get_voucher_code_output( $voucher_code ): string {
	$voucher_code_output              = "<div class='ai4seo-voucher-code-wrapper'>";
		$voucher_code_output         .= "<div class='ai4seo-voucher-code'>" . esc_html( $voucher_code );
				$voucher_code_output .= "<button class='ai4seo-button ai4seo-secondary-button ai4seo-icon-only-button ai4seo-copy-voucher-code-button ai4seo-copy-to-clipboard' data-clipboard-text='" . esc_attr( $voucher_code ) . "' title='" . esc_attr__( 'Copy voucher code', 'ai-for-seo' ) . "'>";
				$voucher_code_output .= ai4seo_get_svg_tag( 'copy' );
			$voucher_code_output     .= '</button>';
			$voucher_code_output     .= "<div class='ai4seo-copy-voucher-code-tooltip ai4seo-copied-to-clipboard'>👍 " . esc_html__( 'Copied!', 'ai-for-seo' ) . '</div>';
		$voucher_code_output         .= '</div>';
	$voucher_code_output             .= '</div>';

	return $voucher_code_output;
}


/**
 * Function to return the HTML for a dashicon tag
 *
 * @param string $icon_name The name of the dashicon.
 * @param string $css_class The CSS class to add to the icon (optional).
 * @param bool   $is_decorative Whether the icon is decorative (optional).
 * @return string The HTML for the dashicon tag
 */
function ai4seo_get_dashicon_tag(
	string $icon_name,
	string $css_class = '',
	bool $is_decorative = false
): string {
	$aria_hidden_attribute = $is_decorative ? ' aria-hidden="true"' : '';

	return '<i' . $aria_hidden_attribute
		. ' class="dashicons dashicons-' . esc_attr( $icon_name ) . ' ' . esc_attr( $css_class ) . '"></i>';
}


/**
 * Function to return the HTML for a dashicon tag for the menu items
 *
 * @param string $plugin_page The name of the plugin page (e.g., "page", "post", "category", etc.).
 * @return string The HTML for the dashicon tag for the menu items
 */
function ai4seo_get_dashicon_tag_for_navigation( $plugin_page ): string {
	$icon_name_mapping = array(
		'default'          => 'text-page',
		'page'             => 'admin-page',
		'post'             => 'admin-post',
		'category'         => 'category',
		'post_tag'         => 'tag',
		'post_format'      => 'format-aside',
		'product'          => 'products',
		'product-category' => 'products',
		'portfolio'        => 'portfolio',
		'attachment'       => 'admin-media',
		'media files'      => 'admin-media',
		'media'            => 'admin-media',
		'rss'              => 'rss',
		'rss-feed'         => 'rss',
		'rss_feed'         => 'rss',
	);

	$icon_name = $icon_name_mapping[ $plugin_page ] ?? $icon_name_mapping['default'];

	return ai4seo_get_dashicon_tag( $icon_name, 'ai4seo-menu-item-icon', true );
}


// endregion
// ___________________________________________________________________________________________.
