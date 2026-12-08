<?php
/**
 * Editor box: GEO score and writing-style check by the GEO 360 service.
 *
 * Content leaves the site only when an editor clicks one of the two buttons on a connected site.
 * Results are stored in post meta and shown again without any further request.
 *
 * @package GEO_360_AI_Search_Toolkit
 */

defined( 'ABSPATH' ) || exit;

/**
 * GEO score / writing-style meta box.
 */
final class GK360_Analyzer {

	const META_GEO   = '_gk360_geo';
	const META_STYLE = '_gk360_style';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_box' ) );
		add_action( 'admin_post_gk360_geo', array( __CLASS__, 'run_geo' ) );
		add_action( 'admin_post_gk360_style', array( __CLASS__, 'run_style' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * Post types the box appears on.
	 *
	 * @return array
	 */
	public static function post_types() {
		return (array) apply_filters( 'gk360_analyzer_post_types', array( 'post', 'page' ) );
	}

	/**
	 * Admin stylesheet on editor screens.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function assets( $hook ) {
		if ( in_array( $hook, array( 'post.php', 'post-new.php', 'settings_page_geo-360-ai-search-toolkit' ), true ) ) {
			wp_enqueue_style( 'gk360-admin', GK360_URL . 'assets/admin.css', array(), GK360_VER );
		}
	}

	/**
	 * Capability needed to spend the site's service quota (filter `gk360_cham_quyen`).
	 *
	 * @return string
	 */
	public static function score_cap() {
		return (string) apply_filters( 'gk360_cham_quyen', 'edit_others_posts' );
	}

	/**
	 * Registers the meta box.
	 */
	public static function add_box() {
		add_meta_box( 'gk360-analyzer', __( 'GEO score & writing style', 'geo-360-ai-search-toolkit' ), array( __CLASS__, 'render_box' ), self::post_types(), 'side', 'default' );
	}

	/**
	 * Grade label and colour for a 0-100 score.
	 *
	 * @param int $v Score.
	 * @return array [label, colour]
	 */
	public static function grade( $v ) {
		if ( $v >= 85 ) {
			return array( __( 'Excellent', 'geo-360-ai-search-toolkit' ), '#12805c' );
		}
		if ( $v >= 70 ) {
			return array( __( 'Good', 'geo-360-ai-search-toolkit' ), '#2b7a3f' );
		}
		if ( $v >= 55 ) {
			return array( __( 'Fair', 'geo-360-ai-search-toolkit' ), '#8a5a00' );
		}
		if ( $v >= 40 ) {
			return array( __( 'Weak', 'geo-360-ai-search-toolkit' ), '#b34a00' );
		}
		return array( __( 'Poor', 'geo-360-ai-search-toolkit' ), '#b32d2e' );
	}

	/**
	 * Meta box output.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function render_box( $post ) {
		echo '<div class="gk360-box">';
		if ( ! GK360_Service::connected() ) {
			echo '<p>' . esc_html__( 'Score this post for AI search readiness against GEO criteria, and check its writing style. Free registration required.', 'geo-360-ai-search-toolkit' ) . '</p>';
			if ( current_user_can( 'manage_options' ) ) {
				printf( '<p><a class="button" href="%s">%s</a></p>', esc_url( GK360_Admin::url( 'service' ) ), esc_html__( 'Register for free', 'geo-360-ai-search-toolkit' ) );
			}
			echo '</div>';
			return;
		}

		self::flash( $post->ID );

		$geo = get_post_meta( $post->ID, self::META_GEO, true );
		if ( is_array( $geo ) && isset( $geo['score'] ) ) {
			list( $label, $color ) = self::grade( (int) $geo['score'] );
			printf(
				'<div class="gk360-score" style="color:%1$s">%2$d<span>/100</span></div><div class="gk360-grade" style="color:%1$s">%3$s</div>',
				esc_attr( $color ),
				(int) $geo['score'],
				esc_html( $label )
			);
			if ( ! empty( $geo['type'] ) ) {
				/* translators: %s: content type detected by the service. */
				echo '<p class="gk360-muted">' . esc_html( sprintf( __( 'Content type: %s', 'geo-360-ai-search-toolkit' ), $geo['type'] ) ) . '</p>';
			}
			if ( isset( $geo['natural'] ) ) {
				echo '<p class="gk360-muted">' . ( $geo['natural'] ? esc_html__( 'Natural writing: passed', 'geo-360-ai-search-toolkit' ) : esc_html__( 'Natural writing: shows machine-written patterns', 'geo-360-ai-search-toolkit' ) ) . '</p>';
			}
			foreach ( (array) ( $geo['tips'] ?? array() ) as $tip ) {
				echo '<p class="gk360-tip">' . esc_html( $tip ) . '</p>';
			}
			/* translators: %s: date and time of the last check. */
			echo '<p class="gk360-muted">' . esc_html( sprintf( __( 'Scored %s', 'geo-360-ai-search-toolkit' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $geo['time'] ) ) ) . '</p>';
		}

