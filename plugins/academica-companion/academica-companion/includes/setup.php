<?php
/**
 * Setup: builds a starting site (pages, sample events, people and news, a
 * menu and the static front page) with academica_school_kit_run_setup().
 *
 * Sites start from a demo on the Import Demo screen now (includes/demos.php),
 * so Setup has no screen of its own. The function stays for the scripts that
 * build the demo sites, and a site that used Setup in Companion 1.0 can still
 * remove what it created (academica_school_kit_old_setup_panel()).
 * Everything created is tracked in the `academica_school_kit_demo` option.
 *
 * @package Academica_Companion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require ACADEMICA_SCHOOL_KIT_DIR . '/includes/demo-content.php';

const ACADEMICA_SCHOOL_KIT_OPTION = 'academica_school_kit_demo';

/**
 * Tracked demo state.
 *
 * @return array
 */
function academica_school_kit_get_state() {
	$state = get_option( ACADEMICA_SCHOOL_KIT_OPTION, array() );
	$state = is_array( $state ) ? $state : array();
	return wp_parse_args(
		$state,
		array(
			'pages'    => array(),
			'reused'   => array(),
			'events'   => array(),
			'staff'    => array(),
			'posts'    => array(),
			'items'    => array(),
			'terms'    => array(),
			'menu'     => 0,
			'social'   => 0,
			'widgets'  => array(),
			'media'    => array(),
			'previous' => array(),
		)
	);
}

/**
 * Whether a tracked post still exists (and is not in the trash).
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function academica_school_kit_post_alive( $post_id ) {
	$status = $post_id ? get_post_status( $post_id ) : false;
	return $status && 'trash' !== $status;
}

/**
 * Demo footer: a Social Links menu and two footer widgets (contact, opening hours).
 * Only runs when the active theme has the matching menu location / footer area.
 *
 * @param array $state Setup state (by reference).
 * @return int Items created.
 */
function academica_school_kit_setup_footer( &$state ) {
	$created = 0;

	// Social Links menu.
	$menus = get_registered_nav_menus();
	if ( isset( $menus['social'] ) && ( ! $state['social'] || ! wp_get_nav_menu_object( $state['social'] ) ) ) {
		$name = __( 'Social Links', 'academica-companion' );
		$menu = wp_get_nav_menu_object( $name ) ? wp_create_nav_menu( $name . ' ' . wp_date( 'Y-m-d H:i' ) ) : wp_create_nav_menu( $name );
		if ( ! is_wp_error( $menu ) ) {
			$state['social'] = (int) $menu;
			$links           = array(
				'Facebook'  => 'https://www.facebook.com/',
				'Instagram' => 'https://www.instagram.com/',
				'X'         => 'https://x.com/',
				'YouTube'   => 'https://www.youtube.com/',
				'LinkedIn'  => 'https://www.linkedin.com/',
			);
			$position        = 0;
			foreach ( $links as $title => $url ) {
				wp_update_nav_menu_item(
					$state['social'],
					0,
					array(
						'menu-item-title'    => $title,
						'menu-item-url'      => $url,
						'menu-item-type'     => 'custom',
						'menu-item-status'   => 'publish',
						'menu-item-position' => ++$position,
					)
				);
			}
			$locations = get_theme_mod( 'nav_menu_locations', array() );
			$locations = is_array( $locations ) ? $locations : array();
			if ( ! isset( $state['previous']['social_menu'] ) ) {
				$state['previous']['social_menu'] = isset( $locations['social'] ) ? (int) $locations['social'] : 0;
			}
			$locations['social'] = $state['social'];
			set_theme_mod( 'nav_menu_locations', $locations );
			++$created;
		}
	}

	// Footer widgets, only if the footer area exists and is empty.
	global $wp_registered_sidebars;
	$sidebars = (array) get_option( 'sidebars_widgets', array() );
	if ( isset( $wp_registered_sidebars['sidebar-3'] ) && empty( $state['widgets'] ) && empty( $sidebars['sidebar-3'] ) ) {
		$blocks = get_option( 'widget_block', array() );
		$blocks = is_array( $blocks ) ? $blocks : array();
		$next   = max( array_merge( array( 1 ), array_filter( array_keys( $blocks ), 'is_int' ) ) ) + 1;

		$widgets = array(
			academica_school_kit_h( __( 'Contact us', 'academica-companion' ), 3 )
				. academica_school_kit_p( __( '1 College Road, Northfield, NF1 2AB', 'academica-companion' ) )
				. academica_school_kit_p( __( 'Phone: 01234 567 890', 'academica-companion' ) )
				. academica_school_kit_p( __( 'Email: info@example.org', 'academica-companion' ) ),
			academica_school_kit_h( __( 'Opening hours', 'academica-companion' ), 3 )
				. academica_school_kit_p( __( 'Monday to Friday', 'academica-companion' ) )
				. academica_school_kit_p( __( '8:30 am to 6:00 pm', 'academica-companion' ) ),
		);

		$ids = array();
		foreach ( $widgets as $content ) {
			$blocks[ $next ] = array( 'content' => '<!-- wp:group --><div class="wp-block-group">' . $content . '</div><!-- /wp:group -->' );
			$ids[]           = 'block-' . $next;
			++$next;
		}
		$blocks['_multiwidget'] = 1;
		update_option( 'widget_block', $blocks );

		$sidebars['sidebar-3'] = $ids;
		update_option( 'sidebars_widgets', $sidebars );
		$state['widgets'] = $ids;
		$created         += count( $ids );
	}

	return $created;
}

