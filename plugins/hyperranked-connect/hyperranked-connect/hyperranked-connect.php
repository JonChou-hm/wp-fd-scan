<?php
/**
 * Plugin Name: Hyperranked Connect
 * Description: Connects your site to Hyperranked, the service that fixes SEO problems on your site and writes for it. Once an Administrator connects it, your site calls Hyperranked over HTTPS to ask for the changes you approved there, and this plugin makes them with its own code, from a fixed list you can narrow on its settings page: write articles as drafts and publish them, change SEO titles and descriptions, change the words of existing pages, move pages to the trash, add redirects and images. It never acts as a WordPress user, and cannot touch plugins, themes, users or settings. Works with Yoast SEO and Rank Math, or alone.
 * Version: 2.0.0
 * Requires at least: 5.6
 * Requires PHP: 7.2
 * Author: Hyperranked
 * Author URI: https://hyperranked.com
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: hyperranked-connect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'HYPERRANKED_CONNECT_VERSION', '2.0.0' );

/** Which SEO plugin holds the values: yoast, rankmath, or none (then this plugin holds them). */
function hyperranked_connect_seo() {
	if ( defined( 'WPSEO_VERSION' ) ) {
		return 'yoast';
	}
	if ( defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath' ) ) {
		return 'rankmath';
	}
	return 'none';
}

/** The meta keys of the three fields, by SEO plugin. */
function hyperranked_connect_keys() {
	$seo = hyperranked_connect_seo();
	if ( 'yoast' === $seo ) {
		return array( 'title' => '_yoast_wpseo_title', 'description' => '_yoast_wpseo_metadesc', 'noindex' => '_yoast_wpseo_meta-robots-noindex' );
	}
	if ( 'rankmath' === $seo ) {
		return array( 'title' => 'rank_math_title', 'description' => 'rank_math_description', 'noindex' => 'rank_math_robots' );
	}
	return array( 'title' => '_hyperranked_title', 'description' => '_hyperranked_description', 'noindex' => '_hyperranked_noindex' );
}

/** Whether the post is marked noindex, as its SEO plugin stores it. */
function hyperranked_connect_is_noindex( $post_id ) {
	$keys  = hyperranked_connect_keys();
	$value = get_post_meta( $post_id, $keys['noindex'], true );
	if ( 'rankmath' === hyperranked_connect_seo() ) {
		return is_array( $value ) && in_array( 'noindex', $value, true );
	}
	return '1' === (string) $value;
}

/** The three fields of one post as they are stored: an empty string means "the site's default". */
function hyperranked_connect_read( $post_id ) {
	$keys = hyperranked_connect_keys();
	return array(
		'id'          => (int) $post_id,
		'type'        => get_post_type( $post_id ),
		'link'        => get_permalink( $post_id ),
		'seo'         => hyperranked_connect_seo(),
		'title'       => (string) get_post_meta( $post_id, $keys['title'], true ),
		'description' => (string) get_post_meta( $post_id, $keys['description'], true ),
		'noindex'     => hyperranked_connect_is_noindex( $post_id ),
	);
}

function hyperranked_connect_set_text( $post_id, $key, $value ) {
	$value = sanitize_text_field( (string) $value );
	if ( '' === $value ) {
		delete_post_meta( $post_id, $key );
	} else {
		update_post_meta( $post_id, $key, $value );
	}
}

function hyperranked_connect_set_noindex( $post_id, $on ) {
	$keys = hyperranked_connect_keys();
	if ( 'rankmath' === hyperranked_connect_seo() ) {
		$robots = get_post_meta( $post_id, $keys['noindex'], true );
		$robots = is_array( $robots ) ? array_values( array_diff( $robots, array( 'noindex', 'index' ) ) ) : array();
		$robots[] = $on ? 'noindex' : 'index';
		update_post_meta( $post_id, $keys['noindex'], $robots );
		return;
	}
	if ( $on ) {
		update_post_meta( $post_id, $keys['noindex'], '1' );
	} else {
		delete_post_meta( $post_id, $keys['noindex'] );
	}
}

/** One page as its page builder stores it: the title, the content as stored, and Elementor's layout where the page has one. */
function hyperranked_connect_layout( $post_id ) {
	$post      = get_post( $post_id );
	$elementor = 'builder' === get_post_meta( $post_id, '_elementor_edit_mode', true ) ? get_post_meta( $post_id, '_elementor_data', true ) : '';
	if ( is_array( $elementor ) ) {
		$elementor = wp_json_encode( $elementor );
	}
	return array(
		'id'        => (int) $post_id,
		'status'    => $post->post_status,
		'link'      => get_permalink( $post_id ),
		'title'     => $post->post_title,
		'content'   => $post->post_content,
		'elementor' => '' !== (string) $elementor ? (string) $elementor : null,
	);
}

/** After a page's layout changed: the copies WordPress and the page's builder keep of this one page as it was last drawn are dropped, so the next visitor gets the page as it is stored now. Elementor's saved styles of every other page stay as they are. */
function hyperranked_connect_layout_changed( $post_id ) {
	if ( is_callable( array( '\\Elementor\\Core\\Files\\CSS\\Post', 'create' ) ) ) {
		$css = \Elementor\Core\Files\CSS\Post::create( $post_id );
		if ( is_object( $css ) && method_exists( $css, 'delete' ) ) {
			$css->delete();
		}
	}
	delete_post_meta( $post_id, '_elementor_css' );
	delete_post_meta( $post_id, '_elementor_element_cache' );
	delete_post_meta( $post_id, '_elementor_page_assets' );
	if ( function_exists( 'fusion_reset_all_caches' ) ) {
		fusion_reset_all_caches();
	}
	clean_post_cache( $post_id );
	do_action( 'hyperranked_connect_changed', $post_id );
}

function hyperranked_connect_may_edit( $request ) {
	$post_id = (int) $request['id'];
	return $post_id > 0 && get_post( $post_id ) && current_user_can( 'edit_post', $post_id );
}

/** Elementor's layout is stored as it is sent, so writing it needs a user who may edit the page and may save unfiltered HTML. The title and the content go through WordPress's own filtering for a user who may not. */
function hyperranked_connect_may_write_layout( $request ) {
	return hyperranked_connect_may_edit( $request ) && ( null === $request->get_param( 'elementor' ) || current_user_can( 'unfiltered_html' ) );
}

/** Redirects are the site's, not one post's: for a user who may publish pages and edit everybody's (an Editor or an Administrator). */
function hyperranked_connect_may_redirect() {
	return current_user_can( 'publish_pages' ) && current_user_can( 'edit_others_pages' );
}

/** What says whose an address is: its scheme, its host without a leading "www." and its port (the scheme's own when none is named). Null for anything that is not a plain http or https address. */
function hyperranked_connect_origin( $url ) {
	$parts = wp_parse_url( (string) $url );
	if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
		return null;
	}
	$scheme = strtolower( $parts['scheme'] );
	if ( 'http' !== $scheme && 'https' !== $scheme ) {
		return null;
	}
	$host = strtolower( $parts['host'] );
	if ( 0 === strpos( $host, 'www.' ) ) {
		$host = substr( $host, 4 );
	}
	return array( $scheme, $host, isset( $parts['port'] ) ? (int) $parts['port'] : ( 'https' === $scheme ? 443 : 80 ) );
}

/** Whether an address is this site's own: the same scheme, host (with or without "www.") and port as the home address. For where a redirect leads ($either_scheme), http and https of the same host are one site too, while neither names a port of its own: a site behind a proxy often says http of itself and is reached by https. */
function hyperranked_connect_is_own( $url, $either_scheme = false ) {
	$own = hyperranked_connect_origin( home_url( '/' ) );
	$its = hyperranked_connect_origin( $url );
	if ( null === $own || null === $its ) {
		return false;
	}
	if ( $its === $own ) {
		return true;
	}
	return $either_scheme && $its[1] === $own[1] && ( 'https' === $its[0] ? 443 : 80 ) === $its[2] && ( 'https' === $own[0] ? 443 : 80 ) === $own[2];
}

/** Whether a path of this site is one no redirect starts at or leads to: the admin, the sign-in page, the REST API, xmlrpc.php and every other PHP file, and WordPress's own folders; and the home page, which no redirect starts at (one may lead to it: where a removed page's visitors are sent when no other page fits). */
function hyperranked_connect_closed_path( $path, $query = '', $home_too = true ) {
	$path = hyperranked_connect_path( rawurldecode( (string) $path ) );
	if ( '/' === $path || hyperranked_connect_path( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ) === $path ) {
		return $home_too || false !== stripos( rawurldecode( (string) $query ), 'rest_route' );
	}
	$rest = strtolower( trim( rest_get_url_prefix(), '/' ) );
	foreach ( explode( '/', trim( $path, '/' ) ) as $part ) {
		if ( in_array( $part, array( 'wp-admin', 'wp-json', 'wp-content', 'wp-includes', $rest ), true ) || '.php' === substr( $part, -4 ) ) {
			return true;
		}
	}
	return false !== stripos( rawurldecode( (string) $query ), 'rest_route' );
}

/** The redirects this plugin serves, as the one map it stores: a path of the site => another address of the site. */
function hyperranked_connect_redirects() {
	$map = get_option( 'hyperranked_connect_redirects', array() );
	return is_array( $map ) ? $map : array();
}

/** Stores the map, apart from the options WordPress loads with every request; an empty map leaves no option behind. */
function hyperranked_connect_save_redirects( $map ) {
	if ( $map ) {
		update_option( 'hyperranked_connect_redirects', $map, false );
	} else {
		delete_option( 'hyperranked_connect_redirects' );
	}
}

/** A path as the map keys it: without its query, lower case, one leading slash and no trailing one. */
function hyperranked_connect_path( $path ) {
	$path = strtolower( (string) preg_replace( '/[?#].*$/', '', (string) $path ) );
	return '/' . trim( $path, '/' );
}

/** Why a redirect cannot be kept, or '' when it can: the path is one of the site, the target an address of this site (the same scheme, host and port) that does not lead back to the path; the path is not the home page, and neither of the two is the admin, the sign-in page, the REST API, a PHP file or one of WordPress's own folders. */
function hyperranked_connect_redirect_problem( $from, $to, $map ) {
	if ( '' === $from || '/' !== $from[0] || 0 === strpos( $from, '//' ) ) {
		return 'The address to redirect must be a path of this site, like /old-page/.';
	}
	$path = hyperranked_connect_path( $from );
	if ( '/' === $path || hyperranked_connect_path( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ) === $path ) {
		return 'The home page cannot be redirected.';
	}
	if ( hyperranked_connect_closed_path( $from, (string) wp_parse_url( $from, PHP_URL_QUERY ) ) ) {
		return 'That address cannot be redirected.';
	}
	if ( ! preg_match( '#^https?://#i', $to ) || ! hyperranked_connect_is_own( $to, true ) || wp_validate_redirect( $to, '' ) !== $to ) {
		return 'A redirect must lead to an address of this site.';
	}
	if ( hyperranked_connect_closed_path( (string) wp_parse_url( $to, PHP_URL_PATH ), (string) wp_parse_url( $to, PHP_URL_QUERY ), false ) ) {
		return 'A redirect cannot lead to the admin, the sign-in page, the REST API or a file of WordPress itself.';
	}
	$next = $to;
	for ( $i = 0; $i < 10; $i++ ) {
		$at = hyperranked_connect_path( (string) wp_parse_url( $next, PHP_URL_PATH ) );
		if ( $at === $path ) {
			return 'That would redirect the address to itself.';
		}
		if ( ! isset( $map[ $at ] ) ) {
			break;
		}
		$next = $map[ $at ];
	}
	return '';
}

