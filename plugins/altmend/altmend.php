<?php
/**
 * Plugin Name:       Altmend
 * Description:       Find and fix image alt text. Free audit of what you already have, plus AI suggestions you approve one by one before anything is written.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            wgs92
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       altmend
 *
 * @package Altmend
 */

defined( 'ABSPATH' ) || exit;

define( 'ALTMEND_VERSION', '0.1.0' );
define( 'ALTMEND_FILE', __FILE__ );
define( 'ALTMEND_DIR', plugin_dir_path( __FILE__ ) );
define( 'ALTMEND_URL', plugin_dir_url( __FILE__ ) );

require_once ALTMEND_DIR . 'includes/class-guardrails.php';
require_once ALTMEND_DIR . 'includes/class-prompt.php';
require_once ALTMEND_DIR . 'includes/class-provider.php';
require_once ALTMEND_DIR . 'includes/class-generator.php';
require_once ALTMEND_DIR . 'includes/class-alt-store.php';
require_once ALTMEND_DIR . 'includes/class-audit-log.php';
require_once ALTMEND_DIR . 'includes/class-content-updater.php';
require_once ALTMEND_DIR . 'includes/class-media-column.php';

use Altmend\Alt_Store;
use Altmend\Audit_Log;
use Altmend\Content_Updater;
use Altmend\Media_Column;
use Altmend\Generator;
use Altmend\Guardrails;
use Altmend\Prompt;
use Altmend\Provider;

/**
 * 建表。dbDelta 需要真实的 WordPress 环境 —— 这正是垫片测不到的部分之一。
 */
register_activation_hook(
	__FILE__,
	static function () {
		Audit_Log::install();
		add_option( 'altmend_version', ALTMEND_VERSION );
	}
);

/*
 * 不需要 load_plugin_textdomain()。
 * 自 WordPress 4.6 起，官方仓库托管的插件会自动加载 translate.wordpress.org 上的语言包，
 * 目录里也不需要再附带 .po / .mo 文件。这是审核意见之一。
 */

/**
 * 判断当前用户是否有权操作某一张附件。
 *
 * 审核指出的安全问题：原来三个端点都只用 current_user_can( 'upload_files' )，
 * 那是个很宽的能力——任何能上传文件的人都能改**任意**附件的 alt，
 * 而 approve 还会顺着把**任意**引用该图的文章正文一起改掉。
 *
 * 正确做法是按对象检查：edit_post 会落到 map_meta_cap()，
 * 对附件而言就是"能不能编辑这一个媒体条目"。
 */
function altmend_can_edit_attachment( $attachment_id ) {
	return current_user_can( 'edit_post', (int) $attachment_id );
}

/**
 * 默认设置。
 */
function altmend_default_settings() {
	return array(
		/*
		 * 端点默认为空 —— 审核指出代码里硬编码某家服务商的地址，
		 * 会让人以为插件与那家有关系。空默认值可以避免这个暗示，
		 * 由用户在设置页自己选择服务商（下面给了几个常见端点作参考）。
		 */
		'endpoint'           => '',
		'api_key'            => '',
		'model'              => '',
		'purge_on_uninstall' => 1,
	);
}

function altmend_get_settings() {
	return wp_parse_args( (array) get_option( 'altmend_settings', array() ), altmend_default_settings() );
}

/**
 * 构造 provider。没配 key 就直接报错，不要静默失败。
 */
function altmend_provider() {
	$s = altmend_get_settings();
	if ( empty( $s['api_key'] ) ) {
		return new WP_Error(
			'altmend_no_key',
			__( 'No API key configured yet.', 'altmend' )
		);
	}
	return new Provider( $s['endpoint'], $s['api_key'], $s['model'] );
}

/* ------------------------------------------------------------------------- 设置页 */

// 媒体库的 "Alt 状态" 列：零成本扫描，装完立刻有结果，不调用模型。
add_action( 'admin_init', array( Media_Column::class, 'init' ) );

add_action(
	'admin_menu',
	static function () {
		add_options_page(
			__( 'Altmend', 'altmend' ),
			__( 'Altmend', 'altmend' ),
			'manage_options',
			'altmend',
			'altmend_render_settings_page'
		);
	}
);

add_action(
	'admin_init',
	static function () {
		register_setting(
			'altmend_settings_group',
			'altmend_settings',
			array(
				'type'              => 'array',
				'sanitize_callback' => static function ( $input ) {
					return array(
						'endpoint'           => esc_url_raw( $input['endpoint'] ?? '' ),
						'api_key'            => sanitize_text_field( $input['api_key'] ?? '' ),
						'model'              => sanitize_text_field( $input['model'] ?? '' ),
						'purge_on_uninstall' => empty( $input['purge_on_uninstall'] ) ? 0 : 1,
					);
				},
				'default'           => altmend_default_settings(),
			)
		);
	}
);