/**
 * Remove the demo footer menu and widgets.
 *
 * @param array $state Setup state.
 * @return int Items removed.
 */
function academica_school_kit_remove_footer( $state ) {
	$removed = 0;

	if ( ! empty( $state['social'] ) ) {
		$locations = get_theme_mod( 'nav_menu_locations', array() );
		if ( is_array( $locations ) && isset( $locations['social'] ) && (int) $locations['social'] === (int) $state['social'] ) {
			$locations['social'] = isset( $state['previous']['social_menu'] ) ? (int) $state['previous']['social_menu'] : 0;
			set_theme_mod( 'nav_menu_locations', $locations );
		}
		if ( wp_get_nav_menu_object( $state['social'] ) && ! is_wp_error( wp_delete_nav_menu( $state['social'] ) ) ) {
			++$removed;
		}
	}

	if ( ! empty( $state['widgets'] ) ) {
		$sidebars = (array) get_option( 'sidebars_widgets', array() );
		$blocks   = get_option( 'widget_block', array() );
		foreach ( $state['widgets'] as $widget_id ) {
			foreach ( $sidebars as $sidebar => $list ) {
				if ( is_array( $list ) && in_array( $widget_id, $list, true ) ) {
					$sidebars[ $sidebar ] = array_values( array_diff( $list, array( $widget_id ) ) );
				}
			}
			$number = (int) str_replace( 'block-', '', $widget_id );
			if ( isset( $blocks[ $number ] ) ) {
				unset( $blocks[ $number ] );
				++$removed;
			}
		}
		update_option( 'sidebars_widgets', $sidebars );
		update_option( 'widget_block', $blocks );
	}

	return $removed;
}

/**
 * Copy a bundled School Kit image into the media library.
 *
 * @param string $file    File name inside assets/images.
 * @param string $title   Attachment title.
 * @param int    $post_id Parent post ID.
 * @return int Attachment ID, or 0 on failure.
 */