add_action(
	'rest_api_init',
	function () {
		// Is the plugin there, which version, and which SEO plugin holds the values. For any signed-in user who may edit posts.
		register_rest_route(
			'hyperranked/v1',
			'/status',
			array(
				'methods'             => 'GET',
				'permission_callback' => function () {
					return current_user_can( 'edit_posts' );
				},
				'callback'            => function () {
					// redirects: this version has them, and whether this user may set one (an Editor or an Administrator).
					// layout: this version reads and writes a page builder's stored layout.
					// relay (1.3.0): whether this site is connected so that it calls Hyperranked, and under which key. Never the secret.
					return array( 'version' => HYPERRANKED_CONNECT_VERSION, 'seo' => hyperranked_connect_seo(), 'fields' => array( 'title', 'description', 'noindex' ), 'redirects' => hyperranked_connect_may_redirect(), 'layout' => true, 'relay' => hyperranked_connect_relay_status() );
				},
			)
		);
		// The redirects: the whole map, one entry set, one entry removed. Each answers with what the path held before.
		register_rest_route(
			'hyperranked/v1',
			'/redirects',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => 'hyperranked_connect_may_redirect',
					'callback'            => function () {
						return array( 'redirects' => (object) hyperranked_connect_redirects() );
					},
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => 'hyperranked_connect_may_redirect',
					'args'                => array(
						'from' => array( 'type' => 'string', 'required' => true ),
						'to'   => array( 'type' => 'string', 'required' => true ),
					),
					'callback'            => function ( $request ) {
						$map     = hyperranked_connect_redirects();
						$from    = (string) $request->get_param( 'from' );
						$to      = (string) $request->get_param( 'to' );
						$problem = hyperranked_connect_redirect_problem( $from, $to, $map );
						if ( '' !== $problem ) {
							return new WP_Error( 'hyperranked_redirect_invalid', $problem, array( 'status' => 400 ) );
						}
						$path         = hyperranked_connect_path( $from );
						$before       = isset( $map[ $path ] ) ? $map[ $path ] : null;
						$map[ $path ] = $to;
						hyperranked_connect_save_redirects( $map );
						return array( 'from' => $path, 'before' => $before, 'after' => $to );
					},
				),
				array(
					'methods'             => 'DELETE',
					'permission_callback' => 'hyperranked_connect_may_redirect',
					'args'                => array(
						'from' => array( 'type' => 'string', 'required' => true ),
					),
					'callback'            => function ( $request ) {
						$map    = hyperranked_connect_redirects();
						$path   = hyperranked_connect_path( (string) $request->get_param( 'from' ) );
						$before = isset( $map[ $path ] ) ? $map[ $path ] : null;
						if ( null !== $before ) {
							unset( $map[ $path ] );
							hyperranked_connect_save_redirects( $map );
						}
						return array( 'from' => $path, 'before' => $before, 'after' => null );
					},
				),
			)
		);
		// The stored layout of one page built with a page builder, read and written whole, for a user who may edit that page; Elementor's layout only for one who may also save unfiltered HTML. A write first has WordPress keep a revision of the page as it stands, and afterwards tells the builder its saved copy of the page is out of date.
		register_rest_route(
			'hyperranked/v1',
			'/layout/(?P<id>\\d+)',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => 'hyperranked_connect_may_edit',
					'callback'            => function ( $request ) {
						return hyperranked_connect_layout( (int) $request['id'] );
					},
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => 'hyperranked_connect_may_write_layout',
					'args'                => array(
						'title'     => array( 'type' => 'string' ),
						'content'   => array( 'type' => 'string' ),
						'elementor' => array( 'type' => 'string' ),
					),
					'callback'            => function ( $request ) {
						$post_id   = (int) $request['id'];
						$elementor = $request->get_param( 'elementor' );
						if ( null !== $elementor && ! current_user_can( 'unfiltered_html' ) ) {
							return new WP_Error( 'rest_forbidden', 'Writing a page builder\'s layout needs a user who may save unfiltered HTML.', array( 'status' => 403 ) );
						}
						if ( null !== $elementor && ! is_array( json_decode( (string) $elementor, true ) ) ) {
							return new WP_Error( 'hyperranked_layout_invalid', 'The Elementor layout is not a list of elements.', array( 'status' => 400 ) );
						}
						$before   = hyperranked_connect_layout( $post_id );
						// WordPress's own revision of the page as it stands, before anything is written (a builder that keeps its layout beside the content adds it to the revision itself).
						$revision = wp_save_post_revision( $post_id );
						$post     = array( 'ID' => $post_id );
						if ( null !== $request->get_param( 'title' ) ) {
							$post['post_title'] = wp_slash( (string) $request->get_param( 'title' ) );
						}
						if ( null !== $request->get_param( 'content' ) ) {
							$post['post_content'] = wp_slash( (string) $request->get_param( 'content' ) );
						}
						if ( count( $post ) > 1 ) {
							$saved = wp_update_post( $post, true );
							if ( is_wp_error( $saved ) ) {
								return $saved;
							}
						}
						if ( null !== $elementor ) {
							update_post_meta( $post_id, '_elementor_data', wp_slash( (string) $elementor ) );
						}
						hyperranked_connect_layout_changed( $post_id );
						return array( 'revision' => is_numeric( $revision ) ? (int) $revision : null, 'before' => $before, 'after' => hyperranked_connect_layout( $post_id ) );
					},
				),
			)
		);
		register_rest_route(
			'hyperranked/v1',
			'/seo/(?P<id>\\d+)',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => 'hyperranked_connect_may_edit',
					'callback'            => function ( $request ) {
						return hyperranked_connect_read( (int) $request['id'] );
					},
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => 'hyperranked_connect_may_edit',
					'args'                => array(
						'title'       => array( 'type' => 'string' ),
						'description' => array( 'type' => 'string' ),
						'noindex'     => array( 'type' => 'boolean' ),
					),
					'callback'            => function ( $request ) {
						$post_id = (int) $request['id'];
						$keys    = hyperranked_connect_keys();
						$before  = hyperranked_connect_read( $post_id );
						if ( null !== $request->get_param( 'title' ) ) {
							hyperranked_connect_set_text( $post_id, $keys['title'], $request->get_param( 'title' ) );
						}
						if ( null !== $request->get_param( 'description' ) ) {
							hyperranked_connect_set_text( $post_id, $keys['description'], $request->get_param( 'description' ) );
						}
						if ( null !== $request->get_param( 'noindex' ) ) {
							hyperranked_connect_set_noindex( $post_id, (bool) $request->get_param( 'noindex' ) );
						}
						// Page caches and the SEO plugin's own stored copy follow a post being saved: tell them this one changed.
						clean_post_cache( $post_id );
						do_action( 'hyperranked_connect_changed', $post_id );
						return array( 'before' => $before, 'after' => hyperranked_connect_read( $post_id ) );
					},
				),
			)
		);
	}
);

// A visitor's request for a path of the map is answered with a permanent redirect, before WordPress looks for a page or guesses one. The map decides; a target that is no longer an address of this site is not followed.
add_action(
	'template_redirect',
	function () {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
			return;
		}
		$map = hyperranked_connect_redirects();
		if ( ! $map || ! isset( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		$path = hyperranked_connect_path( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) );
		if ( ! isset( $map[ $path ] ) || '' === wp_validate_redirect( $map[ $path ], '' ) ) {
			return;
		}
		// Held again as it is served: only between addresses of this site, never from the home page, never from or to the admin, the sign-in page, the REST API, a PHP file or WordPress's own folders.
		if ( ! hyperranked_connect_is_own( $map[ $path ], true ) || hyperranked_connect_closed_path( $path ) || hyperranked_connect_closed_path( (string) wp_parse_url( $map[ $path ], PHP_URL_PATH ), (string) wp_parse_url( $map[ $path ], PHP_URL_QUERY ), false ) ) {
			return;
		}
		if ( wp_safe_redirect( $map[ $path ], 301, 'Hyperranked Connect' ) ) {
			exit;
		}
	},
	1
);

// With no SEO plugin, the three values are printed by this plugin.
add_filter(
	'pre_get_document_title',
	function ( $title ) {
		if ( 'none' !== hyperranked_connect_seo() || ! is_singular() ) {
			return $title;
		}
		$own = (string) get_post_meta( get_queried_object_id(), '_hyperranked_title', true );
		return '' !== $own ? $own : $title;
	},
	20
);
add_action(
	'wp_head',
	function () {
		if ( 'none' !== hyperranked_connect_seo() || ! is_singular() ) {
			return;
		}
		$own = (string) get_post_meta( get_queried_object_id(), '_hyperranked_description', true );
		if ( '' !== $own ) {
			echo '<meta name="description" content="' . esc_attr( $own ) . '" />' . "\n";
		}
	},
	1
);
add_filter(
	'wp_robots',
	function ( $robots ) {
		if ( 'none' === hyperranked_connect_seo() && is_singular() && '1' === (string) get_post_meta( get_queried_object_id(), '_hyperranked_noindex', true ) ) {
			$robots['noindex'] = true;
			unset( $robots['max-image-preview'] );
		}
		return $robots;
	}
);

// ---------------------------------------------------------------------------
// Since 1.3.0: this site calls Hyperranked. See "External services" in readme.txt.
// Since 2.0.0: what it may then do is a fixed list of operations, each a function of this plugin, run with no WordPress user.
// ---------------------------------------------------------------------------

if ( ! defined( 'HYPERRANKED_CONNECT_SERVICE' ) ) {
	define( 'HYPERRANKED_CONNECT_SERVICE', 'https://app.hyperranked.com' );
}

/** The connection to Hyperranked as stored; null until this site was connected. */
function hyperranked_connect_relay() {
	$relay = get_option( 'hyperranked_connect_relay', array() );
	if ( ! is_array( $relay ) || empty( $relay['key'] ) || empty( $relay['secret'] ) ) {
		return null;
	}
	return $relay;
}

/** The owner's boxes: what Hyperranked may do on this site, each with the words of the settings page. */
function hyperranked_connect_boxes() {
	return array(
		'articles' => __( 'Write articles as drafts', 'hyperranked-connect' ),
		'publish' => __( 'Publish its own articles when you press Make it live in Hyperranked', 'hyperranked-connect' ),
		'seo' => __( 'Change SEO titles and descriptions', 'hyperranked-connect' ),
		'text' => __( 'Change text on existing pages after you approve it in Hyperranked', 'hyperranked-connect' ),
		'trash' => __( 'Move pages to the trash and add redirects after you approve it in Hyperranked', 'hyperranked-connect' ),
		'media' => __( 'Add images', 'hyperranked-connect' ),
	);
}

/** Which boxes are on: every one until the owner saves the settings page. */
function hyperranked_connect_allowed() {
	$saved = get_option( 'hyperranked_connect_allow', null );
	$on    = array();
	foreach ( array_keys( hyperranked_connect_boxes() ) as $box ) {
		$on[ $box ] = ! is_array( $saved ) || ! empty( $saved[ $box ] );
	}
	return $on;
}

/** The author of the drafts Hyperranked creates: the user who connected this site, while that user exists. Nothing runs as this user. */
function hyperranked_connect_author() {
	$relay = hyperranked_connect_relay();
	$user  = $relay && ! empty( $relay['user'] ) ? get_userdata( (int) $relay['user'] ) : false;
	return $user ? $user : null;
}

function hyperranked_connect_sign( $secret, $lines ) {
	return hash_hmac( 'sha256', implode( "\n", $lines ), $secret );
}

/** What each check-in says of this site: versions, and which boxes are on. */
function hyperranked_connect_versions() {
	$builders = array();
	if ( defined( 'ELEMENTOR_VERSION' ) ) {
		$builders[] = 'elementor ' . ELEMENTOR_VERSION;
	}
	if ( defined( 'FUSION_BUILDER_VERSION' ) ) {
		$builders[] = 'avada ' . FUSION_BUILDER_VERSION;
	}
	return array(
		'plugin'    => HYPERRANKED_CONNECT_VERSION,
		'wordpress' => get_bloginfo( 'version' ),
		'php'       => PHP_VERSION,
		'seo'       => hyperranked_connect_seo(),
		'builders'  => implode( ', ', $builders ),
		'allow'     => implode( ',', array_keys( array_filter( hyperranked_connect_allowed() ) ) ),
	);
}

/** What the connection's status route and the settings page show. Never the secret. */
function hyperranked_connect_relay_status() {
	$relay = hyperranked_connect_relay();
	$state = get_option( 'hyperranked_connect_relay_state', array() );
	return array(
		'connected' => null !== $relay,
		'key'       => $relay ? (string) $relay['key'] : null,
		'last'      => is_array( $state ) && isset( $state['at'] ) ? (int) $state['at'] : null,
		'state'     => is_array( $state ) && isset( $state['state'] ) ? (string) $state['state'] : null,
		'allow'     => hyperranked_connect_allowed(),
	);
}

/** The timer: every five minutes while connected, none otherwise. */
function hyperranked_connect_schedule() {
	if ( hyperranked_connect_relay() ) {
		if ( ! wp_next_scheduled( 'hyperranked_connect_tick' ) ) {
			wp_schedule_event( time() + 60, 'hyperranked_connect_5min', 'hyperranked_connect_tick' );
		}
	} elseif ( wp_next_scheduled( 'hyperranked_connect_tick' ) ) {
		wp_clear_scheduled_hook( 'hyperranked_connect_tick' );
	}
}

/** Hands a check-in to WordPress's timer, to run in a moment in a request of its own, where no user is signed in. */
function hyperranked_connect_checkin_soon() {
	if ( ! wp_next_scheduled( 'hyperranked_connect_now' ) ) {
		wp_schedule_single_event( time(), 'hyperranked_connect_now' );
	}
	spawn_cron();
}

/** Connects this site with a code from the Hyperranked dashboard, for an Administrator only. The code goes to Hyperranked with the site's address and versions; the answer is this site's key and secret. */
function hyperranked_connect_pair( $code, $user_id ) {
	if ( ! $user_id || ! user_can( (int) $user_id, 'manage_options' ) ) {
		return new WP_Error( 'hyperranked_forbidden', __( 'Only an Administrator can connect this site to Hyperranked.', 'hyperranked-connect' ) );
	}
	$code = strtoupper( (string) preg_replace( '/[^A-Za-z0-9-]/', '', (string) $code ) );
	if ( strlen( $code ) < 20 ) {
		return new WP_Error( 'hyperranked_code', __( 'That is not a connection code. Copy it from Connections in your Hyperranked dashboard.', 'hyperranked-connect' ) );
	}
	$response = wp_remote_post(
		HYPERRANKED_CONNECT_SERVICE . '/api/wp-relay/pair',
		array(
			'timeout'     => 20,
			'redirection' => 0,
			'headers'     => array( 'content-type' => 'application/json' ),
			'body'        => wp_json_encode(
				array(
					'code'     => $code,
					'home'     => home_url( '/' ),
					'versions' => hyperranked_connect_versions(),
				)
			),
		)
	);
	if ( is_wp_error( $response ) ) {
		/* translators: %s: the error WordPress reported for the request. */
		return new WP_Error( 'hyperranked_unreachable', sprintf( __( 'Hyperranked could not be reached from this site (%s). Your host may be blocking outgoing requests.', 'hyperranked-connect' ), $response->get_error_message() ) );
	}
	$data = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) || ! is_array( $data ) || empty( $data['key'] ) || empty( $data['secret'] ) ) {
		$said = is_array( $data ) && isset( $data['error'] ) && is_string( $data['error'] ) ? sanitize_text_field( $data['error'] ) : __( 'Hyperranked did not accept the code. Make a new one in your Hyperranked dashboard and try again.', 'hyperranked-connect' );
		return new WP_Error( 'hyperranked_refused', $said );
	}
	update_option(
		'hyperranked_connect_relay',
		array(
			'key'    => (string) preg_replace( '/[^a-f0-9]/', '', (string) $data['key'] ),
			'secret' => (string) preg_replace( '/[^a-f0-9]/', '', (string) $data['secret'] ),
			// Kept only as the author of the drafts Hyperranked creates: nothing runs as this user.
			'user'   => (int) $user_id,
			'site'   => isset( $data['site'] ) ? sanitize_text_field( (string) $data['site'] ) : '',
			'since'  => time(),
		),
		false
	);
	delete_option( 'hyperranked_connect_relay_state' );
	delete_option( 'hyperranked_connect_relay_seen' );
	hyperranked_connect_schedule();
	return true;
}

