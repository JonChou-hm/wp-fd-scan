<?php
/**
 * Shared, side-effect-free helpers used by both the admin (write) side and the public (render) side.
 *
 * Everything here is a plain function with the gt_ prefix so templates, traits and add-ons can call it
 * without needing the plugin object. Loaded from the main plugin file right after the Composer autoloader.
 *
 * @package    Genealogical_Tree
 * @subpackage Genealogical_Tree/includes
 * @since      2.2.9
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

if ( ! defined( 'GT_CAP_FAMILY_GROUP' ) ) {
	/** Capability that lets a user create and edit family groups they own (replaces the blanket manage_categories). */
	define( 'GT_CAP_FAMILY_GROUP', 'manage_gt_family_group' );
}

if ( ! function_exists( 'gt_is_visible_member' ) ) {
	/**
	 * Whether a person may be shown to the current visitor: a gt-member post that is published,
	 * or that the current user is allowed to read (draft/private/pending for its author and editors).
	 *
	 * @param int|string|\WP_Post $post Post ID or object.
	 * @return bool
	 */
	function gt_is_visible_member( $post ) {
		$post = get_post( $post );
		if ( ! $post || 'gt-member' !== $post->post_type ) {
			return false;
		}
		if ( 'publish' === $post->post_status ) {
			return true;
		}
		return is_user_logged_in() && current_user_can( 'read_post', $post->ID );
	}
}

if ( ! function_exists( 'gt_is_visible_post' ) ) {
	/**
	 * Same rule for any of the plugin's post types (gt-family, gt-tree).
	 *
	 * @param int|string|\WP_Post $post Post ID or object.
	 * @param string|array        $types Allowed post types.
	 * @return bool
	 */
	function gt_is_visible_post( $post, $types ) {
		$post = get_post( $post );
		if ( ! $post || ! in_array( $post->post_type, (array) $types, true ) ) {
			return false;
		}
		if ( 'publish' === $post->post_status ) {
			return true;
		}
		return is_user_logged_in() && current_user_can( 'read_post', $post->ID );
	}
}

if ( ! function_exists( 'gt_user_can_edit_member' ) ) {
	/**
	 * Object-level check used before writing relationship meta into another person's post.
	 *
	 * @param int|string $post_id Post ID.
	 * @return bool
	 */
	function gt_user_can_edit_member( $post_id ) {
		$post_id = absint( $post_id );
		return $post_id && 'gt-member' === get_post_type( $post_id ) && current_user_can( 'edit_post', $post_id );
	}
}

if ( ! function_exists( 'gt_user_can_edit_family' ) ) {
	/**
	 * Object-level check for gt-family posts.
	 *
	 * @param int|string $post_id Post ID.
	 * @return bool
	 */
	function gt_user_can_edit_family( $post_id ) {
		$post_id = absint( $post_id );
		return $post_id && 'gt-family' === get_post_type( $post_id ) && current_user_can( 'edit_post', $post_id );
	}
}

if ( ! function_exists( 'gt_user_can_manage_family_group' ) ) {
	/**
	 * Whether the user may edit, delete, export or configure a family group: its creator, or anyone who may
	 * edit other people's posts (editors, administrators, gt_manager).
	 *
	 * @param int|\WP_Term $term    Term ID or object.
	 * @param int          $user_id User ID, defaults to the current user.
	 * @return bool
	 */
	function gt_user_can_manage_family_group( $term, $user_id = 0 ) {
		$term_id = $term instanceof \WP_Term ? $term->term_id : absint( $term );
		$user_id = $user_id ? absint( $user_id ) : get_current_user_id();
		if ( ! $term_id || ! $user_id ) {
			return false;
		}
		if ( user_can( $user_id, 'edit_others_posts' ) || user_can( $user_id, 'manage_options' ) ) {
			return true;
		}
		$created_by = (int) get_term_meta( $term_id, 'created_by', true );
		return $created_by && $created_by === $user_id && user_can( $user_id, GT_CAP_FAMILY_GROUP );
	}
}

