<?php
/**
 * Duplicate-schema check.
 *
 * Loads a published page the way a visitor or crawler gets it, reads every
 * JSON-LD block in it — whichever plugin, theme or page builder printed it —
 * and reports when the same thing is described twice (two WebPage nodes, two
 * FAQPage nodes, the same @id defined twice, …). The last result is kept in a
 * post meta field so the Schema Browser can show it without loading anything.
 *
 * @package AI_Visibility
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FOCUAIVI_Schema_Check {

	const ACTION     = 'focuaivi_schema_check';
	const META_CHECK = '_focuaivi_schema_check';

	public static function init() {
		add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'handle_ajax' ) );
		add_action( 'save_post', array( __CLASS__, 'forget' ) );
	}

	/**
	 * Node types that a page should have only once. Types in one group count
	 * together (a page cannot be an AboutPage and a WebPage at the same time).
	 *
	 * @return array<string,string[]>
	 */
	private static function groups() {
		return array(
			'WebPage'        => array( 'WebPage', 'AboutPage', 'ContactPage', 'CollectionPage', 'ItemPage', 'ProfilePage' ),
			'WebSite'        => array( 'WebSite' ),
			'FAQPage'        => array( 'FAQPage' ),
			'BreadcrumbList' => array( 'BreadcrumbList' ),
			'Article'        => array( 'Article', 'BlogPosting', 'NewsArticle', 'TechArticle' ),
			'Organization'   => array( 'Organization' ),
		);
	}

	/**
	 * Which plugin printed a JSON-LD block, judged by the class its SEO plugin
	 * puts on the <script> tag; this plugin marks its own.
	 *
	 * @param string $attrs Attribute text of the <script> tag.
	 * @return string focuaivi | yoast | rankmath | aioseo | other
	 */
	private static function source_of( $attrs ) {
		$map = array(
			'focuaivi-schema'    => 'focuaivi',
			'yoast-schema-graph' => 'yoast',
			'rank-math-schema'   => 'rankmath',
			'aioseo-schema'      => 'aioseo',
		);
		foreach ( $map as $needle => $source ) {
			if ( false !== stripos( $attrs, $needle ) ) {
				return $source;
			}
		}
		return 'other';
	}

	/**
	 * One field from each row (kept local so analyze() runs without WordPress loaded).
	 *
	 * @param array  $rows  Rows.
	 * @param string $field Key to take from each row.
	 * @return array
	 */
	private static function pluck( $rows, $field ) {
		$out = array();
		foreach ( $rows as $row ) {
			$out[] = $row[ $field ];
		}
		return $out;
	}

	/**
	 * Read the JSON-LD in an HTML document and find what is described twice.
	 * Pure function: no WordPress calls, so it can be tested on saved pages.
	 *
	 * @param string $html Page HTML.
	 * @return array {status: 'ok'|'duplicates'|'none', blocks: array, issues: array}
	 */
	public static function analyze( $html ) {
		$blocks = array();
		$nodes  = array();
		$faq    = array();
		$kinds  = array(); // What the page itself is described as (WebPage family and Article family).

		if ( preg_match_all( '#<script\b([^>]*)>(.*?)</script>#is', (string) $html, $found, PREG_SET_ORDER ) ) {
			foreach ( $found as $match ) {
				if ( ! preg_match( '#type\s*=\s*["\']application/ld\+json["\']#i', $match[1] ) ) {
					continue;
				}
				$source = self::source_of( $match[1] );
				$index  = count( $blocks ) + 1;
				$data   = json_decode( trim( $match[2] ), true );

				if ( ! is_array( $data ) ) {
					$blocks[] = array( 'source' => $source, 'valid' => false, 'nodes' => 0 );
					continue;
				}

				if ( isset( $data['@graph'] ) && is_array( $data['@graph'] ) ) {
					$list = $data['@graph'];
				} elseif ( array_keys( $data ) === range( 0, count( $data ) - 1 ) ) {
					$list = $data;
				} else {
					$list = array( $data );
				}

				$count = 0;
				foreach ( $list as $node ) {
					if ( ! is_array( $node ) || empty( $node['@type'] ) ) {
						continue; // A bare reference such as {"@id": "…"} defines nothing.
					}
					++$count;
					if ( in_array( 'FAQPage', (array) $node['@type'], true ) ) {
						$faq[] = self::faq_summary( $node, $source );
					}
					$page_like = array_values( array_intersect( array_values( array_filter( (array) $node['@type'], 'is_string' ) ), array_merge( self::groups()['WebPage'], self::groups()['Article'] ) ) );
					if ( array() !== $page_like ) {
						$kinds[] = array( 'type' => $page_like[0], 'source' => $source );
					}
					$nodes[] = array(
						'block'  => $index,
						'source' => $source,
						'types'  => array_values( array_filter( (array) $node['@type'], 'is_string' ) ),
						'id'     => isset( $node['@id'] ) && is_string( $node['@id'] ) ? $node['@id'] : '',
					);
				}
				$blocks[] = array( 'source' => $source, 'valid' => true, 'nodes' => $count );
			}
		}

		$issues    = array();
		$explained = array();

		foreach ( self::groups() as $group => $types ) {
			$hits = array();
			foreach ( $nodes as $i => $node ) {
				if ( array_intersect( $node['types'], $types ) ) {
					$hits[ $i ] = $node;
				}
			}
			if ( count( $hits ) < 2 ) {
				continue;
			}
			foreach ( array_keys( $hits ) as $i ) {
				$explained[ $i ] = true;
			}
			$issues[] = array(
				'kind'    => 'type',
				'name'    => $group,
				'count'   => count( $hits ),
				'sources' => array_values( array_unique( self::pluck( $hits, 'source' ) ) ),
			);
		}

		$by_id = array();
		foreach ( $nodes as $i => $node ) {
			if ( '' !== $node['id'] ) {
				$by_id[ $node['id'] ][ $i ] = $node;
			}
		}
		foreach ( $by_id as $id => $defs ) {
			if ( count( $defs ) < 2 || array_intersect_key( $defs, $explained ) ) {
				continue;
			}
			$issues[] = array(
				'kind'    => 'id',
				'name'    => $id,
				'count'   => count( $defs ),
				'sources' => array_values( array_unique( self::pluck( $defs, 'source' ) ) ),
			);
		}

		foreach ( $blocks as $block ) {
			if ( ! $block['valid'] ) {
				$issues[] = array( 'kind' => 'invalid', 'name' => '', 'count' => 1, 'sources' => array( $block['source'] ) );
			}
		}

		if ( array() === $blocks ) {
			$status = 'none';
		} else {
			$status = array() === $issues ? 'ok' : 'duplicates';
		}

		return array(
			'status' => $status,
			'blocks' => $blocks,
			'issues' => $issues,
			'faq'    => $faq,
			'page_types' => $kinds,
		);
	}

	/**
	 * How many questions a FAQPage node has and how many of them are usable
	 * (a question text and an answer text, which is what search engines require).
	 *
	 * @param array  $node   The FAQPage node.
	 * @param string $source Key from source_of().
	 * @return array {source: string, questions: int, bad: int}
	 */
	private static function faq_summary( $node, $source ) {
		$entities = isset( $node['mainEntity'] ) ? $node['mainEntity'] : array();
		if ( isset( $entities['@type'] ) ) {
			$entities = array( $entities );
		}
		$total = 0;
		$bad   = 0;
		foreach ( (array) $entities as $entity ) {
			++$total;
			$answer = ( is_array( $entity ) && isset( $entity['acceptedAnswer'] ) ) ? $entity['acceptedAnswer'] : array();
			if ( isset( $answer[0] ) ) {
				$answer = $answer[0];
			}
			$name = ( is_array( $entity ) && isset( $entity['name'] ) && is_string( $entity['name'] ) ) ? trim( $entity['name'] ) : '';
			$text = ( is_array( $answer ) && isset( $answer['text'] ) && is_string( $answer['text'] ) ) ? trim( $answer['text'] ) : '';
			if ( '' === $name || '' === $text ) {
				++$bad;
			}
		}
		return array( 'source' => $source, 'questions' => $total, 'bad' => $bad );
	}

	/**
	 * One line per FAQPage on the page (or one line saying there is none).
	 *
	 * @param array $faq analyze()['faq'].
	 * @return string Escaped markup.
	 */
	private static function render_faq( $faq ) {
		$green = 'color:#1a7f37;font-weight:600';
		$amber = 'color:#b45309;font-weight:600';
		if ( empty( $faq ) ) {
			return '<span style="' . esc_attr( $amber ) . '">' . esc_html__( 'No FAQPage found on the live page. Add one in the "FAQ schema (FAQPage)" section of this page\'s editor.', 'focusweb-ai-visibility' ) . '</span><br />';
		}
		$out = '';
		foreach ( $faq as $item ) {
			$source = self::source_label( $item['source'] );
			if ( 0 === (int) $item['questions'] ) {
				/* translators: %s: the plugin or builder that outputs the FAQPage. */
				$text  = sprintf( __( 'The FAQPage from %s has no questions.', 'focusweb-ai-visibility' ), $source );
				$style = $amber;
			} elseif ( (int) $item['bad'] > 0 ) {
				/* translators: 1: plugin or builder that outputs the FAQPage, 2: number of broken questions, 3: total number of questions. */
				$text  = sprintf( __( 'The FAQPage from %1$s is incomplete: %2$d of %3$d questions have no question text or no answer.', 'focusweb-ai-visibility' ), $source, (int) $item['bad'], (int) $item['questions'] );
				$style = $amber;
			} else {
				/* translators: 1: number of questions, 2: plugin or builder that outputs the FAQPage. */
				$text  = sprintf( __( 'FAQPage found and valid: %1$d questions, from %2$s.', 'focusweb-ai-visibility' ), (int) $item['questions'], $source );
				$style = $green;
			}
			$out .= '<span style="' . esc_attr( $style ) . '">' . esc_html( $text ) . '</span><br />';
		}
		return $out;
	}

	/**
	 * Load the published page as a visitor gets it.
	 *
	 * @param int $post_id Post ID.
	 * @return array {ok: bool, html?: string, error?: string, detail?: string|int}
	 */
	public static function fetch_html( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || 'publish' !== $post->post_status ) {
			return array( 'ok' => false, 'error' => 'unpublished' );
		}
		if ( ! empty( $post->post_password ) ) {
			return array( 'ok' => false, 'error' => 'password' );
		}

		// The address is this site's own permalink, never user input. Like WordPress's own
		// loopback requests, certificate checks follow the core "https_local_ssl_verify" filter.
		$response = wp_remote_get(
			get_permalink( $post ),
			array(
				'timeout'    => 12,
				'redirection' => 3,
				'user-agent' => 'FocusWeb-AI-Visibility-SchemaCheck/' . FOCUAIVI_VERSION,
				'sslverify'  => (bool) apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter, used on purpose so loopback requests follow the site's own setting.
			)
		);
		if ( is_wp_error( $response ) ) {
			return array( 'ok' => false, 'error' => 'request', 'detail' => $response->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			return array( 'ok' => false, 'error' => 'http', 'detail' => $code );
		}
		return array( 'ok' => true, 'html' => (string) wp_remote_retrieve_body( $response ) );
	}

	/**
	 * Check a page now and remember the result.
	 *
	 * @param int $post_id Post ID.
	 * @return array analyze() result plus 'checked_at', or an error array.
	 */
	public static function check( $post_id ) {
		$fetched = self::fetch_html( $post_id );
		if ( empty( $fetched['ok'] ) ) {
			return array( 'status' => 'error' ) + $fetched;
		}
		$result               = self::analyze( $fetched['html'] );
		$result['checked_at'] = time();

		// No FAQPage but visible questions (an accordion, <details>): worth offering one.
		if ( array() === $result['faq'] ) {
			$found = FOCUAIVI_Schema_Faq::detect( $fetched['html'] );
			if ( 'markup' === $found['method'] && array() !== $found['items'] ) {
				$result['faq_opportunity'] = count( $found['items'] );
			}
		}
		update_post_meta( $post_id, self::META_CHECK, $result );
		return $result;
	}

	/**
	 * Last stored result for a post, or null.
	 *
	 * @param int $post_id Post ID.
	 * @return array|null
	 */
	public static function last_result( $post_id ) {
		$stored = get_post_meta( $post_id, self::META_CHECK, true );
		return ( is_array( $stored ) && isset( $stored['status'] ) ) ? $stored : null;
	}

	/**
	 * A stored result describes the page as it was; once the page or its schema
	 * is saved it no longer applies.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function forget( $post_id ) {
		delete_post_meta( $post_id, self::META_CHECK );
	}

	public static function handle_ajax() {
		check_ajax_referer( self::ACTION, 'nonce' );

		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to check this page.', 'focusweb-ai-visibility' ) ), 403 );
		}

		wp_send_json_success( array( 'html' => self::render( self::check( $post_id ) ) ) );
	}

	/**
	 * Human name of a source.
	 *
	 * @param string $source Key from source_of().
	 * @return string
	 */
	public static function source_label( $source ) {
		switch ( $source ) {
			case 'focuaivi':
				return __( 'This plugin', 'focusweb-ai-visibility' );
			case 'yoast':
				return 'Yoast SEO';
			case 'rankmath':
				return 'Rank Math';
			case 'aioseo':
				return 'All in One SEO';
		}
		return __( 'Another plugin, theme or page builder', 'focusweb-ai-visibility' );
	}

	/**
	 * Markup for a result: escaped, safe to insert as HTML.
	 *
	 * @param array|null $result check() or last_result() output.
	 * @return string
	 */
	public static function render( $result ) {
		if ( ! is_array( $result ) || empty( $result['status'] ) ) {
			return '';
		}

		$green = 'color:#1a7f37;font-weight:600';
		$amber = 'color:#b45309;font-weight:600';
		$grey  = 'color:#787c82';

		switch ( $result['status'] ) {
			case 'error':
				$detail = isset( $result['detail'] ) ? $result['detail'] : '';
				switch ( isset( $result['error'] ) ? $result['error'] : '' ) {
					case 'unpublished':
						$text = __( 'Only published pages can be checked.', 'focusweb-ai-visibility' );
						break;
					case 'password':
						$text = __( 'Password-protected pages cannot be checked.', 'focusweb-ai-visibility' );
						break;
					case 'http':
						/* translators: %d: HTTP status code, e.g. 403 or 503. */
						$text = sprintf( __( 'The page answered with HTTP %d, so it could not be checked.', 'focusweb-ai-visibility' ), (int) $detail );
						break;
					default:
						/* translators: %s: the technical reason the request failed. */
						$text = sprintf( __( 'The page could not be loaded: %s', 'focusweb-ai-visibility' ), wp_strip_all_tags( (string) $detail ) );
				}
				return '<span style="' . esc_attr( $amber ) . '">' . esc_html( $text ) . '</span>';

			case 'none':
				$line = '<span style="' . esc_attr( $grey ) . '">' . esc_html__( 'No schema was found on the live page.', 'focusweb-ai-visibility' ) . '</span>';
				break;

			case 'ok':
				/* translators: %d: number of JSON-LD blocks found on the page. */
				$text = sprintf( __( 'No duplicates found (schema blocks on the page: %d).', 'focusweb-ai-visibility' ), count( $result['blocks'] ) );
				$line = '<span style="' . esc_attr( $green ) . '">' . esc_html( $text ) . '</span>';
				break;

			default:
				$items = '';
				foreach ( $result['issues'] as $issue ) {
					$sources = implode( ', ', array_map( array( __CLASS__, 'source_label' ), $issue['sources'] ) );
					if ( 'type' === $issue['kind'] ) {
						/* translators: 1: schema type such as WebPage or FAQPage, 2: how many times it appears, 3: list of the plugins or builders that output it. */
						$text = sprintf( __( '%1$s is output %2$d times, by: %3$s.', 'focusweb-ai-visibility' ), $issue['name'], (int) $issue['count'], $sources );
					} elseif ( 'id' === $issue['kind'] ) {
						/* translators: 1: the @id value, 2: how many times it is defined, 3: list of the plugins or builders that define it. */
						$text = sprintf( __( 'The same @id (%1$s) is defined %2$d times, by: %3$s.', 'focusweb-ai-visibility' ), $issue['name'], (int) $issue['count'], $sources );
					} else {
						/* translators: %s: the plugin or builder whose schema block is broken. */
						$text = sprintf( __( 'A schema block from %s is not valid JSON.', 'focusweb-ai-visibility' ), $sources );
					}
					$items .= '<li>' . esc_html( $text ) . '</li>';
				}
				$line  = '<span style="' . esc_attr( $amber ) . '">' . esc_html__( 'Duplicate schema found:', 'focusweb-ai-visibility' ) . '</span>';
				$line .= '<ul style="margin:4px 0 4px 18px;list-style:disc">' . $items . '</ul>';
				$line .= '<span style="' . esc_attr( $grey ) . '">' . esc_html__( 'Search engines may ignore or flag a page that describes the same thing twice. Switch off the schema in one of these sources (for example the schema option of a page-builder widget or of your SEO plugin), or use Custom JSON-LD to replace all schema on this page.', 'focusweb-ai-visibility' ) . '</span>';
		}

		$head = '';
		if ( ! empty( $result['page_types'] ) ) {
			$named = array();
			foreach ( $result['page_types'] as $kind ) {
				$named[] = $kind['type'] . ' (' . self::source_label( $kind['source'] ) . ')';
			}
			/* translators: %s: what the page is described as on the live page, with the plugin that outputs it, e.g. "AboutPage (Yoast SEO)". */
			$head .= '<span>' . esc_html( sprintf( __( 'Page type on the live page: %s.', 'focusweb-ai-visibility' ), implode( ', ', $named ) ) ) . '</span><br />';
		}
		if ( isset( $result['faq'] ) ) { // Results stored by version 1.5.0 builds before the FAQ line existed have no 'faq' key.
			$head .= self::render_faq( $result['faq'] );
			if ( ! empty( $result['faq_opportunity'] ) ) {
				/* translators: %d: number of question-and-answer items found in the page's content. */
				$head .= '<span style="' . esc_attr( $amber ) . '">' . esc_html( sprintf( __( 'Possible FAQ content found (questions: %d) but the page has no FAQPage. Add one in the "FAQ schema (FAQPage)" section of this page\'s editor.', 'focusweb-ai-visibility' ), (int) $result['faq_opportunity'] ) ) . '</span><br />';
			}
		}
		$line = $head . $line;

		if ( ! empty( $result['checked_at'] ) ) {
			/* translators: %s: date and time of the last check. */
			$when  = sprintf( __( 'Checked %s', 'focusweb-ai-visibility' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $result['checked_at'] ) );
			$line .= '<br /><span style="' . esc_attr( $grey ) . ';font-size:11px">' . esc_html( $when ) . '</span>';
		}
		return $line;
	}

	/**
	 * Button + result area shared by the Schema Browser rows and the page editor.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function render_control( $post_id ) {
		self::enqueue();
		$target = 'focuaivi-check-' . (int) $post_id;
		?>
		<button type="button" class="button button-small focuaivi-check-btn" data-post-id="<?php echo esc_attr( $post_id ); ?>" data-target="<?php echo esc_attr( $target ); ?>"><?php esc_html_e( 'Check live page', 'focusweb-ai-visibility' ); ?></button>
		<div id="<?php echo esc_attr( $target ); ?>" aria-live="polite" style="white-space:normal;max-width:340px;margin-top:6px;font-size:12px"><?php echo wp_kses_post( self::render( self::last_result( $post_id ) ) ); ?></div>
		<?php
	}

	private static function enqueue() {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;

		wp_register_script( 'focuaivi-schema-check', plugins_url( 'assets/js/schema-check.js', FOCUAIVI_PLUGIN_FILE ), array(), FOCUAIVI_VERSION, true );
		wp_localize_script(
			'focuaivi-schema-check',
			'FOCUAIVI_SCHEMA_CHECK',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'action'   => self::ACTION,
				'nonce'    => wp_create_nonce( self::ACTION ),
				'checking' => __( 'Checking…', 'focusweb-ai-visibility' ),
				'failed'   => __( 'The check could not be completed. Please try again.', 'focusweb-ai-visibility' ),
			)
		);
		wp_enqueue_script( 'focuaivi-schema-check' );
	}
}
