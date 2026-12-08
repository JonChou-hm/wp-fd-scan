<?php
/**
 * 区块编辑器侧栏脚本。
 *
 * @package Lesending
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Lesending_Editor {

	/**
	 * @var Lesending_Editor|null
	 */
	private static $instance = null;

	/**
	 * @return Lesending_Editor
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue' ) );
		add_action( 'add_meta_boxes', array( $this, 'register_classic_metabox' ) );
		add_action( 'save_post_post', array( $this, 'save_classic_meta' ), 5, 2 );
		add_action( 'add_meta_boxes', array( $this, 'register_log_metabox' ) );
	}

	/**
	 * 经典编辑器：侧栏 Meta Box。
	 */
	public function register_classic_metabox() {
		if ( ! Lesending_Plugin::is_remote_enabled() || ! current_user_can( 'publish_posts' ) ) {
			return;
		}
		add_meta_box(
			'lesending-remote',
			__( 'Lesending 远程发布', 'lesending' ),
			array( $this, 'render_classic_metabox' ),
			'post',
			'side',
			'default'
		);
	}

	/**
	 * 同步记录（区块与经典编辑器均可查看）。
	 */
	public function register_log_metabox() {
		add_meta_box(
			'lesending-log',
			__( 'Lesending 同步记录', 'lesending' ),
			array( $this, 'render_log_metabox' ),
			'post',
			'normal',
			'low'
		);
	}

	/**
	 * @param \WP_Post $post 文章。
	 */
	public function render_classic_metabox( $post ) {
		wp_nonce_field( 'lesending_classic_save', 'lesending_classic_nonce' );
		$mode     = get_post_meta( $post->ID, '_lesending_target_mode', true );
		$sel      = get_post_meta( $post->ID, '_lesending_remote_site_ids', true );
		$sel      = is_array( $sel ) ? $sel : array();
		$sites    = Lesending_Plugin::get_public_site_list();
		$modes    = array(
			'local_only'         => __( '仅本网站', 'lesending' ),
			'local_and_remote'   => __( '本网站 + 远程站点', 'lesending' ),
			'remote_only'        => __( '仅远程站点（成功后本地改草稿）', 'lesending' ),
		);
		if ( empty( $sites ) ) {
			echo '<p>' . esc_html__( '请先在「设置 → Lesending」中添加远程站点。', 'lesending' ) . '</p>';
			return;
		}
		echo '<p><label for="lesending_target_mode">' . esc_html__( '发布范围', 'lesending' ) . '</label></p>';
		echo '<select name="lesending_target_mode" id="lesending_target_mode" style="width:100%">';
		foreach ( $modes as $val => $label ) {
			printf(
				'<option value="%s"%s>%s</option>',
				esc_attr( $val ),
				selected( $mode, $val, false ),
				esc_html( $label )
			);
		}
		echo '</select>';
		echo '<p style="margin-top:10px">' . esc_html__( '远程目标', 'lesending' ) . '</p>';
		foreach ( $sites as $s ) {
			if ( empty( $s['enabled'] ) ) {
				continue;
			}
			printf(
				'<label style="display:block;margin:4px 0"><input type="checkbox" name="lesending_remote_site_ids[]" value="%s"%s /> %s</label>',
				esc_attr( $s['id'] ),
				checked( in_array( (string) $s['id'], array_map( 'strval', $sel ), true ), true, false ),
				esc_html( $s['name'] ? $s['name'] : $s['url'] )
			);
		}
	}

	/**
	 * @param \WP_Post $post 文章。
	 */
	public function render_log_metabox( $post ) {
		$raw = get_post_meta( $post->ID, '_lesending_last_sync_log', true );
		$at  = (int) get_post_meta( $post->ID, '_lesending_last_sync_at', true );
		if ( ! is_string( $raw ) || $raw === '' ) {
			echo '<p>' . esc_html__( '尚无同步记录。', 'lesending' ) . '</p>';
			return;
		}
		$data = json_decode( $raw, true );
		if ( $at > 0 ) {
			echo '<p><strong>' . esc_html__( '最近同步时间', 'lesending' ) . ':</strong> ' . esc_html( wp_date( get_option( 'date_format' ) . ' H:i', $at ) ) . '</p>';
		}
		if ( is_array( $data ) && isset( $data['sites'] ) && is_array( $data['sites'] ) ) {
			echo '<ul style="list-style:disc;padding-left:18px">';
			foreach ( $data['sites'] as $sid => $row ) {
				$lab = (string) $sid;
				foreach ( Lesending_Plugin::get_public_site_list() as $ps ) {
					if ( isset( $ps['id'] ) && (string) $ps['id'] === (string) $sid ) {
						$lab = $ps['name'] ? $ps['name'] : $ps['url'];
						break;
					}
				}
				$ok   = ! empty( $row['ok'] );
				printf(
					'<li><strong>%s</strong> — %s<br><span class="description">%s</span></li>',
					esc_html( $lab ),
					$ok ? '<span style="color:green">' . esc_html__( '成功', 'lesending' ) . '</span>' : '<span style="color:#b32d2e">' . esc_html__( '失败', 'lesending' ) . '</span>',
					esc_html( isset( $row['message'] ) ? (string) $row['message'] : '' )
				);
			}
			echo '</ul>';
			return;
		}
		echo '<pre style="white-space:pre-wrap">' . esc_html( $raw ) . '</pre>';
	}

	/**
	 * @param int     $post_id 文章 ID。
	 * @param \WP_Post $post    文章对象。
	 */
	public function save_classic_meta( $post_id, $post ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		if ( ! Lesending_Plugin::is_remote_enabled() ) {
			return;
		}
		if ( ! isset( $_POST['lesending_classic_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['lesending_classic_nonce'] ) ), 'lesending_classic_save' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		// 无发布权限者不可选择远程目标（避免触发使用管理员存储凭据的同步）。
		if ( ! current_user_can( 'publish_posts' ) ) {
			update_post_meta( $post_id, '_lesending_target_mode', 'local_only' );
			update_post_meta( $post_id, '_lesending_remote_site_ids', array() );
			return;
		}
		$mode = isset( $_POST['lesending_target_mode'] ) ? sanitize_text_field( wp_unslash( $_POST['lesending_target_mode'] ) ) : 'local_only';
		$allowed = array( 'local_only', 'local_and_remote', 'remote_only' );
		if ( ! in_array( $mode, $allowed, true ) ) {
			$mode = 'local_only';
		}
		$ids = array();
		if ( ! empty( $_POST['lesending_remote_site_ids'] ) && is_array( $_POST['lesending_remote_site_ids'] ) ) {
			$ids = array_map( 'sanitize_text_field', wp_unslash( $_POST['lesending_remote_site_ids'] ) );
		}
		update_post_meta( $post_id, '_lesending_target_mode', $mode );
		update_post_meta( $post_id, '_lesending_remote_site_ids', array_values( $ids ) );
	}

	public function enqueue() {
		if ( ! Lesending_Plugin::is_remote_enabled() || ! current_user_can( 'publish_posts' ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'post' !== $screen->base ) {
			return;
		}

		global $post;
		if ( ! $post || 'post' !== $post->post_type ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return;
		}

		$handle = 'lesending-editor';
		wp_enqueue_script(
			$handle,
			LESENDING_PLUGIN_URL . 'assets/js/editor-panel.js',
			array(
				'wp-plugins',
				'wp-edit-post',
				'wp-element',
				'wp-components',
				'wp-data',
				'wp-i18n',
			),
			LESENDING_VERSION,
			true
		);

		wp_localize_script(
			$handle,
			'lesendingEditor',
			array(
				'sites' => Lesending_Plugin::get_public_site_list(),
			)
		);

		wp_set_script_translations( $handle, 'lesending', LESENDING_PLUGIN_DIR . 'languages' );
	}
}