if ( ! function_exists( 'gt_sanitize_css_value' ) ) {
	/**
	 * Keep a CSS declaration value (colour, length, gradient, url()) from breaking out of the declaration or
	 * the HTML attribute it is printed into. Anything that could close a quote, a declaration block or an
	 * attribute, or that is executable in legacy engines, empties the value.
	 *
	 * @param mixed $value Raw value.
	 * @return string Clean value or ''.
	 */
	function gt_sanitize_css_value( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		if ( preg_match( '/(expression\s*\(|javascript\s*:|vbscript\s*:|data\s*:|@import|behavior\s*:|-moz-binding|<|>|\\\\)/i', $value ) ) {
			return '';
		}
		// Letters, digits, # % . , ( ) : / _ - and whitespace: enough for colours, lengths, gradients and url(https://…).
		if ( ! preg_match( '/^[A-Za-z0-9#%.,()\s:\/_\-]+$/', $value ) ) {
			return '';
		}
		if ( preg_match_all( '/url\(\s*([^)]*)\)/i', $value, $m ) ) {
			foreach ( $m[1] as $url ) {
				if ( ! preg_match( '#^(https?:)?//|^/#i', trim( $url ) ) ) {
					return '';
				}
			}
		}
		return $value;
	}
}

if ( ! function_exists( 'gt_sanitize_tree_settings' ) ) {
	/**
	 * Sanitize the tree-settings array (post meta `tree`, shortcode attributes) field by field, by key.
	 * Unknown keys fall back to the CSS value sanitizer, so nothing stored here can ever carry a quote,
	 * a brace, a semicolon or a tag.
	 *
	 * @param mixed  $input Raw settings (array or scalar).
	 * @param string $key   Key of this node (internal, used when recursing).
	 * @return array|string
	 */
	function gt_sanitize_tree_settings( $input, $key = '', $parent = '' ) {
		if ( is_array( $input ) ) {
			$out = array();
			foreach ( $input as $k => $v ) {
				$k         = preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $k );
				$out[ $k ] = gt_sanitize_tree_settings( $v, $k, $key );
			}
			return $out;
		}
		$value = is_scalar( $input ) ? trim( (string) $input ) : '';
		// Nested keys that share a name with a top-level one: border.style is a CSS border style, box.layout a box layout.
		if ( 'style' === $key && 'border' === $parent ) {
			return in_array( $value, array( 'none', 'solid', 'dashed', 'dotted', 'double', 'groove', 'ridge', 'inset', 'outset', 'hidden' ), true ) ? $value : 'solid';
		}
		if ( 'layout' === $key && 'box' === $parent ) {
			return in_array( $value, array( 'vr', 'hr', 'gt-vr', 'gt-hr' ), true ) ? $value : 'vr';
		}
		if ( 'tree_id' === $key ) {
			return (string) absint( $value );
		}
		switch ( $key ) {
			case 'root':
			case 'family':
			case 'tree_page':
				return '' === $value ? '' : (string) absint( $value );
			case 'style':
				return preg_match( '/^[1-6](-alt)?$/', $value ) ? $value : '1';
			case 'layout':
				return in_array( $value, array( 'vr', 'hr' ), true ) ? $value : 'vr';
			case 'align':
				return in_array( $value, array( 'left', 'center', 'right' ), true ) ? $value : 'center';
			case 'generation_number':
			case 'generation_number_ancestor':
			case 'generation_start_from':
				return '' === $value ? '' : (string) (int) $value;
			case 'font_family':
				return preg_match( '/^[A-Za-z0-9 ,\-]{0,100}$/', $value ) ? $value : 'inherit';
			case 'font_weight':
			case 'font_style':
			case 'name':
			case 'birt':
			case 'deat':
			case 'gender':
			case 'sibling_order':
			case 'ajax':
			case 'popup':
			case 'generation':
			case 'ancestor':
			case 'female_tree':
			case 'hide_spouse':
			case 'hide_un_spouse':
			case 'collapsible_family_root':
			case 'collapsible_family_spouse':
			case 'collapsible_family_onload':
			case 'treelink':
			case 'root_highlight':
			case 'gt_frontend':
			case 'birt_hide_alive':
			case 'show':
				return preg_match( '/^[A-Za-z0-9_\-]{0,40}$/', $value ) ? $value : '';
			case 'marr_icon':
			case 'image_url':
				return $value ? esc_url_raw( $value, array( 'http', 'https' ) ) : '';
			default:
				return gt_sanitize_css_value( $value );
		}
	}
}