function academica_school_kit_import_image( $file, $title, $post_id = 0 ) {
	$path = ACADEMICA_SCHOOL_KIT_DIR . '/assets/images/' . basename( $file );
	if ( ! is_readable( $path ) ) {
		return 0;
	}

	$upload = wp_upload_bits( basename( $file ), null, file_get_contents( $path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local bundled file.
	if ( ! empty( $upload['error'] ) ) {
		return 0;
	}

	$attachment_id = wp_insert_attachment(
		array(
			'post_mime_type' => 'image/jpeg',
			'post_title'     => sanitize_text_field( $title ),
			'post_status'    => 'inherit',
		),
		$upload['file'],
		$post_id
	);
	if ( is_wp_error( $attachment_id ) || ! $attachment_id ) {
		return 0;
	}

	// Setup runs from admin-post.php, where the media functions are loaded.
	if ( function_exists( 'wp_generate_attachment_metadata' ) ) {
		wp_update_attachment_metadata( $attachment_id, wp_generate_attachment_metadata( $attachment_id, $upload['file'] ) );
	}

	return (int) $attachment_id;
}

/**
 * What Setup creates: terms, sample news, pages, events, people and any
 * other posts a plugin adds.
 *
 * @param string $school School name.
 * @param array  $args   Setup arguments, see academica_school_kit_run_setup().
 * @return array
 */
function academica_school_kit_setup_content( $school, $args ) {
	$content = array(
		'terms'  => academica_school_kit_demo_terms(),
		'posts'  => academica_school_kit_demo_posts(),
		'pages'  => academica_school_kit_demo_pages( $school ),
		'events' => academica_school_kit_demo_events(),
		'staff'  => academica_school_kit_demo_staff(),
		'items'  => array(),
	);

	/**
	 * Filters the content Setup creates.
	 *
	 * Everything Setup creates is recorded, so "Remove demo content" deletes
	 * it again. Keys:
	 *
	 * - terms:  taxonomy => [ slug => name ]. Created first; existing slugs are skipped.
	 * - posts:  sample news, see academica_school_kit_demo_posts().
	 * - pages:  key => { title, slug, content, template, hide_title }.
	 * - events: sample events, see academica_school_kit_demo_events().
	 * - staff:  sample people, see academica_school_kit_demo_staff().
	 * - items:  other sample posts, key => {
	 *               post_type:  string, required; skipped when the post type isn't registered.
	 *               title:      string.
	 *               slug:       string, optional.
	 *               content:    string, block markup.
	 *               excerpt:    string, optional.
	 *               menu_order: int, optional.
	 *               meta:       array, meta key => value, optional.
	 *               terms:      array, taxonomy => term slugs, optional. Slugs that don't
	 *                           exist are skipped, so add new terms under "terms".
	 *           }
	 *
	 * Sample news, events, people and items are only created when "Sample
	 * content" is checked. Keys must stay the same between runs: running
	 * Setup again skips keys it has already created.
	 *
	 * @since 1.1.0
	 *
	 * @param array  $content Setup content.
	 * @param string $school  School name.
	 * @param array  $args    { school_name: string, sample_content: bool, configure_site: bool }.
	 */
	$content = apply_filters( 'academica_school_kit_setup_content', $content, $school, $args );

	return wp_parse_args(
		(array) $content,
		array(
			'terms'  => array(),
			'posts'  => array(),
			'pages'  => array(),
			'events' => array(),
			'staff'  => array(),
			'items'  => array(),
		)
	);
}

/**
 * Build (or complete) the demo school site. Safe to run repeatedly.
 *
 * @param array $args { school_name: string, sample_content: bool, configure_site: bool }.
 * @return array Summary counts { created: int, skipped: int }.
 */
function academica_school_kit_run_setup( $args = array() ) {
	$args = wp_parse_args(
		$args,
		array(
			'school_name'    => get_bloginfo( 'name' ),
			'sample_content' => true,
			'configure_site' => true,
		)
	);

	$school  = sanitize_text_field( $args['school_name'] );
	$school  = $school ? $school : get_bloginfo( 'name' );
	$content = academica_school_kit_setup_content( $school, $args );
	$state   = academica_school_kit_get_state();
	$summary = array(
		'created' => 0,
		'skipped' => 0,
	);

	// Remember the settings we are about to change, once, so removal can restore them.
	if ( empty( $state['previous'] ) ) {
		$locations         = get_theme_mod( 'nav_menu_locations', array() );
		$state['previous'] = array(
			'show_on_front'  => get_option( 'show_on_front' ),
			'page_on_front'  => (int) get_option( 'page_on_front' ),
			'page_for_posts' => (int) get_option( 'page_for_posts' ),
			'primary_menu'   => isset( $locations['primary'] ) ? (int) $locations['primary'] : 0,
		);
	}
	if ( ! isset( $state['previous']['blog_style'] ) ) {
		$state['previous']['blog_style'] = get_theme_mod( 'academica_blog_style', 'classic' );
	}

	// 1. Terms.
	foreach ( $content['terms'] as $taxonomy => $terms ) {
		foreach ( $terms as $slug => $name ) {
			if ( get_term_by( 'slug', $slug, $taxonomy ) ) {
				++$summary['skipped'];
				continue;
			}
			$result = wp_insert_term( $name, $taxonomy, array( 'slug' => $slug ) );
			if ( ! is_wp_error( $result ) ) {
				$state['terms'][] = array(
					'id'       => (int) $result['term_id'],
					'taxonomy' => $taxonomy,
				);
				++$summary['created'];
			}
		}
	}

	// 2. Sample news (only on sites that have hardly any posts) - before pages, so the
	// home page's "Latest news" has something to show.
	if ( $args['sample_content'] ) {
		$existing_posts = (int) wp_count_posts( 'post' )->publish;
		$owned_posts    = count( array_filter( $state['posts'], 'academica_school_kit_post_alive' ) );
		if ( $existing_posts - $owned_posts < 3 ) {
			foreach ( $content['posts'] as $key => $post ) {
				if ( isset( $state['posts'][ $key ] ) && academica_school_kit_post_alive( $state['posts'][ $key ] ) ) {
					++$summary['skipped'];
					continue;
				}
				$date = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - $post[1] * DAY_IN_SECONDS ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- local post_date.
				$id   = wp_insert_post(
					array(
						'post_type'    => 'post',
						'post_status'  => 'publish',
						'post_title'   => $post[0],
						'post_content' => academica_school_kit_p( $post[2] ) . academica_school_kit_p( __( 'We are incredibly proud of everyone involved. Thank you to the staff, students and partners who made it possible.', 'academica-companion' ) ),
						'post_excerpt' => $post[2],
						'post_date'    => $date,
					),
					true
				);
				if ( ! is_wp_error( $id ) ) {
					$state['posts'][ $key ] = $id;
					++$summary['created'];
				}
			}
		}
	}

	// 2b. Categories and featured images for the sample news (bundled CC0 photos).
	if ( $args['sample_content'] ) {
		$post_categories = array(
			'robotics' => 'achievements',
			'library'  => 'campus',
			'trip'     => 'trips',
		);
		foreach ( $post_categories as $key => $slug ) {
			$term = get_term_by( 'slug', $slug, 'category' );
			if ( $term && ! empty( $state['posts'][ $key ] ) && academica_school_kit_post_alive( $state['posts'][ $key ] ) && ! has_term( $term->term_id, 'category', $state['posts'][ $key ] ) ) {
				wp_set_post_categories( $state['posts'][ $key ], array( $term->term_id ) );
			}
		}

		$images = array(
			'robotics' => 'news-robotics.jpg',
			'library'  => 'news-library.jpg',
			'trip'     => 'news-campus.jpg',
		);
		foreach ( $images as $key => $file ) {
			if ( empty( $state['posts'][ $key ] ) || ! academica_school_kit_post_alive( $state['posts'][ $key ] ) || has_post_thumbnail( $state['posts'][ $key ] ) ) {
				continue;
			}
			$attachment_id = academica_school_kit_import_image( $file, get_the_title( $state['posts'][ $key ] ), $state['posts'][ $key ] );
			if ( $attachment_id ) {
				set_post_thumbnail( $state['posts'][ $key ], $attachment_id );
				$state['media'][] = $attachment_id;
				++$summary['created'];
			}
		}
	}

	// 3. Pages.
	foreach ( $content['pages'] as $key => $page ) {
		if ( isset( $state['pages'][ $key ] ) && academica_school_kit_post_alive( $state['pages'][ $key ] ) ) {
			++$summary['skipped'];
			continue;
		}
		// Reuse an existing page with the same slug instead of creating "about-2" (never deleted later).
		if ( 'home' !== $key ) {
			$existing = get_page_by_path( $page['slug'] );
			if ( $existing && 'trash' !== $existing->post_status ) {
				$state['reused'][ $key ] = $existing->ID;
				++$summary['skipped'];
				continue;
			}
		}
		$id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => $page['title'],
				'post_name'    => $page['slug'],
				'post_content' => $page['content'],
				'menu_order'   => count( $state['pages'] ),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			continue;
		}
		if ( ! empty( $page['template'] ) ) {
			update_post_meta( $id, '_wp_page_template', $page['template'] );
		}
		if ( ! empty( $page['hide_title'] ) ) {
			update_post_meta( $id, '_academica_school_hide_title', 1 );
		}
		$state['pages'][ $key ] = $id;
		unset( $state['reused'][ $key ] );
		++$summary['created'];
	}

	// 4. Events and staff.
	if ( $args['sample_content'] ) {
		$tz    = wp_timezone();
		$today = new DateTimeImmutable( 'today', $tz );

		foreach ( $content['events'] as $key => $event ) {
			if ( isset( $state['events'][ $key ] ) && academica_school_kit_post_alive( $state['events'][ $key ] ) ) {
				++$summary['skipped'];
				continue;
			}
			$start_date = $today->modify( '+' . (int) $event['days'] . ' days' )->format( 'Y-m-d' );
			$meta       = array(
				'_academica_event_start_date' => $start_date,
				'_academica_event_all_day'    => empty( $event['all_day'] ) ? '' : '1',
				'_academica_event_start_time' => isset( $event['start'] ) ? $event['start'] : '',
				'_academica_event_end_time'   => isset( $event['end'] ) ? $event['end'] : '',
				'_academica_event_end_date'   => isset( $event['end_days'] ) ? $today->modify( '+' . (int) $event['end_days'] . ' days' )->format( 'Y-m-d' ) : '',
				'_academica_event_location'   => isset( $event['location'] ) ? $event['location'] : '',
				'_academica_event_url'        => isset( $event['url'] ) ? $event['url'] : '',
				'_academica_event_url_label'  => isset( $event['label'] ) ? $event['label'] : '',
			);
			$id         = wp_insert_post(
				array(
					'post_type'    => 'academica_event',
					'post_status'  => 'publish',
					'post_title'   => $event['title'],
					'post_excerpt' => $event['excerpt'],
					'post_content' => academica_school_kit_p( $event['excerpt'] ) . academica_school_kit_p( __( 'Everyone is welcome. If you have any accessibility needs or questions, please contact the student information centre and we will be happy to help.', 'academica-companion' ) ),
					'meta_input'   => array_filter( $meta, 'strlen' ),
				),
				true
			);
			if ( is_wp_error( $id ) ) {
				continue;
			}
			wp_set_object_terms( $id, $event['category'], 'academica_event_category' );
			academica_school_kit_sync_event_dates( $id );
			$state['events'][ $key ] = $id;
			++$summary['created'];
		}

		$order = 0;
		foreach ( $content['staff'] as $key => $person ) {
			++$order;
			if ( isset( $state['staff'][ $key ] ) && academica_school_kit_post_alive( $state['staff'][ $key ] ) ) {
				++$summary['skipped'];
				continue;
			}
			list( $name, $role, $dept, $email, $phone, $hours ) = $person;
			$id = wp_insert_post(
				array(
					'post_type'    => 'academica_person',
					'post_status'  => 'publish',
					'post_title'   => $name,
					'menu_order'   => $order,
					'post_content' => academica_school_kit_p(
						sprintf(
							/* translators: 1: name, 2: role. */
							__( '%1$s is our %2$s. Feel free to get in touch by email, or drop in during office hours.', 'academica-companion' ),
							$name,
							$role
						)
					),
					'meta_input'   => array(
						'_academica_staff_role'         => $role,
						'_academica_staff_email'        => $email,
						'_academica_staff_phone'        => $phone,
						'_academica_staff_office_hours' => $hours,
					),
				),
				true
			);
			if ( is_wp_error( $id ) ) {
				continue;
			}
			wp_set_object_terms( $id, $dept, 'academica_department' );
			$state['staff'][ $key ] = $id;
			++$summary['created'];
		}

		foreach ( $content['items'] as $key => $item ) {
			if ( isset( $state['items'][ $key ] ) && academica_school_kit_post_alive( $state['items'][ $key ] ) ) {
				++$summary['skipped'];
				continue;
			}
			$item = wp_parse_args(
				(array) $item,
				array(
					'post_type'  => '',
					'title'      => '',
					'slug'       => '',
					'content'    => '',
					'excerpt'    => '',
					'menu_order' => 0,
					'meta'       => array(),
					'terms'      => array(),
				)
			);
			if ( ! $item['post_type'] || ! post_type_exists( $item['post_type'] ) ) {
				continue;
			}
			$id = wp_insert_post(
				array(
					'post_type'    => $item['post_type'],
					'post_status'  => 'publish',
					'post_title'   => $item['title'],
					'post_name'    => $item['slug'],
					'post_content' => $item['content'],
					'post_excerpt' => $item['excerpt'],
					'menu_order'   => (int) $item['menu_order'],
					'meta_input'   => (array) $item['meta'],
				),
				true
			);
			if ( is_wp_error( $id ) ) {
				continue;
			}
			// Only assign terms that exist: wp_set_object_terms() would create
			// missing ones, and Remove demo content wouldn't know about them.
			foreach ( (array) $item['terms'] as $taxonomy => $slugs ) {
				if ( ! taxonomy_exists( $taxonomy ) ) {
					continue;
				}
				$term_ids = array();
				foreach ( (array) $slugs as $slug ) {
					$term = get_term_by( 'slug', $slug, $taxonomy );
					if ( $term ) {
						$term_ids[] = (int) $term->term_id;
					}
				}
				if ( $term_ids ) {
					wp_set_object_terms( $id, $term_ids, $taxonomy );
				}
			}
			$state['items'][ $key ] = $id;
			++$summary['created'];
		}
	}

	// 5. Menu, front page and posts page.
	if ( $args['configure_site'] ) {
		$page_id = function ( $key ) use ( $state ) {
			if ( isset( $state['pages'][ $key ] ) && academica_school_kit_post_alive( $state['pages'][ $key ] ) ) {
				return (int) $state['pages'][ $key ];
			}
			return isset( $state['reused'][ $key ] ) ? (int) $state['reused'][ $key ] : 0;
		};

		if ( ! $state['menu'] || ! wp_get_nav_menu_object( $state['menu'] ) ) {
			$name = __( 'College Menu', 'academica-companion' );
			$menu = wp_get_nav_menu_object( $name ) ? wp_create_nav_menu( $name . ' ' . wp_date( 'Y-m-d H:i' ) ) : wp_create_nav_menu( $name );
			if ( ! is_wp_error( $menu ) ) {
				$state['menu'] = (int) $menu;
				$items         = array( 'home', 'about', 'admissions', 'academics', 'staff', 'events', 'news', 'contact' );
				$position      = 0;
				foreach ( $items as $key ) {
					++$position;
					if ( 'events' === $key ) {
						wp_update_nav_menu_item(
							$state['menu'],
							0,
							array(
								'menu-item-title'    => __( 'Events', 'academica-companion' ),
								'menu-item-type'     => 'post_type_archive',
								'menu-item-object'   => 'academica_event',
								'menu-item-status'   => 'publish',
								'menu-item-position' => $position,
							)
						);
						continue;
					}
					$id = $page_id( $key );
					if ( ! $id ) {
						continue;
					}
					wp_update_nav_menu_item(
						$state['menu'],
						0,
						array(
							'menu-item-title'     => get_the_title( $id ),
							'menu-item-type'      => 'post_type',
							'menu-item-object'    => 'page',
							'menu-item-object-id' => $id,
							'menu-item-status'    => 'publish',
							'menu-item-position'  => $position,
						)
					);
				}
				++$summary['created'];
			}
		}

		if ( $state['menu'] ) {
			$locations            = get_theme_mod( 'nav_menu_locations', array() );
			$locations            = is_array( $locations ) ? $locations : array();
			$locations['primary'] = (int) $state['menu'];
			set_theme_mod( 'nav_menu_locations', $locations );
		}

		if ( $page_id( 'home' ) ) {
			update_option( 'show_on_front', 'page' );
			update_option( 'page_on_front', $page_id( 'home' ) );
		}
		if ( $page_id( 'news' ) ) {
			update_option( 'page_for_posts', $page_id( 'news' ) );
		}

		if ( function_exists( 'academica_blog_style' ) ) {
			set_theme_mod( 'academica_blog_style', 'modern' );
		}

		$summary['created'] += academica_school_kit_setup_footer( $state );
	}

	$state['school_name'] = $school;
	$state['updated']     = time();
	update_option( ACADEMICA_SCHOOL_KIT_OPTION, $state, false );

	flush_rewrite_rules( false );

	return $summary;
}

/**
 * Remove everything the setup created and restore the previous settings.
 *
 * @return int Number of items removed.
 */
function academica_school_kit_remove_demo() {
	$state   = academica_school_kit_get_state();
	$removed = 0;
	$prev    = $state['previous'];
	$ours    = array_map( 'intval', array_values( $state['pages'] ) );

	// Restore reading settings first if they still point at our pages.
	if ( in_array( (int) get_option( 'page_on_front' ), $ours, true ) ) {
		update_option( 'show_on_front', isset( $prev['show_on_front'] ) ? $prev['show_on_front'] : 'posts' );
		update_option( 'page_on_front', isset( $prev['page_on_front'] ) ? (int) $prev['page_on_front'] : 0 );
	}
	if ( in_array( (int) get_option( 'page_for_posts' ), $ours, true ) ) {
		update_option( 'page_for_posts', isset( $prev['page_for_posts'] ) ? (int) $prev['page_for_posts'] : 0 );
	}

	if ( $state['menu'] ) {
		$locations = get_theme_mod( 'nav_menu_locations', array() );
		if ( is_array( $locations ) && isset( $locations['primary'] ) && (int) $locations['primary'] === (int) $state['menu'] ) {
			$locations['primary'] = isset( $prev['primary_menu'] ) ? (int) $prev['primary_menu'] : 0;
			set_theme_mod( 'nav_menu_locations', $locations );
		}
		if ( wp_get_nav_menu_object( $state['menu'] ) && ! is_wp_error( wp_delete_nav_menu( $state['menu'] ) ) ) {
			++$removed;
		}
	}

	$removed += academica_school_kit_remove_footer( $state );

	if ( isset( $prev['blog_style'] ) && 'modern' === get_theme_mod( 'academica_blog_style', 'classic' ) ) {
		set_theme_mod( 'academica_blog_style', $prev['blog_style'] );
	}

	foreach ( $state['media'] as $attachment_id ) {
		if ( get_post( $attachment_id ) && wp_delete_attachment( $attachment_id, true ) ) {
			++$removed;
		}
	}

	foreach ( array( 'pages', 'events', 'staff', 'posts', 'items' ) as $group ) {
		foreach ( $state[ $group ] as $post_id ) {
			if ( get_post( $post_id ) && wp_delete_post( $post_id, true ) ) {
				++$removed;
			}
		}
	}

	foreach ( $state['terms'] as $term ) {
		if ( term_exists( (int) $term['id'], $term['taxonomy'] ) && true === wp_delete_term( (int) $term['id'], $term['taxonomy'] ) ) {
			++$removed;
		}
	}

	delete_option( ACADEMICA_SCHOOL_KIT_OPTION );
	flush_rewrite_rules( false );

	return $removed;
}

/**
 * Line icons for Companion's admin screens (24px grid, drawn with the current text colour).
 *
 * @param string $name Icon name.
 * @return string SVG markup.
 */
function academica_school_kit_setup_icon( $name ) {
	$paths = array(
		'home'     => '<path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M9.5 21v-6h5v6"/>',
		'pages'    => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M8 13h8M8 17h5"/>',
		'calendar' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/><path d="M8 14h.01M12 14h.01M16 14h.01M8 18h.01M12 18h.01"/>',
		'people'   => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
		'menu'     => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M7 8h10M7 12h10M7 16h6"/>',
		'shield'   => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/>',
		'checks'   => '<path d="m3 17 2 2 4-4"/><path d="m3 7 2 2 4-4"/><path d="M13 6h8M13 12h8M13 18h8"/>',
		'help'     => '<circle cx="12" cy="12" r="10"/><path d="M9.1 9a3 3 0 0 1 5.8 1c0 2-3 3-3 3"/><path d="M12 17h.01"/>',
		'cap'      => '<path d="M22 10 12 5 2 10l10 5 10-5z"/><path d="M6 12v5c3 2 9 2 12 0v-5"/><path d="M22 10v6"/>',
		'check'    => '<path d="M20 6 9 17l-5-5"/>',
		'lock'     => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
		'plugin'   => '<path d="M9 2v6M15 2v6"/><path d="M6 8h12v4a6 6 0 0 1-12 0z"/><path d="M12 18v4"/>',
		'import'   => '<path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M5 21h14"/>',
	);
	if ( ! isset( $paths[ $name ] ) ) {
		return '';
	}
	return '<svg class="ask-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
}

/**
 * Handle "Remove" for what Setup created in Companion 1.0.
 */
function academica_school_kit_handle_remove() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to do this.', 'academica-companion' ), 403 );
	}
	check_admin_referer( 'academica_school_remove' );

	$removed = academica_school_kit_remove_demo();

	wp_safe_redirect(
		add_query_arg(
			array(
				'ask-done'    => 'removed',
				'ask-removed' => (int) $removed,
			),
			academica_companion_demos_url()
		)
	);
	exit;
}
add_action( 'admin_post_academica_school_remove', 'academica_school_kit_handle_remove' );

