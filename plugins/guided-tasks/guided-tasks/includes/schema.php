<?php
/**
 * Workflow document validation and portable screen registry.
 *
 * @package GuidedTasks
 */

namespace VexMedia\GuidedTasks;

defined( 'ABSPATH' ) || exit;

/**
 * Build a client-safe REST error.
 *
 * @param string $message Human-readable error.
 * @param int    $code HTTP status.
 * @return \WP_Error
 */
function problem( $message, $code = 400 ) {
	return new \WP_Error( 'guided_tasks_invalid', $message, array( 'status' => $code ) );
}

/**
 * Normalise a bounded piece of author-entered text.
 *
 * @param mixed $value Untrusted input.
 * @param int   $limit Maximum character count.
 * @return string
 */
function short_text( $value, $limit = 180 ) {
	return is_string( $value ) ? mb_substr( sanitize_text_field( $value ), 0, $limit ) : '';
}

/**
 * Use the site's registered vocabulary while keeping routing and permissions portable.
 *
 * @param \WP_Post_Type $type Registered post type.
 * @return array
 */
function type_screens( $type ) {
	$labels = $type->labels;
	$query  = 'post' === $type->name ? '' : '?post_type=' . $type->name;
	$words  = array(
		'section'  => short_text( $labels->menu_name ),
		'singular' => short_text( $labels->singular_name ),
		'all'      => short_text( $labels->all_items ),
		'add'      => short_text( $labels->add_new ),
	);
	return array(
		$type->name . '-list' => array( short_text( $labels->name ), 'edit.php' . $query, $type->cap->edit_posts, $words ),
		$type->name . '-new'  => array( short_text( $labels->add_new_item ), 'post-new.php' . $query, $type->cap->create_posts, $words ),
		$type->name . '-edit' => array( short_text( $labels->edit_item ), 'edit.php' . $query, $type->cap->edit_posts, $words ),
	);
}

/**
 * Return the registered, capability-bound admin destinations.
 *
 * @return array
 */
function screens() {
	$all = array( 'dashboard' => array( 'Dashboard', 'index.php', 'read' ) );
	foreach ( array( 'post', 'page' ) as $type ) {
		$all += type_screens( get_post_type_object( $type ) );
	}
	$all['media']  = array( 'Media Library', 'upload.php', 'upload_files' );
	$all['upload'] = array( 'Upload media', 'media-new.php', 'upload_files' );
	foreach ( array( 'category', 'post_tag' ) as $taxonomy ) {
		$tax              = get_taxonomy( $taxonomy );
		$all[ $taxonomy ] = array(
			short_text( $tax->labels->name ),
			'edit-tags.php?taxonomy=' . $taxonomy,
			$tax->cap->manage_terms,
			array(
				'taxonomy' => true,
				'section'  => $all['post-list'][3]['section'],
				'singular' => $tax->labels->singular_name,
				'add'      => $tax->labels->add_new_item,
			),
		);
	}
	return apply_filters( 'guided_tasks_screens', $all );
}

/**
 * Return registered outcome identifiers and author-facing labels.
 *
 * @return array
 */
function outcomes() {
	return apply_filters(
		'guided_tasks_outcomes',
		array(
			'manual'    => 'Client reviews the result',
			'saved'     => 'WordPress saved the post or page',
			'published' => 'WordPress published the post or page',
			'term'      => 'WordPress saved the category or tag',
			'uploaded'  => 'WordPress created the attachment',
		)
	);
}

/**
 * Validate an identifier before it enters a portable target.
 *
 * @param mixed $value Untrusted input.
 * @return string
 */
function safe_token( $value ) {
	return is_string( $value ) && preg_match( '/^[a-zA-Z][\w:-]{0,79}$/D', $value )
		&& ! preg_match( '/pass|secret|token|nonce|card|cvv|iban|billing|credential|api.?key|auth|email|address|phone|customer|payment|[\da-f]{12,}/i', $value ) ? $value : '';
}

/**
 * Validate an accessible command or field caption recorded on the active screen.
 *
 * @param mixed $text UI label.
 * @return bool
 */