if ( ! function_exists( 'gt_sanitize_sex' ) ) {
	/**
	 * Sex is one of the GEDCOM codes M, F, U (or empty).
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	function gt_sanitize_sex( $value ) {
		$value = strtoupper( substr( trim( (string) $value ), 0, 1 ) );
		return in_array( $value, array( 'M', 'F', 'U' ), true ) ? $value : '';
	}
}

if ( ! function_exists( 'gt_flash_set' ) ) {
	/**
	 * Per-user (or per-visitor) short-lived message, replacing the global options that were used as flash state.
	 *
	 * @param string $key   Message key.
	 * @param mixed  $value Value; null deletes.
	 * @param int    $ttl   Seconds.
	 */
	function gt_flash_set( $key, $value, $ttl = 300 ) {
		$name = 'gt_flash_' . md5( $key . '|' . gt_flash_identity() );
		if ( null === $value ) {
			delete_transient( $name );
		} else {
			set_transient( $name, $value, $ttl );
		}
	}
}

if ( ! function_exists( 'gt_flash_get' ) ) {
	/**
	 * Read and clear a flash message.
	 *
	 * @param string $key Message key.
	 * @return mixed|null
	 */
	function gt_flash_get( $key ) {
		$name  = 'gt_flash_' . md5( $key . '|' . gt_flash_identity() );
		$value = get_transient( $name );
		if ( false !== $value ) {
			delete_transient( $name );
			return $value;
		}
		return null;
	}
}

if ( ! function_exists( 'gt_flash_identity' ) ) {
	/**
	 * Identity for flash messages: the user ID when logged in, else a hash of the visitor's address and agent.
	 *
	 * @return string
	 */
	function gt_flash_identity() {
		$uid = get_current_user_id();
		if ( $uid ) {
			return 'u' . $uid;
		}
		$addr  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		return 'v' . md5( $addr . '|' . $agent . '|' . wp_salt( 'nonce' ) );
	}
}

if ( ! function_exists( 'gt_private_dir' ) ) {
	/**
	 * A scratch directory the web server never serves: under the system temp dir (not under the document root,
	 * so it does not depend on .htaccess, which nginx ignores), namespaced per site. Used for export files and
	 * import scratch space; files older than a day are purged on each call. Returns '' when it cannot be created.
	 *
	 * @param string $sub Optional sub-directory name (sanitized to [A-Za-z0-9_-]).
	 * @return string Absolute path without trailing slash, or ''.
	 */
	function gt_private_dir( $sub = '' ) {
		$base = untrailingslashit( get_temp_dir() );
		if ( ! $base || ! wp_is_writable( $base ) ) {
			$upload = wp_upload_dir();
			if ( ! empty( $upload['error'] ) ) {
				return '';
			}
			$base = $upload['basedir'];
		}
		$dir = $base . '/genealogical-tree-' . substr( md5( ABSPATH . get_current_blog_id() . wp_salt( 'auth' ) ), 0, 12 );
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return '';
		}
		if ( ! file_exists( $dir . '/index.php' ) ) {
			file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			file_put_contents( $dir . '/.htaccess', "Order deny,allow\nDeny from all\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		gt_purge_private_dir( $dir );
		$sub = preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $sub );
		if ( '' !== $sub ) {
			$dir .= '/' . $sub;
			if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
				return '';
			}
		}
		return $dir;
	}
}