/**
 * The Academica logo: a black "A" over a line, on yellow.
 *
 * @param int $size Width and height in pixels.
 * @return string SVG.
 */
function academica_companion_logo( $size = 44 ) {
	return sprintf( '<svg class="ask-logo" width="%1$d" height="%1$d" viewBox="0 0 256 256" aria-hidden="true" focusable="false"><rect width="256" height="256" fill="#FFDD00"/><path d="M51 186L107.054 38H148.485L204.76 186H163.551L155.132 160.743H100.407L92.2096 186H51ZM110.377 130.389H145.162L127.659 78.1018L110.377 130.389Z" fill="#0B0C0C"/><rect x="51" y="200" width="154" height="18" fill="#0B0C0C"/></svg>', (int) $size );
}

/**
 * Note on the Setup page when another theme is active: Companion is made for Academica.
 */
function academica_school_kit_theme_note() {
	$theme = wp_get_theme( 'academica' );
	if ( $theme->exists() && current_user_can( 'switch_themes' ) ) {
		$url   = wp_nonce_url( admin_url( 'themes.php?action=activate&stylesheet=academica' ), 'switch-theme_academica' );
		$label = __( 'Activate Academica', 'academica-companion' );
	} elseif ( ! $theme->exists() && current_user_can( 'install_themes' ) ) {
		$url   = wp_nonce_url( admin_url( 'update.php?action=install-theme&theme=academica' ), 'install-theme_academica' );
		$label = __( 'Install Academica', 'academica-companion' );
	} else {
		$url   = 'https://wordpress.org/themes/academica/';
		$label = __( 'About the Academica theme', 'academica-companion' );
	}
	?>
	<section class="ask-panel ask-panel--note" aria-labelledby="ask-theme-title">
		<?php echo academica_companion_logo(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
		<div>
			<h2 id="ask-theme-title"><?php esc_html_e( 'Works best with the Academica theme', 'academica-companion' ); ?></h2>
			<p><?php esc_html_e( 'Academica Companion is made for the free Academica theme. Events, people and the alert banner work with any theme, but the demos and their patterns are designed for Academica.', 'academica-companion' ); ?></p>
			<p class="ask-actions"><a class="ask-button ask-button--primary" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $label ); ?> &rarr;</a></p>
		</div>
	</section>
	<?php
}