function interface_caption( $text ) {
	return is_string( $text ) && '' !== $text && short_text( $text, 100 ) === $text && preg_match( '/\p{L}/u', $text ) && ! preg_match( '~[<>@=\\\\{}]|://|\d{4,}|[a-zA-Z0-9_-]{32,}~u', $text );
}

/**
 * Keep only recognised semantic properties and approved labels.
 *
 * @param mixed      $raw Incoming document or property map.
 * @param array|null $vocabulary Approved interface labels for this screen.
 * @return array
 */
function target( $raw, $vocabulary = null ) {
	$raw   = is_array( $raw ) ? $raw : array();
	$clean = array();
	foreach ( array( 'id', 'name', 'role', 'tag', 'block', 'key', 'adapter' ) as $key ) {
		$value = safe_token( $raw[ $key ] ?? '' );
		if ( $value ) {
			$clean[ $key ] = $value;
		}
	}
	// Navigation references the destination registry; some plugin menu keys are hashes.
	if ( 'admin-navigation' === ( $clean['adapter'] ?? '' ) && empty( $clean['key'] ) && is_string( $raw['key'] ?? null ) && isset( screens()[ $raw['key'] ] ) ) {
		$clean['key'] = $raw['key'];
	}
	// Arbitrary DOM text may contain customer data.
	if ( ! empty( $raw['label'] ) && in_array( $raw['label'], $vocabulary ?? labels(), true ) ) {
		$clean['label'] = $raw['label'];
	}
	if ( interface_caption( $raw['caption'] ?? '' ) && ( in_array( $clean['tag'] ?? '', array( 'button', 'input', 'textarea', 'select', 'a' ), true ) || in_array( $clean['role'] ?? '', array( 'button', 'menuitem', 'tab', 'textbox', 'checkbox', 'switch', 'combobox' ), true ) ) ) {
		$clean['caption'] = $raw['caption'];
	}
	return $clean;
}

/**
 * Return static interface labels which may be recorded.
 *
 * @return array
 */
function labels() {
	$registered = array();
	foreach ( screens() as $screen ) {
		if ( ! current_user_can( $screen[2] ) ) {
			continue;
		}
		$registered[] = $screen[0];
		$registered   = array_merge( $registered, array_values( array_filter( $screen[3] ?? array(), 'is_string' ) ) );
	}
	return apply_filters( 'guided_tasks_safe_labels', array_values( array_unique( array_merge( $registered, array( 'Add title', 'Title', 'Paragraph', 'Add block', 'Block Inserter', 'Publish', 'Save', 'Save draft', 'Update', 'Preview', 'View', 'Settings', 'Post', 'Page', 'Set featured image', 'Replace', 'Select', 'Insert into post', 'Insert into page', 'Media Library', 'Upload files', 'Select Files', 'Add New', 'Add New Post', 'Add New Page', 'Add Category', 'Add New Category', 'Add Tag', 'Add New Tag', 'Name', 'Slug', 'Description', 'Tags', 'Categories', 'Image', 'Choose', 'Open', 'Close', 'Next', 'Done', 'Edit', 'Edit post', 'Edit page', 'Save changes', 'Featured image', 'Add media', 'Select or Upload Media', 'Add new block' ) ) ) ) );
}

/**
 * Validate and normalise a versioned guide document.
 *
 * @param mixed $raw Incoming document or property map.
 * @return array|\WP_Error
 */