		$style = get_post_meta( $post->ID, self::META_STYLE, true );
		if ( is_array( $style ) && isset( $style['errors'] ) ) {
			echo '<hr><p><strong>' . esc_html__( 'Writing style', 'geo-360-ai-search-toolkit' ) . '</strong><br>';
			/* translators: 1: number of blocking issues, 2: number of warnings, 3: number of words. */
			echo esc_html( sprintf( __( '%1$d issues · %2$d warnings · %3$d words', 'geo-360-ai-search-toolkit' ), (int) $style['errors'], (int) $style['warnings'], (int) $style['words'] ) ) . '</p>';
			if ( ! empty( $style['items'] ) ) {
				echo '<ul class="gk360-list">';
				foreach ( (array) $style['items'] as $item ) {
					echo '<li>' . esc_html( $item ) . '</li>';
				}
				echo '</ul>';
			}
		}

		if ( ! current_user_can( self::score_cap() ) ) {
			echo '<p class="gk360-muted">' . esc_html__( 'Ask an editor or administrator to run GEO scoring and style checks.', 'geo-360-ai-search-toolkit' ) . '</p></div>';
			return;
		}
		$geo_url   = wp_nonce_url( admin_url( 'admin-post.php?action=gk360_geo&post_id=' . (int) $post->ID ), 'gk360_geo_' . $post->ID );
		$style_url = wp_nonce_url( admin_url( 'admin-post.php?action=gk360_style&post_id=' . (int) $post->ID ), 'gk360_style_' . $post->ID );
		printf(
			'<p class="gk360-actions"><a class="button button-primary" href="%s">%s</a> <a class="button" href="%s">%s</a></p>',
			esc_url( $geo_url ),
			esc_html__( 'Score GEO', 'geo-360-ai-search-toolkit' ),
			esc_url( $style_url ),
			esc_html__( 'Check style', 'geo-360-ai-search-toolkit' )
		);
		echo '<p class="gk360-muted">' . esc_html__( 'Save the post first. The saved title, content, meta description and focus keyword are sent to the GEO 360 service.', 'geo-360-ai-search-toolkit' ) . '</p>';
		echo '</div>';
	}

	/**
	 * Shows (once) the result message of the last action on this post.
	 *
	 * @param int $post_id Post ID.
	 */
	private static function flash( $post_id ) {
		$key = 'gk360_msg_' . get_current_user_id() . '_' . (int) $post_id;
		$msg = get_transient( $key );
		if ( is_array( $msg ) && ! empty( $msg['text'] ) ) {
			printf( '<div class="gk360-msg gk360-msg-%s">%s</div>', esc_attr( 'ok' === $msg['type'] ? 'ok' : 'err' ), esc_html( $msg['text'] ) );
			delete_transient( $key );
		}
	}

	/**
	 * Stores the message and returns to the editor.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $type    ok|err.
	 * @param string $text    Message.
	 */
	private static function back( $post_id, $type, $text ) {
		set_transient( 'gk360_msg_' . get_current_user_id() . '_' . (int) $post_id, array( 'type' => $type, 'text' => $text ), 300 );
		wp_safe_redirect( get_edit_post_link( $post_id, 'url' ) );
		exit;
	}

	/**
	 * Common checks for both actions. Returns the post.
	 *
	 * @param string $action Nonce action prefix.
	 * @return WP_Post
	 */
	private static function guard( $action ) {
		$post_id = isset( $_GET['post_id'] ) ? absint( wp_unslash( $_GET['post_id'] ) ) : 0;
		check_admin_referer( $action . '_' . $post_id );
		$post = $post_id ? get_post( $post_id ) : null;
		if ( ! $post || ! current_user_can( 'edit_post', $post_id ) || ! current_user_can( self::score_cap() ) || ! in_array( $post->post_type, self::post_types(), true ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'geo-360-ai-search-toolkit' ), '', array( 'response' => 403 ) );
		}
		return $post;
	}

	/**
	 * Remaining-quota note added to success messages.
	 *
	 * @param array $d Response.
	 * @return string
	 */
	private static function quota_note( $d ) {
		if ( ! isset( $d['con_lai_thang'] ) || null === $d['con_lai_thang'] ) {
			return '';
		}
		/* translators: %d: number of free checks left this month. */
		return ' ' . sprintf( _n( '%d free check left this month.', '%d free checks left this month.', (int) $d['con_lai_thang'], 'geo-360-ai-search-toolkit' ), (int) $d['con_lai_thang'] );
	}

	/**
	 * Score GEO action.
	 */
	public static function run_geo() {
		$post = self::guard( 'gk360_geo' );
		$id   = (int) $post->ID;
		$desc = (string) get_post_meta( $id, 'rank_math_description', true );
		if ( '' === $desc ) {
			$desc = (string) get_post_meta( $id, '_yoast_wpseo_metadesc', true );
		}
		if ( '' === $desc ) {
			$desc = (string) $post->post_excerpt;
		}
		$kw = (string) get_post_meta( $id, 'rank_math_focus_keyword', true );
		if ( '' === $kw ) {
			$kw = (string) get_post_meta( $id, '_yoast_wpseo_focuskw', true );
		}
		$d = GK360_Service::call(
			'/v1/cham-geo',
			array(
				'noi_dung' => (string) $post->post_content,
				'bai'      => array(
					'tieu_de' => get_the_title( $id ),
					'mo_ta'   => $desc,
					'tu_khoa' => $kw,
					'sua_luc' => (int) get_post_modified_time( 'U', true, $id ),
				),
			)
		);
		if ( is_wp_error( $d ) || empty( $d['ok'] ) || ! isset( $d['tong'] ) ) {
			self::back( $id, 'err', GK360_Service::error_text( $d ) );
		}
		$tips = array();
		$list = 'free' === ( $d['bac'] ?? 'free' ) ? array() : (array) ( $d['nen_lam_gi'] ?? array() );
		foreach ( array_slice( $list, 0, 5 ) as $t ) {
			if ( is_scalar( $t ) ) {
				$tips[] = sanitize_text_field( (string) $t );
			}
		}
		$result = array(
			'score' => max( 0, min( 100, (int) $d['tong'] ) ),
			'type'  => sanitize_text_field( (string) ( $d['ten_loai'] ?? '' ) ),
			'tips'  => $tips,
			'time'  => time(),
		);
		if ( isset( $d['dau_may'] ) && is_array( $d['dau_may'] ) && isset( $d['dau_may']['dat'] ) ) {
			$result['natural'] = (bool) $d['dau_may']['dat'];
		}
		update_post_meta( $id, self::META_GEO, $result );
		self::back( $id, 'ok', __( 'GEO score updated.', 'geo-360-ai-search-toolkit' ) . self::quota_note( $d ) );
	}

	/**
	 * Plain text with one paragraph per line, headings marked with "##".
	 *
	 * @param string $html Post content.
	 * @return string
	 */
	private static function to_text( $html ) {
		$html = (string) preg_replace( '#<h[2-6][^>]*>#i', "\n## ", $html );
		$html = (string) preg_replace( '#</(p|div|li|h[1-6]|tr|blockquote)>|<br\s*/?>#i', "\n", $html );
		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
		return trim( (string) preg_replace( "/\n{3,}/", "\n\n", $text ) );
	}

	/**
	 * Check style action.
	 */
	public static function run_style() {
		$post = self::guard( 'gk360_style' );
		$id   = (int) $post->ID;
		$text = self::to_text( $post->post_content );
		if ( '' === $text ) {
			self::back( $id, 'err', __( 'The post has no content to check.', 'geo-360-ai-search-toolkit' ) );
		}
		$d = GK360_Service::call(
			'/v1/soi-van-phong',
			array(
				'noi_dung' => "# " . get_the_title( $id ) . "\n\n" . $text,
				'site'     => '',
			)
		);
		if ( is_wp_error( $d ) || empty( $d['ok'] ) ) {
			self::back( $id, 'err', GK360_Service::error_text( $d ) );
		}
		$items = array();
		foreach ( array_merge( (array) ( $d['loi_chan'] ?? array() ), (array) ( $d['canh_bao'] ?? array() ) ) as $it ) {
			if ( is_array( $it ) && ! empty( $it['vi_sao'] ) ) {
				$items[] = sanitize_text_field( (string) $it['vi_sao'] . ( empty( $it['trich'] ) ? '' : ' — ' . (string) $it['trich'] ) );
			}
			if ( count( $items ) >= 20 ) {
				break;
			}
		}
		$errors   = isset( $d['so_loi_chan'] ) ? (int) $d['so_loi_chan'] : count( (array) ( $d['loi_chan'] ?? array() ) );
		$warnings = isset( $d['so_canh_bao'] ) ? (int) $d['so_canh_bao'] : count( (array) ( $d['canh_bao'] ?? array() ) );
		update_post_meta(
			$id,
			self::META_STYLE,
			array(
				'errors'   => $errors,
				'warnings' => $warnings,
				'words'    => (int) ( $d['so_tu'] ?? 0 ),
				'items'    => $items,
				'time'     => time(),
			)
		);
		self::back( $id, 'ok', __( 'Writing style checked.', 'geo-360-ai-search-toolkit' ) . self::quota_note( $d ) );
	}
}
