<?php
/**
 * Saving a page saves the widget too: when the settings of a Featherstar Reviews block, of the Elementor widget or of
 * the sidebar widget were changed and the page (or the sidebar) is saved, the same settings are saved to the widget
 * at Featherstar, as Look and reviews does. So Featherstar's dashboard shows them, and so does every other place
 * that shows the widget "as set in Featherstar".
 *
 * Only for an administrator, only with a connected Featherstar account and for a widget of that account, only for a
 * place that has "Save these settings to the widget at Featherstar too" on, and only for a place whose settings
 * differ from what was saved before: a page saved for another reason sends nothing. Shortcodes are text and are not
 * sent.
 */

defined( 'ABSPATH' ) || exit;

final class Featherstar_Sync {

	/** What the last save did, kept for the user who saved until an editor or the next admin page says it. */
	const NOTE = 'featherstar_sync_note_';

	/** Elementor pages as they were before a save, by post ID. */
	private static $elementor = array();

	public static function init() {
		add_action( 'post_updated', array( __CLASS__, 'post_updated' ), 20, 3 );
		add_action( 'elementor/document/before_save', array( __CLASS__, 'elementor_before' ) );
		add_action( 'elementor/document/after_save', array( __CLASS__, 'elementor_after' ) );
		add_action( 'elementor/editor/after_enqueue_scripts', array( __CLASS__, 'elementor_script' ) );
		// Sidebars: blocks in the block widget editor, and the classic Featherstar Reviews widget.
		foreach ( array( 'widget_block', 'widget_' . Featherstar_Legacy_Widget::ID_BASE ) as $option ) {
			add_action( 'update_option_' . $option, array( __CLASS__, 'option_updated' ), 10, 3 );
			add_action( 'add_option_' . $option, array( __CLASS__, 'option_added' ), 10, 2 );
		}
		add_action( 'admin_notices', array( __CLASS__, 'admin_notice' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'block_editor_script' ) );
	}

	/** Who may change the widget at Featherstar from a page: the same people as on Featherstar → Reviews widget. */
	private static function allowed() {
		return current_user_can( 'manage_options' ) && Featherstar_Account::get();
	}

	/** A published page: a draft changes nothing at Featherstar. */
	private static function live( $post ) {
		return $post instanceof WP_Post && in_array( $post->post_status, array( 'publish', 'private' ), true ) && 'revision' !== $post->post_type;
	}

	/**
	 * One place that shows a widget, for comparing and sending.
	 *
	 * @param string $id   The widget's ID as the place has it; empty for the site's widget.
	 * @param array  $in   The place's settings as Featherstar_Render::placement() takes them.
	 * @param bool   $sync Whether the place has "Save these settings to the widget at Featherstar too" on.
	 * @return array|null Null for a place that sends nothing.
	 */
	private static function place( $id, $in, $sync ) {
		$id = is_scalar( $id ) ? trim( (string) $id ) : '';
		if ( '' === $id ) {
			$id = Featherstar_Plugin::default_widget_id();
		}
		$set = Featherstar_Render::placement( $in );
		// "No" for the credit link is this place's own choice: the widget at Featherstar keeps its link.
		if ( isset( $set['credit'] ) && ! $set['credit'] ) {
			unset( $set['credit'] );
		}
		if ( ! $sync || ! $set || ! Featherstar_Snapshot::valid_id( $id ) ) {
			return null;
		}
		ksort( $set );
		return array(
			'id'  => $id,
			'set' => $set,
		);
	}

	/**
	 * The Featherstar Reviews blocks in a post's or a sidebar block's content.
	 *
	 * @param string $content Block markup.
	 * @return array Places.
	 */
	private static function from_blocks( $content ) {
		$content = (string) $content;
		if ( false === strpos( $content, 'wp:featherstar/reviews' ) ) {
			return array();
		}
		$places = array();
		$walk   = function ( $blocks ) use ( &$walk, &$places ) {
			foreach ( (array) $blocks as $block ) {
				if ( ! is_array( $block ) ) {
					continue;
				}
				if ( isset( $block['blockName'] ) && 'featherstar/reviews' === $block['blockName'] ) {
					$a     = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();
					$place = self::place( isset( $a['widgetId'] ) ? $a['widgetId'] : '', Featherstar_Plugin::block_overrides( $a ), ! isset( $a['sync'] ) || $a['sync'] );
					if ( $place ) {
						$places[] = $place;
					}
				}
				if ( ! empty( $block['innerBlocks'] ) ) {
					$walk( $block['innerBlocks'] );
				}
			}
		};
		$walk( parse_blocks( $content ) );
		return $places;
	}

