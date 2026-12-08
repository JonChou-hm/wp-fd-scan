<?php
/**
 * 后台设置页与 AJAX。
 *
 * @package Lesending
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Lesending_Admin_Settings {

	/**
	 * @var Lesending_Admin_Settings|null
	 */
	private static $instance = null;

	/**
	 * @return Lesending_Admin_Settings
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_init', array( $this, 'maybe_download_bridge_file' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_settings_assets' ) );
		add_action( 'wp_ajax_lesending_test_site', array( $this, 'ajax_test_site' ) );
		add_action( 'admin_notices', array( $this, 'admin_notices' ) );
	}

	/**
	 * 下载桥接脚本示例（仅管理员）。支持通过 GET 参数 bridge_fn 指定保存文件名（仅作隐蔽用，须配合强密钥与 HTTPS）。
	 */
	public function maybe_download_bridge_file() {
		if ( empty( $_GET['lesending_dl_bridge'] ) || empty( $_GET['page'] ) || 'lesending' !== $_GET['page'] ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( '权限不足。', 'lesending' ) );
		}
		check_admin_referer( 'lesending_dl_bridge' );
		$raw_fn   = isset( $_GET['bridge_fn'] ) ? sanitize_text_field( wp_unslash( $_GET['bridge_fn'] ) ) : '';
		$filename = self::sanitize_bridge_download_filename( $raw_fn );
		$path     = LESENDING_PLUGIN_DIR . 'bridge/lesending-remote-bridge.txt';
		if ( ! is_readable( $path ) ) {
			wp_die( esc_html__( '找不到桥接文件。', 'lesending' ) );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		global $wp_filesystem;
		if ( ! WP_Filesystem() ) {
			wp_die( esc_html__( '无法初始化文件系统，请稍后重试。', 'lesending' ) );
		}
		$content = $wp_filesystem->get_contents( $path );
		if ( false === $content || $content === '' ) {
			wp_die( esc_html__( '无法读取桥接模板。', 'lesending' ) );
		}

		nocache_headers();
		header( 'Content-Type: application/octet-stream; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"; filename*=UTF-8\'\'' . rawurlencode( $filename ) );
		header( 'Content-Length: ' . (string) strlen( $content ) );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary download of bridge template.
		echo $content;
		exit;
	}

	/**
	 * 下载时保存用的 .php 文件名（禁止路径、敏感系统名）。
	 *
	 * @param string $raw 用户输入。
	 * @return string 安全 basename。
	 */
	public static function sanitize_bridge_download_filename( $raw ) {
		$default = 'lesending-remote-bridge.php';
		if ( ! is_string( $raw ) ) {
			return $default;
		}
		$raw = trim( $raw );
		if ( $raw === '' ) {
			return $default;
		}
		$name = sanitize_file_name( $raw );
		if ( $name === '' || ! preg_match( '/^[a-zA-Z0-9._-]+\.php$/', $name ) ) {
			return $default;
		}
		if ( strlen( $name ) > 64 ) {
			return $default;
		}
		$blocked = array(
			'index.php',
			'wp-config.php',
			'wp-load.php',
			'wp-blog-header.php',
			'wp-settings.php',
			'wp-signup.php',
			'xmlrpc.php',
			'wp-cron.php',
		);
		if ( in_array( strtolower( $name ), $blocked, true ) ) {
			return $default;
		}
		return $name;
	}

	/**
	 * 设置页加载脚本（显式传入 admin-ajax.php，避免部分环境下 ajaxurl 未定义）。
	 *
	 * @param string $hook_suffix 当前管理页钩子。
	 */
	public function enqueue_settings_assets( $hook_suffix ) {
		if ( 'settings_page_lesending' !== $hook_suffix ) {
			return;
		}
		$handle = 'lesending-admin-settings';
		wp_enqueue_style(
			'lesending-admin-settings',
			LESENDING_PLUGIN_URL . 'assets/css/admin-settings.css',
			array(),
			LESENDING_VERSION . '.' . (string) filemtime( LESENDING_PLUGIN_DIR . 'assets/css/admin-settings.css' )
		);
		wp_enqueue_script(
			$handle,
			LESENDING_PLUGIN_URL . 'assets/js/admin-settings.js',
			array(),
			LESENDING_VERSION . '.' . (string) filemtime( LESENDING_PLUGIN_DIR . 'assets/js/admin-settings.js' ),
			true
		);
		wp_localize_script(
			$handle,
			'lesendingAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'lesending_test' ),
				'strings' => array(
					'test'          => __( '测试连接', 'lesending' ),
					'ok'            => __( '连接成功。', 'lesending' ),
					'fail'          => __( '请求失败，请稍后重试。', 'lesending' ),
					'network'       => __( '网络或脚本错误，请检查浏览器控制台。', 'lesending' ),
					'noAjax'        => __( '未找到 admin-ajax 地址，请刷新页面后重试。', 'lesending' ),
					'displayName'   => __( '显示名称', 'lesending' ),
					'connMode'      => __( '连接方式', 'lesending' ),
					'modeRest'      => __( 'REST + 应用密码', 'lesending' ),
					'modeBridge'    => __( '桥接文件（推荐 REST 受限时）', 'lesending' ),
					'siteUrl'       => __( '站点首页 URL', 'lesending' ),
					'urlHintRest'   => __( 'REST 模式必填。', 'lesending' ),
					'urlHintBridge' => __( '桥接模式可选，用于编辑器里展示站点链接。', 'lesending' ),
					'restUser'      => __( 'REST 用户名', 'lesending' ),
					'appPass'       => __( '应用密码', 'lesending' ),
					'bridgeUrl'     => __( '桥接脚本地址', 'lesending' ),
					'bridgeSecret'  => __( '桥接密钥', 'lesending' ),
					'pillRest'      => __( 'REST', 'lesending' ),
					'pillBridge'    => __( '桥接', 'lesending' ),
					'addFail'       => __( '无法添加站点，请刷新页面后重试。', 'lesending' ),
				),
			)
		);
	}

	public function register_menu() {
		add_options_page(
			__( 'Lesending 远程发布', 'lesending' ),
			__( 'Lesending', 'lesending' ),
			'manage_options',
			'lesending',
			array( $this, 'render_page' )
		);
	}

	public function register_settings() {
		register_setting(
			'lesending_group',
			'lesending_options',
			array(
				'type'              => 'array',
				'capability'        => 'manage_options',
				'sanitize_callback' => array( $this, 'sanitize_options' ),
			)
		);
	}

	/**
	 * @param array $input 提交的选项。
	 * @return array
	 */
	public function sanitize_options( $input ) {
		$prev = Lesending_Plugin::get_options();
		if ( ! is_array( $input ) ) {
			return $prev;
		}

		$out = array(
			'enabled'    => ! empty( $input['enabled'] ),
			'sync_media' => ! empty( $input['sync_media'] ),
			'sites'      => array(),
		);

		if ( empty( $input['sites'] ) || ! is_array( $input['sites'] ) ) {
			return $out;
		}

		foreach ( $input['sites'] as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$id = isset( $row['id'] ) ? sanitize_text_field( $row['id'] ) : '';
			if ( $id === '' ) {
				$id = wp_generate_uuid4();
			}

			$name      = isset( $row['name'] ) ? sanitize_text_field( $row['name'] ) : '';
			$url       = isset( $row['url'] ) ? esc_url_raw( trim( $row['url'] ) ) : '';
			$user      = isset( $row['username'] ) ? sanitize_text_field( $row['username'] ) : '';
			$auth_mode = ( isset( $row['auth_mode'] ) && 'bridge' === $row['auth_mode'] ) ? 'bridge' : 'rest';
			$bridge_ep = isset( $row['bridge_endpoint'] ) ? esc_url_raw( trim( $row['bridge_endpoint'] ) ) : '';

			if ( 'bridge' === $auth_mode ) {
				if ( $bridge_ep === '' && $name === '' ) {
					continue;
				}
				if ( $bridge_ep === '' ) {
					continue;
				}
				$https_ok = Lesending_Remote_Api::assert_https_url( $bridge_ep );
				if ( is_wp_error( $https_ok ) ) {
					add_settings_error( 'lesending_options', 'lesending_https_bridge', $https_ok->get_error_message() );
					continue;
				}
			} elseif ( $url === '' && $user === '' && $name === '' ) {
				continue;
			}

			if ( 'rest' === $auth_mode && $url !== '' ) {
				$https_ok = Lesending_Remote_Api::assert_https_url( $url );
				if ( is_wp_error( $https_ok ) ) {
					add_settings_error( 'lesending_options', 'lesending_https_rest', $https_ok->get_error_message() );
					continue;
				}
			}

			$enc = '';
			foreach ( $prev['sites'] as $p ) {
				if ( isset( $p['id'] ) && (string) $p['id'] === $id && ! empty( $p['app_password_enc'] ) ) {
					$enc = $p['app_password_enc'];
					break;
				}
			}

			$new_pass = isset( $row['app_password'] ) ? (string) $row['app_password'] : '';
			$new_pass = trim( preg_replace( '/\s+/', '', $new_pass ) );
			if ( $new_pass !== '' ) {
				$cipher = Lesending_Crypto::encrypt( $new_pass );
				if ( $cipher === '' ) {
					add_settings_error(
						'lesending_options',
						'lesending_encrypt_fail',
						__( '应用密码加密失败，已保留原有凭据。请确认服务器已启用 OpenSSL。', 'lesending' )
					);
				} else {
					$enc = $cipher;
				}
			}

			$benc = '';
			foreach ( $prev['sites'] as $p ) {
				if ( isset( $p['id'] ) && (string) $p['id'] === $id && ! empty( $p['bridge_secret_enc'] ) ) {
					$benc = $p['bridge_secret_enc'];
					break;
				}
			}
			$new_bridge_secret = isset( $row['bridge_secret'] ) ? trim( (string) $row['bridge_secret'] ) : '';
			if ( $new_bridge_secret !== '' ) {
				if ( strlen( $new_bridge_secret ) < 32 ) {
					add_settings_error(
						'lesending_options',
						'lesending_bridge_short',
						__( '桥接密钥至少 32 个字符，该站点密钥未更新。', 'lesending' )
					);
				} else {
					$cipher = Lesending_Crypto::encrypt( $new_bridge_secret );
					if ( $cipher === '' ) {
						add_settings_error(
							'lesending_options',
							'lesending_encrypt_fail_b',
							__( '桥接密钥加密失败，已保留原有密钥。', 'lesending' )
						);
					} else {
						$benc = $cipher;
					}
				}
			}

			$out['sites'][] = array(
				'id'                 => $id,
				'name'               => $name,
				'url'                => $url,
				'username'           => $user,
				'app_password_enc'   => $enc,
				'auth_mode'          => $auth_mode,
				'bridge_endpoint'    => $bridge_ep,
				'bridge_secret_enc'  => $benc,
				'enabled'            => ! empty( $row['enabled'] ),
			);
		}

		return $out;
	}

	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$opts = Lesending_Plugin::get_options();
		include LESENDING_PLUGIN_DIR . 'admin/views/settings.php';
	}

	public function ajax_test_site() {
		check_ajax_referer( 'lesending_test', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( '权限不足。', 'lesending' ) ), 403 );
		}

		$auth_mode = isset( $_POST['auth_mode'] ) ? sanitize_key( wp_unslash( $_POST['auth_mode'] ) ) : 'rest';
		$site_id   = isset( $_POST['site_id'] ) ? sanitize_text_field( wp_unslash( $_POST['site_id'] ) ) : '';
		$url       = isset( $_POST['url'] ) ? esc_url_raw( trim( sanitize_text_field( wp_unslash( $_POST['url'] ) ) ) ) : '';
		$user      = isset( $_POST['username'] ) ? sanitize_text_field( wp_unslash( $_POST['username'] ) ) : '';
		$pass      = isset( $_POST['app_password'] ) ? sanitize_text_field( wp_unslash( $_POST['app_password'] ) ) : '';
		$pass      = trim( preg_replace( '/\s+/', '', $pass ) );
		$bridge_ep = isset( $_POST['bridge_endpoint'] ) ? esc_url_raw( trim( sanitize_text_field( wp_unslash( $_POST['bridge_endpoint'] ) ) ) ) : '';
		$bridge_sk = isset( $_POST['bridge_secret'] ) ? sanitize_text_field( wp_unslash( $_POST['bridge_secret'] ) ) : '';
		$bridge_sk = trim( $bridge_sk );

		if ( 'bridge' === $auth_mode ) {
			if ( $bridge_ep === '' ) {
				wp_send_json_error( array( 'message' => __( '请填写桥接脚本完整 URL。', 'lesending' ) ) );
			}
			if ( $bridge_sk === '' && $site_id !== '' ) {
				$saved = Lesending_Plugin::get_site_by_id( $site_id );
				if ( $saved && ! empty( $saved['bridge_secret_plain'] ) ) {
					$bridge_sk = (string) $saved['bridge_secret_plain'];
				}
			}
			if ( $bridge_sk === '' ) {
				wp_send_json_error(
					array(
						'message' => __( '请填写桥接密钥，或先保存设置后再测试（将使用已保存的密钥）。', 'lesending' ),
					)
				);
			}
			$res = Lesending_Remote_Api::test_connection(
				array(
					'auth_mode'            => 'bridge',
					'bridge_endpoint'      => $bridge_ep,
					'bridge_secret_plain'  => $bridge_sk,
				)
			);
		} else {
			if ( $pass === '' ) {
				wp_send_json_error(
					array(
						'message' => __( '测试前请在该行的「应用密码」中填写远程站点生成的应用密码（测试不会保存到数据库）。', 'lesending' ),
					)
				);
			}
			$res = Lesending_Remote_Api::test_connection(
				array(
					'auth_mode'       => 'rest',
					'url'             => $url,
					'username'        => $user,
					'password_plain'  => $pass,
				)
			);
		}

		if ( is_wp_error( $res ) ) {
			wp_send_json_error( array( 'message' => $res->get_error_message() ) );
		}

		wp_send_json_success( array( 'message' => __( '连接成功。', 'lesending' ) ) );
	}

	public function admin_notices() {
		$key = 'lesending_notice_' . get_current_user_id();
		$msg = get_transient( $key );
		if ( ! is_string( $msg ) || $msg === '' ) {
			return;
		}
		delete_transient( $key );
		printf(
			'<div class="notice notice-info is-dismissible"><p>%s</p></div>',
			esc_html( $msg )
		);
	}
}
