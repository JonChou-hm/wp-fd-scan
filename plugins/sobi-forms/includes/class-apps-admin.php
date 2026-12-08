<?php
/**
 * Settings admin screen — catalog list and settings drawer.
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * WordPress admin UI for Sobi Forms settings (SMTP, Webhooks, …).
 */
class Sobiforms_Apps_Admin {

	const PAGE_SLUG        = 'sobiforms-settings';
	const LEGACY_PAGE_SLUG = 'sobiforms-apps';

	/**
	 * Whether the open settings section includes a fields wrapper.
	 *
	 * @var bool
	 */
	private static $section_has_fields = false;

	/**
	 * Register hooks.
	 */
	public static function init() {
		if ( ! is_admin() ) {
			return;
		}

		add_action( 'admin_init', array( __CLASS__, 'maybe_redirect_legacy_page' ), 1 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'network_admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_filter( 'admin_body_class', array( __CLASS__, 'admin_body_class' ) );

		Sobiforms_Apps_Smtp::init();
		Sobiforms_Apps_Antispam::init();
		Sobiforms_Apps_Webhooks::init();
		Sobiforms_Apps_Brevo::init();
		Sobiforms_Apps_Mailchimp::init();
		Sobiforms_Apps_Exports::init();
	}

	/**
	 * Redirect legacy Apps page slug to Settings (preserve query args).
	 */
	public static function maybe_redirect_legacy_page() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Admin screen routing only.
		$page = filter_input( INPUT_GET, 'page' );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( self::LEGACY_PAGE_SLUG !== $page ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Redirect preserves sanitized GET args.
		$args = wp_unslash( $_GET );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		unset( $args['page'], $args['filter'], $args['settings'], $args['app-enabled'], $args['app-disabled'] );
		$args['page'] = self::PAGE_SLUG;

		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Whether the current admin screen is the Settings page.
	 *
	 * @return bool
	 */
	public static function is_settings_screen() {
		return self::is_site_settings_screen() || self::is_network_settings_screen();
	}

	/**
	 * Whether the current screen is the site Settings page.
	 *
	 * @return bool
	 */
	public static function is_site_settings_screen() {
		if ( is_network_admin() ) {
			return false;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Admin screen routing only.
		$page = filter_input( INPUT_GET, 'page' );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		return in_array( $page, array( self::PAGE_SLUG, self::LEGACY_PAGE_SLUG ), true );
	}

	/**
	 * Whether the current screen is Network Admin → Settings.
	 *
	 * @return bool
	 */
	public static function is_network_settings_screen() {
		if ( ! is_multisite() || ! is_network_admin() ) {
			return false;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Admin screen routing only.
		$page = filter_input( INPUT_GET, 'page' );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		return self::PAGE_SLUG === $page;
	}

	/**
	 * Settings page context for registry filtering.
	 *
	 * @return string `site` or `network`.
	 */
	public static function get_page_context() {
		return self::is_network_settings_screen() ? 'network' : 'site';
	}

	/**
	 * App registry for the current Settings screen.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_page_registry() {
		$registry = Sobiforms_Apps::registry();

		/**
		 * Filter apps shown on the Settings admin page.
		 *
		 * @param array<string, array<string, mixed>> $registry App slug => definition.
		 * @param string                              $context  `site` or `network`.
		 */
		$context  = self::get_page_context();
		$registry = apply_filters( 'sobiforms_settings_page_registry', $registry, $context );

		if ( ! is_array( $registry ) ) {
			return array();
		}

		if ( 'network' === $context ) {
			$registry = array_filter(
				$registry,
				static function ( $app ) {
					return ! empty( $app['network'] );
				}
			);
		}

		return $registry;
	}

	/**
	 * Body class on the Settings screen (full-bleed split layout).
	 *
	 * @param string $classes Space-separated admin body classes.
	 * @return string
	 */
	public static function admin_body_class( $classes ) {
		if ( self::is_settings_screen() ) {
			$classes .= ' sobiforms-apps-screen';
		}

		return $classes;
	}

	/**
	 * Build a Settings admin URL.
	 *
	 * @param array<string, string> $args Query args.
	 * @return string
	 */
	public static function page_url( $args = array(), $force_network = null ) {
		$defaults = array( 'page' => self::PAGE_SLUG );
		$args     = array_merge( $defaults, $args );

		$network = null !== $force_network ? (bool) $force_network : is_network_admin();

		if ( $network && is_multisite() ) {
			return add_query_arg( $args, network_admin_url( 'admin.php' ) );
		}

		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Open an app settings section (header above field group).
	 *
	 * @param string               $title               Section heading.
	 * @param int                  $row_count           Field rows (0 = header only, no fields box).
	 * @param string               $description         Optional paragraph under the title (prefer a single title).
	 * @param callable|string|null $render_header_extra Optional inline actions after the title.
	 */
	public static function render_settings_section_open( $title, $row_count, $description = '', $render_header_extra = null ) {
		self::$section_has_fields = absint( $row_count ) > 0;
		$has_title                = '' !== $title;
		$has_extra                = is_callable( $render_header_extra );
		?>
		<section class="sobiforms-app-settings-section">
			<div class="sobiforms-settings-layout">
				<?php if ( $has_title || $has_extra || '' !== $description ) : ?>
					<div class="sobiforms-settings-layout__header">
						<?php if ( $has_title || $has_extra ) : ?>
							<div class="sobiforms-settings-layout__title-row">
								<?php if ( $has_title ) : ?>
									<h3 class="sobiforms-settings-layout__title"><?php echo esc_html( $title ); ?></h3>
								<?php endif; ?>
								<?php if ( $has_extra ) : ?>
									<div class="sobiforms-settings-layout__header-extra">
										<?php call_user_func( $render_header_extra ); ?>
									</div>
								<?php endif; ?>
							</div>
						<?php endif; ?>
						<?php if ( '' !== $description ) : ?>
							<p class="sobiforms-settings-layout__description"><?php echo esc_html( $description ); ?></p>
						<?php endif; ?>
					</div>
				<?php endif; ?>
				<?php if ( self::$section_has_fields ) : ?>
					<div class="sobiforms-settings-layout__fields">
				<?php endif; ?>
		<?php
	}

	/**
	 * Close a settings section opened with render_settings_section_open().
	 */
	public static function render_settings_section_close() {
		if ( self::$section_has_fields ) {
			echo '</div>';
		}
		echo '</div></section>';
		self::$section_has_fields = false;
	}

	/**
	 * Settings → Pro → Inbox Pro teaser when advanced_inbox is not licensed.
	 */
	public static function render_inbox_pro_teaser() {
		self::render_pro_teaser(
			'advanced_inbox',
			'settings-inbox-pro',
			'pro-feature-lead-management',
			array( __CLASS__, 'render_pro_teaser_preview_inbox_pro' )
		);
	}

	/**
	 * Settings → Pro → Client Portal teaser when advanced_inbox is not licensed.
	 */
	public static function render_portal_teaser() {
		self::render_pro_teaser(
			'advanced_inbox',
			'settings-portal',
			'pro-feature-client-portal',
			array( __CLASS__, 'render_pro_teaser_preview_portal' )
		);
	}

	/**
	 * Settings → Pro → White Label teaser when white_label is not licensed.
	 */
	public static function render_white_label_teaser() {
		self::render_pro_teaser(
			'white_label',
			'settings-white-label',
			'pro-feature-white-label',
			array( __CLASS__, 'render_pro_teaser_preview_white_label' )
		);
	}

	/**
	 * Settings → Pro → User roles teaser when advanced_inbox is not licensed.
	 */
	public static function render_user_roles_teaser() {
		self::render_pro_teaser(
			'advanced_inbox',
			'settings-user-roles',
			'pro-feature-user-roles',
			array( __CLASS__, 'render_pro_teaser_preview_user_roles' )
		);
	}

	/**
	 * Locked settings preview that mirrors the licensed Pro UI (WP.org Guideline 5).
	 *
	 * @param string   $feature_cap     Capability that unlocks the real app.
	 * @param string   $utm_content     Checkout placement slug.
	 * @param string   $learn_more_hash Marketing page feature anchor.
	 * @param callable $render_preview  Renders the fake settings body.
	 */
	private static function render_pro_teaser( $feature_cap, $utm_content, $learn_more_hash, $render_preview ) {
		if ( sobiforms_has_feature( $feature_cap ) ) {
			return;
		}

		if ( class_exists( 'Sobiforms_Branding' ) && Sobiforms_Branding::hide_promotional_ui() ) {
			return;
		}

		$pro_installed = defined( 'SOBIFORMS_PRO_VERSION' ) || class_exists( 'Sobiforms_Pro_Bootstrap', false );
		$cta_url       = $pro_installed
			? admin_url( 'admin.php?page=sobiforms-pro-license' )
			: Sobiforms_Marketing_Urls::pro_checkout_url( $utm_content );
		$unlock_label  = $pro_installed
			? __( 'Activate license to unlock', 'sobi-forms' )
			: __( 'Unlock with Pro', 'sobi-forms' );
		$cta_label     = $pro_installed
			? __( 'Activate license', 'sobi-forms' )
			: __( 'Get Pro', 'sobi-forms' );
		?>
		<div class="sobiforms-apps-panel__content sobiforms-apps-panel__content--pro-teaser">
			<div class="sobiforms-pro-teaser">
				<div class="sobiforms-pro-teaser__stage">
					<div class="sobiforms-pro-teaser__settings" aria-hidden="true">
						<?php call_user_func( $render_preview ); ?>
					</div>
					<div class="sobiforms-pro-teaser__veil">
						<div class="sobiforms-pro-teaser__card">
							<p class="sobiforms-pro-teaser__title">
								<span class="sobiforms-pro-teaser__lock" aria-hidden="true">
									<?php Sobiforms_Admin_Icons::render( 'lock', array( 'size' => 12, 'class' => 'sobiforms-pro-teaser__lock-icon' ) ); ?>
								</span>
								<?php echo esc_html( $unlock_label ); ?>
							</p>
							<div class="sobiforms-pro-teaser__actions">
								<a
									class="sobiforms-pro-teaser__get-pro"
									href="<?php echo esc_url( $cta_url ); ?>"
									<?php if ( ! $pro_installed ) : ?>
										target="_blank"
										rel="noopener noreferrer"
									<?php endif; ?>
								>
									<?php echo esc_html( $cta_label ); ?>
								</a>
								<?php if ( ! $pro_installed ) : ?>
									<a
										class="sobiforms-pro-teaser__learn-more"
										href="<?php echo esc_url( Sobiforms_Marketing_Urls::pro_learn_more_url( $utm_content, $learn_more_hash ) ); ?>"
										target="_blank"
										rel="noopener noreferrer"
									>
										<?php esc_html_e( 'Learn more', 'sobi-forms' ); ?>
										<span aria-hidden="true">→</span>
									</a>
								<?php endif; ?>
							</div>
						</div>
					</div>
				</div>
				<p class="screen-reader-text"><?php echo esc_html( $unlock_label ); ?></p>
			</div>
		</div>
		<?php
	}

	/**
	 * Disabled toggle matching licensed settings controls.
	 *
	 * @param bool   $checked Whether the toggle appears on.
	 * @param string $label   Accessible label.
	 */
	private static function render_pro_teaser_mock_toggle( $checked, $label ) {
		?>
		<span class="sobiforms-admin-toggle">
			<input type="checkbox" disabled tabindex="-1" <?php checked( $checked ); ?> />
			<span class="sobiforms-admin-toggle__track" aria-hidden="true">
				<span class="sobiforms-admin-toggle__thumb"></span>
			</span>
			<span class="screen-reader-text"><?php echo esc_html( $label ); ?></span>
		</span>
		<?php
	}

	/**
	 * Fake nav row matching Inbox Pro overview links (no destination).
	 *
	 * @param string $title       Row title.
	 * @param string $description Subtext.
	 */
	private static function render_pro_teaser_nav_row( $title, $description ) {
		?>
		<div class="sobiforms-settings-layout__row sobiforms-settings-layout__row--link sobiforms-pro-teaser__nav-row">
			<span class="sobiforms-settings-layout__label">
				<span class="sobiforms-settings-layout__label-text"><?php echo esc_html( $title ); ?></span>
				<span class="sobiforms-settings-layout__hint"><?php echo esc_html( $description ); ?></span>
			</span>
			<span class="sobiforms-settings-layout__control sobiforms-settings-layout__control--align-end">
				<span class="sobiforms-inbox-pro-nav-link" aria-hidden="true">
					<?php Sobiforms_Admin_Icons::render( 'chevron-right', array( 'size' => 18 ) ); ?>
				</span>
			</span>
		</div>
		<?php
	}

	/**
	 * White Label settings mock (mirrors Pro white-label app).
	 */
	private static function render_pro_teaser_preview_white_label() {
		?>
		<div class="sobiforms-app-settings-form">
			<?php
			self::render_settings_section_open( '', 1 );
			self::render_settings_field(
				__( 'Display name', 'sobi-forms' ),
				static function () {
					?>
					<input
						type="text"
						class="sobiforms-settings-input regular-text"
						value="<?php echo esc_attr__( 'Acme Forms', 'sobi-forms' ); ?>"
						disabled
						tabindex="-1"
					/>
					<?php
				},
				array(
					'hint' => __( 'By renaming Sobi Forms, links to sobiforms.com, Settings help links (docs, support), and other Sobi Forms prompts are hidden.', 'sobi-forms' ),
				)
			);
			self::render_settings_section_close();
			?>
		</div>
		<?php
	}

	/**
	 * Inbox Pro overview mock (nav rows + Activity toggle).
	 */
	private static function render_pro_teaser_preview_inbox_pro() {
		?>
		<div class="sobiforms-app-settings-form">
			<?php
			self::render_settings_section_open( '', 1 );
			self::render_pro_teaser_nav_row(
				__( 'Tags', 'sobi-forms' ),
				__( 'Manage tags', 'sobi-forms' )
			);
			self::render_pro_teaser_nav_row(
				__( 'Statuses', 'sobi-forms' ),
				__( 'Manage statuses', 'sobi-forms' )
			);
			self::render_pro_teaser_nav_row(
				__( 'Replies', 'sobi-forms' ),
				__( 'Reply to submissions directly from WordPress', 'sobi-forms' )
			);
			self::render_settings_section_close();

			self::render_settings_section_open( '', 1 );
			self::render_settings_field(
				__( 'Activity', 'sobi-forms' ),
				static function () {
					self::render_pro_teaser_mock_toggle( false, __( 'Activity', 'sobi-forms' ) );
				},
				array(
					'hint' => __( 'Show activity feed for each submission', 'sobi-forms' ),
				)
			);
			self::render_settings_section_close();
			?>
		</div>
		<?php
	}

	/**
	 * Client Portal settings mock.
	 */
	private static function render_pro_teaser_preview_portal() {
		?>
		<div class="sobiforms-app-settings-form">
			<?php
			self::render_settings_section_open( '', 1 );
			self::render_settings_field(
				__( 'Client Portal', 'sobi-forms' ),
				static function () {
					self::render_pro_teaser_mock_toggle( false, __( 'Client Portal', 'sobi-forms' ) );
				},
				array(
					'hint' => __( 'A dedicated inbox outside wp-admin — magic-link access, no WordPress accounts.', 'sobi-forms' ),
				)
			);
			self::render_settings_section_close();

			self::render_settings_section_open( __( 'Settings', 'sobi-forms' ), 2 );
			self::render_settings_field(
				__( 'Portal path', 'sobi-forms' ),
				static function () {
					?>
					<input
						type="text"
						class="sobiforms-settings-input regular-text"
						value="portal"
						disabled
						tabindex="-1"
					/>
					<?php
				},
				array(
					'hint' => __( 'Choose the custom URL path for your external inbox portal.', 'sobi-forms' ),
				)
			);
			self::render_settings_field(
				__( 'Link expiry (days)', 'sobi-forms' ),
				static function () {
					?>
					<input
						type="number"
						class="sobiforms-settings-input small-text"
						value="30"
						disabled
						tabindex="-1"
					/>
					<?php
				}
			);
			self::render_settings_section_close();

			self::render_settings_section_open(
				__( 'Users', 'sobi-forms' ),
				0,
				'',
				static function () {
					?>
					<button type="button" class="sobiforms-settings-inline-link" disabled tabindex="-1">
						<?php esc_html_e( 'Add User', 'sobi-forms' ); ?>
					</button>
					<?php
				}
			);
			?>
			<div class="sobiforms-apps-logs__table-wrap">
				<p class="sobiforms-apps-logs__empty">
					<?php esc_html_e( 'No portal users yet.', 'sobi-forms' ); ?>
				</p>
			</div>
			<?php
			self::render_settings_section_close();
			?>
		</div>
		<?php
	}

	/**
	 * User roles settings mock.
	 */
	private static function render_pro_teaser_preview_user_roles() {
		$roles = array(
			array( __( 'Editor', 'sobi-forms' ), false, false ),
			array( __( 'Author', 'sobi-forms' ), false, false ),
			array( __( 'Contributor', 'sobi-forms' ), false, false ),
		);
		?>
		<div class="sobiforms-app-settings-form">
			<?php self::render_settings_section_open( '', 0 ); ?>
			<div class="sobiforms-apps-logs__table-wrap">
				<table class="widefat sobiforms-inbox-tags-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Role', 'sobi-forms' ); ?></th>
							<th><?php esc_html_e( 'Manage Forms', 'sobi-forms' ); ?></th>
							<th><?php esc_html_e( 'View Submissions', 'sobi-forms' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $roles as $role ) : ?>
							<tr>
								<td><?php echo esc_html( $role[0] ); ?></td>
								<td><?php self::render_pro_teaser_mock_toggle( $role[1], __( 'Manage Forms', 'sobi-forms' ) ); ?></td>
								<td><?php self::render_pro_teaser_mock_toggle( $role[2], __( 'View Submissions', 'sobi-forms' ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<p class="sobiforms-settings-layout__hint" style="margin: 12px 0 0;">
				<?php esc_html_e( 'Administrators always have full access to settings, forms, and submissions.', 'sobi-forms' ); ?>
			</p>
			<?php self::render_settings_section_close(); ?>
		</div>
		<?php
	}

	/**
	 * Form actions row aligned with the settings fields column.
	 *
	 * @param callable|string|null $render_content Renders action buttons.
	 */
	public static function render_settings_actions( $render_content ) {
		?>
		<div class="sobiforms-app-settings-actions">
			<div class="sobiforms-app-settings-actions__content">
				<?php
				if ( is_callable( $render_content ) ) {
					call_user_func( $render_content );
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * One settings row: label (+ optional hint) on the left, control on the right.
	 *
	 * @param string                      $label          Field label (empty for toggle-only rows).
	 * @param callable|string|null        $render_control Renders the control markup.
	 * @param array<string, mixed>        $args           for, hint (string|string[]), hint_allow_html, label_after, align_end, hidden, row_attrs.
	 */
	public static function render_settings_field( $label, $render_control, $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'for'             => '',
				'hint'            => '',
				'hint_allow_html' => false,
				'label_after'     => null,
				'align_end'       => false,
				'hidden'          => false,
				'row_attrs'       => array(),
			)
		);

		$hints = array();
		if ( is_array( $args['hint'] ) ) {
			foreach ( $args['hint'] as $hint ) {
				$hint = (string) $hint;
				if ( '' !== $hint ) {
					$hints[] = $hint;
				}
			}
		} elseif ( '' !== (string) $args['hint'] ) {
			$hints[] = (string) $args['hint'];
		}

		$control_class = 'sobiforms-settings-layout__control';
		if ( ! empty( $args['align_end'] ) ) {
			$control_class .= ' sobiforms-settings-layout__control--align-end';
		}

		$row_attrs = array(
			'class' => 'sobiforms-settings-layout__row',
		);
		if ( ! empty( $args['hidden'] ) ) {
			$row_attrs['hidden'] = 'hidden';
		}
		if ( is_array( $args['row_attrs'] ) ) {
			foreach ( $args['row_attrs'] as $attr_key => $attr_value ) {
				$key = sanitize_key( (string) $attr_key );
				if ( '' === $key || 'class' === $key ) {
					continue;
				}
				$row_attrs[ $key ] = $attr_value;
			}
		}
		?>
		<div
			<?php
			foreach ( $row_attrs as $attr_key => $attr_value ) {
				if ( 'hidden' === $attr_key ) {
					echo ' hidden';
					continue;
				}
				if ( true === $attr_value || '' === $attr_value ) {
					printf( ' %s', esc_attr( $attr_key ) );
					continue;
				}
				printf( ' %s="%s"', esc_attr( $attr_key ), esc_attr( (string) $attr_value ) );
			}
			?>
		>
			<div class="sobiforms-settings-layout__label">
				<?php if ( '' !== $args['for'] ) : ?>
					<label class="sobiforms-settings-layout__label-text" for="<?php echo esc_attr( $args['for'] ); ?>"><?php echo esc_html( $label ); ?></label>
				<?php elseif ( '' !== $label ) : ?>
					<span class="sobiforms-settings-layout__label-text"><?php echo esc_html( $label ); ?></span>
				<?php endif; ?>
				<?php foreach ( $hints as $hint ) : ?>
					<?php self::render_settings_hint( $hint, ! empty( $args['hint_allow_html'] ) ); ?>
				<?php endforeach; ?>
				<?php
				if ( is_callable( $args['label_after'] ) ) {
					call_user_func( $args['label_after'] );
				}
				?>
			</div>
			<div class="<?php echo esc_attr( $control_class ); ?>">
				<?php
				if ( is_callable( $render_control ) ) {
					call_user_func( $render_control );
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Supplementary hint text for a settings field (label or control column).
	 *
	 * @param string $text       Hint text.
	 * @param bool   $allow_html When true, allow safe anchor tags in the hint.
	 */
	public static function render_settings_hint( $text, $allow_html = false ) {
		if ( '' === $text ) {
			return;
		}

		if ( $allow_html ) {
			echo '<span class="sobiforms-settings-layout__hint">' . wp_kses(
				$text,
				array(
					'a' => array(
						'href'   => array(),
						'target' => array(),
						'rel'    => array(),
					),
					'code' => array(
						'class' => array(),
					),
				)
			) . '</span>';
			return;
		}

		echo '<span class="sobiforms-settings-layout__hint">' . esc_html( $text ) . '</span>';
	}

	/**
	 * Open a settings select wrapper (chevron overlay; pair with render_settings_select_close).
	 */
	public static function render_settings_select_open() {
		echo '<span class="sobiforms-settings-select">';
	}

	/**
	 * Close a settings select wrapper opened with render_settings_select_open().
	 */
	public static function render_settings_select_close() {
		echo '<span class="sobiforms-settings-select__chevron" aria-hidden="true">';
		Sobiforms_Admin_Icons::render( 'chevron-down', array( 'size' => 14 ) );
		echo '</span></span>';
	}

	/**
	 * Empty state for SMTP / Webhooks / Exports log tables.
	 *
	 * @param string $message   Empty copy.
	 * @param bool   $with_wrap Wrap in bordered container (false when already inside one).
	 */
	public static function render_apps_logs_empty( $message, $with_wrap = true ) {
		if ( $with_wrap ) {
			echo '<div class="sobiforms-apps-logs__table-wrap">';
		}
		echo '<p class="sobiforms-apps-logs__empty">' . esc_html( $message ) . '</p>';
		if ( $with_wrap ) {
			echo '</div>';
		}
	}

	/**
	 * Open a shared apps log table (SMTP, Webhooks, Exports jobs).
	 *
	 * @param array<int, array{label: string, screen_reader?: bool}> $columns   Column headers.
	 * @param bool                                                   $with_wrap Wrap table in bordered container.
	 */
	public static function render_apps_logs_table_start( $columns, $with_wrap = true ) {
		if ( $with_wrap ) {
			echo '<div class="sobiforms-apps-logs__table-wrap">';
		}
		?>
		<table class="sobiforms-apps-logs__table widefat">
			<thead>
				<tr>
					<?php foreach ( $columns as $column ) : ?>
						<th scope="col">
							<?php if ( ! empty( $column['screen_reader'] ) ) : ?>
								<span class="screen-reader-text"><?php echo esc_html( $column['label'] ); ?></span>
							<?php else : ?>
								<?php echo esc_html( $column['label'] ); ?>
							<?php endif; ?>
						</th>
					<?php endforeach; ?>
				</tr>
			</thead>
			<tbody>
		<?php
	}

	/**
	 * Close a table opened with render_apps_logs_table_start().
	 *
	 * @param bool $with_wrap Whether a wrap was opened.
	 */
	public static function render_apps_logs_table_end( $with_wrap = true ) {
		echo '</tbody></table>';
		if ( $with_wrap ) {
			echo '</div>';
		}
	}

	/**
	 * When column for apps log / export tables.
	 *
	 * @param string $created_at MySQL datetime or empty.
	 */
	public static function render_apps_log_when_cell( $created_at ) {
		$created    = (string) $created_at;
		$created_ts = $created ? strtotime( $created ) : false;
		$when_date  = $created_ts ? wp_date( 'Y-m-d', $created_ts ) : '—';
		$when_time  = $created_ts ? wp_date( 'H:i:s', $created_ts ) : '';
		?>
		<td class="sobiforms-apps-logs__when">
			<?php if ( $created_ts ) : ?>
				<time datetime="<?php echo esc_attr( $created ); ?>">
					<span class="sobiforms-apps-logs__when-date"><?php echo esc_html( $when_date ); ?></span>
					<span class="sobiforms-apps-logs__when-time"><?php echo esc_html( $when_time ); ?></span>
				</time>
			<?php else : ?>
				<?php echo esc_html( $when_date ); ?>
			<?php endif; ?>
		</td>
		<?php
	}

	/**
	 * Render the Settings admin page.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$app_slug = self::get_drawer_app_slug();
		if ( '' !== $app_slug ) {
			self::render_settings_detail( $app_slug );
			return;
		}

		self::render_apps_catalog();
	}

	/**
	 * Render the Network Admin Settings page (network-scoped apps only).
	 */
	public static function render_network_page() {
		if ( ! current_user_can( 'manage_network_options' ) ) {
			return;
		}

		if ( empty( self::get_page_registry() ) ) {
			self::render_network_settings_landing();
			return;
		}

		$app_slug = self::get_drawer_app_slug();
		if ( '' !== $app_slug ) {
			self::render_settings_detail( $app_slug );
			return;
		}

		self::render_apps_catalog();
	}

	/**
	 * Network Admin placeholder when no network-level settings apps are registered.
	 */
	private static function render_network_settings_landing() {
		$dashboard_url = is_multisite()
			? network_admin_url( 'admin.php?page=sobiforms-network' )
			: '';
		?>
		<div class="wrap sobiforms-network-settings-landing">
			<h1><?php esc_html_e( 'Settings', 'sobi-forms' ); ?></h1>
			<p class="description">
				<?php esc_html_e( 'SMTP, exports, integrations, and white label are configured per site. Switch to a site dashboard, then open Sobi Forms → Settings.', 'sobi-forms' ); ?>
			</p>
			<?php if ( '' !== $dashboard_url ) : ?>
				<p>
					<a class="button button-secondary" href="<?php echo esc_url( $dashboard_url ); ?>">
						<?php esc_html_e( 'Network dashboard', 'sobi-forms' ); ?>
					</a>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Settings catalog — sidebar + home (FAQ / help when no app selected).
	 */
	private static function render_apps_catalog() {
		$registry = self::get_page_registry();
		?>
		<div class="wrap sobiforms-apps-page" data-sobiforms-apps>
			<h1 class="screen-reader-text"><?php esc_html_e( 'Settings', 'sobi-forms' ); ?></h1>

			<?php if ( empty( $registry ) ) : ?>
				<p class="sobiforms-apps-page__empty"><?php esc_html_e( 'No settings are available yet.', 'sobi-forms' ); ?></p>
			<?php else : ?>
				<div class="sobiforms-apps-layout">
					<?php self::render_settings_nav( '' ); ?>
					<main class="sobiforms-apps-main sobiforms-apps-main--home">
						<?php Sobiforms_Admin::render_settings_home(); ?>
					</main>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Left navigation — top-level settings grouped like the former catalog.
	 *
	 * @param string $active_slug Current app slug, or empty on the overview.
	 */
	private static function render_settings_nav( $active_slug ) {
		$sections = self::get_settings_catalog_sections();
		?>
		<nav class="sobiforms-apps-nav" aria-label="<?php esc_attr_e( 'Settings', 'sobi-forms' ); ?>">
			<?php foreach ( $sections as $section_slug => $section ) : ?>
				<?php if ( empty( $section['apps'] ) ) : ?>
					<?php continue; ?>
				<?php endif; ?>
				<div class="sobiforms-apps-nav__group" data-sobiforms-apps-section="<?php echo esc_attr( $section_slug ); ?>">
					<h2 class="sobiforms-apps-nav__heading">
						<span class="sobiforms-apps-nav__heading-text"><?php echo esc_html( $section['title'] ); ?></span>
						<?php if ( 'pro' === $section_slug ) : ?>
							<span
								class="sobiforms-pro-badge"
								title="<?php esc_attr_e( 'Pro', 'sobi-forms' ); ?>"
								aria-label="<?php esc_attr_e( 'Pro', 'sobi-forms' ); ?>"
							>
								<?php Sobiforms_Admin_Icons::render( 'crown', array( 'size' => 10, 'class' => 'sobiforms-pro-badge__icon' ) ); ?>
							</span>
						<?php endif; ?>
					</h2>
					<ul class="sobiforms-apps-nav__list">
						<?php foreach ( $section['apps'] as $slug => $app ) : ?>
							<?php
							$url      = self::page_url( array( 'app' => $slug ) );
							$is_active = $slug === $active_slug;
							?>
							<li class="sobiforms-apps-nav__item">
								<a
									class="sobiforms-apps-nav__link<?php echo $is_active ? ' is-active' : ''; ?>"
									href="<?php echo esc_url( $url ); ?>"
									<?php echo $is_active ? ' aria-current="page"' : ''; ?>
								>
									<?php self::render_app_icon( $app, 'nav' ); ?>
									<span class="sobiforms-apps-nav__label">
										<span class="sobiforms-apps-nav__title"><?php echo esc_html( $app['name'] ?? $slug ); ?></span>
									</span>
								</a>
							</li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endforeach; ?>
		</nav>
		<?php
	}

	/**
	 * Settings catalog sections: General, Integrations, then Pro.
	 *
	 * @return array<string, array{title: string, apps: array<string, array<string, mixed>>}>
	 */
	private static function get_settings_catalog_sections() {
		$sections = array(
			'general' => array(
				'title' => __( 'General', 'sobi-forms' ),
				'apps'  => array(),
			),
			'integrations' => array(
				'title' => __( 'Automations', 'sobi-forms' ),
				'apps'  => array(),
			),
			'pro' => array(
				'title' => __( 'Pro', 'sobi-forms' ),
				'apps'  => array(),
			),
		);

		foreach ( self::get_page_registry() as $slug => $app ) {
			if ( self::is_pro_tier_app( $app ) ) {
				$sections['pro']['apps'][ $slug ] = $app;
				continue;
			}

			$category = sanitize_key( (string) ( $app['category'] ?? '' ) );
			if ( 'integrations' === $category ) {
				$sections['integrations']['apps'][ $slug ] = $app;
				continue;
			}

			$sections['general']['apps'][ $slug ] = $app;
		}

		$sections['pro']['apps'] = self::sort_pro_section_apps( $sections['pro']['apps'] );

		return $sections;
	}

	/**
	 * Stable Pro nav order (teasers and licensed apps).
	 *
	 * @param array<string, array<string, mixed>> $apps Pro apps keyed by slug.
	 * @return array<string, array<string, mixed>>
	 */
	private static function sort_pro_section_apps( array $apps ) {
		if ( count( $apps ) < 2 ) {
			return $apps;
		}

		$preferred = array( 'inbox-pro', 'portal', 'wp-access', 'white-label' );
		$ordered   = array();

		foreach ( $preferred as $slug ) {
			if ( isset( $apps[ $slug ] ) ) {
				$ordered[ $slug ] = $apps[ $slug ];
				unset( $apps[ $slug ] );
			}
		}

		return $ordered + $apps;
	}

	/**
	 * Full-page settings detail for a single registered app.
	 *
	 * @param string $slug App slug.
	 */
	private static function render_settings_detail( $slug ) {
		$registry = self::get_page_registry();
		$app      = $registry[ $slug ] ?? null;

		if ( ! is_array( $app ) ) {
			self::render_apps_catalog();
			return;
		}

		$callback    = $app['settings_callback'] ?? null;
		$initial_tab = self::get_drawer_tab( $slug );
		?>
		<div
			class="wrap sobiforms-apps-page sobiforms-apps-detail"
			data-sobiforms-apps
			data-sobiforms-apps-detail
			data-open-slug="<?php echo esc_attr( $slug ); ?>"
			<?php if ( '' !== $initial_tab ) : ?>
				data-open-tab="<?php echo esc_attr( $initial_tab ); ?>"
			<?php endif; ?>
		>
			<h1 class="screen-reader-text"><?php esc_html_e( 'Settings', 'sobi-forms' ); ?></h1>

			<div class="sobiforms-apps-layout">
				<?php self::render_settings_nav( $slug ); ?>

				<main
					class="sobiforms-apps-main sobiforms-apps-detail__sheet sobiforms-apps-drawer__sheet"
					data-sobiforms-app-sheet="<?php echo esc_attr( $slug ); ?>"
					<?php if ( in_array( $slug, array( 'spam-protection', 'inbox-pro' ), true ) ) : ?>
						data-initial-tab="<?php echo esc_attr( $initial_tab ); ?>"
					<?php endif; ?>
				>
					<div class="sobiforms-apps-detail__body sobiforms-apps-drawer__body sobiforms-apps-panel__body">
						<div class="sobiforms-apps-drawer__header">
							<h2 class="sobiforms-apps-drawer__title">
								<?php self::render_detail_title( $slug, $app, $initial_tab ); ?>
							</h2>
							<?php self::render_panel_header_actions( $slug, $app ); ?>
						</div>
						<?php
						if ( is_callable( $callback ) ) {
							call_user_func( $callback );
						} else {
							echo '<p>' . esc_html__( 'Settings for this item are not available.', 'sobi-forms' ) . '</p>';
						}
						?>
					</div>
				</main>
			</div>
		</div>
		<?php
	}

	/**
	 * Detail page title — plain app name, or breadcrumb on nested sections.
	 *
	 * @param string               $slug        App slug.
	 * @param array<string, mixed> $app         App definition.
	 * @param string               $initial_tab Active drawer tab.
	 */
	private static function render_detail_title( $slug, $app, $initial_tab ) {
		$app_name = (string) ( $app['name'] ?? $slug );
		$tabs     = self::get_app_drawer_tabs( $slug );
		$default  = '' !== $initial_tab && ! empty( $tabs ) ? (string) array_key_first( $tabs ) : '';
		$nested   = '' !== $initial_tab && '' !== $default && $initial_tab !== $default && isset( $tabs[ $initial_tab ] );

		if ( ! $nested ) {
			?>
			<span class="sobiforms-apps-drawer__title-text"><?php echo esc_html( $app_name ); ?></span>
			<?php
			return;
		}

		$overview_url = self::page_url( array( 'app' => $slug ) );
		$section_label = (string) $tabs[ $initial_tab ];
		?>
		<span class="sobiforms-apps-drawer__breadcrumb">
			<a class="sobiforms-apps-drawer__breadcrumb-parent" href="<?php echo esc_url( $overview_url ); ?>">
				<?php echo esc_html( $app_name ); ?>
			</a>
			<span class="sobiforms-apps-drawer__breadcrumb-sep" aria-hidden="true">/</span>
			<span class="sobiforms-apps-drawer__title-text"><?php echo esc_html( $section_label ); ?></span>
		</span>
		<?php
	}

	/**
	 * Single clickable settings row in the catalog list.
	 *
	 * @param string               $slug Setting slug.
	 * @param array<string, mixed> $app  Setting definition.
	 */
	private static function render_settings_row( $slug, $app ) {
		$url = self::page_url( array( 'app' => $slug ) );
		?>
		<a
			class="sobiforms-apps-row"
			href="<?php echo esc_url( $url ); ?>"
			data-sobiforms-app-card
		>
			<?php self::render_app_icon( $app, 'row' ); ?>
			<span class="sobiforms-apps-row__body">
				<span class="sobiforms-apps-row__title-row">
					<span class="sobiforms-apps-row__title"><?php echo esc_html( $app['name'] ?? $slug ); ?></span>
					<?php self::render_pro_tier_badge( $app ); ?>
				</span>
				<?php if ( ! empty( $app['description'] ) ) : ?>
					<span class="sobiforms-apps-row__desc"><?php echo esc_html( $app['description'] ); ?></span>
				<?php endif; ?>
			</span>
			<span class="sobiforms-apps-row__chevron" aria-hidden="true">
				<?php Sobiforms_Admin_Icons::render( 'chevron-right', array( 'size' => 18 ) ); ?>
			</span>
		</a>
		<?php
	}

	/**
	 * Whether a settings app is marked as a Pro-tier feature.
	 *
	 * @param array<string, mixed> $app Setting definition.
	 * @return bool
	 */
	private static function is_pro_tier_app( $app ) {
		$tier = sanitize_key( (string) ( $app['tier'] ?? 'free' ) );

		return in_array( $tier, array( 'pro', 'pro_bulk' ), true );
	}

	/**
	 * Gold "Pro" pill for Pro-tier apps in the settings catalog and drawer.
	 *
	 * @param array<string, mixed> $app Setting definition.
	 */
	private static function render_pro_tier_badge( $app ) {
		if ( ! self::is_pro_tier_app( $app ) ) {
			return;
		}
		?>
		<span
			class="sobiforms-pro-badge"
			title="<?php esc_attr_e( 'Pro', 'sobi-forms' ); ?>"
			aria-label="<?php esc_attr_e( 'Pro', 'sobi-forms' ); ?>"
		>
			<?php Sobiforms_Admin_Icons::render( 'crown', array( 'size' => 10, 'class' => 'sobiforms-pro-badge__icon' ) ); ?>
		</span>
		<?php
	}

	/**
	 * App icon — optional logo image or Lucide fallback (catalog row, nav, or drawer header).
	 *
	 * @param array<string, mixed> $app     Setting definition.
	 * @param string               $context `row`, `nav`, or `drawer`.
	 */
	private static function render_app_icon( $app, $context = 'row' ) {
		$logo_url  = isset( $app['logo_url'] ) ? (string) $app['logo_url'] : '';
		$is_drawer = 'drawer' === $context;
		$is_nav    = 'nav' === $context;

		if ( '' !== $logo_url ) {
			if ( $is_drawer ) {
				?>
				<img
					class="sobiforms-apps-drawer__logo"
					src="<?php echo esc_url( $logo_url ); ?>"
					alt=""
					width="32"
					height="32"
				/>
				<?php
				return;
			}
			if ( $is_nav ) {
				?>
				<span class="sobiforms-apps-nav__icon sobiforms-apps-nav__icon--logo">
					<img class="sobiforms-apps-nav__logo" src="<?php echo esc_url( $logo_url ); ?>" alt="" />
				</span>
				<?php
				return;
			}
			?>
			<span class="sobiforms-apps-row__icon sobiforms-apps-row__icon--logo">
				<img class="sobiforms-apps-row__logo" src="<?php echo esc_url( $logo_url ); ?>" alt="" />
			</span>
			<?php
			return;
		}

		$icon = $app['icon'] ?? 'unseen';

		if ( $is_drawer ) {
			?>
			<span class="sobiforms-apps-drawer__icon sobiforms-apps-drawer__icon--lucide">
				<?php Sobiforms_Admin_Icons::render( $icon, array( 'size' => 20 ) ); ?>
			</span>
			<?php
			return;
		}

		if ( $is_nav ) {
			?>
			<span class="sobiforms-apps-nav__icon sobiforms-apps-nav__icon--lucide">
				<?php Sobiforms_Admin_Icons::render( $icon, array( 'size' => 18 ) ); ?>
			</span>
			<?php
			return;
		}
		?>
		<span class="sobiforms-apps-row__icon sobiforms-apps-row__icon--lucide">
			<?php Sobiforms_Admin_Icons::render( $icon, array( 'size' => 20 ) ); ?>
		</span>
		<?php
	}

	/**
	 * Header actions for a settings drawer (optional).
	 *
	 * @param string               $slug Setting slug.
	 * @param array<string, mixed> $app  Setting definition.
	 */
	public static function render_panel_header_actions( $slug, $app ) {
		$header_callback = $app['header_actions_callback'] ?? null;
		if ( ! is_callable( $header_callback ) ) {
			return;
		}

		echo '<div class="sobiforms-apps-drawer__header-actions">';
		echo '<div class="sobiforms-apps-panel__header-actions-primary">';
		call_user_func( $header_callback );
		echo '</div></div>';
	}

	/**
	 * Active drawer tab for an app (deep link routing).
	 *
	 * @param string $app_slug App slug.
	 * @return string
	 */
	public static function get_drawer_tab( $app_slug ) {
		$tabs = self::get_app_drawer_tabs( $app_slug );
		if ( empty( $tabs ) ) {
			return '';
		}

		$default_tab = (string) array_key_first( $tabs );

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Admin screen routing only.
		$app_raw = filter_input( INPUT_GET, 'app' );
		$app     = is_string( $app_raw ) ? sanitize_key( $app_raw ) : '';

		if ( $app !== $app_slug ) {
			return $default_tab;
		}

		$tab_raw = filter_input( INPUT_GET, 'tab' );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$tab = is_string( $tab_raw ) && '' !== $tab_raw ? sanitize_key( $tab_raw ) : $default_tab;

		return array_key_exists( $tab, $tabs ) ? $tab : $default_tab;
	}

	/**
	 * Tab definitions per settings drawer app.
	 *
	 * @param string $app_slug App slug.
	 * @return array<string, string>
	 */
	private static function get_app_drawer_tabs( $app_slug ) {
		if ( 'spam-protection' === $app_slug ) {
			return Sobiforms_Apps_Antispam::get_drawer_tab_definitions();
		}

		if ( 'inbox-pro' === $app_slug && class_exists( 'Sobiforms_Pro_Inbox_App' ) ) {
			return Sobiforms_Pro_Inbox_App::get_drawer_tab_definitions();
		}

		return array();
	}

	/**
	 * Setting slug to open as the full-page detail view.
	 *
	 * @return string
	 */
	private static function get_drawer_app_slug() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Admin screen routing only.
		$app = filter_input( INPUT_GET, 'app' );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$app      = is_string( $app ) ? sanitize_key( $app ) : '';
		$registry = self::get_page_registry();

		if ( '' !== $app && isset( $registry[ $app ] ) ) {
			return $app;
		}

		return '';
	}

	/**
	 * Enqueue Settings screen assets.
	 *
	 * @param string $hook Admin page hook.
	 */
	public static function enqueue_assets( $hook ) {
		if ( false === strpos( $hook, self::PAGE_SLUG ) ) {
			return;
		}

		$admin_css_path = SOBIFORMS_PATH . 'assets/css/admin.css';
		$admin_css_ver  = file_exists( $admin_css_path ) ? (string) filemtime( $admin_css_path ) : SOBIFORMS_VERSION;
		wp_enqueue_style( 'sobiforms-admin', SOBIFORMS_URL . 'assets/css/admin.css', array(), $admin_css_ver );

		wp_enqueue_script(
			'sobiforms-admin-apps',
			SOBIFORMS_URL . 'assets/js/admin-apps.js',
			array(),
			SOBIFORMS_VERSION,
			true
		);

		wp_localize_script(
			'sobiforms-admin-apps',
			'sobiformsApps',
			array(
				'flashToasts' => self::get_flash_toasts(),
			)
		);

		Sobiforms_Apps_Smtp::enqueue_admin_script();
		Sobiforms_Apps_Antispam::enqueue_admin_script();
		Sobiforms_Apps_Exports::enqueue_admin_script();
		Sobiforms_Apps_Brevo::enqueue_admin_script();
		Sobiforms_Apps_Mailchimp::enqueue_admin_script();

		if ( class_exists( 'Sobiforms_Pro_Inbox_App' ) ) {
			Sobiforms_Pro_Inbox_App::enqueue_admin_script();
		}

		if ( class_exists( 'Sobiforms_Pro_Portal_App' ) ) {
			Sobiforms_Pro_Portal_App::enqueue_admin_script();
		}

		if ( class_exists( 'Sobiforms_Pro_White_Label_App' ) ) {
			Sobiforms_Pro_White_Label_App::enqueue_admin_script();
		}

		if ( class_exists( 'Sobiforms_Pro_Wp_Access_App' ) ) {
			Sobiforms_Pro_Wp_Access_App::enqueue_admin_script();
		}
	}

	/**
	 * Flash feedback after settings save (consumed as JS toasts).
	 *
	 * @return array<int, array{type: string, message: string}>
	 */
	public static function get_flash_toasts() {
		$toasts = array();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display-only query args after verified POST handlers.
		if ( isset( $_GET['smtp-saved'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['smtp-saved'] ) ) ) {
			$toasts[] = array(
				'type'    => 'success',
				'message' => __( 'SMTP settings saved.', 'sobi-forms' ),
			);
		}

		if ( isset( $_GET['spam-protection-saved'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['spam-protection-saved'] ) ) ) {
			$toasts[] = array(
				'type'    => 'success',
				'message' => __( 'Spam protection settings saved.', 'sobi-forms' ),
			);
		}

		if ( isset( $_GET['mailchimp-saved'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['mailchimp-saved'] ) ) ) {
			$toasts[] = array(
				'type'    => 'success',
				'message' => __( 'Mailchimp settings saved.', 'sobi-forms' ),
			);
		}

		if ( isset( $_GET['brevo-saved'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['brevo-saved'] ) ) ) {
			$toasts[] = array(
				'type'    => 'success',
				'message' => __( 'Brevo settings saved.', 'sobi-forms' ),
			);
		}

		if ( isset( $_GET['white-label-saved'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['white-label-saved'] ) ) ) {
			$toasts[] = array(
				'type'    => 'success',
				'message' => __( 'White Label settings saved.', 'sobi-forms' ),
			);
		}

		if ( isset( $_GET['inbox-pro-saved'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['inbox-pro-saved'] ) ) ) {
			$toasts[] = array(
				'type'    => 'success',
				'message' => __( 'Inbox Pro settings saved.', 'sobi-forms' ),
			);
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$error = get_transient( 'sobiforms_spam_save_error' );
		if ( is_string( $error ) && '' !== $error ) {
			delete_transient( 'sobiforms_spam_save_error' );
			$toasts[] = array(
				'type'    => 'error',
				'message' => $error,
			);
		}

		return $toasts;
	}
}