	/**
	 * The Google Reviews (Featherstar) widgets in an Elementor page.
	 *
	 * @param array $elements Elementor's elements, as saved.
	 * @return array Places.
	 */
	private static function from_elementor( $elements ) {
		$places = array();
		$walk   = function ( $elements ) use ( &$walk, &$places ) {
			foreach ( (array) $elements as $e ) {
				if ( ! is_array( $e ) ) {
					continue;
				}
				if ( isset( $e['widgetType'] ) && 'featherstar-reviews' === $e['widgetType'] ) {
					$s  = isset( $e['settings'] ) && is_array( $e['settings'] ) ? $e['settings'] : array();
					// The typed ID wins over the list, as when the widget is shown.
					$id = isset( $s['widget_id'] ) && is_string( $s['widget_id'] ) && '' !== trim( $s['widget_id'] ) ? $s['widget_id'] : ( isset( $s['widget'] ) ? $s['widget'] : '' );
					// A switch that was never touched is not saved, and is on.
					$place = self::place( $id, $s, ! isset( $s['sync'] ) || 'yes' === $s['sync'] );
					if ( $place ) {
						$places[] = $place;
					}
				}
				if ( ! empty( $e['elements'] ) ) {
					$walk( $e['elements'] );
				}
			}
		};
		$walk( $elements );
		return $places;
	}

	/**
	 * The places in a sidebar option: blocks (widget_block) or classic Featherstar Reviews widgets.
	 *
	 * @param string $option The option's name.
	 * @param mixed  $value  Its value: the widget's instances by number.
	 * @return array Places.
	 */
	private static function from_option( $option, $value ) {
		$places = array();
		foreach ( is_array( $value ) ? $value : array() as $instance ) {
			if ( ! is_array( $instance ) ) {
				continue;
			}
			if ( 'widget_block' === $option ) {
				$places = array_merge( $places, self::from_blocks( isset( $instance['content'] ) ? $instance['content'] : '' ) );
				continue;
			}
			$place = self::place( isset( $instance['widget_id'] ) ? $instance['widget_id'] : '', $instance, ! isset( $instance['sync'] ) || $instance['sync'] );
			if ( $place ) {
				$places[] = $place;
			}
		}
		return $places;
	}

	/** A page of the block editor (or a reusable block, a template) was saved. */
	public static function post_updated( $post_id, $after, $before ) {
		if ( ! self::live( $after ) || ! self::allowed() ) {
			return;
		}
		$new = self::from_blocks( $after->post_content );
		if ( $new ) {
			self::send_new( self::live( $before ) ? self::from_blocks( $before->post_content ) : array(), $new );
		}
	}

	/** @param \Elementor\Core\Base\Document $document The page about to be saved. */
	public static function elementor_before( $document ) {
		if ( ! is_object( $document ) || ! method_exists( $document, 'get_elements_data' ) || ! self::allowed() ) {
			return;
		}
		$post = $document->get_post();
		if ( $post instanceof WP_Post ) {
			self::$elementor[ $post->ID ] = self::live( $post ) ? self::from_elementor( $document->get_elements_data() ) : array();
		}
	}

	/** @param \Elementor\Core\Base\Document $document The page that was saved. */
	public static function elementor_after( $document ) {
		if ( ! is_object( $document ) || ! method_exists( $document, 'get_elements_data' ) || ! self::allowed() ) {
			return;
		}
		// A draft, or the autosave that Elementor keeps of a published page: nothing is sent.
		$post = $document->get_post();
		if ( $document->get_main_id() !== $document->get_id() || ! self::live( $post ) || ! isset( self::$elementor[ $post->ID ] ) ) {
			return;
		}
		$before = self::$elementor[ $post->ID ];
		unset( self::$elementor[ $post->ID ] );
		self::send_new( $before, self::from_elementor( $document->get_elements_data() ) );
	}

	public static function option_updated( $old, $value, $option ) {
		if ( self::allowed() ) {
			self::send_new( self::from_option( $option, $old ), self::from_option( $option, $value ) );
		}
	}

	public static function option_added( $option, $value ) {
		if ( self::allowed() ) {
			self::send_new( array(), self::from_option( $option, $value ) );
		}
	}

	/**
	 * Sends the places that are new or changed. Several changed places of one widget are sent together, the later
	 * one's settings over the earlier one's.
	 */
	private static function send_new( $before, $after ) {
		$known = array();
		foreach ( $before as $place ) {
			$known[ md5( (string) wp_json_encode( $place ) ) ] = true;
		}
		$by_widget = array();
		foreach ( $after as $place ) {
			if ( ! isset( $known[ md5( (string) wp_json_encode( $place ) ) ] ) ) {
				$by_widget[ $place['id'] ] = array_merge( isset( $by_widget[ $place['id'] ] ) ? $by_widget[ $place['id'] ] : array(), $place['set'] );
			}
		}
		foreach ( $by_widget as $id => $set ) {
			self::send( (string) $id, $set );
		}
	}

