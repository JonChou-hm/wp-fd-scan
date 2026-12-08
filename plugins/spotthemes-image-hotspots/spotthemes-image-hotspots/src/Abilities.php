<?php
/**
 * WordPress Abilities (WordPress 6.9+), used by AI assistants through the official MCP Adapter plugin.
 *
 * All free, nothing locked, no outside requests. Every write goes through Data::save() / Data::clean(),
 * the same path the builder uses. On WordPress older than 6.9 nothing here runs.
 * Add-ons may register more abilities in the same category.
 *
 * @package SpotThemes\Hotspots
 */

namespace SpotThemes\Hotspots;

defined( 'ABSPATH' ) || exit;

final class Abilities {

	const CAT   = 'spotthemes-hotspots';
	const NS    = 'spotthemes-hotspots/';
	const BATCH = 500;

	public static function boot() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return; // WordPress older than 6.9.
		}
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register' ) );
	}

	public static function category() {
		if ( function_exists( 'wp_register_ability_category' ) ) {
			wp_register_ability_category(
				self::CAT,
				array(
					'label'       => __( 'Image Hotspots', 'spotthemes-image-hotspots' ),
					'description' => __( 'Read and build hotspot images: pick a picture, add, change and remove dots.', 'spotthemes-image-hotspots' ),
				)
			);
		}
	}

	/** Registers one ability with the shared settings. Public so add-ons can use it. */
	public static function add( $name, array $args, $readonly, $destructive = false, $idempotent = false ) {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		wp_register_ability(
			self::NS . $name,
			array_merge(
				array(
					'category'      => self::CAT,
					'output_schema' => array( 'type' => 'object' ),
					'meta'          => array(
						'public'       => true,
						'show_in_rest' => true,
						'mcp'          => array(
							'public' => true,
							'type'   => 'tool',
						),
						'annotations'  => array(
							'readonly'    => (bool) $readonly,
							'destructive' => (bool) $destructive,
							'idempotent'  => (bool) $idempotent,
						),
					),
				),
				$args
			)
		);
	}

	public static function obj( array $props, array $required = array() ) {
		$s = array(
			'type'                 => 'object',
			'properties'           => $props,
			'additionalProperties' => false,
		);
		if ( $required ) {
			$s['required'] = $required;
		} else {
			$s['default'] = array();
		}
		return $s;
	}

	public static function id_prop() {
		return array(
			'type'        => 'integer',
			'minimum'     => 1,
			'description' => __( 'Hotspot image id (from list).', 'spotthemes-image-hotspots' ),
		);
	}

	public static function pct_prop( $desc ) {
		return array(
			'type'        => 'number',
			'minimum'     => 0,
			'maximum'     => 100,
			'description' => $desc,
		);
	}

	public static function index_prop() {
		return array(
			'type'        => 'integer',
			'minimum'     => 0,
			'description' => __( 'Dot position in the list from get (0 = first).', 'spotthemes-image-hotspots' ),
		);
	}

	private static function spot_props( $with_index ) {
		$p = array(
			'x'     => self::pct_prop( __( 'Percent of the image width from the left (0-100).', 'spotthemes-image-hotspots' ) ),
			'y'     => self::pct_prop( __( 'Percent of the image height from the top (0-100).', 'spotthemes-image-hotspots' ) ),
			'title' => array(
				'type'      => 'string',
				'maxLength' => 200,
			),
			'html'  => array(
				'type'        => 'string',
				'maxLength'   => 5000,
				'description' => __( 'Card text (basic HTML allowed).', 'spotthemes-image-hotspots' ),
			),
			'url'   => array(
				'type'      => 'string',
				'maxLength' => 500,
			),
		);
		if ( $with_index ) {
			$p = array( 'index' => self::index_prop() ) + $p;
		}
		return apply_filters( 'spotthemes_hs_ability_spot_props', $p );
	}

	public static function register() {
		$id = array( 'id' => self::id_prop() );

		self::add(
			'list',
			array(
				'label'               => __( 'List hotspot images', 'spotthemes-image-hotspots' ),
				'description'         => __( 'Lists hotspot images with id, title, status, picture id and number of dots.', 'spotthemes-image-hotspots' ),
				'input_schema'        => self::obj(
					array(
						'search'   => array(
							'type'      => 'string',
							'maxLength' => 100,
						),
						'page'     => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
						),
					)
				),
				'execute_callback'    => array( __CLASS__, 'list_items' ),
				'permission_callback' => array( __CLASS__, 'can_create' ),
			),
			true,
			false,
			true
		);

		self::add(
			'get',
			array(
				'label'               => __( 'Get a hotspot image', 'spotthemes-image-hotspots' ),
				'description'         => __( 'Returns one hotspot image: picture, style and its dots (x/y in percent). Dot index = position in this list. Card text is returned as plain text.', 'spotthemes-image-hotspots' ),
				'input_schema'        => self::obj( $id, array( 'id' ) ),
				'execute_callback'    => array( __CLASS__, 'get_item' ),
				'permission_callback' => array( __CLASS__, 'can_edit' ),
			),
			true,
			false,
			true
		);

		self::add(
			'create',
			array(
				'label'               => __( 'Create a hotspot image', 'spotthemes-image-hotspots' ),
				'description'         => __( 'Creates a hotspot image from a picture in the Media Library (image_id) and returns its id. It stays a draft unless publish is true.', 'spotthemes-image-hotspots' ),
				'input_schema'        => self::obj(
					array(
						'title'    => array(
							'type'      => 'string',
							'maxLength' => 200,
						),
						'image_id' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'theme'    => array(
							'type' => 'string',
							'enum' => Data::features()['themes'],
						),
						'publish'  => array( 'type' => 'boolean' ),
					),
					array( 'title', 'image_id' )
				),
				'execute_callback'    => array( __CLASS__, 'create' ),
				'permission_callback' => array( __CLASS__, 'can_create' ),
			),
			false
		);

		self::add(
			'add-spots',
			array(
				'label'               => __( 'Add dots', 'spotthemes-image-hotspots' ),
				'description'         => __( 'Adds dots to the picture: x and y in percent of the image (0-100, top-left = 0,0), with title, card text and link. An image holds up to 200 dots.', 'spotthemes-image-hotspots' ),
				'input_schema'        => self::obj(
					$id + array(
						'spots' => array(
							'type'     => 'array',
							'minItems' => 1,
							'maxItems' => self::BATCH,
							'items'    => array(
								'type'       => 'object',
								'properties' => self::spot_props( false ),
								'required'   => array( 'x', 'y' ),
							),
						),
					),
					array( 'id', 'spots' )
				),
				'execute_callback'    => array( __CLASS__, 'add_spots' ),
				'permission_callback' => array( __CLASS__, 'can_edit' ),
			),
			false
		);

		self::add(
			'update-spots',
			array(
				'label'               => __( 'Update dots', 'spotthemes-image-hotspots' ),
				'description'         => __( 'Changes dots found by index (from get). Only the fields you send change.', 'spotthemes-image-hotspots' ),
				'input_schema'        => self::obj(
					$id + array(
						'spots' => array(
							'type'     => 'array',
							'minItems' => 1,
							'maxItems' => self::BATCH,
							'items'    => array(
								'type'       => 'object',
								'properties' => self::spot_props( true ),
								'required'   => array( 'index' ),
							),
						),
					),
					array( 'id', 'spots' )
				),
				'execute_callback'    => array( __CLASS__, 'update_spots' ),
				'permission_callback' => array( __CLASS__, 'can_edit' ),
			),
			false,
			false,
			true
		);

		self::add(
			'remove-spots',
			array(
				'label'               => __( 'Remove dots', 'spotthemes-image-hotspots' ),
				'description'         => __( 'Removes dots by index (from get). The other dots move up, so read the image again before the next change.', 'spotthemes-image-hotspots' ),
				'input_schema'        => self::obj(
					$id + array(
						'indexes' => array(
							'type'     => 'array',
							'minItems' => 1,
							'maxItems' => self::BATCH,
							'items'    => array(
								'type'    => 'integer',
								'minimum' => 0,
							),
						),
					),
					array( 'id', 'indexes' )
				),
				'execute_callback'    => array( __CLASS__, 'remove_spots' ),
				'permission_callback' => array( __CLASS__, 'can_edit' ),
			),
			false,
			true,
			false
		);

		self::add(
			'get-embed',
			array(
				'label'               => __( 'Get the embed code', 'spotthemes-image-hotspots' ),
				'description'         => __( 'Returns the shortcode, block name and block markup to show this hotspot image on a page.', 'spotthemes-image-hotspots' ),
				'input_schema'        => self::obj( $id, array( 'id' ) ),
				'execute_callback'    => array( __CLASS__, 'get_embed' ),
				'permission_callback' => array( __CLASS__, 'can_edit' ),
			),
			true,
			false,
			true
		);
	}

	/* ---------- permissions + helpers ---------- */

	public static function int( $in, $key, $def = 0 ) {
		return is_array( $in ) && isset( $in[ $key ] ) && is_numeric( $in[ $key ] ) ? (int) $in[ $key ] : $def;
	}

	public static function flag( $in, $key ) {
		if ( ! is_array( $in ) || ! isset( $in[ $key ] ) ) {
			return false;
		}
		$v = $in[ $key ];
		return is_string( $v ) ? in_array( strtolower( $v ), array( '1', 'true', 'yes' ), true ) : (bool) $v;
	}

	public static function can_create() {
		$o = get_post_type_object( Plugin::CPT );
		return $o && current_user_can( $o->cap->edit_posts );
	}

	public static function can_edit( $in = null ) {
		$id = self::int( $in, 'id' );
		return $id > 0 && Plugin::CPT === get_post_type( $id ) && current_user_can( 'edit_post', $id );
	}

	/**
	 * Saves through Data::save(). Add-ons may check the data and return a WP_Error to cancel the save.
	 * Data saved by another plugin that is not active now (fields this site does not know) is never
	 * rewritten here, because cleaning would delete those fields.
	 *
	 * @return array|\WP_Error Clean data.
	 */
	public static function save( $id, array $d ) {
		$stop = apply_filters( 'spotthemes_hs_ability_before_save', null, $id, $d );
		if ( is_wp_error( $stop ) ) {
			return $stop;
		}
		if ( self::has_unknown_fields( $id ) ) {
			return new \WP_Error( 'spotthemes_hs_unknown_fields', __( 'This image has settings from another plugin that is not active, so it was not changed. It keeps showing on your pages.', 'spotthemes-image-hotspots' ), array( 'status' => 409 ) );
		}
		return Data::save( $id, $d );
	}

	/** True when the saved data holds values that Data::clean() on this site would remove. */
	private static function has_unknown_fields( $id ) {
		$raw = get_post_meta( (int) $id, Data::META, true );
		$old = is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : null;
		if ( ! is_array( $old ) ) {
			return false;
		}
		$new = Data::clean( $old );
		foreach ( $old as $k => $v ) {
			if ( 'spots' === $k || 'image_id' === $k || '' === $v || null === $v || false === $v || 0 === $v || array() === $v ) {
				continue;
			}
			if ( ! array_key_exists( $k, $new ) || ( is_scalar( $v ) && (string) $v !== (string) $new[ $k ] ) ) {
				return true;
			}
		}
		$rows = isset( $old['spots'] ) && is_array( $old['spots'] ) ? array_values( $old['spots'] ) : array();
		foreach ( $rows as $i => $row ) {
			if ( ! is_array( $row ) || ! isset( $new['spots'][ $i ] ) ) {
				continue;
			}
			foreach ( $row as $k => $v ) {
				if ( '' !== $v && null !== $v && false !== $v && 0 !== $v && array() !== $v && ! array_key_exists( $k, $new['spots'][ $i ] ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/** Copies the sent dot fields onto a dot. */
	public static function fill( array $s, array $p ) {
		foreach ( array_keys( self::spot_props( false ) ) as $k ) {
			if ( array_key_exists( $k, $p ) && ( is_scalar( $p[ $k ] ) || null === $p[ $k ] ) ) {
				$s[ $k ] = $p[ $k ];
			}
		}
		return $s;
	}


	/**
	 * Limits a list query to the posts this user may edit, so the listed items and the total count match:
	 * a user who may not edit other people's posts never learns that their drafts exist.
	 */
	private static function limit_to_editable( array $args ) {
		$o = get_post_type_object( Plugin::CPT );
		if ( ! $o ) {
			$args['post__in'] = array( 0 );
			return $args;
		}
		if ( ! current_user_can( $o->cap->edit_others_posts ) ) {
			$args['author'] = get_current_user_id();
		}
		$drop = array();
		if ( ! current_user_can( $o->cap->edit_private_posts ) ) {
			$drop[] = 'private';
		}
		if ( ! current_user_can( $o->cap->edit_published_posts ) ) {
			$drop[] = 'publish';
			$drop[] = 'future';
		}
		$args['post_status'] = array_values( array_diff( $args['post_status'], $drop ) );
		if ( ! $args['post_status'] ) {
			$args['post__in'] = array( 0 );
		}
		return $args;
	}

	/* ---------- reads ---------- */

	public static function list_items( $in = null ) {
		$q     = new \WP_Query(
			self::limit_to_editable(
			array(
				'post_type'      => Plugin::CPT,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page' => max( 1, min( 100, self::int( $in, 'per_page', 50 ) ) ),
				'paged'          => max( 1, self::int( $in, 'page', 1 ) ),
				's'              => is_array( $in ) && isset( $in['search'] ) && is_scalar( $in['search'] ) ? sanitize_text_field( (string) $in['search'] ) : '',
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
			)
		);
		$items = array();
		foreach ( $q->posts as $p ) {
			if ( ! current_user_can( 'edit_post', $p->ID ) ) {
				continue;
			}
			$d       = Data::get( $p->ID );
			$items[] = array(
				'id'       => $p->ID,
				'title'    => get_the_title( $p ),
				'status'   => $p->post_status,
				'image_id' => (int) $d['image_id'],
				'spots'    => count( $d['spots'] ),
			);
		}
		return array(
			'items' => $items,
			'total' => (int) $q->found_posts,
		);
	}

	public static function get_item( $in ) {
		$id    = self::int( $in, 'id' );
		$d     = Data::get( $id );
		$spots = array();
		foreach ( $d['spots'] as $i => $s ) {
			$s['index'] = $i;
			$s['html']  = wp_strip_all_tags( (string) $s['html'] );
			$spots[]    = $s;
		}
		$src = $d['image_id'] ? wp_get_attachment_image_src( (int) $d['image_id'], 'full' ) : false;
		$out = array(
			'id'        => $id,
			'title'     => get_the_title( $id ),
			'status'    => get_post_status( $id ),
			'image_id'  => (int) $d['image_id'],
			'image'     => $src ? array(
				'width'  => (int) $src[1],
				'height' => (int) $src[2],
			) : null,
			'theme'     => $d['theme'],
			'spots'     => $spots,
			'available' => Data::features()['themes'],
		);
		return apply_filters( 'spotthemes_hs_ability_get', $out, $d, $id );
	}

	public static function get_embed( $in ) {
		$id = self::int( $in, 'id' );
		return array(
			'id'           => $id,
			'status'       => get_post_status( $id ),
			'shortcode'    => '[spotthemes_hotspots id="' . $id . '"]',
			'block'        => 'spotthemes/hotspots',
			'block_markup' => '<!-- wp:spotthemes/hotspots {"id":' . $id . '} /-->',
			'options'      => array(
				'id'    => __( 'Hotspot image id (the only shortcode option; style and dots are saved with the image).', 'spotthemes-image-hotspots' ),
				'align' => __( 'Block only: wide or full.', 'spotthemes-image-hotspots' ),
			),
			'note'         => 'publish' === get_post_status( $id ) ? '' : __( 'Publish the hotspot image so visitors can see it.', 'spotthemes-image-hotspots' ),
		);
	}

	/* ---------- writes ---------- */

	public static function create( $in ) {
		$img = self::int( $in, 'image_id' );
		if ( ! $img || ! wp_attachment_is_image( $img ) || ! current_user_can( 'read_post', $img ) ) {
			return new \WP_Error( 'spotthemes_hs_image', __( 'image_id must be a picture in the Media Library.', 'spotthemes-image-hotspots' ) );
		}
		$o       = get_post_type_object( Plugin::CPT );
		$publish = self::flag( $in, 'publish' ) && current_user_can( $o->cap->publish_posts );
		$title   = is_array( $in ) && isset( $in['title'] ) && is_scalar( $in['title'] ) ? sanitize_text_field( (string) $in['title'] ) : '';
		$id      = wp_insert_post(
			array(
				'post_type'   => Plugin::CPT,
				'post_title'  => '' !== $title ? $title : __( 'Hotspots', 'spotthemes-image-hotspots' ),
				'post_status' => $publish ? 'publish' : 'draft',
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$d             = Data::defaults();
		$d['image_id'] = $img;
		if ( isset( $in['theme'] ) ) {
			$d['theme'] = $in['theme'];
		}
		$clean = Data::save( $id, $d );
		return array(
			'id'       => (int) $id,
			'status'   => get_post_status( $id ),
			'image_id' => (int) $clean['image_id'],
			'theme'    => $clean['theme'],
		);
	}

	public static function add_spots( $in ) {
		$id     = self::int( $in, 'id' );
		$d      = Data::get( $id );
		$before = count( $d['spots'] );
		foreach ( isset( $in['spots'] ) && is_array( $in['spots'] ) ? array_slice( $in['spots'], 0, self::BATCH ) : array() as $p ) {
			if ( is_array( $p ) && isset( $p['x'], $p['y'] ) ) {
				$d['spots'][] = self::fill(
					array(
						'title' => '',
						'html'  => '',
						'url'   => '',
					),
					$p
				);
			}
		}
		$want  = count( $d['spots'] );
		$clean = self::save( $id, $d );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}
		$out = array(
			'added' => count( $clean['spots'] ) - $before,
			'spots' => count( $clean['spots'] ),
		);
		if ( $want > count( $clean['spots'] ) ) {
			$out['warning'] = __( 'An image holds at most 200 dots; the rest were not saved.', 'spotthemes-image-hotspots' );
		}
		return $out;
	}

	public static function update_spots( $in ) {
		$id   = self::int( $in, 'id' );
		$d    = Data::get( $id );
		$done = 0;
		$miss = array();
		foreach ( isset( $in['spots'] ) && is_array( $in['spots'] ) ? array_slice( $in['spots'], 0, self::BATCH ) : array() as $p ) {
			$i = self::int( $p, 'index', -1 );
			if ( ! isset( $d['spots'][ $i ] ) ) {
				$miss[] = $i;
				continue;
			}
			$d['spots'][ $i ] = self::fill( $d['spots'][ $i ], $p );
			++$done;
		}
		$clean = self::save( $id, $d );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}
		return array(
			'updated'   => $done,
			'not_found' => $miss,
			'spots'     => count( $clean['spots'] ),
		);
	}

	public static function remove_spots( $in ) {
		$id   = self::int( $in, 'id' );
		$d    = Data::get( $id );
		$gone = 0;
		foreach ( isset( $in['indexes'] ) && is_array( $in['indexes'] ) ? $in['indexes'] : array() as $i ) {
			if ( is_numeric( $i ) && isset( $d['spots'][ (int) $i ] ) ) {
				unset( $d['spots'][ (int) $i ] );
				++$gone;
			}
		}
		$d['spots'] = array_values( $d['spots'] );
		$clean      = self::save( $id, $d );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}
		return array(
			'removed' => $gone,
			'spots'   => count( $clean['spots'] ),
		);
	}
}