/** One signed call to Hyperranked. Returns the status, the decoded answer and the one-time value the call was signed with. */
function hyperranked_connect_call( $relay, $payload, $timeout ) {
	$nonce    = wp_generate_password( 32, false, false );
	$ts       = (string) time();
	$body     = (string) wp_json_encode( $payload );
	$response = wp_remote_post(
		HYPERRANKED_CONNECT_SERVICE . '/api/wp-relay/checkin',
		array(
			'timeout'     => $timeout,
			'redirection' => 0,
			'headers'     => array(
				'content-type'            => 'application/json',
				'x-hyperranked-key'       => $relay['key'],
				'x-hyperranked-timestamp' => $ts,
				'x-hyperranked-nonce'     => $nonce,
				'x-hyperranked-signature' => hyperranked_connect_sign( $relay['secret'], array( 'checkin', $relay['key'], $ts, $nonce, hash( 'sha256', $body ) ) ),
			),
			'body'        => $body,
		)
	);
	if ( is_wp_error( $response ) ) {
		return array( 'code' => 0, 'data' => null, 'nonce' => $nonce, 'error' => $response->get_error_message() );
	}
	return array( 'code' => (int) wp_remote_retrieve_response_code( $response ), 'data' => json_decode( wp_remote_retrieve_body( $response ), true ), 'nonce' => $nonce, 'error' => '' );
}

/** A count inside a five-minute window: true while under the limit. The plugin's own brake, whatever asks. */
function hyperranked_connect_under_limit( $what, $limit ) {
	$name  = 'hyperranked_connect_rate_' . $what;
	$count = get_transient( $name );
	$count = is_array( $count ) && isset( $count['from'], $count['n'] ) && time() - (int) $count['from'] < 300 ? $count : array( 'from' => time(), 'n' => 0 );
	if ( (int) $count['n'] >= $limit ) {
		return false;
	}
	$count['n'] = (int) $count['n'] + 1;
	set_transient( $name, $count, 300 );
	return true;
}

/**
 * Checks in with Hyperranked: asks for the operations waiting for this site, runs each one that passes its checks, and sends the answers with the next call. One check-in at a time; it ends when nothing more is waiting or after about 25 seconds.
 * Never while a WordPress user is set: it runs on WordPress's timer or for a visitor who is not signed in.
 * $why is timer, poke or settings. Returns ok, busy, limit, user, not_connected, refused or unreachable.
 */
function hyperranked_connect_checkin( $why ) {
	$relay = hyperranked_connect_relay();
	if ( ! $relay ) {
		return 'not_connected';
	}
	if ( 0 !== get_current_user_id() ) {
		return 'user';
	}
	if ( get_transient( 'hyperranked_connect_busy' ) ) {
		return 'busy';
	}
	if ( ! hyperranked_connect_under_limit( 'checkins', 120 ) ) {
		return 'limit';
	}
	set_transient( 'hyperranked_connect_busy', 1, 90 );
	hyperranked_connect_mark_own_posts();
	// The request's time limit is left as the site has it: the loop ends by its own clock.
	$deadline = time() + 25;
	$unsent   = get_transient( 'hyperranked_connect_unsent' );
	$results  = is_array( $unsent ) ? $unsent : array();
	delete_transient( 'hyperranked_connect_unsent' );
	$state  = 'ok';
	$error  = '';
	$ran    = 0;
	$rounds = 0;
	do {
		// The first call of the timer does not wait: most of the time nothing is there. A "check in now" request was sent because work is waiting or about to, so its calls, and every call after work came, are held open a few seconds for more to arrive.
		$wait = ( 'poke' !== $why && 0 === $rounds ) ? 0 : 8;
		if ( time() + $wait + 2 > $deadline ) {
			$wait = 0;
		}
		$answer = hyperranked_connect_call( $relay, array( 'why' => $why, 'wait' => $wait, 'versions' => hyperranked_connect_versions(), 'results' => $results ), $wait + 15 );
		++$rounds;
		if ( 0 === $answer['code'] ) {
			$state = 'unreachable';
			$error = $answer['error'];
			break;
		}
		if ( 410 === $answer['code'] ) {
			// Disconnected in Hyperranked: this site forgets its key and secret and stops calling.
			hyperranked_connect_uninstall();
			delete_transient( 'hyperranked_connect_busy' );
			return 'refused';
		}
		if ( 401 === $answer['code'] || 403 === $answer['code'] ) {
			$state = 'refused';
			break;
		}
		if ( 200 !== $answer['code'] || ! is_array( $answer['data'] ) ) {
			$state = 'unreachable';
			$error = 'HTTP ' . $answer['code'];
			break;
		}
		$results = array();
		$ops     = isset( $answer['data']['ops'] ) && is_array( $answer['data']['ops'] ) ? $answer['data']['ops'] : array();
		foreach ( $ops as $op ) {
			$results[] = hyperranked_connect_run( $relay, $op, $answer['nonce'] );
			++$ran;
		}
	} while ( $results && time() < $deadline );
	if ( $results && 'ok' === $state ) {
		$last = hyperranked_connect_call( $relay, array( 'why' => $why, 'wait' => 0, 'last' => true, 'versions' => hyperranked_connect_versions(), 'results' => $results ), 15 );
		if ( 200 === $last['code'] ) {
			$results = array();
		}
	}
	if ( $results ) {
		// Answers that could not be delivered go with the next check-in.
		set_transient( 'hyperranked_connect_unsent', $results, 600 );
	}
	update_option( 'hyperranked_connect_relay_state', array( 'at' => time(), 'state' => $state, 'error' => $error, 'ran' => $ran ), false );
	delete_transient( 'hyperranked_connect_busy' );
	return $state;
}

/**
 * Runs one operation Hyperranked handed out, after every check of the transport: it is well formed, signed with this site's secret for this very call, not expired, and not run before. Then hyperranked_connect_op decides.
 * Returns the answer to send back.
 */
function hyperranked_connect_run( $relay, $op, $nonce ) {
	$id      = is_array( $op ) && isset( $op['id'] ) ? (string) $op['id'] : '';
	$refused = function ( $why ) use ( $id ) {
		return array( 'id' => $id, 'status' => 0, 'body' => null, 'refused' => $why );
	};
	if ( ! preg_match( '/^[0-9a-f-]{36}$/', $id ) || ! isset( $op['op'], $op['args'], $op['exp'], $op['sig'] ) || ! is_string( $op['op'] ) || ! is_string( $op['args'] ) || ! is_string( $op['sig'] ) ) {
		return $refused( 'malformed' );
	}
	$exp = (int) $op['exp'];
	if ( ! hash_equals( hyperranked_connect_sign( $relay['secret'], array( 'op', $id, $op['op'], hash( 'sha256', $op['args'] ), (string) $exp, $nonce ) ), $op['sig'] ) ) {
		return $refused( 'signature' );
	}
	if ( $exp + 300 < time() ) {
		return $refused( 'expired' );
	}
	$seen = get_option( 'hyperranked_connect_relay_seen', array() );
	$seen = is_array( $seen ) ? $seen : array();
	if ( isset( $seen[ $id ] ) ) {
		return $refused( 'replayed' );
	}
	foreach ( $seen as $was => $until ) {
		if ( (int) $until + 900 < time() ) {
			unset( $seen[ $was ] );
		}
	}
	$seen[ $id ] = $exp;
	update_option( 'hyperranked_connect_relay_seen', $seen, false );
	if ( ! hyperranked_connect_under_limit( 'ops', 400 ) ) {
		return $refused( 'limit' );
	}
	$args = json_decode( $op['args'], true );
	if ( ! is_array( $args ) ) {
		return $refused( 'malformed' );
	}
	try {
		$did = hyperranked_connect_op( $op['op'], $args );
	} catch ( Throwable $e ) {
		$did = array( 500, array( 'code' => 'hyperranked_failed', 'message' => 'The operation failed on this site.' ), '' );
	}
	return '' !== $did[2] ? $refused( $did[2] ) : array( 'id' => $id, 'status' => $did[0], 'body' => $did[1] );
}

/** The operations this plugin runs, and nothing else: name => the box that allows it ('' for a read), its parameters by kind, the ones it needs. */
function hyperranked_connect_ops() {
	return array(
		'site.health' => array( '', array(), array() ),
		'site.info' => array( '', array(), array() ),
		'posts.list' => array( '', array( 'type' => 'posttype', 'slug' => 'slug', 'publication' => 'uuid' ), array( 'type' ) ),
		'post.read' => array( '', array( 'id' => 'id' ), array( 'id' ) ),
		'seo.read' => array( '', array( 'id' => 'id' ), array( 'id' ) ),
		'seo.set' => array( 'seo', array( 'id' => 'id', 'title' => 'line', 'description' => 'line', 'noindex' => 'bool' ), array( 'id' ) ),
		'article.create' => array( 'articles', array( 'type' => 'posttype', 'title' => 'line', 'html' => 'html', 'excerpt' => 'line', 'slug' => 'slug', 'publication' => 'uuid', 'jsonld' => 'jsonld', 'video' => 'youtube', 'featured_media' => 'id' ), array( 'type', 'title', 'html', 'publication' ) ),
		'article.update' => array( 'articles', array( 'id' => 'id', 'title' => 'line', 'html' => 'html', 'excerpt' => 'line', 'jsonld' => 'jsonld', 'video' => 'youtube', 'featured_media' => 'id' ), array( 'id' ) ),
		'article.publish' => array( 'publish', array( 'id' => 'id', 'at' => 'time' ), array( 'id' ) ),
		'article.unpublish' => array( 'publish', array( 'id' => 'id' ), array( 'id' ) ),
		'text.replace' => array( 'text', array( 'id' => 'id', 'expect' => 'hash', 'edits' => 'edits', 'title' => 'pair', 'elementor' => 'edits' ), array( 'id', 'expect' ) ),
		'text.undo' => array( 'text', array( 'id' => 'id', 'change' => 'change' ), array( 'id', 'change' ) ),
		'media.add' => array( 'media', array( 'url' => 'url', 'name' => 'name', 'alt' => 'line' ), array( 'url', 'name' ) ),
		'media.alt' => array( 'media', array( 'id' => 'id', 'alt' => 'line' ), array( 'id', 'alt' ) ),
		'media.list' => array( '', array( 'search' => 'line' ), array( 'search' ) ),
		'post.trash' => array( 'trash', array( 'id' => 'id' ), array( 'id' ) ),
		'post.untrash' => array( 'trash', array( 'id' => 'id' ), array( 'id' ) ),
		'redirects.list' => array( '', array(), array() ),
		'redirect.set' => array( 'trash', array( 'from' => 'path', 'to' => 'url' ), array( 'from', 'to' ) ),
		'redirect.remove' => array( 'trash', array( 'from' => 'path' ), array( 'from' ) ),
		'page.served' => array( '', array( 'url' => 'url' ), array( 'url' ) ),
		'elementor.cache' => array( '', array(), array() ),
	);
}

/** Whether a list is a list (0, 1, 2 ...), not a map. */
function hyperranked_connect_is_list( $value ) {
	return is_array( $value ) && array_values( $value ) === $value;
}

/** Whether one value is of a parameter's kind. Hyperranked's own side holds the same rules (relayParamOk). */
function hyperranked_connect_param_ok( $kind, $value ) {
	switch ( $kind ) {
		case 'id':
			return is_int( $value ) && $value > 0;
		case 'bool':
			return is_bool( $value );
		case 'line':
			return is_string( $value ) && strlen( $value ) <= 2000 && ! preg_match( '/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $value );
		case 'html':
			return is_string( $value ) && strlen( $value ) <= 2097152;
		case 'uuid':
			return is_string( $value ) && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $value );
		case 'posttype':
			return is_string( $value ) && 1 === preg_match( '/^[a-z0-9_-]{1,20}$/', $value );
		case 'slug':
			return is_string( $value ) && 1 === preg_match( '/^[a-z0-9_%-]{1,200}$/', $value );
		case 'hash':
			return is_string( $value ) && 1 === preg_match( '/^[0-9a-f]{64}$/', $value );
		case 'change':
			return is_string( $value ) && 1 === preg_match( '/^[0-9a-f]{16}$/', $value );
		case 'name':
			return is_string( $value ) && 1 === preg_match( '/^hyperranked-[0-9a-f]{12}$/', $value );
		case 'youtube':
			return is_string( $value ) && 1 === preg_match( '/^[A-Za-z0-9_-]{11}$/', $value );
		case 'url':
			return is_string( $value ) && strlen( $value ) <= 2000 && 1 === preg_match( '#^https?://#i', $value );
		case 'path':
			return is_string( $value ) && strlen( $value ) <= 2000 && '' !== $value && '/' === $value[0];
		case 'time':
			return is_string( $value ) && 1 === preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?(Z|[+-]\d{2}:\d{2})$/', $value );
		case 'pair':
			return hyperranked_connect_pair_ok( $value, 2000 );
		case 'edits':
			if ( ! hyperranked_connect_is_list( $value ) || count( $value ) < 1 || count( $value ) > 200 ) {
				return false;
			}
			foreach ( $value as $edit ) {
				if ( ! hyperranked_connect_pair_ok( $edit, 2097152 ) || '' === $edit['from'] ) {
					return false;
				}
			}
			return true;
		case 'jsonld':
			if ( ! hyperranked_connect_is_list( $value ) || count( $value ) > 5 ) {
				return false;
			}
			foreach ( $value as $one ) {
				if ( ! is_array( $one ) || hyperranked_connect_is_list( $one ) ) {
					return false;
				}
			}
			return true;
	}
	return false;
}

/** A { from, to } of two strings, and nothing else. */
function hyperranked_connect_pair_ok( $value, $max ) {
	return is_array( $value ) && 2 === count( $value ) && isset( $value['from'], $value['to'] ) && is_string( $value['from'] ) && is_string( $value['to'] ) && strlen( $value['from'] ) <= $max && strlen( $value['to'] ) <= $max;
}

/** Why an operation may not carry these arguments; '' when it may. */
function hyperranked_connect_args_refusal( $spec, $args ) {
	if ( hyperranked_connect_is_list( $args ) && array() !== $args ) {
		return 'malformed';
	}
	foreach ( $args as $key => $value ) {
		if ( ! is_string( $key ) || ! isset( $spec[1][ $key ] ) ) {
			return 'field';
		}
		if ( ! hyperranked_connect_param_ok( $spec[1][ $key ], $value ) ) {
			return 'type';
		}
	}
	foreach ( $spec[2] as $key ) {
		if ( ! array_key_exists( $key, $args ) ) {
			return 'missing';
		}
	}
	return '';
}