/**
 * What Setup created in Companion 1.0, with a button that removes it. Shown
 * on the Import Demo screen, only on a site that used Setup.
 */
function academica_school_kit_old_setup_panel() {
	$state = academica_school_kit_get_state();
	if ( empty( $state['updated'] ) || ! current_user_can( 'manage_options' ) ) {
		$done = isset( $_GET['ask-done'] ) ? sanitize_key( wp_unslash( $_GET['ask-done'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		if ( 'removed' === $done ) {
			$count = isset( $_GET['ask-removed'] ) ? absint( $_GET['ask-removed'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
			/* translators: %d: number of items removed. */
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( _n( 'The content from Setup is removed (%d item).', 'The content from Setup is removed (%d items).', $count, 'academica-companion' ), $count ) ) . '</p></div>';
		}
		return;
	}
	$items = array_merge( (array) $state['pages'], (array) $state['events'], (array) $state['staff'], (array) $state['posts'], (array) $state['items'] );
	?>
	<section class="ask-panel ask-panel--danger" aria-labelledby="ask-remove-title">
		<h2 id="ask-remove-title"><?php esc_html_e( 'Content from Setup', 'academica-companion' ); ?></h2>
		<p>
			<?php
			/* translators: %d: number of pages, events, people and posts. */
			echo esc_html( sprintf( _n( 'Setup, in an earlier version of Academica Companion, created %d page, event, person or post on this site, and a menu.', 'Setup, in an earlier version of Academica Companion, created %d pages, events, people and posts on this site, and a menu.', count( $items ), 'academica-companion' ), count( $items ) ) );
			?>
			<?php esc_html_e( 'Remove them before you import a demo, or keep them and edit them as your own. Removing deletes only what Setup created and puts back your earlier home page and menu settings.', 'academica-companion' ); ?>
		</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return window.confirm( <?php echo esc_attr( wp_json_encode( __( 'Delete the content Setup created? This cannot be undone.', 'academica-companion' ) ) ); ?> );">
			<input type="hidden" name="action" value="academica_school_remove" />
			<?php wp_nonce_field( 'academica_school_remove' ); ?>
			<button type="submit" class="ask-button ask-button--danger"><?php esc_html_e( 'Remove the content from Setup', 'academica-companion' ); ?></button>
		</form>
	</section>
	<?php
}

/*
 * The Academica theme 3.1 calls these three for its Quick Start panel and its
 * "nothing published yet" page. They lead to the Import Demo screen.
 */

/**
 * URL of the Import Demo screen.
 *
 * @param array $args Extra query arguments.
 * @return string
 */
function academica_school_kit_setup_url( $args = array() ) {
	return add_query_arg( $args, academica_companion_demos_url() );
}

/**
 * The Import Demo screen.
 */
function academica_school_kit_admin_page() {
	academica_companion_demos_page();
}

/**
 * Quick Start panel on the theme's dashboard: a link to the Import Demo screen.
 */
function academica_school_kit_setup_panel() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$imported = academica_companion_demo_imported();
	$demos    = academica_companion_demos();
	?>
	<div id="academica-setup" class="ask-setup ask-setup--embedded">
		<section class="ask-panel ask-panel--build" aria-labelledby="ask-build-title">
			<h2 id="ask-build-title"><?php esc_html_e( 'Start from a demo', 'academica-companion' ); ?></h2>
			<?php if ( $imported && isset( $demos[ $imported ] ) ) : ?>
				<p class="ask-panel__intro">
					<?php
					/* translators: %s: demo name. */
					printf( esc_html__( '%s is imported. Replace its text and images with your own, or remove it on the Import Demo screen.', 'academica-companion' ), '<strong>' . esc_html( $demos[ $imported ]['name'] ) . '</strong>' );
					?>
				</p>
			<?php else : ?>
				<p class="ask-panel__intro"><?php esc_html_e( 'Import a complete demo site with its pages, news, menus and widgets, then replace the text and images with your own. You can remove it again.', 'academica-companion' ); ?></p>
			<?php endif; ?>
			<p class="ask-actions"><a class="ask-button ask-button--primary" href="<?php echo esc_url( academica_companion_demos_url() ); ?>"><?php echo $imported ? esc_html__( 'Open Import Demo', 'academica-companion' ) : esc_html__( 'Import a demo', 'academica-companion' ); ?> &rarr;</a></p>
		</section>
	</div>
	<?php
}