function altmend_render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to view this page.', 'altmend' ) );
	}
	$s = altmend_get_settings();
	?>
	<div class="wrap">
		<h1><?php echo esc_html__( 'Altmend', 'altmend' ); ?></h1>
		<p>
			<?php
			echo esc_html__(
				'Images from this site are sent only to the AI provider you configure. The plugin author never receives or stores your images or your API key. Before you enable generation, make sure you are allowed to send these images to that provider.',
				'altmend'
			);
			?>
		</p>
		<form method="post" action="options.php">
			<?php settings_fields( 'altmend_settings_group' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="altmend-endpoint"><?php esc_html_e( 'API endpoint', 'altmend' ); ?></label></th>
					<td><input class="regular-text" id="altmend-endpoint" name="altmend_settings[endpoint]"
						value="<?php echo esc_attr( $s['endpoint'] ); ?>">
						<p class="description">
							<?php esc_html_e( 'Any OpenAI-compatible vision endpoint works. Examples:', 'altmend' ); ?><br>
							<code>https://api.openai.com/v1/chat/completions</code><br>
							<code>https://api.anthropic.com/v1/messages</code><br>
							<code>https://dashscope.aliyuncs.com/compatible-mode/v1/chat/completions</code>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="altmend-key">API Key</label></th>
					<td><input class="regular-text" id="altmend-key" type="password" name="altmend_settings[api_key]"
						value="<?php echo esc_attr( $s['api_key'] ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="altmend-model"><?php esc_html_e( 'Model', 'altmend' ); ?></label></th>
					<td><input class="regular-text" id="altmend-model" name="altmend_settings[model]"
						value="<?php echo esc_attr( $s['model'] ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'On deletion', 'altmend' ); ?></th>
					<td>
						<label for="altmend-purge">
							<input type="checkbox" id="altmend-purge" name="altmend_settings[purge_on_uninstall]" value="1"
								<?php checked( ! empty( $s['purge_on_uninstall'] ) ); ?>>
							<?php esc_html_e( 'Delete all plugin data when the plugin is deleted', 'altmend' ); ?>
						</label>
						<p class="description">
							<?php esc_html_e(
								'This includes saved suggestions and the audit log. Turn this off if you need to keep the audit log as a record of accessibility work — it is stored on this site only, and deleting the plugin is the only thing that removes it.',
								'altmend'
							); ?>
						</p>
					</td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}

/* ------------------------------------------------------------------------- REST */

/**
 * 编辑器侧栏资源。
 *
 * 只在区块编辑器里加载。wp-api-fetch 的 REST 根地址与 nonce 由 WordPress 核心
 * 通过 wpApiSettings 注入，所以这里不需要再传一遍。
 */
add_action(
	'enqueue_block_editor_assets',
	static function () {
		wp_enqueue_script(
			'altmend-editor-sidebar',
			ALTMEND_URL . 'assets/js/editor-sidebar.js',
			array( 'wp-plugins', 'wp-edit-post', 'wp-element', 'wp-components', 'wp-data', 'wp-api-fetch', 'wp-i18n' ),
			ALTMEND_VERSION,
			true
		);
		wp_enqueue_style(
			'altmend-editor-sidebar',
			ALTMEND_URL . 'assets/css/editor-sidebar.css',
			array(),
			ALTMEND_VERSION
		);

		// JS 的翻译不走 .mo，走 make-json 生成的 JSON 文件。
		// 不挂这一步，编辑器侧栏的文案会永远是英文源字符串。
		wp_set_script_translations(
			'altmend-editor-sidebar',
			'altmend',
			ALTMEND_DIR . 'languages'
		);
	}
);

