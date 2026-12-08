<?php
// phpcs:ignoreFile WordPress.Files.FileName.InvalidClassFileName -- Project architecture uses controller/view filenames without class- prefixes.
/**
 * Upgrade page markup.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Upgrade_Page
 */
class NXTAF_Upgrade_Page {

	/**
	 * Render the upgrade page.
	 *
	 * @param array $view_data View data.
	 * @return void
	 */
	public static function render( $view_data ) {
		self::ensure_plugin_admin_functions();

		$page_title     = isset( $view_data['page_title'] ) ? (string) $view_data['page_title'] : __( 'Upgrade', 'nxt-affiliate' );
		$headline       = 'Upgrade' === $page_title ? __( 'Popular Add-ons, New Possibilities.', 'nxt-affiliate' ) : $page_title;
		$plugin_file    = defined( 'NXTAF_FILE' ) ? NXTAF_FILE : trailingslashit( NXTAF_PATH ) . 'nxt-affiliate.php';
		$author_uri     = 'https://nxtwebsite.com';
		$brand_name     = __( 'NXTWEBSITE', 'nxt-affiliate' );
		$brand_logo     = NXTAF_PATH . 'assets/admin/vendor/images/nxtwebsite.png';
		$brand_logo_url = file_exists( $brand_logo )
			? NXTAF_URL . 'assets/admin/vendor/images/nxtwebsite.png'
			: '';
		$brand_letter   = function_exists( 'mb_substr' ) ? mb_substr( $brand_name, 0, 1 ) : substr( $brand_name, 0, 1 );

		if ( file_exists( $plugin_file ) ) {
			$plugin_data = get_plugin_data( $plugin_file, false, false );

			if ( ! empty( $plugin_data['AuthorURI'] ) ) {
				$author_uri = (string) $plugin_data['AuthorURI'];
			}
		}

		$my_account_url = apply_filters(
			'nxtaf_upgrade_account_url',
			trailingslashit( $author_uri ) . 'my-account/'
		);

		$product_url = apply_filters(
			'nxtaf_upgrade_product_url',
			trailingslashit( $author_uri ) . 'wordpress/nxt-affiliate-pro/'
		);

		$cloud_chat_url = apply_filters(
			'nxtaf_upgrade_cloud_chat_url',
			trailingslashit( $author_uri ) . 'wordpress/nxt-cloud-chat/'
		);

		$floating_chat_url = apply_filters(
			'nxtaf_upgrade_floating_chat_url',
			trailingslashit( $author_uri ) . 'wordpress/nxt-floating-chat/'
		);

		$cloud_chat_plugin_basename = 'nxt-cloud-chat/nxt-cloud-chat.php';
		$floating_chat_basename     = 'nxt-floating-chat-widget/nxt-floating-chat-widget.php';
		$pro_plugin_basename        = 'nxt-affiliate-pro/nxt-affiliate-pro.php';
		$pro_icon_url               = self::get_local_image_url( 'nxt-affiliate.png' );
		$cloud_chat_icon_url        = self::get_local_image_url( 'nxt-cloud-chat.png' );
		$floating_chat_icon_url     = self::get_local_image_url( 'nxt-floating-chat.png' );

		$pro_addon = self::get_plugin_card_data(
			$pro_plugin_basename,
			array(
				'name'        => __( 'NXT Affiliate Pro', 'nxt-affiliate' ),
				'description' => __( 'Unlock referral URLs, short links, advanced attribution rules, cookie consent workflows, and a richer affiliate portal experience.', 'nxt-affiliate' ),
				'plugin_url'  => $product_url,
			)
		);
		$pro_addon['slug']      = 'nxtaf-pro';
		$pro_addon['badge']     = 'pro';
		$pro_addon['icon_url']  = $pro_icon_url;
		$pro_addon['primary']   = self::get_plugin_primary_action(
			$pro_plugin_basename,
			'',
			$product_url,
			array(
				'upgrade' => __( 'Upgrade', 'nxt-affiliate' ),
			)
		);
		$pro_addon['secondary'] = array(
			'label'    => __( 'Learn More', 'nxt-affiliate' ),
			'url'      => $product_url,
			'external' => true,
		);

		$cloud_chat_addon = self::get_plugin_card_data(
			$cloud_chat_plugin_basename,
			array(
				'name'        => __( 'NXT Cloud Chat', 'nxt-affiliate' ),
				'description' => __( 'Bring WhatsApp Cloud API conversations into WordPress with chat inbox workflows, automation foundations, and plugin-ready add-on expansion.', 'nxt-affiliate' ),
				'plugin_url'  => $cloud_chat_url,
			)
		);
		$cloud_chat_addon['slug']        = 'nxt-cloud-chat';
		$cloud_chat_addon['badge']       = 'free';
		$cloud_chat_addon['badge_label'] = __( 'FREE', 'nxt-affiliate' );
		$cloud_chat_addon['icon_url']    = $cloud_chat_icon_url;
		$cloud_chat_addon['primary']     = self::get_plugin_primary_action(
			$cloud_chat_plugin_basename,
			'nxt-cloud-chat',
			$cloud_chat_url,
			array(
				'upgrade' => __( 'Upgrade', 'nxt-affiliate' ),
			)
		);
		$cloud_chat_addon['secondary']   = array(
			'label'    => __( 'Learn More', 'nxt-affiliate' ),
			'url'      => $cloud_chat_addon['plugin_url'],
			'external' => true,
		);

		$floating_chat_addon = self::get_plugin_card_data(
			$floating_chat_basename,
			array(
				'name'        => __( 'NXT Floating Chat', 'nxt-affiliate' ),
				'description' => __( 'Add a lightweight floating chat button to your site and connect it with a selected NXT Cloud Chat tenant profile for a cleaner visitor entry point.', 'nxt-affiliate' ),
				'plugin_url'  => $floating_chat_url,
			)
		);
		$floating_chat_addon['slug']        = 'nxt-floating-chat';
		$floating_chat_addon['badge']       = 'free';
		$floating_chat_addon['badge_label'] = __( 'FREE', 'nxt-affiliate' );
		$floating_chat_addon['icon_url']    = $floating_chat_icon_url;
		$floating_chat_addon['primary']     = self::get_plugin_primary_action(
			$floating_chat_basename,
			'nxt-floating-chat-widget',
			$floating_chat_addon['plugin_url'],
			array(
				'upgrade' => __( 'Upgrade', 'nxt-affiliate' ),
			)
		);
		$floating_chat_addon['secondary']   = array(
			'label'    => __( 'Learn More', 'nxt-affiliate' ),
			'url'      => $floating_chat_addon['plugin_url'],
			'external' => true,
		);

		$addons = array(
			'nxtaf-pro'          => $pro_addon,
			'nxt-cloud-chat'     => $cloud_chat_addon,
			'nxt-floating-chat'  => $floating_chat_addon,
		);
		?>
		<div class="wrap nxtaf-upgrade-page">
			<div class="nxtaf-upgrade-topbar">
				<div class="nxtaf-upgrade-topbar-left">
					<div class="nxtaf-upgrade-topbar-logo" aria-hidden="true">
						<?php if ( '' !== $brand_logo_url ) : ?>
							<img
								src="<?php echo esc_url( $brand_logo_url ); ?>"
								alt="<?php echo esc_attr( $brand_name ); ?>"
							/>
						<?php else : ?>
							<span class="nxtaf-upgrade-topbar-logo-letter"><?php echo esc_html( $brand_letter ); ?></span>
						<?php endif; ?>
					</div>

					<div class="nxtaf-upgrade-topbar-title">
						<?php echo esc_html( $brand_name ); ?>
					</div>
				</div>

				<div class="nxtaf-upgrade-topbar-right">
					<a
						href="<?php echo esc_url( $my_account_url ); ?>"
						target="_blank"
						rel="noopener noreferrer"
						class="nxtaf-upgrade-topbar-link"
					>
						<?php esc_html_e( 'My Account', 'nxt-affiliate' ); ?>
					</a>
				</div>
			</div>

			<h1 class="nxtaf-upgrade-title">
				<?php echo esc_html( $headline ); ?>
			</h1>

			<p class="nxtaf-upgrade-subtitle">
				<?php esc_html_e( 'Extend your affiliate stack with premium growth tools and companion plugins from the same ecosystem, while keeping the familiar NXTWEBSITE admin experience.', 'nxt-affiliate' ); ?>
			</p>

			<div class="nxtaf-upgrade-grid">
				<?php foreach ( $addons as $addon ) : ?>
					<?php
					$badge       = isset( $addon['badge'] ) ? (string) $addon['badge'] : '';
					$badge_label = isset( $addon['badge_label'] ) ? (string) $addon['badge_label'] : '';
					$icon_url    = isset( $addon['icon_url'] ) ? (string) $addon['icon_url'] : '';

					if ( '' === $badge_label && '' !== $badge ) {
						$badge_label = 'pro' === $badge ? __( 'PRO', 'nxt-affiliate' ) : __( 'FREE', 'nxt-affiliate' );
					}
					?>
					<article
						class="nxtaf-addon-card<?php echo ( 'pro' === $badge ) ? ' is-pro' : ''; ?>"
						data-addon="<?php echo esc_attr( $addon['slug'] ); ?>"
					>
						<div class="nxtaf-addon-card-inner">
							<div class="nxtaf-addon-icon-wrap">
								<div class="nxtaf-addon-icon" aria-hidden="true">
									<?php if ( '' !== $icon_url ) : ?>
										<img
											src="<?php echo esc_url( $icon_url ); ?>"
											alt="<?php echo esc_attr( isset( $addon['name'] ) ? (string) $addon['name'] : '' ); ?>"
											class="nxtaf-addon-icon-img"
										/>
									<?php else : ?>
										<span class="nxtaf-addon-icon-letter">
											<?php
											$label = isset( $addon['name'] ) ? (string) $addon['name'] : '';
											echo esc_html( function_exists( 'mb_substr' ) ? mb_substr( $label, 0, 1 ) : substr( $label, 0, 1 ) );
											?>
										</span>
									<?php endif; ?>
								</div>

								<?php if ( '' !== $badge ) : ?>
									<span class="nxtaf-addon-badge nxtaf-addon-badge-<?php echo esc_attr( $badge ); ?>">
										<?php echo esc_html( $badge_label ); ?>
									</span>
								<?php endif; ?>
							</div>

							<div class="nxtaf-addon-content">
								<h2 class="nxtaf-addon-name">
									<?php echo esc_html( $addon['name'] ); ?>
								</h2>

								<div class="nxtaf-addon-author">
									<?php esc_html_e( 'By', 'nxt-affiliate' ); ?>
									&nbsp;
									<a
										href="<?php echo esc_url( $author_uri ); ?>"
										target="_blank"
										rel="noopener noreferrer"
									>
										<?php echo esc_html( $brand_name ); ?>
									</a>
								</div>

								<p class="nxtaf-addon-desc">
									<?php echo esc_html( $addon['description'] ); ?>
								</p>
							</div>

							<div class="nxtaf-addon-footer">
								<?php if ( ! empty( $addon['secondary']['label'] ) && ! empty( $addon['secondary']['url'] ) ) : ?>
									<?php $secondary_external = ! isset( $addon['secondary']['external'] ) || ! empty( $addon['secondary']['external'] ); ?>
									<a
										href="<?php echo esc_url( $addon['secondary']['url'] ); ?>"
										class="nxtaf-addon-cta-secondary"
										<?php echo $secondary_external ? 'target="_blank" rel="noopener noreferrer"' : ''; ?>
									>
										<?php echo esc_html( $addon['secondary']['label'] ); ?>
									</a>
								<?php endif; ?>

								<?php if ( ! empty( $addon['primary']['label'] ) ) : ?>
									<?php $primary_external = ! isset( $addon['primary']['external'] ) || ! empty( $addon['primary']['external'] ); ?>
									<?php $primary_disabled = ! empty( $addon['primary']['disabled'] ); ?>
									<?php if ( $primary_disabled ) : ?>
										<span class="button nxtaf-addon-cta-primary is-disabled" aria-disabled="true">
											<?php echo esc_html( $addon['primary']['label'] ); ?>
										</span>
									<?php elseif ( ! empty( $addon['primary']['url'] ) ) : ?>
										<a
											href="<?php echo esc_url( $addon['primary']['url'] ); ?>"
											class="button nxtaf-addon-cta-primary"
											<?php echo $primary_external ? 'target="_blank" rel="noopener noreferrer"' : ''; ?>
										>
											<?php echo esc_html( $addon['primary']['label'] ); ?>
										</a>
									<?php endif; ?>
								<?php endif; ?>
							</div>
						</div>
					</article>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Load admin plugin helpers when needed.
	 *
	 * @return void
	 */
	protected static function ensure_plugin_admin_functions() {
		if ( ! function_exists( 'get_plugin_data' ) || ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
	}

	/**
	 * Get one absolute plugin file path from a plugin basename.
	 *
	 * @param string $plugin_basename Plugin basename.
	 * @return string
	 */
	protected static function get_plugin_file_path( $plugin_basename ) {
		return trailingslashit( WP_PLUGIN_DIR ) . ltrim( (string) $plugin_basename, '/\\' );
	}

	/**
	 * Get one local admin image URL from the Affiliate plugin asset folder.
	 *
	 * @param string $filename Image filename.
	 * @return string
	 */
	protected static function get_local_image_url( $filename ) {
		$filename = ltrim( (string) $filename, '/\\' );
		$path     = NXTAF_PATH . 'assets/admin/vendor/images/' . $filename;

		if ( ! file_exists( $path ) ) {
			return '';
		}

		return NXTAF_URL . 'assets/admin/vendor/images/' . $filename;
	}

	/**
	 * Build plugin card metadata from installed plugin headers when available.
	 *
	 * @param string $plugin_basename Plugin basename.
	 * @param array  $defaults        Default card values.
	 * @return array<string, string>
	 */
	protected static function get_plugin_card_data( $plugin_basename, $defaults ) {
		$defaults    = wp_parse_args(
			(array) $defaults,
			array(
				'name'        => '',
				'description' => '',
				'plugin_url'  => '',
			)
		);
		$plugin_file = self::get_plugin_file_path( $plugin_basename );

		if ( file_exists( $plugin_file ) ) {
			$plugin_data = get_plugin_data( $plugin_file, false, false );

			if ( ! empty( $plugin_data['Name'] ) ) {
				$defaults['name'] = (string) $plugin_data['Name'];
			}

			if ( ! empty( $plugin_data['Description'] ) ) {
				$defaults['description'] = wp_strip_all_tags( (string) $plugin_data['Description'] );
			}

			if ( ! empty( $plugin_data['PluginURI'] ) ) {
				$defaults['plugin_url'] = (string) $plugin_data['PluginURI'];
			}
		}

		return $defaults;
	}

	/**
	 * Build the primary action for one addon card.
	 *
	 * @param string $plugin_basename Plugin basename.
	 * @param string $install_slug    WordPress.org install slug when available.
	 * @param string $fallback_url    Fallback external URL.
	 * @param array  $labels          CTA labels.
	 * @return array<string, mixed>
	 */
	protected static function get_plugin_primary_action( $plugin_basename, $install_slug, $fallback_url, $labels = array() ) {
		$labels = wp_parse_args(
			(array) $labels,
			array(
				'upgrade'   => __( 'Upgrade', 'nxt-affiliate' ),
				'activate'  => __( 'Activate', 'nxt-affiliate' ),
				'install'   => __( 'Install', 'nxt-affiliate' ),
				'activated' => __( 'Activated', 'nxt-affiliate' ),
			)
		);
		$plugin_file = self::get_plugin_file_path( $plugin_basename );

		if ( function_exists( 'is_plugin_active' ) && is_plugin_active( $plugin_basename ) ) {
			return array(
				'label'    => $labels['activated'],
				'url'      => '',
				'external' => false,
				'disabled' => true,
			);
		}

		if ( file_exists( $plugin_file ) ) {
			return array(
				'label'    => $labels['activate'],
				'url'      => wp_nonce_url(
					add_query_arg(
						array(
							'action' => 'activate',
							'plugin' => $plugin_basename,
						),
						self_admin_url( 'plugins.php' )
					),
					'activate-plugin_' . $plugin_basename
				),
				'external' => false,
			);
		}

		if ( '' !== $install_slug ) {
			return array(
				'label'    => $labels['install'],
				'url'      => wp_nonce_url(
					add_query_arg(
						array(
							'action' => 'install-plugin',
							'plugin' => $install_slug,
						),
						self_admin_url( 'update.php' )
					),
					'install-plugin_' . $install_slug
				),
				'external' => false,
			);
		}

		return array(
			'label'    => $labels['upgrade'],
			'url'      => $fallback_url,
			'external' => true,
		);
	}
}