function validate_guide( $raw ) {
	if ( ! is_array( $raw ) || 1 !== ( $raw['schema'] ?? 1 ) ) {
		return problem( 'Unsupported guide format.' );
	}
	$all     = screens();
	$start   = $raw['start'] ?? '';
	$outcome = $raw['outcome'] ?? 'manual';
	if ( ! is_string( $start ) || ! isset( $all[ $start ] ) || ! is_string( $outcome ) || ! isset( outcomes()[ $outcome ] ) ) {
		return problem( 'Choose an available starting screen and outcome.' );
	}
	$title = short_text( $raw['title'] ?? '' );
	if ( '' === $title || ! is_array( $raw['steps'] ?? null ) || count( $raw['steps'] ) > 1000 ) {
		return problem( 'A title and a valid list of up to 1,000 steps per guide are required.' );
	}
	$cap = $raw['cap'] ?? 'read';
	if ( ! in_array( $cap, array( 'read', 'edit_posts', 'edit_pages', 'upload_files', 'publish_posts', 'publish_pages', 'manage_options', 'manage_categories' ), true ) ) {
		return problem( 'Unknown assignment permission.' );
	}
	$guide  = array(
		'schema'      => 1,
		'title'       => $title,
		'description' => short_text( $raw['description'] ?? '', 1000 ),
		'category'    => short_text( $raw['category'] ?? '', 80 ),
		'start'       => $start,
		'outcome'     => $outcome,
		'cap'         => $cap,
		'preview'     => ( $raw['preview'] ?? true ) !== false,
		'steps'       => array(),
		'extensions'  => array(),
	);
	$seen   = array();
	$tester = $raw['tester'] ?? '';
	if ( '' !== $tester && ( ! is_string( $tester ) || ! get_user_by( 'login', $tester ) || ! is_user_member_of_blog( get_user_by( 'login', $tester )->ID ) ) ) {
		return problem( 'Choose an existing WordPress login for the client test.' );
	}
	$guide['tester']        = $tester;
	$compat                 = is_array( $raw['compatibility'] ?? null ) ? $raw['compatibility'] : array();
	$guide['compatibility'] = array(
		'engine'    => 1,
		'wordpress' => is_string( $compat['wordpress'] ?? null ) && preg_match( '/^[0-9.]{1,12}$/D', $compat['wordpress'] ) ? $compat['wordpress'] : get_bloginfo( 'version' ),
		'locale'    => sanitize_key( $compat['locale'] ?? get_locale() ),
	);
	$site_labels            = labels();
	$vocabularies           = array();
	foreach ( $raw['steps'] as $item ) {
		if ( ! is_array( $item ) ) {
			return problem( 'Invalid step.' );
		}
		$id          = safe_token( $item['id'] ?? '' );
		$screen      = $item['screen'] ?? $start;
		$kind        = $item['kind'] ?? 'manual';
		$instruction = short_text( $item['instruction'] ?? '', 700 );
		if ( ! $id || isset( $seen[ $id ] ) || ! is_string( $screen ) || ! isset( $all[ $screen ] ) || ! in_array( $kind, array( 'click', 'change', 'input', 'navigate', 'manual', 'commit', 'dialog', 'block' ), true ) || '' === $instruction ) {
			return problem( 'Each step needs a unique identifier, supported screen, action and instruction.' );
		}
		$vocabularies[ $screen ] ??= apply_filters( 'guided_tasks_control_labels', $site_labels, $screen, false );
		$portable                  = target( $item['target'] ?? array(), $vocabularies[ $screen ] );
		$cue                       = array();
		if ( ! empty( $item['control'] ) && ( in_array( $item['control'], $vocabularies[ $screen ], true ) || ( $portable['caption'] ?? '' ) === $item['control'] || ( interface_caption( $item['control'] ) && str_contains( $instruction, $item['control'] ) ) ) ) {
			$cue['control'] = $item['control'];
		}
		if ( ! empty( $item['cue'] ) ) {
			$image = clean_cue( $item['cue'] );
			if ( is_wp_error( $image ) ) {
				return $image;
			}
			$cue['cue'] = $image;
		}
		$seen[ $id ]      = true;
		$guide['steps'][] = $cue + array(
			'id'          => $id,
			'screen'      => $screen,
			'kind'        => $kind,
			'instruction' => $instruction,
			'note'        => short_text( $item['note'] ?? '', 700 ),
			'target'      => $portable,
		);
	}
	$ext = $raw['extensions'] ?? array();
	if ( ! is_array( $ext ) ) {
		return problem( 'Invalid guide extensions.' );
	}
	foreach ( $ext as $key => $settings ) {
		if ( ! is_string( $key ) || ! safe_token( $key ) || ! has_filter( 'guided_tasks_validate_' . $key ) ) {
			return problem( 'An extension required by this guide is unavailable.' );
		}
		$clean = apply_filters( 'guided_tasks_validate_' . $key, $settings, $guide );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}
		$guide['extensions'][ $key ] = $clean;
	}
	return $guide;
}