add_action(
	'rest_api_init',
	static function () {
		// 零成本扫描：检查一段已有 alt。不调用模型。
		register_rest_route(
			'altmend/v1',
			'/scan/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				// 按对象检查：只看"能不能编辑这一张附件"，不看宽泛的 upload_files。
				'permission_callback' => static fn( WP_REST_Request $req ) => altmend_can_edit_attachment( $req['id'] ),
				'args'                => array(
					'id' => array( 'validate_callback' => static fn( $v ) => is_numeric( $v ) ),
				),
				'callback'            => static function ( WP_REST_Request $req ) {
					$id  = (int) $req['id'];
					$alt = Alt_Store::get_alt( $id );
					return rest_ensure_response(
						array(
							'id'    => $id,
							'alt'   => $alt,
							'flags' => Guardrails::audit( $alt ),
						)
					);
				},
			)
		);

		// 生成建议：只存建议，不动真实 alt。
		register_rest_route(
			'altmend/v1',
			'/generate/(?P<id>\d+)',
			array(
				'methods'             => 'POST',
				// 生成会写入附件 meta，所以同样按对象检查。
				'permission_callback' => static fn( WP_REST_Request $req ) => altmend_can_edit_attachment( $req['id'] ),
				'callback'            => static function ( WP_REST_Request $req ) {
					$id   = (int) $req['id'];
					$path = get_attached_file( $id );
					if ( ! $path || ! is_readable( $path ) ) {
						return new WP_Error(
							'altmend_no_file',
							__( 'The attachment file could not be found.', 'altmend' ),
							array( 'status' => 404 )
						);
					}

					// 成本控制第一道闸：文件没变过且已有建议的，不再调用模型。
					$force = (bool) $req->get_param( 'force' );
					if ( ! $force && ! Alt_Store::needs_work( $id, $path ) ) {
						return rest_ensure_response(
							array(
								'id'      => $id,
								'cached'  => true,
								'status'  => Alt_Store::get( $id, Alt_Store::META_STATUS ),
								'flags'   => Alt_Store::get( $id, Alt_Store::META_FLAGS, array() ),
								'current' => Alt_Store::get_alt( $id ),
								'suggestion' => Alt_Store::get( $id, Alt_Store::META_SUGGESTION ),
							)
						);
					}

					$provider = altmend_provider();
					if ( is_wp_error( $provider ) ) {
						return $provider;
					}

					try {
						$generator = new Generator( $provider );
						$result    = $generator->analyze( $path, 'attachment' );
					} catch ( \Throwable $e ) {
						return new WP_Error( 'altmend_generate_failed', $e->getMessage(), array( 'status' => 502 ) );
					}

					Alt_Store::save_suggestion( $id, $result, Alt_Store::source_hash( $path ) );
					Audit_Log::add( $id, 'generated', Alt_Store::get_alt( $id ), $result['alt'], $result['flags'], $result['engine'] );

					return rest_ensure_response(
						array(
							'id'          => $id,
							'suggestion'  => $result['alt'],
							'type'        => $result['type'],
							'flags'       => $result['flags'],
							'applied'     => $result['applied'],
							'needs_human' => $result['needs_human'],
							'engine'      => $result['engine'],
						)
					);
				},
			)
		);

		// 人工确认：只有这一步才会写真实 alt。
		register_rest_route(
			'altmend/v1',
			'/approve/(?P<id>\d+)',
			array(
				'methods'             => 'POST',
				/*
				 * approve 会改两处：附件 meta，以及引用该图的文章正文。
				 * 所以这里不只检查附件，还要检查用户能不能编辑正文里的那些文章——
				 * 否则一个只能编辑某篇文章的作者，可以借由"采纳 alt"去改别人的文章。
				 * 具体每一篇的检查在 Content_Updater 里做（它知道要改哪些文章）。
				 */
				'permission_callback' => static fn( WP_REST_Request $req ) => altmend_can_edit_attachment( $req['id'] ),
				'callback'            => static function ( WP_REST_Request $req ) {
					$id      = (int) $req['id'];
					$params  = $req->get_json_params() ?: array();
					$alt     = array_key_exists( 'alt', $params )
						? (string) $params['alt']
						: (string) Alt_Store::get( $id, Alt_Store::META_SUGGESTION );
					$is_dec  = ! empty( $params['decorative'] );
					$edited  = array_key_exists( 'alt', $params );

					if ( $is_dec ) {
						$alt = '';
						Alt_Store::confirm_decorative( $id, true );
						Audit_Log::add( $id, 'decorative_confirmed', Alt_Store::get_alt( $id ), '', array(), Alt_Store::get( $id, Alt_Store::META_ENGINE ) );
					}

					$changed = Alt_Store::approve( $id, $alt, $edited );
					Audit_Log::add( $id, $edited ? 'edited' : 'approved', $changed['old'], $changed['new'], array(), Alt_Store::get( $id, Alt_Store::META_ENGINE ) );

					// 关键一步：把 alt 同步写回正文。
					// 只写附件 meta 不够 —— 图片区块是静态区块，前台输出的是 post_content 里
					// 存下来的那段 HTML。实测只写 meta 的话，前台渲染仍然是 alt=""。
					$sync = Content_Updater::sync_attachment( $id, $alt );
					if ( $sync['images'] > 0 ) {
						Audit_Log::add(
							$id,
							'content_synced',
							$changed['old'],
							$alt,
							array(),
							Alt_Store::get( $id, Alt_Store::META_ENGINE )
						);
					}

					return rest_ensure_response(
						array(
							'id'             => $id,
							'alt'            => $alt,
							'posts_updated'  => $sync['posts'],
							'images_updated' => $sync['images'],
						)
					);
				},
			)
		);
	}
);
