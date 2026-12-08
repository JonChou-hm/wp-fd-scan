<?php

/**

 * 设置页模板。

 *

 * @var array $opts 选项。

 * @package Lesending

 */



if ( ! defined( 'ABSPATH' ) ) {

	exit;

}



$lesending_bridge_dl = wp_nonce_url(

	admin_url( 'options-general.php?page=lesending&lesending_dl_bridge=1' ),

	'lesending_dl_bridge'

);



/**

 * @param int   $idx     序号（从 0 起，用于表单 name）。

 * @param array $site    站点数据。

 * @param int   $display 界面展示序号（从 1 起）。

 */

if ( ! function_exists( 'lesending_settings_render_site_row' ) ) {

	function lesending_settings_render_site_row( $idx, $site, $display = 0 ) {

		$sid       = isset( $site['id'] ) ? $site['id'] : wp_generate_uuid4();

		$auth      = ( isset( $site['auth_mode'] ) && 'bridge' === $site['auth_mode'] ) ? 'bridge' : 'rest';

		$enabled   = ! empty( $site['enabled'] );

		$mode_cls  = 'bridge' === $auth ? 'is-mode-bridge' : 'is-mode-rest';

		$pill_cls  = 'bridge' === $auth ? 'is-bridge' : 'is-rest';

		$pill_text = 'bridge' === $auth ? __( '桥接', 'lesending' ) : __( 'REST', 'lesending' );

		$disabled  = $enabled ? '' : ' is-disabled';

		?>

		<div class="lesending-site-card lesending-site-row <?php echo esc_attr( $mode_cls . $disabled ); ?>" data-lesending-idx="<?php echo esc_attr( (string) $idx ); ?>">

			<div class="lesending-site-card__toolbar">

				<span class="lesending-site-card__index" aria-hidden="true"><?php echo '__NUM__' === (string) $display ? '__NUM__' : (int) $display; ?></span>

				<label class="lesending-site-card__enable">

					<input type="checkbox" name="lesending_options[sites][<?php echo esc_attr( (string) $idx ); ?>][enabled]" value="1" <?php checked( $enabled ); ?> class="lesending-site-enabled" />

					<span class="lesending-site-card__enable-text"><?php esc_html_e( '启用', 'lesending' ); ?></span>

				</label>

				<div class="lesending-site-card__title-wrap">

					<input type="text" class="regular-text" name="lesending_options[sites][<?php echo esc_attr( (string) $idx ); ?>][name]" value="<?php echo esc_attr( $site['name'] ?? '' ); ?>" placeholder="<?php esc_attr_e( '站点显示名称', 'lesending' ); ?>" />

				</div>

				<span class="lesending-site-card__mode-pill <?php echo esc_attr( $pill_cls ); ?>" aria-live="polite"><?php echo esc_html( $pill_text ); ?></span>

				<button type="button" class="button button-secondary lesending-test"><?php esc_html_e( '测试连接', 'lesending' ); ?></button>

			</div>

			<div class="lesending-site-card__body">

				<div class="lesending-field-row lesending-field-row--mode">

					<div class="lesending-field">

						<label class="lesending-field__label" for="lesending-auth-<?php echo esc_attr( (string) $idx ); ?>"><?php esc_html_e( '连接方式', 'lesending' ); ?></label>

						<select id="lesending-auth-<?php echo esc_attr( (string) $idx ); ?>" class="lesending-auth-mode" name="lesending_options[sites][<?php echo esc_attr( (string) $idx ); ?>][auth_mode]">

							<option value="rest" <?php selected( $auth, 'rest' ); ?>><?php esc_html_e( 'REST + 应用密码', 'lesending' ); ?></option>

							<option value="bridge" <?php selected( $auth, 'bridge' ); ?>><?php esc_html_e( '桥接文件（REST 受限时）', 'lesending' ); ?></option>

						</select>

					</div>

				</div>

				<div class="lesending-field lesending-url-block">

					<label class="lesending-field__label" for="lesending-url-<?php echo esc_attr( (string) $idx ); ?>"><?php esc_html_e( '站点首页 URL', 'lesending' ); ?></label>

					<input type="url" id="lesending-url-<?php echo esc_attr( (string) $idx ); ?>" class="large-text lesending-site-url" name="lesending_options[sites][<?php echo esc_attr( (string) $idx ); ?>][url]" value="<?php echo esc_attr( $site['url'] ?? '' ); ?>" placeholder="https://remote-site.com" />

					<p class="description lesending-url-hint-rest"><?php esc_html_e( 'REST 模式必填；插件会自动探测 /index.php/wp-json/ 等路径。', 'lesending' ); ?></p>

					<p class="description lesending-url-hint-bridge"><?php esc_html_e( '桥接模式可选，用于编辑器里展示站点链接。', 'lesending' ); ?></p>

				</div>

				<div class="lesending-rest-fields lesending-panel lesending-panel--rest">

					<p class="lesending-panel__title"><?php esc_html_e( 'REST 凭据', 'lesending' ); ?></p>

					<div class="lesending-field-grid">

						<div class="lesending-field">

							<label class="lesending-field__label" for="lesending-user-<?php echo esc_attr( (string) $idx ); ?>"><?php esc_html_e( '用户名', 'lesending' ); ?></label>

							<input type="text" id="lesending-user-<?php echo esc_attr( (string) $idx ); ?>" class="regular-text" name="lesending_options[sites][<?php echo esc_attr( (string) $idx ); ?>][username]" value="<?php echo esc_attr( $site['username'] ?? '' ); ?>" autocomplete="off" />

						</div>

						<div class="lesending-field">

							<label class="lesending-field__label" for="lesending-pass-<?php echo esc_attr( (string) $idx ); ?>"><?php esc_html_e( '应用密码', 'lesending' ); ?></label>

							<input type="password" id="lesending-pass-<?php echo esc_attr( (string) $idx ); ?>" class="regular-text" name="lesending_options[sites][<?php echo esc_attr( (string) $idx ); ?>][app_password]" value="" autocomplete="new-password" placeholder="<?php esc_attr_e( '留空则不修改', 'lesending' ); ?>" />

						</div>

					</div>

				</div>

				<div class="lesending-bridge-fields lesending-panel lesending-panel--bridge">

					<p class="lesending-panel__title"><?php esc_html_e( '桥接凭据', 'lesending' ); ?></p>

					<div class="lesending-field-grid">

						<div class="lesending-field">

							<label class="lesending-field__label" for="lesending-bridge-url-<?php echo esc_attr( (string) $idx ); ?>"><?php esc_html_e( '桥接脚本地址', 'lesending' ); ?></label>

							<input type="url" id="lesending-bridge-url-<?php echo esc_attr( (string) $idx ); ?>" class="large-text lesending-bridge-endpoint" name="lesending_options[sites][<?php echo esc_attr( (string) $idx ); ?>][bridge_endpoint]" value="<?php echo esc_attr( $site['bridge_endpoint'] ?? '' ); ?>" placeholder="https://远程域名/自定义脚本名.php" />

						</div>

						<div class="lesending-field">

							<label class="lesending-field__label" for="lesending-bridge-key-<?php echo esc_attr( (string) $idx ); ?>"><?php esc_html_e( '桥接密钥', 'lesending' ); ?></label>

							<input type="password" id="lesending-bridge-key-<?php echo esc_attr( (string) $idx ); ?>" class="large-text lesending-bridge-secret" name="lesending_options[sites][<?php echo esc_attr( (string) $idx ); ?>][bridge_secret]" value="" autocomplete="new-password" placeholder="<?php esc_attr_e( '与远程 LESENDING_BRIDGE_SECRET 一致；留空则不修改', 'lesending' ); ?>" />

						</div>

					</div>

				</div>

			</div>

			<input type="hidden" name="lesending_options[sites][<?php echo esc_attr( (string) $idx ); ?>][id]" value="<?php echo esc_attr( $sid ); ?>" />

		</div>

		<?php

	}

}