if ( ! function_exists( 'gt_purge_private_dir' ) ) {
	/**
	 * Delete files (and emptied sub-directories) older than a day inside the private directory. Throttled to
	 * once per hour per site through a transient.
	 *
	 * @param string $dir Absolute path of the private root.
	 * @param int    $max_age Seconds.
	 */
	function gt_purge_private_dir( $dir, $max_age = DAY_IN_SECONDS ) {
		if ( get_transient( 'gt_private_purge' ) ) {
			return;
		}
		set_transient( 'gt_private_purge', 1, HOUR_IN_SECONDS );
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$now   = time();
		$items = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $items as $item ) {
			$name = $item->getFilename();
			if ( 'index.php' === $name || '.htaccess' === $name ) {
				continue;
			}
			if ( $item->isDir() ) {
				@rmdir( $item->getPathname() ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
			} elseif ( $now - $item->getMTime() > $max_age ) {
				wp_delete_file( $item->getPathname() );
			}
		}
	}
}

if ( ! function_exists( 'gt_tree_privacy' ) ) {
	/**
	 * The privacy-relevant switches of a tree, for the REST layer to apply server-side instead of in the browser.
	 *
	 * @param int $tree_id gt-tree post ID (0 = defaults).
	 * @return array{birt:string,deat:string,birt_hide_alive:bool,hide_spouse:bool,generation_number:int,generation_number_ancestor:int}
	 */
	function gt_tree_privacy( $tree_id ) {
		$out = array(
			'birt'                       => 'full',
			'deat'                       => 'full',
			'birt_hide_alive'            => false,
			'hide_spouse'                => false,
			'generation_number'          => -1,
			'generation_number_ancestor' => -1,
		);
		$tree_id = absint( $tree_id );
		if ( ! $tree_id || 'gt-tree' !== get_post_type( $tree_id ) ) {
			return $out;
		}
		$meta = get_post_meta( $tree_id, 'tree', true );
		if ( ! is_array( $meta ) ) {
			return $out;
		}
		$flag = static function ( $v ) {
			return in_array( $v, array( 'on', '1', 1, true, 'true' ), true );
		};
		if ( isset( $meta['birt'] ) && '' !== $meta['birt'] ) {
			$out['birt'] = sanitize_key( $meta['birt'] );
		}
		if ( isset( $meta['deat'] ) && '' !== $meta['deat'] ) {
			$out['deat'] = sanitize_key( $meta['deat'] );
		}
		$out['birt_hide_alive'] = isset( $meta['birt_hide_alive'] ) && $flag( $meta['birt_hide_alive'] );
		$out['hide_spouse']     = isset( $meta['hide_spouse'] ) && $flag( $meta['hide_spouse'] );
		if ( isset( $meta['generation_number'] ) && '' !== $meta['generation_number'] ) {
			$out['generation_number'] = (int) $meta['generation_number'];
		}
		if ( isset( $meta['generation_number_ancestor'] ) && '' !== $meta['generation_number_ancestor'] ) {
			$out['generation_number_ancestor'] = (int) $meta['generation_number_ancestor'];
		}
		return $out;
	}
}

if ( ! function_exists( 'gt_map_family_group_caps' ) ) {
	/**
	 * Object-level authorization for family groups: editing or deleting a specific group requires being its
	 * creator (or being allowed to edit other people's posts). Creating groups and listing them only needs the
	 * role capability. Hooked to map_meta_cap.
	 *
	 * @param string[] $caps    Primitive capabilities required.
	 * @param string   $cap     Capability being checked.
	 * @param int      $user_id User ID.
	 * @param array    $args    Arguments; $args[0] is the term ID for edit_term / delete_term.
	 * @return string[]
	 */
	function gt_map_family_group_caps( $caps, $cap, $user_id, $args ) {
		if ( 'edit_term' !== $cap && 'delete_term' !== $cap ) {
			return $caps;
		}
		$term_id = isset( $args[0] ) ? absint( $args[0] ) : 0;
		if ( ! $term_id ) {
			return $caps;
		}
		$term = get_term( $term_id );
		if ( ! $term || is_wp_error( $term ) || 'gt-family-group' !== $term->taxonomy ) {
			return $caps;
		}
		if ( ! gt_user_can_manage_family_group( $term_id, $user_id ) ) {
			return array( 'do_not_allow' );
		}
		return $caps;
	}
}