/**
 * One operation of the list, by name: the name is on the list, its parameters are the ones its line names and of their kind, its box is on, and no WordPress user is set. Then the plugin's own function for it runs, with its own checks.
 * Returns the status, the answer and, when it was not run, why ('' when it ran).
 */
function hyperranked_connect_op( $name, $args ) {
	if ( 0 !== get_current_user_id() ) {
		return array( 0, null, 'user' );
	}
	$ops = hyperranked_connect_ops();
	if ( ! is_string( $name ) || ! isset( $ops[ $name ] ) ) {
		return array( 0, null, 'not_on_list' );
	}
	if ( ! is_array( $args ) ) {
		return array( 0, null, 'malformed' );
	}
	$why = hyperranked_connect_args_refusal( $ops[ $name ], $args );
	if ( '' !== $why ) {
		return array( 0, null, $why );
	}
	$box = $ops[ $name ][0];
	if ( '' !== $box ) {
		$allowed = hyperranked_connect_allowed();
		if ( empty( $allowed[ $box ] ) ) {
			return array( 0, null, 'off_' . $box );
		}
	}
	// WordPress's HTML filter is on for whatever is saved, as for a user who may not post unfiltered HTML. text.replace and text.undo say when they save without it, and why.
	kses_init_filters();
	switch ( $name ) {
		case 'site.health':
			return array( 200, array_merge( hyperranked_connect_versions(), array( 'time' => time(), 'home' => home_url( '/' ) ) ), '' );
		case 'site.info':
			return array( 200, hyperranked_connect_site_info(), '' );
		case 'posts.list':
			return hyperranked_connect_op_posts_list( $args );
		case 'post.read':
			return hyperranked_connect_op_post_read( $args );
		case 'seo.read':
			return hyperranked_connect_op_seo_read( $args );
		case 'seo.set':
			return hyperranked_connect_op_seo_set( $args );
		case 'article.create':
			return hyperranked_connect_op_article_create( $args );
		case 'article.update':
			return hyperranked_connect_op_article_update( $args );
		case 'article.publish':
			return hyperranked_connect_op_article_publish( $args );
		case 'article.unpublish':
			return hyperranked_connect_op_article_unpublish( $args );
		case 'text.replace':
			return hyperranked_connect_op_text_replace( $args );
		case 'text.undo':
			return hyperranked_connect_op_text_undo( $args );
		case 'media.add':
			return hyperranked_connect_op_media_add( $args );
		case 'media.alt':
			return hyperranked_connect_op_media_alt( $args );
		case 'media.list':
			return hyperranked_connect_op_media_list( $args );
		case 'post.trash':
			return hyperranked_connect_op_post_trash( $args );
		case 'post.untrash':
			return hyperranked_connect_op_post_untrash( $args );
		case 'redirects.list':
			return array( 200, array( 'redirects' => (object) hyperranked_connect_redirects() ), '' );
		case 'redirect.set':
			return hyperranked_connect_op_redirect_set( $args );
		case 'redirect.remove':
			return hyperranked_connect_op_redirect_remove( $args );
		case 'page.served':
			return hyperranked_connect_served( $args );
		case 'elementor.cache':
			return hyperranked_connect_op_elementor_cache();
	}
	return array( 0, null, 'not_on_list' );
}

/** Whether a kind of content is one Hyperranked works on: a kind a visitor can open (pages, posts, a store's products, any public type), and not the media library, menus or WordPress's own templates. */
function hyperranked_connect_content_type( $type ) {
	return is_object( $type ) && ! empty( $type->show_in_rest ) && 'attachment' !== $type->name && 0 !== strpos( $type->name, 'wp_' ) && 'nav_menu_item' !== $type->name && is_post_type_viewable( $type );
}

/** The publication a post Hyperranked created belongs to (its own post meta, set by article.create); '' for any other post. */
function hyperranked_connect_ours( $post_id ) {
	$publication = (string) get_post_meta( (int) $post_id, '_hyperranked_connect_publication', true );
	return 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $publication ) ? $publication : '';
}

/**
 * A post Hyperranked may read: of a public kind of content, and published, or one Hyperranked created (in any state but an unsaved one), or one it moved to the trash. Null for any other.
 */
function hyperranked_connect_post( $post_id ) {
	$post = get_post( (int) $post_id );
	if ( ! $post || ! hyperranked_connect_content_type( get_post_type_object( $post->post_type ) ) || 'auto-draft' === $post->post_status ) {
		return null;
	}
	if ( 'publish' === $post->post_status || '' !== hyperranked_connect_ours( $post->ID ) ) {
		return $post;
	}
	if ( 'trash' === $post->post_status && '' !== (string) get_post_meta( $post->ID, '_hyperranked_connect_trashed', true ) ) {
		return $post;
	}
	return null;
}

/** The pages no operation moves to the trash or redirects away: the home page, the posts page, the privacy page, and a store's shop, cart, checkout and account pages. */
function hyperranked_connect_protected_ids() {
	$ids = array();
	foreach ( array( 'page_on_front', 'page_for_posts', 'wp_page_for_privacy_policy', 'woocommerce_shop_page_id', 'woocommerce_cart_page_id', 'woocommerce_checkout_page_id', 'woocommerce_myaccount_page_id' ) as $option ) {
		$id = (int) get_option( $option );
		if ( $id > 0 ) {
			$ids[] = $id;
		}
	}
	return $ids;
}

/** A page builder's stored layout of the post: Elementor's, as stored, or ''. */
function hyperranked_connect_elementor_raw( $post_id ) {
	if ( 'builder' !== get_post_meta( $post_id, '_elementor_edit_mode', true ) ) {
		return '';
	}
	$data = get_post_meta( $post_id, '_elementor_data', true );
	return is_array( $data ) ? (string) wp_json_encode( $data ) : (string) $data;
}

/** The post as text.replace and text.undo compare it: its title, content and Elementor's layout, hashed. */
function hyperranked_connect_state( $post ) {
	return hash( 'sha256', $post->post_title . "\0" . $post->post_content . "\0" . hyperranked_connect_elementor_raw( $post->ID ) );
}

/** The last change of text.replace on a post, with what the post held before it, while the post is still exactly as that change left it. Null otherwise. */
function hyperranked_connect_last_change( $post ) {
	$changes = get_post_meta( $post->ID, '_hyperranked_connect_changes', true );
	if ( ! is_array( $changes ) || ! $changes ) {
		return null;
	}
	$last = end( $changes );
	if ( ! is_array( $last ) || ! isset( $last['id'], $last['after'], $last['before'] ) || $last['after'] !== hyperranked_connect_state( $post ) ) {
		return null;
	}
	return $last;
}

/** One post as the operations answer with it: named fields only. */
function hyperranked_connect_post_data( $post ) {
	$elementor = hyperranked_connect_elementor_raw( $post->ID );
	$last      = hyperranked_connect_last_change( $post );
	return array(
		'id'             => (int) $post->ID,
		'type'           => $post->post_type,
		'status'         => $post->post_status,
		'link'           => (string) get_permalink( $post ),
		'slug'           => $post->post_name,
		'title'          => $post->post_title,
		'content'        => $post->post_content,
		'excerpt'        => $post->post_excerpt,
		'modified'       => $post->post_modified_gmt,
		'featured_media' => (int) get_post_thumbnail_id( $post ),
		'elementor'      => '' !== $elementor ? $elementor : null,
		'ours'           => '' !== hyperranked_connect_ours( $post->ID ) ? hyperranked_connect_ours( $post->ID ) : null,
		'protected'      => in_array( (int) $post->ID, hyperranked_connect_protected_ids(), true ),
		'state'          => hyperranked_connect_state( $post ),
		'change'         => $last ? array( 'id' => $last['id'], 'before' => $last['before'] ) : null,
	);
}

/** What Hyperranked needs to know of the site, and nothing more. */
function hyperranked_connect_site_info() {
	$types = array();
	foreach ( get_post_types( array( 'show_in_rest' => true ), 'objects' ) as $type ) {
		if ( hyperranked_connect_content_type( $type ) ) {
			$types[] = array( 'type' => $type->name, 'base' => ! empty( $type->rest_base ) ? $type->rest_base : $type->name, 'label' => $type->label );
		}
	}
	$author  = hyperranked_connect_author();
	$uploads = wp_get_upload_dir();
	return array_merge(
		hyperranked_connect_versions(),
		array(
			'home'       => home_url( '/' ),
			'uploads'    => isset( $uploads['baseurl'] ) ? (string) $uploads['baseurl'] : '',
			'front'      => array(
				'show'  => (string) get_option( 'show_on_front' ),
				'page'  => (int) get_option( 'page_on_front' ),
				'posts' => (int) get_option( 'page_for_posts' ),
			),
			'protected'  => hyperranked_connect_protected_ids(),
			'types'      => $types,
			'allow'      => hyperranked_connect_allowed(),
			'author'     => $author ? $author->display_name : null,
			'relay'      => array( 'connected' => null !== hyperranked_connect_relay(), 'key' => hyperranked_connect_relay() ? (string) hyperranked_connect_relay()['key'] : null ),
			'trash'      => ! defined( 'EMPTY_TRASH_DAYS' ) || EMPTY_TRASH_DAYS > 0,
		)
	);
}

function hyperranked_connect_op_posts_list( $args ) {
	$type = get_post_type_object( $args['type'] );
	if ( ! hyperranked_connect_content_type( $type ) ) {
		return array( 0, null, 'type' );
	}
	if ( isset( $args['publication'] ) ) {
		$query = array( 'post_type' => $type->name, 'post_status' => array( 'publish', 'draft', 'pending', 'future', 'private', 'trash' ), 'meta_key' => '_hyperranked_connect_publication', 'meta_value' => $args['publication'], 'numberposts' => 5, 'orderby' => 'ID', 'order' => 'ASC' ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- one post's own mark.
	} elseif ( isset( $args['slug'] ) ) {
		$query = array( 'post_type' => $type->name, 'post_status' => 'publish', 'name' => $args['slug'], 'numberposts' => 20 );
	} else {
		return array( 0, null, 'missing' );
	}
	$out = array();
	foreach ( get_posts( $query ) as $post ) {
		if ( hyperranked_connect_post( $post->ID ) ) {
			$out[] = array( 'id' => (int) $post->ID, 'type' => $post->post_type, 'status' => $post->post_status, 'link' => (string) get_permalink( $post ), 'title' => $post->post_title );
		}
	}
	return array( 200, $out, '' );
}

function hyperranked_connect_op_post_read( $args ) {
	$post = hyperranked_connect_post( $args['id'] );
	return $post ? array( 200, hyperranked_connect_post_data( $post ), '' ) : array( 0, null, 'not_found' );
}

function hyperranked_connect_op_seo_read( $args ) {
	$post = hyperranked_connect_post( $args['id'] );
	return $post ? array( 200, hyperranked_connect_read( $post->ID ), '' ) : array( 0, null, 'not_found' );
}

function hyperranked_connect_op_seo_set( $args ) {
	$post = hyperranked_connect_post( $args['id'] );
	if ( ! $post ) {
		return array( 0, null, 'not_found' );
	}
	if ( 'trash' === $post->post_status ) {
		return array( 0, null, 'trashed' );
	}
	$keys   = hyperranked_connect_keys();
	$before = hyperranked_connect_read( $post->ID );
	if ( isset( $args['title'] ) ) {
		hyperranked_connect_set_text( $post->ID, $keys['title'], $args['title'] );
	}
	if ( isset( $args['description'] ) ) {
		hyperranked_connect_set_text( $post->ID, $keys['description'], $args['description'] );
	}
	if ( isset( $args['noindex'] ) ) {
		hyperranked_connect_set_noindex( $post->ID, $args['noindex'] );
	}
	clean_post_cache( $post->ID );
	do_action( 'hyperranked_connect_changed', $post->ID );
	return array( 200, array( 'before' => $before, 'after' => hyperranked_connect_read( $post->ID ) ), '' );
}

/** The kinds of structured data the plugin prints for a post Hyperranked created. */
function hyperranked_connect_jsonld_types() {
	return array( 'Article', 'BlogPosting', 'FAQPage', 'Service', 'Product', 'LocalBusiness' );
}

/** Whether one block of structured data is plain data the plugin prints: schema.org, a kind of the list above, and values that are text, numbers, true or false, or lists and objects of them, six deep and 2,000 values at most. */
function hyperranked_connect_jsonld_ok( $one ) {
	if ( ! is_array( $one ) || hyperranked_connect_is_list( $one ) || ! isset( $one['@context'], $one['@type'] ) || 'https://schema.org' !== $one['@context'] || ! in_array( $one['@type'], hyperranked_connect_jsonld_types(), true ) ) {
		return false;
	}
	$count = 0;
	$walk  = function ( $value, $depth ) use ( &$walk, &$count ) {
		if ( ++$count > 2000 || $depth > 6 ) {
			return false;
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $inner ) {
				if ( ( is_string( $key ) && strlen( $key ) > 100 ) || ! $walk( $inner, $depth + 1 ) ) {
					return false;
				}
			}
			return true;
		}
		return is_null( $value ) || is_bool( $value ) || is_int( $value ) || is_float( $value ) || ( is_string( $value ) && strlen( $value ) <= 20000 );
	};
	return $walk( $one, 0 );
}