?>

<div class="wrap lesending-settings-wrap">

	<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

	<p><?php esc_html_e( '支持 REST + 应用密码，或远程根目录桥接脚本 + 共享密钥。', 'lesending' ); ?></p>



	<div class="lesending-bridge-dl-box">

		<p class="lesending-bridge-dl-box__title"><?php esc_html_e( '桥接脚本', 'lesending' ); ?></p>

		<p class="description"><?php esc_html_e( '上传到远程 WordPress 与 wp-config.php 同级目录，修改密钥与用户 ID 后可自定义文件名以增强隐蔽性。', 'lesending' ); ?></p>

		<p>

			<a class="button button-secondary" href="<?php echo esc_url( $lesending_bridge_dl ); ?>"><?php esc_html_e( '默认名称下载', 'lesending' ); ?></a>

			<span class="description"><?php esc_html_e( 'lesending-remote-bridge.php', 'lesending' ); ?></span>

		</p>

		<form class="lesending-bridge-dl-form" method="get" action="<?php echo esc_url( admin_url( 'options-general.php' ) ); ?>">

			<input type="hidden" name="page" value="lesending" />

			<input type="hidden" name="lesending_dl_bridge" value="1" />

			<?php wp_nonce_field( 'lesending_dl_bridge', '_wpnonce', false, true ); ?>

			<label for="lesending-bridge-fn"><?php esc_html_e( '自定义文件名（须 .php 结尾）', 'lesending' ); ?></label>

			<input type="text" id="lesending-bridge-fn" name="bridge_fn" class="regular-text" value="" placeholder="wp-cron-tasks-a7k2.php" pattern="[a-zA-Z0-9._-]+\.php" maxlength="64" autocomplete="off" />

			<?php submit_button( __( '按名称下载', 'lesending' ), 'secondary', 'submit', false ); ?>

		</form>

	</div>



	<form method="post" action="options.php">

		<?php
		settings_fields( 'lesending_group' );
		settings_errors( 'lesending_options' );
		?>

		<table class="form-table" role="presentation">

			<tr>

				<th scope="row"><?php esc_html_e( '启用远程发布', 'lesending' ); ?></th>

				<td>

					<label>

						<input type="checkbox" name="lesending_options[enabled]" value="1" <?php checked( ! empty( $opts['enabled'] ) ); ?> />

						<?php esc_html_e( '开启后，文章编辑界面将显示远程发布目标选项。', 'lesending' ); ?>

					</label>

				</td>

			</tr>

			<tr>

				<th scope="row"><?php esc_html_e( '同步图片', 'lesending' ); ?></th>

				<td>

					<label>

						<input type="checkbox" name="lesending_options[sync_media]" value="1" <?php checked( ! empty( $opts['sync_media'] ) ); ?> />

						<?php esc_html_e( '同步到远程时，将正文图片与特色图上传到远程媒体库，并替换为远程地址（关闭则保留源站图片 URL）。', 'lesending' ); ?>

					</label>

				</td>

			</tr>

		</table>



		<h2><?php esc_html_e( '远程站点', 'lesending' ); ?></h2>

		<div class="lesending-help-notice">

			<p><strong><?php esc_html_e( 'REST', 'lesending' ); ?>：</strong><?php esc_html_e( '填写远程首页 URL。插件会自动探测 /wp-json、/index.php/wp-json 或 index.php?rest_route= 等 REST 入口。测试前请在应用密码框输入远程生成的密码。', 'lesending' ); ?></p>

			<p><strong><?php esc_html_e( '桥接', 'lesending' ); ?>：</strong><?php esc_html_e( '密钥须与远程脚本一致，务必 HTTPS。', 'lesending' ); ?></p>

		</div>



		<div id="lesending-sites" class="lesending-sites-list">

			<div class="lesending-sites-list__body">

				<?php

				$lesending_sites = isset( $opts['sites'] ) && is_array( $opts['sites'] ) ? $opts['sites'] : array();

				if ( empty( $lesending_sites ) ) {

					$lesending_sites = array(

						array(

							'id'              => wp_generate_uuid4(),

							'name'            => '',

							'url'             => '',

							'username'        => '',

							'auth_mode'       => 'rest',

							'bridge_endpoint' => '',

							'enabled'         => true,

						),

					);

				}

				$lesending_display = 1;

				foreach ( $lesending_sites as $lesending_idx => $lesending_site ) {

					lesending_settings_render_site_row( $lesending_idx, $lesending_site, $lesending_display );

					++$lesending_display;

				}

				?>

			</div>

		</div>



		<div class="lesending-sites-list__actions">

			<button type="button" class="button" id="lesending-add-row"><?php esc_html_e( '添加站点', 'lesending' ); ?></button>

		</div>



		<template id="lesending-site-row-template">

			<?php

			lesending_settings_render_site_row(

				'__IDX__',

				array(

					'id'              => '',

					'name'            => '',

					'url'             => '',

					'username'        => '',

					'auth_mode'       => 'rest',

					'bridge_endpoint' => '',

					'enabled'         => true,

				),

				'__NUM__'

			);

			?>

		</template>



		<?php submit_button(); ?>

	</form>

	<div class="lesending-follow-us">
		<p class="lesending-follow-us__title"><?php esc_html_e( '关注我们', 'lesending' ); ?></p>
		<img
			class="lesending-follow-us__qr"
			src="<?php echo esc_url( LESENDING_PLUGIN_URL . 'assets/images/wechat.png' ); ?>"
			alt="<?php esc_attr_e( '老蒋朋友圈微信二维码', 'lesending' ); ?>"
			width="160"
			height="160"
			loading="lazy"
			decoding="async"
		/>
		<p class="lesending-follow-us__hint"><?php esc_html_e( '关注「老蒋朋友圈」聊 网站、运营、创业、AI。', 'lesending' ); ?></p>
		<p class="lesending-follow-us__copy">
			<?php
			echo wp_kses(
				sprintf(
					/* translators: 1: Lezaiyun site URL, 2: LaoJiang blog URL */
					__( '2026 © <a href="%1$s" target="_blank" rel="noopener noreferrer">乐在云</a> · By <a href="%2$s" target="_blank" rel="noopener noreferrer">老蒋</a>', 'lesending' ),
					'https://www.lezaiyun.com/',
					'https://www.laojiang.me/'
				),
				array(
					'a' => array(
						'href'   => array(),
						'target' => array(),
						'rel'    => array(),
					),
				)
			);
			?>
		</p>
	</div>

</div>