if ( ! function_exists( 'gt_members_by_email' ) ) {
	/**
	 * Persons whose stored e-mail matches, for the privacy tools.
	 *
	 * @param string $email E-mail address.
	 * @param int    $page  1-based page of 50.
	 * @return int[] Post IDs.
	 */
	function gt_members_by_email( $email, $page = 1 ) {
		$email = sanitize_email( $email );
		if ( ! $email ) {
			return array();
		}
		$query = new \WP_Query(
			array(
				'post_type'      => 'gt-member',
				'post_status'    => 'any',
				'posts_per_page' => 50,
				'paged'          => max( 1, (int) $page ),
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => 'email',
						'value'   => $email,
						'compare' => '=',
					),
				),
			)
		);
		return array_map( 'intval', $query->posts );
	}
}

if ( ! function_exists( 'gt_privacy_exporter' ) ) {
	/**
	 * Personal data exporter (Tools → Export Personal Data): the persons recorded with this e-mail address.
	 *
	 * @param string $email_address E-mail address.
	 * @param int    $page          Page.
	 * @return array{data:array,done:bool}
	 */
	function gt_privacy_exporter( $email_address, $page = 1 ) {
		$ids  = gt_members_by_email( $email_address, $page );
		$data = array();
		foreach ( $ids as $id ) {
			$fields = array(
				array( 'name' => __( 'Name', 'genealogical-tree' ), 'value' => get_the_title( $id ) ),
				array( 'name' => __( 'Sex', 'genealogical-tree' ), 'value' => (string) get_post_meta( $id, 'sex', true ) ),
			);
			foreach ( array( 'phone' => __( 'Phone', 'genealogical-tree' ), 'email' => __( 'Email', 'genealogical-tree' ), 'address' => __( 'Address', 'genealogical-tree' ) ) as $key => $label ) {
				foreach ( (array) get_post_meta( $id, $key ) as $value ) {
					if ( is_scalar( $value ) && '' !== (string) $value ) {
						$fields[] = array( 'name' => $label, 'value' => (string) $value );
					}
				}
			}
			$data[] = array(
				'group_id'    => 'gt-member',
				'group_label' => __( 'Genealogical Tree persons', 'genealogical-tree' ),
				'item_id'     => 'gt-member-' . $id,
				'data'        => $fields,
			);
		}
		return array( 'data' => $data, 'done' => count( $ids ) < 50 );
	}
}

if ( ! function_exists( 'gt_privacy_eraser' ) ) {
	/**
	 * Personal data eraser: removes contact details (phone, e-mail, address, notes) from persons recorded
	 * with this e-mail address. Names and relationships stay, because they describe the family, not the
	 * requester alone; the administrator decides about those.
	 *
	 * @param string $email_address E-mail address.
	 * @param int    $page          Page.
	 * @return array{items_removed:int,items_retained:int,messages:string[],done:bool}
	 */
	function gt_privacy_eraser( $email_address, $page = 1 ) {
		$ids     = gt_members_by_email( $email_address, 1 ); // deletion shrinks the result set, so always page 1
		$removed = 0;
		foreach ( $ids as $id ) {
			foreach ( array( 'phone', 'email', 'address', 'note' ) as $key ) {
				if ( get_post_meta( $id, $key ) ) {
					delete_post_meta( $id, $key );
					++$removed;
				}
			}
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => count( $ids ) ? count( $ids ) : 0,
			'messages'       => count( $ids ) ? array( __( 'Names and family relationships of the matching persons were kept; contact details were removed.', 'genealogical-tree' ) ) : array(),
			'done'           => true,
		);
	}
}