	/**
	 * Saves one widget's settings at Featherstar and downloads the new version.
	 *
	 * @param string $id  Widget public id.
	 * @param array  $set Settings as Featherstar_Render::placement() returns them.
	 */
	private static function send( $id, $set ) {
		// Only the connected account's own widgets: a demo widget or one of another account is shown and left alone.
		$mine = false;
		foreach ( Featherstar_Plugin::account_widget_list() as $w ) {
			if ( $w['id'] === $id ) {
				$mine = true;
			}
		}
		if ( ! $mine ) {
			return;
		}
		$snap   = Featherstar_Snapshot::get( $id );
		$config = array();
		foreach ( $set as $key => $value ) {
			if ( 'auto_lang' === $key ) {
				$config[ $key ] = 'off' === $value ? false : $value;
			} elseif ( 'credit' === $key ) {
				// A widget set without the link at Featherstar gets it there, or this place would have nothing to show.
				if ( $value && is_array( $snap ) && empty( $snap['config']['branding'] ) ) {
					$config['branding'] = true;
				}
			} else {
				$config[ $key ] = $value;
			}
		}
		if ( ! $config ) {
			return;
		}
		$r = Featherstar_Account::update_widget( $id, $config );
		if ( is_wp_error( $r ) ) {
			/* translators: %s: the reason */
			self::note( 'error', sprintf( __( 'The page is saved, but its Featherstar widget’s settings were not saved at Featherstar. %s', 'featherstar-widget-for-google-reviews' ), $r->get_error_message() ) );
			return;
		}
		delete_transient( 'featherstar_block_widgets' );
		if ( empty( $r['published'] ) ) {
			/* translators: %s: the reason */
			self::note( 'warning', sprintf( __( 'The widget’s settings are saved at Featherstar too, but the widget could not be published again yet (%s).', 'featherstar-widget-for-google-reviews' ), isset( $r['error'] ) ? (string) $r['error'] : '' ) );
			return;
		}
		Featherstar_Snapshot::fetch( $id, true );
		self::note( 'success', __( 'The widget’s settings are saved at Featherstar too.', 'featherstar-widget-for-google-reviews' ) );
	}

	private static function note( $type, $message ) {
		set_transient( self::NOTE . get_current_user_id(), array( $type, $message ), 5 * MINUTE_IN_SECONDS );
	}

	/**
	 * What the current user's last save did at Featherstar, once.
	 *
	 * @return array type and message, both empty when there is nothing to say.
	 */
	public static function take_note() {
		$key  = self::NOTE . get_current_user_id();
		$note = get_transient( $key );
		if ( ! is_array( $note ) || 2 !== count( $note ) ) {
			return array(
				'type'    => '',
				'message' => '',
			);
		}
		delete_transient( $key );
		return array(
			'type'    => (string) $note[0],
			'message' => (string) $note[1],
		);
	}

	/** After a sidebar was saved on the classic widgets screen, and wherever no editor said it: on the next admin page. */
	public static function admin_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$note = self::take_note();
		if ( '' !== $note['message'] ) {
			echo '<div class="notice notice-' . esc_attr( $note['type'] ) . ' is-dismissible"><p>' . esc_html( $note['message'] ) . '</p></div>';
		}
	}

	/** What an editor's script needs to ask for the note. */
	private static function script_data() {
		return array(
			'url'   => esc_url_raw( rest_url( 'featherstar/v1/sync-note' ) ),
			'nonce' => wp_create_nonce( 'wp_rest' ),
		);
	}

	/** The block editor says what a save did at Featherstar (assets/sync.js). */
	public static function block_editor_script() {
		if ( ! self::allowed() ) {
			return;
		}
		wp_enqueue_script( 'featherstar-sync', FEATHERSTAR_URL . 'assets/sync.js', array( 'wp-data', 'wp-notices' ), FEATHERSTAR_VERSION, array( 'in_footer' => true ) );
		wp_add_inline_script( 'featherstar-sync', 'window.featherstarSync = ' . wp_json_encode( self::script_data() ) . ';', 'before' );
	}

	/** Elementor's editor does the same. */
	public static function elementor_script() {
		if ( ! self::allowed() ) {
			return;
		}
		wp_enqueue_script( 'featherstar-sync', FEATHERSTAR_URL . 'assets/sync.js', array( 'jquery' ), FEATHERSTAR_VERSION, array( 'in_footer' => true ) );
		wp_add_inline_script( 'featherstar-sync', 'window.featherstarSync = ' . wp_json_encode( self::script_data() ) . ';', 'before' );
	}
}