/** Why the text of an article Hyperranked sends may not be saved; '' when it may. Its only comment is the place of its video; every image in it is in this site's media library. The rest goes through WordPress's HTML filter. */
function hyperranked_connect_html_refusal( $html ) {
	if ( preg_match_all( '/<!--(.*?)-->/s', $html, $comments ) ) {
		foreach ( $comments[1] as $comment ) {
			if ( ' hyperranked-video ' !== $comment ) {
				return 'comment';
			}
		}
	}
	// No shortcode: what a shortcode prints is another plugin's code.
	if ( hyperranked_connect_shortcode_like( $html ) ) {
		return 'shortcode';
	}
	$uploads = wp_get_upload_dir();
	$base    = isset( $uploads['baseurl'] ) ? (string) $uploads['baseurl'] : '';
	if ( preg_match_all( '/<img\b/i', $html, $found, PREG_OFFSET_CAPTURE ) ) {
		foreach ( $found[0] as $at ) {
			list( , $attrs ) = hyperranked_connect_tag_at( $html, $at[1] );
			$src             = '';
			foreach ( $attrs as $attr ) {
				if ( 'src' === $attr[0] ) {
					$src = html_entity_decode( $attr[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				}
			}
			$own = '' !== $base && ( 0 === strpos( $src, $base . '/' ) || 0 === strpos( preg_replace( '#^https?:#', '', $src ), preg_replace( '#^https?:#', '', $base ) . '/' ) );
			if ( ! $own || false !== strpos( $src, '..' ) ) {
				return 'image';
			}
		}
	}
	return '';
}

/** The fields of an article a create or an update brings: checked, and as wp_insert_post takes them. Returns array( fields, meta, refusal ). */
function hyperranked_connect_article_fields( $args, $publication ) {
	$post = array();
	$meta = array();
	if ( isset( $args['title'] ) ) {
		$post['post_title'] = $args['title'];
	}
	if ( isset( $args['html'] ) ) {
		$why = hyperranked_connect_html_refusal( $args['html'] );
		if ( '' !== $why ) {
			return array( null, null, $why );
		}
		$post['post_content'] = '<!-- hyperranked-publication-' . $publication . " -->\n" . $args['html'];
	}
	if ( isset( $args['excerpt'] ) ) {
		$post['post_excerpt'] = $args['excerpt'];
	}
	if ( isset( $args['jsonld'] ) ) {
		foreach ( $args['jsonld'] as $one ) {
			if ( ! hyperranked_connect_jsonld_ok( $one ) ) {
				return array( null, null, 'jsonld' );
			}
		}
		$meta['_hyperranked_connect_jsonld'] = $args['jsonld'] ? (string) wp_json_encode( $args['jsonld'] ) : '';
	}
	if ( isset( $args['video'] ) ) {
		$meta['_hyperranked_connect_video'] = $args['video'];
	}
	if ( isset( $args['featured_media'] ) && ! wp_attachment_is_image( $args['featured_media'] ) ) {
		return array( null, null, 'image' );
	}
	return array( $post, $meta, '' );
}

function hyperranked_connect_save_meta( $post_id, $meta ) {
	foreach ( $meta as $key => $value ) {
		if ( '' === $value ) {
			delete_post_meta( $post_id, $key );
		} else {
			update_post_meta( $post_id, $key, wp_slash( $value ) );
		}
	}
}

function hyperranked_connect_op_article_create( $args ) {
	if ( ! in_array( $args['type'], array( 'post', 'page' ), true ) ) {
		return array( 0, null, 'type' );
	}
	// The kind is one of the plugin's own two words, never the value that came.
	$type = 'page' === $args['type'] ? 'page' : 'post';
	if ( get_posts( array( 'post_type' => $type, 'post_status' => 'any', 'meta_key' => '_hyperranked_connect_publication', 'meta_value' => $args['publication'], 'numberposts' => 1, 'fields' => 'ids' ) ) ) { // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- one post's own mark.
		return array( 0, null, 'exists' );
	}
	list( $fields, $meta, $why ) = hyperranked_connect_article_fields( $args, $args['publication'] );
	if ( '' !== $why ) {
		return array( 0, null, $why );
	}
	$author = hyperranked_connect_author();
	$fields = array_merge(
		$fields,
		array(
			'post_type'   => $type,
			'post_status' => 'draft',
			'post_author' => $author ? (int) $author->ID : 0,
		)
	);
	if ( isset( $args['slug'] ) ) {
		$fields['post_name'] = $args['slug'];
	}
	$post_id = wp_insert_post( wp_slash( $fields ), true );
	if ( is_wp_error( $post_id ) ) {
		return array( 500, array( 'code' => $post_id->get_error_code(), 'message' => $post_id->get_error_message() ), '' );
	}
	update_post_meta( $post_id, '_hyperranked_connect_publication', $args['publication'] );
	hyperranked_connect_save_meta( $post_id, $meta );
	if ( isset( $args['featured_media'] ) ) {
		set_post_thumbnail( $post_id, $args['featured_media'] );
	}
	return array( 201, hyperranked_connect_post_data( get_post( $post_id ) ), '' );
}

/** A post Hyperranked created, and the publication it belongs to; or the refusal. */
function hyperranked_connect_own_post( $post_id ) {
	$post = hyperranked_connect_post( $post_id );
	if ( ! $post ) {
		return array( null, 'not_found' );
	}
	if ( '' === hyperranked_connect_ours( $post->ID ) ) {
		return array( null, 'not_ours' );
	}
	return array( $post, '' );
}

function hyperranked_connect_op_article_update( $args ) {
	list( $post, $why ) = hyperranked_connect_own_post( $args['id'] );
	if ( ! $post ) {
		return array( 0, null, $why );
	}
	// Once it is live its text changes only through text.replace, like any page's.
	if ( ! in_array( $post->post_status, array( 'draft', 'pending' ), true ) ) {
		return array( 0, null, 'live' );
	}
	list( $fields, $meta, $why ) = hyperranked_connect_article_fields( $args, hyperranked_connect_ours( $post->ID ) );
	if ( '' !== $why ) {
		return array( 0, null, $why );
	}
	if ( $fields ) {
		$saved = wp_update_post( wp_slash( array_merge( $fields, array( 'ID' => $post->ID ) ) ), true );
		if ( is_wp_error( $saved ) ) {
			return array( 500, array( 'code' => $saved->get_error_code(), 'message' => $saved->get_error_message() ), '' );
		}
	}
	hyperranked_connect_save_meta( $post->ID, $meta );
	if ( isset( $args['featured_media'] ) ) {
		set_post_thumbnail( $post->ID, $args['featured_media'] );
	}
	return array( 200, hyperranked_connect_post_data( get_post( $post->ID ) ), '' );
}

function hyperranked_connect_op_article_publish( $args ) {
	list( $post, $why ) = hyperranked_connect_own_post( $args['id'] );
	if ( ! $post ) {
		return array( 0, null, $why );
	}
	if ( ! in_array( $post->post_status, array( 'draft', 'pending' ), true ) ) {
		return array( 0, null, 'not_draft' );
	}
	$at     = isset( $args['at'] ) ? strtotime( $args['at'] ) : false;
	$fields = array( 'ID' => $post->ID, 'post_status' => 'publish' );
	if ( false !== $at && $at > time() + 60 ) {
		$fields = array_merge(
			$fields,
			array(
				'post_status'   => 'future',
				'post_date_gmt' => gmdate( 'Y-m-d H:i:s', $at ),
				'post_date'     => get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $at ) ),
				'edit_date'     => true,
			)
		);
	}
	$saved = wp_update_post( wp_slash( $fields ), true );
	if ( is_wp_error( $saved ) ) {
		return array( 500, array( 'code' => $saved->get_error_code(), 'message' => $saved->get_error_message() ), '' );
	}
	return array( 200, hyperranked_connect_post_data( get_post( $post->ID ) ), '' );
}

function hyperranked_connect_op_article_unpublish( $args ) {
	list( $post, $why ) = hyperranked_connect_own_post( $args['id'] );
	if ( ! $post ) {
		return array( 0, null, $why );
	}
	if ( ! in_array( $post->post_status, array( 'publish', 'future' ), true ) ) {
		return array( 0, null, 'not_live' );
	}
	$saved = wp_update_post( wp_slash( array( 'ID' => $post->ID, 'post_status' => 'draft' ) ), true );
	if ( is_wp_error( $saved ) ) {
		return array( 500, array( 'code' => $saved->get_error_code(), 'message' => $saved->get_error_message() ), '' );
	}
	return array( 200, hyperranked_connect_post_data( get_post( $post->ID ) ), '' );
}

/**
 * Whether a text Hyperranked sends to stand on a page is prose: the tags of the plugin's own short list (paragraphs, headings, lists, links, bold, italic, line breaks), a link with href, rel and target only and no address that runs code, and no comment, block mark, shortcode or other markup.
 */