if ( ! function_exists( 'gt_register_privacy_exporter' ) ) {
	/**
	 * Register the exporter with WordPress.
	 *
	 * @param array $exporters Registered exporters.
	 * @return array
	 */
	function gt_register_privacy_exporter( $exporters ) {
		$exporters['genealogical-tree'] = array(
			'exporter_friendly_name' => __( 'Genealogical Tree', 'genealogical-tree' ),
			'callback'               => 'gt_privacy_exporter',
		);
		return $exporters;
	}
}

if ( ! function_exists( 'gt_register_privacy_eraser' ) ) {
	/**
	 * Register the eraser with WordPress.
	 *
	 * @param array $erasers Registered erasers.
	 * @return array
	 */
	function gt_register_privacy_eraser( $erasers ) {
		$erasers['genealogical-tree'] = array(
			'eraser_friendly_name' => __( 'Genealogical Tree', 'genealogical-tree' ),
			'callback'             => 'gt_privacy_eraser',
		);
		return $erasers;
	}
}

/**
 * Four-digit year of a stored event date, or '' when none can be recognised.
 *
 * Dates arrive as GEDCOM text ("5 MAY 1904", "ABT 1904", "BET 1900 AND 1910"), as picker output
 * ("1904-05-12", "12/05/1904") or as a bare year. strtotime() reads a bare "1904" as the time 19:04 of
 * today, which showed people born 1900-1923 as born this year, so the year is taken from the text first.
 *
 * @since 2.2.9
 *
 * @param mixed $date Stored date text.
 * @return string
 */
function gt_date_year( $date ) {
	$date = is_scalar( $date ) ? trim( (string) $date ) : '';

	if ( '' === $date ) {
		return '';
	}

	if ( preg_match( '/(?<!\d)(\d{4})(?!\d)/', $date, $m ) ) {
		return $m[1];
	}

	$timestamp = strtotime( str_replace( '/', '-', $date ) );

	return false !== $timestamp ? wp_date( 'Y', $timestamp ) : '';
}

/**
 * Sortable key (YYYYMMDD as an integer) for a stored event date; 0 when the date is unknown.
 *
 * Handles GEDCOM qualifiers, year-only and year-month values explicitly so that siblings and events
 * are ordered by their real year instead of by what strtotime() guesses.
 *
 * @since 2.2.9
 *
 * @param mixed $date Stored date text.
 * @return int
 */
function gt_date_sort_key( $date ) {
	$date = is_scalar( $date ) ? trim( (string) $date ) : '';

	if ( '' === $date ) {
		return 0;
	}

	$clean = preg_replace( '/\b(ABT|EST|CAL|BEF|AFT|FROM|TO|BET|AND|INT)\b\.?/i', ' ', $date );
	$clean = trim( preg_replace( '/\s+/', ' ', str_replace( '/', '-', $clean ) ) );

	// "BET 1900 AND 1910" / "FROM 1900 TO 1910": order by the first year.
	if ( preg_match( '/^(\d{4})\s+\d{4}$/', $clean, $m ) ) {
		return ( (int) $m[1] ) * 10000 + 101;
	}

	if ( preg_match( '/^(\d{4})(?:-(\d{1,2}))?(?:-(\d{1,2}))?$/', $clean, $m ) ) {
		$month = isset( $m[2] ) ? max( 1, min( 12, (int) $m[2] ) ) : 1;
		$day   = isset( $m[3] ) ? max( 1, min( 31, (int) $m[3] ) ) : 1;

		return ( (int) $m[1] ) * 10000 + $month * 100 + $day;
	}

	$timestamp = strtotime( $clean );

	if ( false !== $timestamp ) {
		return (int) gmdate( 'Ymd', $timestamp );
	}

	$year = gt_date_year( $clean );

	return '' !== $year ? ( (int) $year ) * 10000 + 101 : 0;
}
