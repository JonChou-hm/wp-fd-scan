<?php
/**
 * Site scan: runs the "Check live page" on the published pages and posts, one
 * after another, and lists what needs attention (duplicate schema, a broken
 * FAQPage, a page with FAQ content but no FAQPage, a page that could not be
 * loaded). Read-only: it only loads your own pages.
 *
 * The browser drives it page by page (one request per page), so a long site never
 * hits a PHP time limit. Each result is stored with the page, like a single check,
 * and is shown again in the Schema Browser rows.
 *
 * @package AI_Visibility
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FOCUAIVI_Schema_Scan {

	const ACTION_LIST = 'focuaivi_scan_list';
	const ACTION_PAGE = 'focuaivi_scan_page';
	const LIMIT       = 100;

	public static function init() {
		add_action( 'wp_ajax_' . self::ACTION_LIST, array( __CLASS__, 'handle_list' ) );
		add_action( 'wp_ajax_' . self::ACTION_PAGE, array( __CLASS__, 'handle_page' ) );
	}

	/**
	 * How many pages a scan covers at most.
	 *
	 * @return int
	 */
	public static function limit() {
		$limit = (int) apply_filters( 'focuaivi_scan_limit', self::LIMIT );
		return max( 1, min( 500, $limit ) );
	}

	/**
	 * The pages to scan: the static front page first, then the most recently
	 * changed published pages and posts that are not password protected.
	 *
	 * @return int[]
	 */
	public static function ids() {
		$limit = self::limit();
		$ids   = array();

		$front = (int) get_option( 'page_on_front' );
		if ( $front > 0 && 'publish' === get_post_status( $front ) && in_array( get_post_type( $front ), FOCUAIVI_Schema::post_types(), true ) ) {
			$ids[] = $front;
		}

		$found = get_posts(
			array(
				'post_type'     => FOCUAIVI_Schema::post_types(),
				'post_status'   => 'publish',
				'has_password'  => false,
				'numberposts'   => $limit,
				'orderby'       => 'modified',
				'order'         => 'DESC',
				'fields'        => 'ids',
				'no_found_rows' => true,
			)
		);
		foreach ( $found as $id ) {
			if ( ! in_array( (int) $id, $ids, true ) ) {
				$ids[] = (int) $id;
			}
		}
		return array_slice( $ids, 0, $limit );
	}

	/**
	 * Does a stored result call for the owner's attention?
	 *
	 * @param array $result FOCUAIVI_Schema_Check::check() output.
	 * @return array {problem: bool, faq: bool}
	 */
	public static function verdict( $result ) {
		$problem = false;
		if ( ! is_array( $result ) || ! isset( $result['status'] ) || in_array( $result['status'], array( 'error', 'duplicates' ), true ) ) {
			$problem = true;
		} elseif ( ! empty( $result['faq'] ) ) {
			foreach ( $result['faq'] as $faq ) {
				if ( 0 === (int) $faq['questions'] || (int) $faq['bad'] > 0 ) {
					$problem = true;
				}
			}
		}
		return array(
			'problem' => $problem,
			'faq'     => is_array( $result ) && ! empty( $result['faq_opportunity'] ),
		);
	}

	/**
	 * Escaped table row for one page.
	 *
	 * @param WP_Post $post   Page.
	 * @param array   $result Check result.
	 * @return string
	 */
	public static function render_row( $post, $result ) {
		$edit = get_edit_post_link( $post->ID, 'raw' );
		$name = '' !== trim( (string) $post->post_title ) ? $post->post_title : (string) get_permalink( $post );
		$cell = $edit
			? '<a href="' . esc_url( $edit . '#focuaivi-schema-editor' ) . '">' . esc_html( $name ) . '</a>'
			: esc_html( $name );
		$cell .= '<br /><span style="color:#787c82;font-size:11px;word-break:break-all">' . esc_html( (string) wp_parse_url( get_permalink( $post ), PHP_URL_PATH ) ) . '</span>';
		return '<tr><td style="vertical-align:top">' . $cell . '</td><td style="vertical-align:top;font-size:12px">' . FOCUAIVI_Schema_Check::render( $result ) . '</td></tr>';
	}

	public static function handle_list() {
		check_ajax_referer( self::ACTION_LIST, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to check this page.', 'focusweb-ai-visibility' ) ), 403 );
		}
		wp_send_json_success( array( 'ids' => self::ids() ) );
	}

	public static function handle_page() {
		check_ajax_referer( self::ACTION_LIST, 'nonce' );

		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		if ( ! $post_id || ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to check this page.', 'focusweb-ai-visibility' ) ), 403 );
		}
		$post = get_post( $post_id );
		if ( ! $post || ! in_array( $post->post_type, FOCUAIVI_Schema::post_types(), true ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to check this page.', 'focusweb-ai-visibility' ) ), 403 );
		}

		$result  = FOCUAIVI_Schema_Check::check( $post_id );
		$verdict = self::verdict( $result );
		wp_send_json_success(
			array(
				'row'     => self::render_row( $post, $result ),
				'problem' => $verdict['problem'],
				'faq'     => $verdict['faq'],
			)
		);
	}

	/**
	 * The panel shown above the Schema Browser table.
	 */
	public static function render_panel() {
		self::enqueue();
		?>
		<div class="focuaivi-scan" style="max-width:760px;margin:0 0 16px;padding:10px 14px;background:#fff;border:1px solid #dcdcde;border-radius:4px">
			<strong><?php esc_html_e( 'Site scan', 'focusweb-ai-visibility' ); ?></strong>
			<p class="description" style="margin:4px 0 8px">
				<?php
				/* translators: %d: the largest number of pages one scan checks. */
				echo esc_html( sprintf( __( 'Checks the live page of each published page and post (up to %d), one after another, and lists what needs attention. It only reads your pages; it changes nothing.', 'focusweb-ai-visibility' ), self::limit() ) );
				?>
			</p>
			<button type="button" class="button focuaivi-scan-btn"><?php esc_html_e( 'Scan site', 'focusweb-ai-visibility' ); ?></button>
			<span class="focuaivi-scan-status" aria-live="polite" style="margin-inline-start:8px"></span>
			<table class="widefat striped focuaivi-scan-table" style="display:none;margin-top:10px">
				<thead><tr><th><?php esc_html_e( 'Page', 'focusweb-ai-visibility' ); ?></th><th><?php esc_html_e( 'Result', 'focusweb-ai-visibility' ); ?></th></tr></thead>
				<tbody></tbody>
			</table>
		</div>
		<?php
	}

	private static function enqueue() {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;

		wp_register_script( 'focuaivi-schema-scan', plugins_url( 'assets/js/schema-scan.js', FOCUAIVI_PLUGIN_FILE ), array(), FOCUAIVI_VERSION, true );
		wp_localize_script(
			'focuaivi-schema-scan',
			'FOCUAIVI_SCAN',
			array(
				'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
				'actionList' => self::ACTION_LIST,
				'actionPage' => self::ACTION_PAGE,
				'nonce'      => wp_create_nonce( self::ACTION_LIST ),
				/* translators: 1: number of the page being scanned, 2: total number of pages. The script fills them in. */
				'progress'   => __( 'Scanning %1$d of %2$d…', 'focusweb-ai-visibility' ),
				/* translators: 1: pages checked, 2: pages with problems, 3: pages with a possible FAQ to add. The script fills them in. */
				'done'       => __( 'Scan finished: %1$d pages checked, %2$d with problems, %3$d with a possible FAQ to add.', 'focusweb-ai-visibility' ),
				'none'       => __( 'No pages to scan.', 'focusweb-ai-visibility' ),
				'failed'     => __( 'The check could not be completed. Please try again.', 'focusweb-ai-visibility' ),
			)
		);
		wp_enqueue_script( 'focuaivi-schema-scan' );
	}
}