function hyperranked_connect_prose( $text ) {
	$text = (string) $text;
	if ( false !== strpos( $text, '<!' ) || false !== strpos( $text, '<?' ) ) {
		return false;
	}
	if ( hyperranked_connect_shortcode_like( $text ) ) {
		return false;
	}
	$allowed = array( 'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'a', 'strong', 'b', 'em', 'i', 'br' );
	$offset  = 0;
	$len     = strlen( $text );
	while ( $offset < $len ) {
		$at = strpos( $text, '<', $offset );
		if ( false === $at ) {
			break;
		}
		$next = $at + 1 < $len ? $text[ $at + 1 ] : '';
		if ( '/' === $next ) {
			if ( ! preg_match( '/^<\/([a-zA-Z0-9]+)\s*>/', substr( $text, $at, 40 ), $m ) || ! in_array( strtolower( $m[1] ), $allowed, true ) ) {
				return false;
			}
			$offset = $at + strlen( $m[0] );
			continue;
		}
		if ( ! preg_match( '/^[a-zA-Z]$/', $next ) ) {
			// A "<" that opens no tag is a character of the text.
			$offset = $at + 1;
			continue;
		}
		list( $name, $attrs, $end ) = hyperranked_connect_tag_at( $text, $at );
		if ( ! in_array( $name, $allowed, true ) ) {
			return false;
		}
		foreach ( $attrs as $attr ) {
			if ( 'a' !== $name || ! in_array( $attr[0], array( 'href', 'rel', 'target' ), true ) ) {
				return false;
			}
			if ( 'href' === $attr[0] && hyperranked_connect_code_address( $attr[1] ) ) {
				return false;
			}
		}
		$offset = $end;
	}
	return true;
}

/** Where a character last stands in a text, or -1. */
function hyperranked_connect_last_at( $text, $char ) {
	$at = strrpos( $text, $char );
	return false === $at ? -1 : $at;
}

/** Where a character first stands in a text, or -1. */
function hyperranked_connect_first_at( $text, $char ) {
	$at = strpos( $text, $char );
	return false === $at ? -1 : $at;
}

/**
 * The part of a fragment's new text that is new: what is left once the text it shares with the old fragment at its start and at its end is set aside. The shared text is the page's own, byte for byte; it is cut only between tags, never inside a tag, a comment or a shortcode's brackets, so a change inside one is part of what is new.
 */
function hyperranked_connect_new_part( $from, $to ) {
	$max = min( strlen( $from ), strlen( $to ) );
	$p   = 0;
	while ( $p < $max && $from[ $p ] === $to[ $p ] ) {
		++$p;
	}
	$s = 0;
	while ( $s < $max - $p && $from[ strlen( $from ) - 1 - $s ] === $to[ strlen( $to ) - 1 - $s ] ) {
		++$s;
	}
	$head  = substr( $to, 0, $p );
	$open  = max( hyperranked_connect_last_at( $head, '<' ), hyperranked_connect_last_at( $head, '[' ) );
	$close = max( hyperranked_connect_last_at( $head, '>' ), hyperranked_connect_last_at( $head, ']' ) );
	if ( $open > $close ) {
		$p = $open;
	}
	$tail  = substr( $to, strlen( $to ) - $s );
	$opens = array_filter( array( hyperranked_connect_first_at( $tail, '<' ), hyperranked_connect_first_at( $tail, '[' ) ), 'hyperranked_connect_found' );
	$shuts = array_filter( array( hyperranked_connect_first_at( $tail, '>' ), hyperranked_connect_first_at( $tail, ']' ) ), 'hyperranked_connect_found' );
	if ( $shuts && ( ! $opens || min( $shuts ) < min( $opens ) ) ) {
		$s = strlen( $tail ) - min( $shuts ) - 1;
	}
	return (string) substr( $to, $p, strlen( $to ) - $p - $s );
}

function hyperranked_connect_found( $at ) {
	return $at >= 0;
}

/** Plain text, for a title: no markup and no shortcode. */
function hyperranked_connect_plain( $text ) {
	return false === strpos( (string) $text, '<' ) && ! hyperranked_connect_shortcode_like( (string) $text );
}

/** Whether a text holds anything WordPress or a plugin might read as a shortcode, registered on this site or not: "[" then a name. Hyperranked's side holds the same rule. */
function hyperranked_connect_shortcode_like( $text ) {
	return 1 === preg_match( '/\[\/?[A-Za-z][\w-]*(?=[\s\]\/])/', (string) $text );
}

/**
 * Applies fragments to a text: each "from" stands in it exactly once, no two overlap, and what each "to" adds is prose. Returns array( new text, the replaced spans as array( start, length, to ), refusal ).
 */
function hyperranked_connect_apply_edits( $text, $edits ) {
	$spans = array();
	foreach ( $edits as $edit ) {
		if ( ! hyperranked_connect_prose( hyperranked_connect_new_part( $edit['from'], $edit['to'] ) ) ) {
			return array( null, null, 'not_prose' );
		}
		$count = substr_count( $text, $edit['from'] );
		if ( 1 !== $count ) {
			return array( null, null, 0 === $count ? 'fragment_missing' : 'fragment_twice' );
		}
		$spans[] = array( strpos( $text, $edit['from'] ), strlen( $edit['from'] ), $edit['to'] );
	}
	usort(
		$spans,
		function ( $a, $b ) {
			return $a[0] - $b[0];
		}
	);
	$out = '';
	$at  = 0;
	foreach ( $spans as $span ) {
		if ( $span[0] < $at ) {
			return array( null, null, 'overlap' );
		}
		$out .= substr( $text, $at, $span[0] - $at ) . $span[2];
		$at   = $span[0] + $span[1];
	}
	return array( $out . substr( $text, $at ), $spans, '' );
}

/** Whether every byte of the new text outside the replaced spans is the old text's, in order: the proof that nothing else of the page changes. */
function hyperranked_connect_outside_same( $old, $new, $spans ) {
	$o = 0;
	$n = 0;
	foreach ( $spans as $span ) {
		$keep = $span[0] - $o;
		if ( substr( $old, $o, $keep ) !== substr( $new, $n, $keep ) || substr( $new, $n + $keep, strlen( $span[2] ) ) !== $span[2] ) {
			return false;
		}
		$o  = $span[0] + $span[1];
		$n += $keep + strlen( $span[2] );
	}
	return substr( $old, $o ) === substr( $new, $n );
}

/** The texts of an Elementor layout that are words: each text widget's text and each heading widget's title, that a dynamic tag does not fill. By reference, so a change lands in the layout. */
function hyperranked_connect_elementor_texts( &$nodes, &$out ) {
	if ( ! is_array( $nodes ) ) {
		return;
	}
	foreach ( $nodes as &$node ) {
		if ( ! is_array( $node ) ) {
			continue;
		}
		if ( isset( $node['elType'], $node['widgetType'], $node['settings'] ) && 'widget' === $node['elType'] && is_array( $node['settings'] ) ) {
			$dynamic = isset( $node['settings']['__dynamic__'] ) && is_array( $node['settings']['__dynamic__'] ) ? $node['settings']['__dynamic__'] : array();
			$field   = 'text-editor' === $node['widgetType'] ? 'editor' : ( 'heading' === $node['widgetType'] ? 'title' : '' );
			if ( '' !== $field && isset( $node['settings'][ $field ] ) && is_string( $node['settings'][ $field ] ) && ! isset( $dynamic[ $field ] ) ) {
				$out[] = &$node['settings'][ $field ];
			}
		}
		if ( isset( $node['elements'] ) ) {
			hyperranked_connect_elementor_texts( $node['elements'], $out );
		}
	}
}

/** Applies fragments to the words of an Elementor layout: each "from" stands exactly once across all its texts. Returns array( the layout as JSON, refusal ). */
function hyperranked_connect_elementor_edits( $raw, $edits ) {
	$data = json_decode( $raw, true );
	if ( ! is_array( $data ) ) {
		return array( null, 'layout' );
	}
	$texts = array();
	hyperranked_connect_elementor_texts( $data, $texts );
	foreach ( $edits as $edit ) {
		if ( ! hyperranked_connect_prose( hyperranked_connect_new_part( $edit['from'], $edit['to'] ) ) ) {
			return array( null, 'not_prose' );
		}
		$count = 0;
		$where = -1;
		foreach ( $texts as $i => $text ) {
			$here = substr_count( $text, $edit['from'] );
			if ( $here ) {
				$where = $i;
			}
			$count += $here;
		}
		if ( 1 !== $count ) {
			return array( null, 0 === $count ? 'fragment_missing' : 'fragment_twice' );
		}
		$texts[ $where ] = str_replace( $edit['from'], $edit['to'], $texts[ $where ] );
	}
	return array( (string) wp_json_encode( $data ), '' );
}

/**
 * Saves a post's title and content. WordPress's HTML filter is on, as for a user who may not post unfiltered HTML, wherever it changes nothing of what is saved. Where it would change the owner's own markup that is already on the page ($owner_bytes true: every byte but the replaced fragments, checked by the caller, or the page exactly as it was before one of our changes), that one save is made without it. Returns array( on|off, refusal ).
 */
function hyperranked_connect_save_text( $post, $title, $content, $owner_bytes ) {
	$fields = array( 'ID' => $post->ID );
	$filter = 'on';
	if ( $title !== $post->post_title ) {
		$fields['post_title'] = $title;
		if ( wp_unslash( wp_filter_kses( wp_slash( $title ) ) ) !== $title ) {
			$filter = 'off';
		}
	}
	if ( $content !== $post->post_content ) {
		$fields['post_content'] = $content;
		if ( wp_unslash( wp_filter_post_kses( wp_slash( $content ) ) ) !== $content ) {
			$filter = 'off';
		}
	}
	if ( 1 === count( $fields ) ) {
		// Nothing of the post itself changed (an Elementor layout only): no save, so no filter either way.
		return array( 'none', '' );
	}
	if ( 'off' === $filter && ! $owner_bytes ) {
		return array( 'off', 'filter' );
	}
	if ( 'off' === $filter ) {
		kses_remove_filters();
	}
	$saved = wp_update_post( wp_slash( $fields ), true );
	kses_init_filters();
	if ( is_wp_error( $saved ) ) {
		return array( $filter, 'not_saved' );
	}
	return array( $filter, '' );
}

function hyperranked_connect_op_text_replace( $args ) {
	$post = hyperranked_connect_post( $args['id'] );
	if ( ! $post ) {
		return array( 0, null, 'not_found' );
	}
	if ( 'trash' === $post->post_status ) {
		return array( 0, null, 'trashed' );
	}
	if ( ! isset( $args['edits'] ) && ! isset( $args['title'] ) && ! isset( $args['elementor'] ) ) {
		return array( 0, null, 'missing' );
	}
	if ( hyperranked_connect_state( $post ) !== $args['expect'] ) {
		return array( 0, null, 'stale' );
	}
	$title   = $post->post_title;
	$content = $post->post_content;
	$spans   = array();
	if ( isset( $args['title'] ) ) {
		if ( $args['title']['from'] !== $post->post_title ) {
			return array( 0, null, 'fragment_missing' );
		}
		if ( ! hyperranked_connect_plain( $args['title']['to'] ) || '' === trim( $args['title']['to'] ) ) {
			return array( 0, null, 'not_prose' );
		}
		$title = $args['title']['to'];
	}
	if ( isset( $args['edits'] ) ) {
		list( $content, $spans, $why ) = hyperranked_connect_apply_edits( $post->post_content, $args['edits'] );
		if ( '' !== $why ) {
			return array( 0, null, $why );
		}
		// The proof the page's other bytes are the owner's, as they stand.
		if ( ! hyperranked_connect_outside_same( $post->post_content, $content, $spans ) ) {
			return array( 0, null, 'outside' );
		}
	}
	$elementor_before = hyperranked_connect_elementor_raw( $post->ID );
	$elementor_after  = null;
	if ( isset( $args['elementor'] ) ) {
		if ( '' === $elementor_before ) {
			return array( 0, null, 'layout' );
		}
		list( $elementor_after, $why ) = hyperranked_connect_elementor_edits( $elementor_before, $args['elementor'] );
		if ( '' !== $why ) {
			return array( 0, null, $why );
		}
	}
	$before   = array( 'title' => $post->post_title, 'content' => $post->post_content, 'elementor' => $elementor_before );
	$revision = ( $title !== $post->post_title || $content !== $post->post_content ) ? wp_save_post_revision( $post->ID ) : null;
	list( $filter, $why ) = hyperranked_connect_save_text( $post, $title, $content, true );
	if ( '' !== $why ) {
		return array( 0, null, $why );
	}
	if ( null !== $elementor_after ) {
		update_post_meta( $post->ID, '_elementor_data', wp_slash( $elementor_after ) );
		hyperranked_connect_touched( $post->ID );
	}
	clean_post_cache( $post->ID );
	$now = get_post( $post->ID );
	// Kept as sent, or nothing stays changed: another plugin's filter may change what is saved.
	if ( $now->post_title !== $title || $now->post_content !== $content ) {
		hyperranked_connect_put_back( $now, $before );
		return array( 0, null, 'not_kept' );
	}
	$change  = substr( bin2hex( wp_generate_password( 16, false, false ) ), 0, 16 );
	$changes = get_post_meta( $post->ID, '_hyperranked_connect_changes', true );
	$changes = is_array( $changes ) ? array_slice( $changes, -2 ) : array();
	$changes[] = array( 'id' => $change, 'at' => time(), 'before' => $before, 'after' => hyperranked_connect_state( $now ) );
	update_post_meta( $post->ID, '_hyperranked_connect_changes', wp_slash( $changes ) );
	return array( 200, array( 'change' => $change, 'filter' => $filter, 'revision' => is_numeric( $revision ) ? (int) $revision : null, 'post' => hyperranked_connect_post_data( $now ) ), '' );
}

/** Puts a post back exactly as it was before one of our changes: its title, content and Elementor's layout. Answers whether WordPress's filter was on or off for the save ('none' when no field of the post was saved). */
function hyperranked_connect_put_back( $post, $before ) {
	list( $filter ) = hyperranked_connect_save_text( $post, $before['title'], $before['content'], true );
	if ( '' !== $before['elementor'] && hyperranked_connect_elementor_raw( $post->ID ) !== $before['elementor'] ) {
		update_post_meta( $post->ID, '_elementor_data', wp_slash( $before['elementor'] ) );
		hyperranked_connect_touched( $post->ID );
	}
	clean_post_cache( $post->ID );
	return $filter;
}

function hyperranked_connect_op_text_undo( $args ) {
	$post = hyperranked_connect_post( $args['id'] );
	if ( ! $post ) {
		return array( 0, null, 'not_found' );
	}
	$changes = get_post_meta( $post->ID, '_hyperranked_connect_changes', true );
	$last    = is_array( $changes ) && $changes ? end( $changes ) : null;
	if ( ! is_array( $last ) || ! isset( $last['id'] ) || $last['id'] !== $args['change'] ) {
		return array( 0, null, 'no_change' );
	}
	if ( $last['after'] !== hyperranked_connect_state( $post ) ) {
		return array( 0, null, 'stale' );
	}
	wp_save_post_revision( $post->ID );
	$filter = hyperranked_connect_put_back( $post, $last['before'] );
	$now = get_post( $post->ID );
	if ( $now->post_title !== $last['before']['title'] || $now->post_content !== $last['before']['content'] ) {
		return array( 0, null, 'not_kept' );
	}
	array_pop( $changes );
	if ( $changes ) {
		update_post_meta( $post->ID, '_hyperranked_connect_changes', wp_slash( $changes ) );
	} else {
		delete_post_meta( $post->ID, '_hyperranked_connect_changes' );
	}
	return array( 200, array( 'filter' => $filter, 'post' => hyperranked_connect_post_data( $now ) ), '' );
}

/** Notes a page whose Elementor layout Hyperranked changed, and drops Elementor's saved copy of it. */
function hyperranked_connect_touched( $post_id ) {
	$touched             = get_transient( 'hyperranked_connect_touched' );
	$touched             = is_array( $touched ) ? $touched : array();
	$touched[ $post_id ] = time();
	set_transient( 'hyperranked_connect_touched', $touched, 900 );
	hyperranked_connect_layout_changed( $post_id );
}

function hyperranked_connect_op_elementor_cache() {
	$touched = get_transient( 'hyperranked_connect_touched' );
	foreach ( is_array( $touched ) ? array_keys( $touched ) : array() as $post_id ) {
		hyperranked_connect_layout_changed( (int) $post_id );
	}
	delete_transient( 'hyperranked_connect_touched' );
	return array( 200, null, '' );
}

function hyperranked_connect_op_post_trash( $args ) {
	$post = hyperranked_connect_post( $args['id'] );
	if ( ! $post ) {
		return array( 0, null, 'not_found' );
	}
	if ( 'trash' === $post->post_status ) {
		return array( 200, array( 'id' => (int) $post->ID, 'status' => 'trash', 'link' => (string) get_permalink( $post ) ), '' );
	}
	if ( in_array( (int) $post->ID, hyperranked_connect_protected_ids(), true ) ) {
		return array( 0, null, 'protected' );
	}
	// Without a trash WordPress would delete the post for good, which this plugin never does.
	if ( defined( 'EMPTY_TRASH_DAYS' ) && ! EMPTY_TRASH_DAYS ) {
		return array( 0, null, 'no_trash' );
	}
	update_post_meta( $post->ID, '_hyperranked_connect_trashed', $post->post_status );
	if ( ! wp_trash_post( $post->ID ) ) {
		delete_post_meta( $post->ID, '_hyperranked_connect_trashed' );
		return array( 500, array( 'code' => 'hyperranked_trash', 'message' => 'WordPress did not move the post to its trash.' ), '' );
	}
	$now = get_post( $post->ID );
	return array( 200, array( 'id' => (int) $now->ID, 'status' => $now->post_status, 'link' => (string) get_permalink( $now ) ), '' );
}

function hyperranked_connect_op_post_untrash( $args ) {
	$post = get_post( $args['id'] );
	if ( ! $post || 'trash' !== $post->post_status || '' === (string) get_post_meta( $post->ID, '_hyperranked_connect_trashed', true ) ) {
		return array( 0, null, 'not_ours' );
	}
	// Back with the status it had, as before WordPress 5.6.
	add_filter( 'wp_untrash_post_status', 'wp_untrash_post_set_previous_status', 10, 3 );
	$done = wp_untrash_post( $post->ID );
	remove_filter( 'wp_untrash_post_status', 'wp_untrash_post_set_previous_status', 10 );
	if ( ! $done ) {
		return array( 500, array( 'code' => 'hyperranked_trash', 'message' => 'WordPress did not take the post out of its trash.' ), '' );
	}
	delete_post_meta( $post->ID, '_hyperranked_connect_trashed' );
	$now = get_post( $post->ID );
	return array( 200, array( 'id' => (int) $now->ID, 'status' => $now->post_status, 'link' => (string) get_permalink( $now ) ), '' );
}

/** Whether a path of the site is the address of a page no redirect leads away from (hyperranked_connect_protected_ids). */
function hyperranked_connect_protected_path( $path ) {
	$path = hyperranked_connect_path( $path );
	foreach ( hyperranked_connect_protected_ids() as $post_id ) {
		$link = get_permalink( $post_id );
		if ( $link && hyperranked_connect_path( (string) wp_parse_url( $link, PHP_URL_PATH ) ) === $path ) {
			return true;
		}
	}
	return false;
}

function hyperranked_connect_op_redirect_set( $args ) {
	$map     = hyperranked_connect_redirects();
	$problem = hyperranked_connect_redirect_problem( $args['from'], $args['to'], $map );
	if ( '' !== $problem ) {
		return array( 400, array( 'code' => 'hyperranked_redirect_invalid', 'message' => $problem ), '' );
	}
	if ( hyperranked_connect_protected_path( $args['from'] ) ) {
		return array( 0, null, 'protected' );
	}
	$path         = hyperranked_connect_path( $args['from'] );
	$before       = isset( $map[ $path ] ) ? $map[ $path ] : null;
	$map[ $path ] = $args['to'];
	hyperranked_connect_save_redirects( $map );
	return array( 200, array( 'from' => $path, 'before' => $before, 'after' => $args['to'] ), '' );
}

function hyperranked_connect_op_redirect_remove( $args ) {
	$map    = hyperranked_connect_redirects();
	$path   = hyperranked_connect_path( $args['from'] );
	$before = isset( $map[ $path ] ) ? $map[ $path ] : null;
	if ( null !== $before ) {
		unset( $map[ $path ] );
		hyperranked_connect_save_redirects( $map );
	}
	return array( 200, array( 'from' => $path, 'before' => $before, 'after' => null ), '' );
}

/** An address of this site as the address to ask: its scheme, host (with or without "www.") and port are the home address's, and only its path is kept. '' for any other address. */
function hyperranked_connect_own_address( $url ) {
	$url = esc_url_raw( (string) $url, array( 'http', 'https' ) );
	if ( '' === $url || ! hyperranked_connect_is_own( $url ) ) {
		return '';
	}
	$parts = wp_parse_url( $url );
	$path  = isset( $parts['path'] ) && '' !== $parts['path'] ? $parts['path'] : '/';
	return strtolower( $parts['scheme'] ) . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '' ) . ( '/' === $path[0] ? $path : '/' . $path );
}

