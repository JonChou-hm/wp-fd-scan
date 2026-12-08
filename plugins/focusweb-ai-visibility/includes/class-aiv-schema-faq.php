<?php
/**
 * FAQ schema: a FAQPage built from questions and answers kept per page.
 *
 * The questions can be written by hand or detected from the live page (its own
 * FAQPage schema, an accordion, <details> blocks). The FAQPage is an add-on: it
 * is printed next to whatever other schema the page has, whichever plugin or
 * builder outputs that, and only when the editor switched it on.
 *
 * @package AI_Visibility
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FOCUAIVI_Schema_Faq {

	const META_ON    = '_focuaivi_faq_on';
	const META_ITEMS = '_focuaivi_faq_items';
	const ACTION     = 'focuaivi_faq_detect';
	const MAX_ITEMS  = 50;

	public static function init() {
		add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'handle_ajax' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Data                                                                */
	/* ------------------------------------------------------------------ */

	/**
	 * Plain text for a schema field: no markup, single spaces.
	 *
	 * @param string $text Raw text.
	 * @param int    $max  Maximum length in characters.
	 * @return string
	 */
	private static function clean( $text, $max ) {
		$text = wp_strip_all_tags( (string) $text );
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max ) : substr( $text, 0, $max );
	}

	/**
	 * Question/answer pairs from two parallel lists; pairs missing either half are dropped.
	 *
	 * @param array $questions Questions.
	 * @param array $answers   Answers.
	 * @return array<int,array{q:string,a:string}>
	 */
	public static function sanitize_items( $questions, $answers ) {
		$items = array();
		foreach ( array_values( (array) $questions ) as $i => $question ) {
			$q = self::clean( is_scalar( $question ) ? $question : '', 300 );
			$a = self::clean( isset( $answers[ $i ] ) && is_scalar( $answers[ $i ] ) ? $answers[ $i ] : '', 2000 );
			if ( '' === $q || '' === $a ) {
				continue;
			}
			$items[] = array( 'q' => $q, 'a' => $a );
			if ( count( $items ) >= self::MAX_ITEMS ) {
				break;
			}
		}
		return $items;
	}

	/**
	 * Stored questions of a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array<int,array{q:string,a:string}>
	 */
	public static function items_for( $post_id ) {
		$stored = get_post_meta( $post_id, self::META_ITEMS, true );
		if ( ! is_array( $stored ) ) {
			return array();
		}
		return self::sanitize_items(
			array_map(
				function ( $item ) {
					return is_array( $item ) && isset( $item['q'] ) ? $item['q'] : '';
				},
				$stored
			),
			array_map(
				function ( $item ) {
					return is_array( $item ) && isset( $item['a'] ) ? $item['a'] : '';
				},
				$stored
			)
		);
	}

	/**
	 * Whether the post outputs a FAQPage.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function enabled_for( $post_id ) {
		return '1' === (string) get_post_meta( $post_id, self::META_ON, true ) && array() !== self::items_for( $post_id );
	}

	/**
	 * The FAQPage node, or null when the page has none switched on.
	 *
	 * @param int         $post_id Post ID.
	 * @param string|null $part_of @id of the page node this FAQ belongs to; defaults to the permalink's #webpage.
	 * @return array|null
	 */
	public static function node_for( $post_id, $part_of = null ) {
		if ( ! self::enabled_for( $post_id ) ) {
			return null;
		}
		$permalink = get_permalink( $post_id );
		$entities  = array();
		foreach ( self::items_for( $post_id ) as $item ) {
			$entities[] = array(
				'@type'          => 'Question',
				'name'           => $item['q'],
				'acceptedAnswer' => array(
					'@type' => 'Answer',
					'text'  => $item['a'],
				),
			);
		}
		return array(
			'@type'      => 'FAQPage',
			'@id'        => $permalink . '#faq',
			'isPartOf'   => array( '@id' => $part_of ? $part_of : $permalink . '#webpage' ),
			'mainEntity' => $entities,
		);
	}

	/**
	 * Save what the metabox posted. The caller has checked nonce and capability.
	 * Does nothing unless the FAQ section was part of the form, so other editing
	 * surfaces never clear it.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function save_from_request( $post_id ) {
		if ( empty( $_POST['focuaivi_faq_present'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by FOCUAIVI_Schema_Editor::save() before this is called.
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified by the caller; every value is reduced to plain text in sanitize_items().
		$questions = isset( $_POST['focuaivi_faq_q'] ) && is_array( $_POST['focuaivi_faq_q'] ) ? wp_unslash( $_POST['focuaivi_faq_q'] ) : array();
		$answers   = isset( $_POST['focuaivi_faq_a'] ) && is_array( $_POST['focuaivi_faq_a'] ) ? wp_unslash( $_POST['focuaivi_faq_a'] ) : array();
		$on        = ! empty( $_POST['focuaivi_faq_on'] );
		// phpcs:enable

		$items = self::sanitize_items( $questions, $answers );
		if ( array() === $items ) {
			delete_post_meta( $post_id, self::META_ITEMS );
		} else {
			update_post_meta( $post_id, self::META_ITEMS, $items );
		}
		if ( $on ) {
			update_post_meta( $post_id, self::META_ON, '1' );
		} else {
			delete_post_meta( $post_id, self::META_ON );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Detection                                                           */
	/* ------------------------------------------------------------------ */

	/**
	 * Find questions and answers in a page. Pure function (no WordPress calls).
	 * First choice is a FAQPage the page already outputs in JSON-LD (not this
	 * plugin's own); then <details>/<summary> pairs and the classic Elementor
	 * accordion and toggle.
	 *
	 * @param string $html Page HTML.
	 * @return array {items: array, method: 'schema'|'markup'|'none', foreign: bool}
	 */
	public static function detect( $html ) {
		$html  = substr( (string) $html, 0, 3000000 );
		$items = self::from_json_ld( $html );
		if ( array() !== $items ) {
			return array( 'items' => $items, 'method' => 'schema', 'foreign' => true );
		}
		$items = self::from_markup( $html );
		if ( array() !== $items ) {
			return array( 'items' => $items, 'method' => 'markup', 'foreign' => false );
		}
		return array( 'items' => array(), 'method' => 'none', 'foreign' => false );
	}

	private static function from_json_ld( $html ) {
		$q = array();
		$a = array();
		if ( ! preg_match_all( '#<script\b([^>]*)>(.*?)</script>#is', $html, $found, PREG_SET_ORDER ) ) {
			return array();
		}
		foreach ( $found as $match ) {
			if ( ! preg_match( '#type\s*=\s*["\']application/ld\+json["\']#i', $match[1] ) || false !== stripos( $match[1], 'focuaivi-schema' ) ) {
				continue; // Not JSON-LD, or this plugin's own output.
			}
			$data = json_decode( trim( $match[2] ), true );
			if ( ! is_array( $data ) ) {
				continue;
			}
			if ( isset( $data['@graph'] ) && is_array( $data['@graph'] ) ) {
				$nodes = $data['@graph'];
			} elseif ( array_keys( $data ) === range( 0, count( $data ) - 1 ) ) {
				$nodes = $data;
			} else {
				$nodes = array( $data );
			}
			foreach ( $nodes as $node ) {
				if ( ! is_array( $node ) || ! in_array( 'FAQPage', (array) ( $node['@type'] ?? array() ), true ) ) {
					continue;
				}
				$entities = $node['mainEntity'] ?? array();
				if ( isset( $entities['@type'] ) ) {
					$entities = array( $entities );
				}
				foreach ( (array) $entities as $entity ) {
					if ( ! is_array( $entity ) || empty( $entity['name'] ) ) {
						continue;
					}
					$answer = $entity['acceptedAnswer'] ?? array();
					if ( isset( $answer[0] ) ) {
						$answer = $answer[0];
					}
					$q[] = $entity['name'];
					$a[] = is_array( $answer ) && isset( $answer['text'] ) ? $answer['text'] : '';
				}
			}
		}
		return self::sanitize_items( $q, $a );
	}

	private static function from_markup( $html ) {
		if ( ! class_exists( 'DOMDocument' ) || ! class_exists( 'DOMXPath' ) ) {
			return array();
		}
		$html = (string) preg_replace( '#<(script|style)\b.*?</\1>#is', '', $html );

		$previous = libxml_use_internal_errors( true );
		$doc      = new DOMDocument();
		$loaded   = $doc->loadHTML( '<?xml encoding="utf-8" ?>' . $html, LIBXML_NOWARNING | LIBXML_NOERROR );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		if ( ! $loaded ) {
			return array();
		}

		$xpath = new DOMXPath( $doc );
		$q     = array();
		$a     = array();

		// <details><summary>Question</summary>Answer…</details> (core Details block, Elementor accordion, most builders).
		foreach ( $xpath->query( '//details[summary]' ) as $details ) {
			$summary = $xpath->query( './summary', $details )->item( 0 );
			$question = $summary ? $summary->textContent : '';
			$copy     = $details->cloneNode( true );
			foreach ( iterator_to_array( $copy->getElementsByTagName( 'summary' ) ) as $node ) {
				$node->parentNode->removeChild( $node );
			}
			$q[] = $question;
			$a[] = $copy->textContent;
		}
		$items = self::sanitize_items( $q, $a );
		if ( array() !== $items ) {
			return $items;
		}

		// Classic Elementor accordion / toggle: title and content are siblings inside an item.
		$q = array();
		$a = array();
		$classes = "contains(concat(' ', normalize-space(@class), ' '), ' %s ')";
		foreach ( $xpath->query( '//*[' . sprintf( $classes, 'elementor-accordion-item' ) . ' or ' . sprintf( $classes, 'elementor-toggle-item' ) . ']' ) as $item ) {
			$title   = $xpath->query( ".//*[" . sprintf( $classes, 'elementor-tab-title' ) . ']', $item )->item( 0 );
			$content = $xpath->query( ".//*[" . sprintf( $classes, 'elementor-tab-content' ) . ']', $item )->item( 0 );
			if ( $title && $content ) {
				$q[] = $title->textContent;
				$a[] = $content->textContent;
			}
		}
		return self::sanitize_items( $q, $a );
	}

	/* ------------------------------------------------------------------ */
	/* AJAX                                                                */
	/* ------------------------------------------------------------------ */

	public static function handle_ajax() {
		check_ajax_referer( self::ACTION, 'nonce' );

		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to check this page.', 'focusweb-ai-visibility' ) ), 403 );
		}

		$fetched = FOCUAIVI_Schema_Check::fetch_html( $post_id );
		if ( empty( $fetched['ok'] ) ) {
			wp_send_json_success( array( 'items' => array(), 'html' => FOCUAIVI_Schema_Check::render( array( 'status' => 'error' ) + $fetched ) ) );
		}

		$found = self::detect( $fetched['html'] );
		wp_send_json_success( array( 'items' => $found['items'], 'html' => self::render_message( $found ) ) );
	}

	/**
	 * Message for a detection result: escaped, safe to insert as HTML.
	 *
	 * @param array $found detect() output.
	 * @return string
	 */
	public static function render_message( $found ) {
		$grey  = 'color:#787c82';
		$amber = 'color:#b45309;font-weight:600';
		$green = 'color:#1a7f37;font-weight:600';
		$count = count( $found['items'] );

		if ( 'none' === $found['method'] || 0 === $count ) {
			return '<span style="' . esc_attr( $grey ) . '">' . esc_html__( 'No questions were found on the page. Add them by hand.', 'focusweb-ai-visibility' ) . '</span>';
		}
		if ( 'schema' === $found['method'] ) {
			/* translators: %d: number of questions found. */
			$text = sprintf( __( 'Questions found in the page\'s own FAQPage schema: %d. Review them, then save the page.', 'focusweb-ai-visibility' ), $count );
		} else {
			/* translators: %d: number of questions found. */
			$text = sprintf( __( 'Questions found in the page\'s content: %d. Review them, then save the page.', 'focusweb-ai-visibility' ), $count );
		}
		$html = '<span style="' . esc_attr( $green ) . '">' . esc_html( $text ) . '</span>';
		if ( $found['foreign'] ) {
			$html .= '<br /><span style="' . esc_attr( $amber ) . '">' . esc_html__( 'This page already outputs its own FAQPage. To avoid a duplicate, switch that one off (for example in the page-builder widget or SEO plugin that creates it) before saving this one. Use Check live page to confirm.', 'focusweb-ai-visibility' ) . '</span>';
		}
		return $html;
	}

	/* ------------------------------------------------------------------ */
	/* Editor section                                                      */
	/* ------------------------------------------------------------------ */

	/**
	 * The FAQ section of the schema metabox.
	 *
	 * @param WP_Post $post Post being edited.
	 */
	public static function render_editor( $post ) {
		self::enqueue( $post->ID );
		$items = self::items_for( $post->ID );
		$on    = '1' === (string) get_post_meta( $post->ID, self::META_ON, true );
		?>
		<div id="focuaivi-faq" style="margin:0 0 16px;padding:12px;border:1px solid #dcdcde;border-radius:4px;background:#fff">
			<input type="hidden" name="focuaivi_faq_present" value="1" />
			<p style="margin-top:0"><strong><?php esc_html_e( 'FAQ schema (FAQPage)', 'focusweb-ai-visibility' ); ?></strong><br />
				<span class="description"><?php esc_html_e( 'Adds a FAQPage with the questions and answers below, next to the page\'s other schema, whichever plugin outputs it. Use only questions and answers that are visible on the page.', 'focusweb-ai-visibility' ); ?></span>
			</p>
			<p><label><input type="checkbox" name="focuaivi_faq_on" value="1" <?php checked( $on ); ?> /> <?php esc_html_e( 'Add a FAQPage to this page', 'focusweb-ai-visibility' ); ?></label></p>
			<div class="focuaivi-faq-rows">
				<?php foreach ( $items as $item ) : ?>
					<?php self::render_row( $item['q'], $item['a'] ); ?>
				<?php endforeach; ?>
			</div>
			<template class="focuaivi-faq-template"><?php self::render_row( '', '' ); ?></template>
			<p>
				<button type="button" class="button button-small focuaivi-faq-add"><?php esc_html_e( 'Add question', 'focusweb-ai-visibility' ); ?></button>
				<button type="button" class="button button-small focuaivi-faq-detect"><?php esc_html_e( 'Detect from the live page', 'focusweb-ai-visibility' ); ?></button>
			</p>
			<div class="focuaivi-faq-message" aria-live="polite" style="font-size:12px"></div>
		</div>
		<?php
	}

	private static function render_row( $question, $answer ) {
		?>
		<div class="focuaivi-faq-row" style="margin-bottom:10px;padding:8px;background:#f6f7f7;border:1px solid #dcdcde;border-radius:4px">
			<input type="text" name="focuaivi_faq_q[]" value="<?php echo esc_attr( $question ); ?>" dir="auto" style="width:100%" placeholder="<?php esc_attr_e( 'Question', 'focusweb-ai-visibility' ); ?>" aria-label="<?php esc_attr_e( 'Question', 'focusweb-ai-visibility' ); ?>" />
			<textarea name="focuaivi_faq_a[]" rows="3" dir="auto" style="width:100%;margin-top:4px" placeholder="<?php esc_attr_e( 'Answer', 'focusweb-ai-visibility' ); ?>" aria-label="<?php esc_attr_e( 'Answer', 'focusweb-ai-visibility' ); ?>"><?php echo esc_textarea( $answer ); ?></textarea>
			<button type="button" class="button-link button-link-delete focuaivi-faq-remove"><?php esc_html_e( 'Remove', 'focusweb-ai-visibility' ); ?></button>
		</div>
		<?php
	}

	private static function enqueue( $post_id ) {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;

		wp_register_script( 'focuaivi-schema-faq', plugins_url( 'assets/js/schema-faq.js', FOCUAIVI_PLUGIN_FILE ), array(), FOCUAIVI_VERSION, true );
		wp_localize_script(
			'focuaivi-schema-faq',
			'FOCUAIVI_FAQ',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'action'    => self::ACTION,
				'nonce'     => wp_create_nonce( self::ACTION ),
				'postId'    => (int) $post_id,
				'detecting' => __( 'Detecting…', 'focusweb-ai-visibility' ),
				'failed'    => __( 'The check could not be completed. Please try again.', 'focusweb-ai-visibility' ),
			)
		);
		wp_enqueue_script( 'focuaivi-schema-faq' );
	}
}