/**
 * Asks for an address of this site, and for nothing else. No redirect is followed by WordPress itself: up to three are followed here, each only when it leads to an address of this site.
 * Returns the response and, when a redirect was not followed (it leads elsewhere, or it is the fourth), where it led; or the error WordPress reported.
 */
function hyperranked_connect_fetch_own( $url, $args ) {
	$args['redirection'] = 0;
	for ( $hop = 0; ; $hop++ ) {
		$response = wp_safe_remote_get( $url, $args );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$to   = wp_remote_retrieve_header( $response, 'location' );
		$to   = is_array( $to ) ? (string) reset( $to ) : (string) $to;
		if ( $code < 300 || $code >= 400 || '' === $to ) {
			return array( 'response' => $response, 'redirect' => '' );
		}
		$next = hyperranked_connect_own_address( WP_Http::make_absolute_url( $to, $url ) );
		if ( '' === $next || $hop >= 3 ) {
			return array( 'response' => $response, 'redirect' => esc_url_raw( $to ) );
		}
		$url = $next;
	}
}

/** One page of this site as a visitor gets it, by a request the site makes to itself. */
function hyperranked_connect_served( $args ) {
	$url = hyperranked_connect_own_address( $args['url'] );
	if ( '' === $url ) {
		return array( 0, null, 'address' );
	}
	$got = hyperranked_connect_fetch_own(
		$url,
		array(
			'timeout'             => 10,
			'limit_response_size' => 3 * 1024 * 1024,
			'headers'             => array( 'accept' => 'text/html', 'cache-control' => 'no-cache' ),
		)
	);
	if ( is_wp_error( $got ) ) {
		return array( 200, array( 'status' => 0, 'html' => '', 'error' => $got->get_error_message() ), '' );
	}
	$response = $got['response'];
	if ( '' !== $got['redirect'] ) {
		// A redirect to another site, or a fourth redirect: not followed, and said.
		return array( 200, array( 'status' => (int) wp_remote_retrieve_response_code( $response ), 'html' => '', 'redirect' => $got['redirect'] ), '' );
	}
	return array( 200, array( 'status' => (int) wp_remote_retrieve_response_code( $response ), 'html' => (string) wp_remote_retrieve_body( $response ), 'contentType' => (string) wp_remote_retrieve_header( $response, 'content-type' ) ), '' );
}

/** One image at this site's own address added to the media library, under the name Hyperranked gives it, and marked as Hyperranked's. */
function hyperranked_connect_op_media_add( $args ) {
	$url = hyperranked_connect_own_address( $args['url'] );
	if ( '' === $url ) {
		return array( 0, null, 'address' );
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$tmp = wp_tempnam( $args['name'] );
	if ( ! $tmp ) {
		return array( 500, array( 'code' => 'hyperranked_image', 'message' => 'No temporary file could be made.' ), '' );
	}
	$got = hyperranked_connect_fetch_own(
		$url,
		array(
			'timeout'             => 15,
			'stream'              => true,
			'filename'            => $tmp,
			'limit_response_size' => 8 * 1024 * 1024 + 1,
		)
	);
	if ( is_wp_error( $got ) || '' !== $got['redirect'] || 200 !== (int) wp_remote_retrieve_response_code( $got['response'] ) ) {
		wp_delete_file( $tmp );
		return array( 502, array( 'code' => 'hyperranked_image', 'message' => is_wp_error( $got ) ? $got->get_error_message() : 'The image could not be read from this site.' ), '' );
	}
	$types = array( 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp' );
	$mime  = wp_get_image_mime( $tmp );
	if ( ! $mime || ! isset( $types[ $mime ] ) || filesize( $tmp ) > 8 * 1024 * 1024 ) {
		wp_delete_file( $tmp );
		return array( 0, null, 'not_image' );
	}
	$id = media_handle_sideload( array( 'name' => $args['name'] . '.' . $types[ $mime ], 'tmp_name' => $tmp ), 0 );
	if ( is_wp_error( $id ) ) {
		wp_delete_file( $tmp );
		return array( 500, array( 'code' => 'hyperranked_image', 'message' => $id->get_error_message() ), '' );
	}
	update_post_meta( $id, '_hyperranked_connect_media', '1' );
	if ( isset( $args['alt'] ) ) {
		update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( $args['alt'] ) );
	}
	return array( 201, hyperranked_connect_media_data( $id ), '' );
}

function hyperranked_connect_media_data( $id ) {
	$sizes = array();
	$meta  = wp_get_attachment_metadata( $id );
	foreach ( is_array( $meta ) && isset( $meta['sizes'] ) && is_array( $meta['sizes'] ) ? array_keys( $meta['sizes'] ) : array() as $size ) {
		$src = wp_get_attachment_image_src( $id, $size );
		if ( $src ) {
			$sizes[ $size ] = array( 'source_url' => (string) $src[0] );
		}
	}
	return array( 'id' => (int) $id, 'slug' => (string) get_post_field( 'post_name', $id ), 'source_url' => (string) wp_get_attachment_url( $id ), 'alt_text' => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ), 'media_details' => array( 'sizes' => (object) $sizes ) );
}

function hyperranked_connect_op_media_alt( $args ) {
	if ( ! wp_attachment_is_image( $args['id'] ) || '1' !== (string) get_post_meta( $args['id'], '_hyperranked_connect_media', true ) ) {
		return array( 0, null, 'not_ours' );
	}
	update_post_meta( $args['id'], '_wp_attachment_image_alt', sanitize_text_field( $args['alt'] ) );
	return array( 200, hyperranked_connect_media_data( $args['id'] ), '' );
}

function hyperranked_connect_op_media_list( $args ) {
	$out = array();
	foreach ( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => 'image', 's' => $args['search'], 'numberposts' => 20 ) ) as $item ) {
		$out[] = hyperranked_connect_media_data( $item->ID );
	}
	return array( 200, $out, '' );
}

/**
 * The posts an earlier version of this plugin, or the connection by application password, created for Hyperranked carry its mark in their content only. Once, at the first check-in of 2.0.0, each such post gets the mark as post meta too, so Hyperranked can keep updating its own drafts.
 */
function hyperranked_connect_mark_own_posts() {
	if ( '2' === get_option( 'hyperranked_connect_marks' ) ) {
		return;
	}
	foreach ( get_posts( array( 'post_type' => array( 'post', 'page' ), 'post_status' => array( 'publish', 'draft', 'pending', 'future', 'private' ), 's' => 'hyperranked-publication-', 'numberposts' => 500 ) ) as $post ) {
		if ( '' === hyperranked_connect_ours( $post->ID ) && preg_match( '/<!-- hyperranked-publication-([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}) -->/', $post->post_content, $m ) ) {
			update_post_meta( $post->ID, '_hyperranked_connect_publication', $m[1] );
		}
	}
	update_option( 'hyperranked_connect_marks', '2', false );
}

/** One tag of a text, read from its "<" the way a browser reads a tag: its name, its attributes with their values, and where it ends. */
function hyperranked_connect_tag_at( $text, $at ) {
	$len   = strlen( $text );
	$space = "\t\n\f\r ";
	$i     = $at + 1;
	$n     = strcspn( $text, $space . '/>', $i );
	$name  = strtolower( substr( $text, $i, $n ) );
	$i    += $n;
	$attrs = array();
	while ( $i < $len ) {
		$i += strspn( $text, $space . '/', $i );
		if ( $i >= $len || '>' === $text[ $i ] ) {
			break;
		}
		// A name runs to a space, "/", ">" or "="; a "=" in first place is part of the name.
		$n    = 1 + strcspn( $text, $space . '/>=', $i + 1 );
		$attr = strtolower( substr( $text, $i, $n ) );
		$i   += $n;
		$i   += strspn( $text, $space, $i );
		$value = '';
		if ( $i < $len && '=' === $text[ $i ] ) {
			++$i;
			$i += strspn( $text, $space, $i );
			if ( $i < $len && ( '"' === $text[ $i ] || "'" === $text[ $i ] ) ) {
				$end   = strpos( $text, $text[ $i ], $i + 1 );
				$end   = false === $end ? $len : $end;
				$value = substr( $text, $i + 1, $end - $i - 1 );
				$i     = $end + 1;
			} else {
				$n     = strcspn( $text, $space . '>', $i );
				$value = substr( $text, $i, $n );
				$i    += $n;
			}
		}
		$attrs[] = array( $attr, $value );
	}
	return array( $name, $attrs, min( $len, $i + 1 ) );
}

/** Whether an attribute's value is an address that runs code or carries a document of its own: javascript:, vbscript: or data:, read as a browser reads it (character references decoded, tabs and line breaks dropped). */
function hyperranked_connect_code_address( $value ) {
	$value = preg_replace_callback(
		'/&#(x[0-9a-f]+|[0-9]+);?/i',
		function ( $m ) {
			return html_entity_decode( '&#' . $m[1] . ';', ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		},
		(string) $value
	);
	$value = html_entity_decode( (string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$value = strtolower( ltrim( str_replace( array( "\t", "\n", "\r" ), '', $value ), "\x00..\x20" ) );
	return 1 === preg_match( '/^(javascript|vbscript|data):/', $value );
}

// The structured data of a post Hyperranked created, stored as data and printed here; never markup it was sent.
add_action(
	'wp_head',
	function () {
		if ( ! is_singular() ) {
			return;
		}
		$post_id = get_queried_object_id();
		if ( '' === hyperranked_connect_ours( $post_id ) ) {
			return;
		}
		$data = json_decode( (string) get_post_meta( $post_id, '_hyperranked_connect_jsonld', true ), true );
		if ( ! hyperranked_connect_is_list( $data ) ) {
			return;
		}
		foreach ( $data as $one ) {
			if ( hyperranked_connect_jsonld_ok( $one ) ) {
				// wp_json_encode with every "<", ">" and "&" escaped: the data cannot end the script element.
				echo '<script type="application/ld+json">' . wp_json_encode( $one, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ) . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON for a script of type application/ld+json, encoded with its tags escaped.
			}
		}
	},
	5
);

// The video of a post Hyperranked created: YouTube's privacy-enhanced player, built here from the post's 11-character video id, where the post's text marks its place.
add_filter(
	'the_content',
	function ( $content ) {
		if ( false === strpos( (string) $content, '<!-- hyperranked-video -->' ) ) {
			return $content;
		}
		$post_id = get_the_ID();
		$video   = $post_id ? (string) get_post_meta( $post_id, '_hyperranked_connect_video', true ) : '';
		if ( ! $post_id || '' === hyperranked_connect_ours( $post_id ) || ! preg_match( '/^[A-Za-z0-9_-]{11}$/', $video ) ) {
			return str_replace( '<!-- hyperranked-video -->', '', $content );
		}
		$frame = '<iframe src="' . esc_url( 'https://www.youtube-nocookie.com/embed/' . $video ) . '" title="' . esc_attr__( 'Video', 'hyperranked-connect' ) . '" loading="lazy" width="560" height="315" allow="encrypted-media; picture-in-picture; fullscreen" referrerpolicy="strict-origin-when-cross-origin"></iframe>';
		return str_replace( '<!-- hyperranked-video -->', $frame, $content );
	},
	20
);

/** Ends the connection: Hyperranked is told (so it stops handing out work), then the key, the secret and the timer are removed. */
function hyperranked_connect_disconnect() {
	$relay = hyperranked_connect_relay();
	if ( $relay ) {
		hyperranked_connect_call( $relay, array( 'why' => 'disconnect', 'bye' => true, 'wait' => 0, 'results' => array() ), 10 );
	}
	delete_option( 'hyperranked_connect_relay' );
	delete_option( 'hyperranked_connect_relay_state' );
	delete_option( 'hyperranked_connect_relay_seen' );
	delete_transient( 'hyperranked_connect_unsent' );
	wp_clear_scheduled_hook( 'hyperranked_connect_tick' );
	wp_clear_scheduled_hook( 'hyperranked_connect_now' );
}

/** Deleting the plugin removes the connection (its key and secret) and the owner's boxes. The redirects stay, as before. */
function hyperranked_connect_uninstall() {
	delete_option( 'hyperranked_connect_relay' );
	delete_option( 'hyperranked_connect_relay_state' );
	delete_option( 'hyperranked_connect_relay_seen' );
	wp_clear_scheduled_hook( 'hyperranked_connect_tick' );
	wp_clear_scheduled_hook( 'hyperranked_connect_now' );
}
/** Deleting the plugin: the connection, and the owner's boxes and the one-time marking of old posts with it (a disconnect keeps the boxes: they are the owner's choice). */
function hyperranked_connect_delete() {
	hyperranked_connect_uninstall();
	delete_option( 'hyperranked_connect_allow' );
	delete_option( 'hyperranked_connect_marks' );
}
register_uninstall_hook( __FILE__, 'hyperranked_connect_delete' );
register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( 'hyperranked_connect_tick' );
		wp_clear_scheduled_hook( 'hyperranked_connect_now' );
	}
);

// The timer.
add_filter(
	'cron_schedules',
	function ( $schedules ) {
		$schedules['hyperranked_connect_5min'] = array( 'interval' => 300, 'display' => __( 'Every five minutes (Hyperranked Connect)', 'hyperranked-connect' ) );
		return $schedules;
	}
);
add_action( 'init', 'hyperranked_connect_schedule' );
add_action(
	'hyperranked_connect_tick',
	function () {
		hyperranked_connect_checkin( 'timer' );
	}
);
add_action(
	'hyperranked_connect_now',
	function () {
		hyperranked_connect_checkin( 'settings' );
	}
);

// "Check in now": a signed request that says only that, open to visitors because it is the browser of whoever uses Hyperranked that sends it. It carries no instruction and shows nothing; all it starts is this site's own call to Hyperranked, at most 120 times in five minutes. A request whose signature, time or one-time value does not hold is not answered differently from any other page load. From a browser signed in to this WordPress, the check-in is handed to WordPress's timer instead: nothing runs while a user is set.
add_action(
	'wp_loaded',
	function () {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- not a form: the value is checked by its signature below.
		if ( ! isset( $_GET['hyperranked_checkin'] ) ) {
			return;
		}
		$relay = hyperranked_connect_relay();
		if ( ! $relay ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- as above.
		$parts = explode( '.', sanitize_text_field( wp_unslash( $_GET['hyperranked_checkin'] ) ) );
		if ( 3 !== count( $parts ) || ! ctype_digit( $parts[0] ) || ! preg_match( '/^[A-Za-z0-9]{16,64}$/', $parts[1] ) ) {
			return;
		}
		if ( abs( time() - (int) $parts[0] ) > 300 || ! hash_equals( hyperranked_connect_sign( $relay['secret'], array( 'poke', $parts[0], $parts[1] ) ), $parts[2] ) ) {
			return;
		}
		$pokes = get_transient( 'hyperranked_connect_pokes' );
		$pokes = is_array( $pokes ) ? $pokes : array();
		if ( isset( $pokes[ $parts[1] ] ) ) {
			return;
		}
		foreach ( $pokes as $was => $at ) {
			if ( (int) $at + 900 < time() ) {
				unset( $pokes[ $was ] );
			}
		}
		$pokes[ $parts[1] ] = time();
		set_transient( 'hyperranked_connect_pokes', $pokes, 900 );
		// Its own brake, beside the one on check-ins: 120 check-ins started this way in five minutes. A request while a check-in runs starts none and is not counted, so a dashboard that asks every few seconds during a long change never silences the site.
		if ( get_transient( 'hyperranked_connect_busy' ) || ! hyperranked_connect_under_limit( 'pokes', 120 ) ) {
			return;
		}
		if ( is_user_logged_in() ) {
			hyperranked_connect_checkin_soon();
			nocache_headers();
			status_header( 204 );
			exit;
		}
		// Answered at once, then the check-in runs.
		ignore_user_abort( true );
		nocache_headers();
		status_header( 204 );
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request();
		} elseif ( function_exists( 'litespeed_finish_request' ) ) {
			litespeed_finish_request();
		}
		hyperranked_connect_checkin( 'poke' );
		exit;
	}
);

// An Administrator's own connection (the application password they approved for Hyperranked) may hand the plugin its code, so the site is connected without a visit to the settings page. For an Administrator only, like that page.
add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'hyperranked/v1',
			'/relay',
			array(
				'methods'             => 'POST',
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
				'args'                => array(
					'code' => array( 'type' => 'string', 'required' => true ),
				),
				'callback'            => function ( $request ) {
					$done = hyperranked_connect_pair( (string) $request->get_param( 'code' ), get_current_user_id() );
					if ( is_wp_error( $done ) ) {
						return new WP_Error( $done->get_error_code(), $done->get_error_message(), array( 'status' => 400 ) );
					}
					return hyperranked_connect_relay_status();
				},
			)
		);
	}
);

// The settings page: Settings, Hyperranked. For an Administrator.
add_action(
	'admin_menu',
	function () {
		add_options_page( 'Hyperranked Connect', 'Hyperranked', 'manage_options', 'hyperranked-connect', 'hyperranked_connect_settings_page' );
	}
);

/**
 * "Open in WordPress" from Hyperranked's dashboard, for a change the plugin does not make (a page's main heading): the signed-in user is taken to that page's editor in this WordPress, when they may edit it; else to the list of pages. Only a link the site's own user follows in their browser; it changes nothing, and it leads nowhere but this site's own admin screens.
 */
add_action(
	'admin_post_hyperranked_connect_edit',
	function () {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a link that only opens an editor screen, which checks its own rights; nothing is changed.
		$url = isset( $_GET['url'] ) ? esc_url_raw( wp_unslash( $_GET['url'] ), array( 'http', 'https' ) ) : '';
		$id  = '' !== $url ? url_to_postid( $url ) : 0;
		$to  = $id && current_user_can( 'edit_post', $id ) ? get_edit_post_link( $id, 'raw' ) : '';
		wp_safe_redirect( $to ? $to : admin_url( 'edit.php?post_type=page' ) );
		exit;
	}
);

/** Where to go back to after connecting: an address of Hyperranked itself, or ''. Never anywhere else. */
function hyperranked_connect_back( $url ) {
	$url = esc_url_raw( (string) $url, array( 'http', 'https' ) );
	return 0 === strpos( $url, HYPERRANKED_CONNECT_SERVICE . '/' ) ? $url : '';
}

function hyperranked_connect_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$relay = hyperranked_connect_relay();
	$state = get_option( 'hyperranked_connect_relay_state', array() );
	$note  = get_transient( 'hyperranked_connect_note_' . get_current_user_id() );
	delete_transient( 'hyperranked_connect_note_' . get_current_user_id() );
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only fills the field; connecting is the form's own checked POST.
	$code = isset( $_GET['hyperranked_code'] ) ? (string) preg_replace( '/[^A-Za-z0-9-]/', '', sanitize_text_field( wp_unslash( $_GET['hyperranked_code'] ) ) ) : '';
	echo '<div class="wrap"><h1>' . esc_html__( 'Hyperranked Connect', 'hyperranked-connect' ) . '</h1>';
	if ( is_string( $note ) && '' !== $note ) {
		echo '<div class="notice notice-info"><p>' . esc_html( $note ) . '</p></div>';
	}
	echo '<p>' . esc_html__( 'This plugin connects your site to Hyperranked. Once connected, your site calls Hyperranked over HTTPS to ask for the changes you approved there, makes them inside WordPress, and reports back. Every change to an existing page keeps a revision.', 'hyperranked-connect' ) . '</p>';
	echo '<p>' . esc_html__( 'Hyperranked can only do the things listed below, each through this plugin\'s own code. It never acts as a WordPress user, and it cannot touch plugins, themes, users or settings, or add scripts, forms or shortcodes to a page.', 'hyperranked-connect' ) . '</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	echo '<input type="hidden" name="action" value="hyperranked_connect" />';
	wp_nonce_field( 'hyperranked_connect' );
	echo '<h2>' . esc_html__( 'What Hyperranked may do on this site', 'hyperranked-connect' ) . '</h2><fieldset>';
	$allowed = hyperranked_connect_allowed();
	foreach ( hyperranked_connect_boxes() as $box => $label ) {
		echo '<p><label><input type="checkbox" name="hyperranked_allow[]" value="' . esc_attr( $box ) . '"' . checked( ! empty( $allowed[ $box ] ), true, false ) . ' /> ' . esc_html( $label ) . '</label></p>';
	}
	echo '</fieldset><p><button type="submit" name="hyperranked_do" value="allow" class="button">' . esc_html__( 'Save', 'hyperranked-connect' ) . '</button></p>';
	if ( $relay ) {
		$author = hyperranked_connect_author();
		echo '<h2>' . esc_html__( 'Connection', 'hyperranked-connect' ) . '</h2><table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row">' . esc_html__( 'Status', 'hyperranked-connect' ) . '</th><td>' . esc_html( '' !== (string) $relay['site'] ? sprintf( /* translators: %s: the site's name in Hyperranked. */ __( 'Connected to Hyperranked as %s.', 'hyperranked-connect' ), $relay['site'] ) : __( 'Connected to Hyperranked.', 'hyperranked-connect' ) ) . '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Author of new drafts', 'hyperranked-connect' ) . '</th><td>' . esc_html( $author ? $author->user_login : __( 'No one (the user who connected no longer exists)', 'hyperranked-connect' ) ) . '</td></tr>';
		$last = is_array( $state ) && isset( $state['at'] ) ? sprintf( /* translators: %s: how long ago, like "5 mins". */ __( '%s ago', 'hyperranked-connect' ), human_time_diff( (int) $state['at'], time() ) ) : __( 'Not yet', 'hyperranked-connect' );
		if ( is_array( $state ) && isset( $state['state'] ) && 'unreachable' === $state['state'] ) {
			$last .= ' ' . __( '(Hyperranked could not be reached: your host may be blocking outgoing requests)', 'hyperranked-connect' );
		} elseif ( is_array( $state ) && isset( $state['state'] ) && 'refused' === $state['state'] ) {
			$last .= ' ' . __( '(Hyperranked did not accept this connection: connect again with a new code)', 'hyperranked-connect' );
		}
		echo '<tr><th scope="row">' . esc_html__( 'Last check-in', 'hyperranked-connect' ) . '</th><td>' . esc_html( $last ) . '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Version', 'hyperranked-connect' ) . '</th><td>' . esc_html( HYPERRANKED_CONNECT_VERSION ) . '</td></tr>';
		echo '</tbody></table>';
		echo '<p><button type="submit" name="hyperranked_do" value="checkin" class="button' . ( '' === $code ? ' button-primary' : '' ) . '">' . esc_html__( 'Check in now', 'hyperranked-connect' ) . '</button> ';
		echo '<button type="submit" name="hyperranked_do" value="disconnect" class="button">' . esc_html__( 'Disconnect', 'hyperranked-connect' ) . '</button></p>';
	}
	// The form to connect: while nothing is connected, and when a new code came with the address (connecting again replaces the connection there is).
	if ( ! $relay || '' !== $code ) {
		if ( $relay ) {
			echo '<h2>' . esc_html__( 'Connect with a new code', 'hyperranked-connect' ) . '</h2>';
			echo '<p>' . esc_html__( 'This replaces the connection above with the one the new code was made for.', 'hyperranked-connect' ) . '</p>';
		} else {
			echo '<h2>' . esc_html__( 'Connect', 'hyperranked-connect' ) . '</h2>';
			echo '<p>' . esc_html__( 'Not connected yet. In your Hyperranked dashboard, open Connections and press "Connect the plugin": it brings you back here with a code. Or paste a code below.', 'hyperranked-connect' ) . '</p>';
		}
		echo '<p><label for="hyperranked_code">' . esc_html__( 'Connection code', 'hyperranked-connect' ) . '</label><br /><input type="text" class="regular-text code" id="hyperranked_code" name="hyperranked_code" value="' . esc_attr( $code ) . '" autocomplete="off" /></p>';
		echo '<input type="hidden" name="hyperranked_back" value="' . esc_attr( hyperranked_connect_back( isset( $_GET['hyperranked_back'] ) ? sanitize_text_field( wp_unslash( $_GET['hyperranked_back'] ) ) : '' ) ) . '" />'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only carried into the form, and checked again when the form is posted.
		echo '<p><button type="submit" name="hyperranked_do" value="connect" class="button button-primary">' . esc_html__( 'Connect to Hyperranked', 'hyperranked-connect' ) . '</button></p>';
		echo '<p class="description">' . esc_html__( 'Connecting sends the code, this site\'s address, the versions of this plugin, WordPress and PHP, and which of the boxes above are on to Hyperranked (app.hyperranked.com). The boxes are saved with it.', 'hyperranked-connect' ) . '</p>';
	}
	echo '</form></div>';
}

/** Saves the owner's boxes from the settings form. */
function hyperranked_connect_save_allowed() {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the caller checked the form's nonce.
	$sent = isset( $_POST['hyperranked_allow'] ) && is_array( $_POST['hyperranked_allow'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['hyperranked_allow'] ) ) : array();
	$on   = array();
	foreach ( array_keys( hyperranked_connect_boxes() ) as $box ) {
		$on[ $box ] = in_array( $box, $sent, true );
	}
	update_option( 'hyperranked_connect_allow', $on, false );
}

add_action(
	'admin_post_hyperranked_connect',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'hyperranked-connect' ), 403 );
		}
		check_admin_referer( 'hyperranked_connect' );
		$do   = isset( $_POST['hyperranked_do'] ) ? sanitize_key( wp_unslash( $_POST['hyperranked_do'] ) ) : '';
		$note = '';
		if ( 'allow' === $do ) {
			hyperranked_connect_save_allowed();
			if ( hyperranked_connect_relay() ) {
				// Hyperranked learns of it at the next check-in, which is asked for now.
				hyperranked_connect_checkin_soon();
			}
			$note = __( 'Saved. Hyperranked shows what it may do here from its next check-in.', 'hyperranked-connect' );
		} elseif ( 'connect' === $do ) {
			hyperranked_connect_save_allowed();
			$done = hyperranked_connect_pair( isset( $_POST['hyperranked_code'] ) ? sanitize_text_field( wp_unslash( $_POST['hyperranked_code'] ) ) : '', get_current_user_id() );
			if ( is_wp_error( $done ) ) {
				$note = $done->get_error_message();
			} else {
				hyperranked_connect_checkin_soon();
				$note = __( 'Connected. You can go back to your Hyperranked dashboard.', 'hyperranked-connect' );
				// Back to the Hyperranked page the code came from, and nowhere else.
				$back = hyperranked_connect_back( isset( $_POST['hyperranked_back'] ) ? sanitize_text_field( wp_unslash( $_POST['hyperranked_back'] ) ) : '' );
				if ( '' !== $back ) {
					set_transient( 'hyperranked_connect_note_' . get_current_user_id(), $note, 60 );
					add_filter(
						'allowed_redirect_hosts',
						function ( $hosts ) {
							$hosts[] = (string) wp_parse_url( HYPERRANKED_CONNECT_SERVICE, PHP_URL_HOST );
							return $hosts;
						}
					);
					wp_safe_redirect( $back );
					exit;
				}
			}
		} elseif ( 'checkin' === $do ) {
			// Not in this request, which is an Administrator's: handed to WordPress's timer, where no user is signed in.
			hyperranked_connect_checkin_soon();
			$note = hyperranked_connect_relay() ? __( 'Your site will check in with Hyperranked in the next minute.', 'hyperranked-connect' ) : __( 'This site is not connected yet.', 'hyperranked-connect' );
		} elseif ( 'disconnect' === $do ) {
			hyperranked_connect_disconnect();
			$note = __( 'Disconnected. This site no longer calls Hyperranked.', 'hyperranked-connect' );
		}
		set_transient( 'hyperranked_connect_note_' . get_current_user_id(), $note, 60 );
		wp_safe_redirect( admin_url( 'options-general.php?page=hyperranked-connect' ) );
		exit;
	}
);
