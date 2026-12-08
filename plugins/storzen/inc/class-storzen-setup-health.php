<?php
/**
 * Storzen — Setup Health.
 *
 * Small, read-only status helpers used by:
 *  - the Setup Wizard (Elementor fallback on the Widgets step), and
 *  - the "Setup Health" card on Storzen → Modules.
 *
 * Nothing here writes data or makes a remote request. Every check reads
 * state that WordPress / WooCommerce / Elementor already keep in memory or
 * in cached options, so the card is cheap to render.
 *
 * @package storzen
 * @since   1.1.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Storzen_Setup_Health' ) ) {

	/**
	 * Class Storzen_Setup_Health
	 */
	final class Storzen_Setup_Health {

		/** Plugin file of Elementor (free) inside wp-content/plugins. */
		const ELEMENTOR_FILE = 'elementor/elementor.php';

		/** Lowest Elementor / WooCommerce versions Storzen supports. */
		const MIN_ELEMENTOR = '2.0.0';
		const MIN_WOO       = '7.0';

		/** Page-template slots that make up a working store, in display order. */
		const CORE_TEMPLATE_SLOTS = array( 'shop_tpl', 'single_tpl', 'cart_tpl', 'checkout_tpl' );

		/**
		 * Is Elementor loaded on this request?
		 *
		 * @return bool
		 */
		public static function is_elementor_active() {
			return did_action( 'elementor/loaded' ) > 0 || defined( 'ELEMENTOR_VERSION' );
		}

		/**
		 * Elementor state with a ready-to-use call to action.
		 *
		 * status: active | outdated | inactive | missing
		 *
		 * The action URL is only returned when the current user is allowed to
		 * perform it, so the markup never offers a button that would end in
		 * "Sorry, you are not allowed to…".
		 *
		 * @return array{status:string,version:string,message:string,action_url:string,action_label:string}
		 */
		public static function elementor_state() {
			$state = array(
				'status'       => 'missing',
				'version'      => '',
				'message'      => '',
				'action_url'   => '',
				'action_label' => '',
			);

			if ( self::is_elementor_active() ) {
				$version          = defined( 'ELEMENTOR_VERSION' ) ? (string) ELEMENTOR_VERSION : '';
				$state['version'] = $version;

				if ( '' !== $version && version_compare( $version, self::MIN_ELEMENTOR, '<' ) ) {
					$state['status']  = 'outdated';
					$state['message'] = sprintf(
						/* translators: 1: installed Elementor version, 2: minimum supported version. */
						__( 'Elementor %1$s is too old. Storzen widgets need Elementor %2$s or newer.', 'storzen' ),
						$version,
						self::MIN_ELEMENTOR
					);
					if ( current_user_can( 'update_plugins' ) ) {
						$state['action_url']   = self_admin_url( 'plugins.php' );
						$state['action_label'] = __( 'Update Elementor', 'storzen' );
					}
					return $state;
				}

				$state['status'] = 'active';
				return $state;
			}

			if ( self::is_elementor_installed() ) {
				$state['status']  = 'inactive';
				$state['message'] = __( 'Elementor is installed but not active. Activate it to use the Storzen widgets and starter templates.', 'storzen' );
				if ( current_user_can( 'activate_plugins' ) ) {
					$state['action_url']   = wp_nonce_url(
						self_admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( self::ELEMENTOR_FILE ) ),
						'activate-plugin_' . self::ELEMENTOR_FILE
					);
					$state['action_label'] = __( 'Activate Elementor', 'storzen' );
				}
				return $state;
			}

			$state['message'] = __( 'Elementor is not installed. Storzen widgets and starter templates need it — the conversion modules work without it.', 'storzen' );
			if ( current_user_can( 'install_plugins' ) ) {
				$state['action_url']   = wp_nonce_url(
					self_admin_url( 'update.php?action=install-plugin&plugin=elementor' ),
					'install-plugin_elementor'
				);
				$state['action_label'] = __( 'Install Elementor', 'storzen' );
			}
			return $state;
		}

		/**
		 * Is Elementor present in the plugins folder (active or not)?
		 *
		 * @return bool
		 */
		private static function is_elementor_installed() {
			if ( ! function_exists( 'get_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			return array_key_exists( self::ELEMENTOR_FILE, get_plugins() );
		}

		/**
		 * Build every row of the Setup Health card.
		 *
		 * Each row: id, label, status (ok | warn | error), detail, action_url, action_label.
		 *
		 * @return array<int, array<string, string>>
		 */
		public static function get_checks() {
			return array(
				self::check_woocommerce(),
				self::check_elementor(),
				self::check_templates(),
				self::check_modules(),
			);
		}

		/**
		 * Row: WooCommerce.
		 *
		 * @return array<string, string>
		 */
		private static function check_woocommerce() {
			$row = array(
				'id'           => 'woocommerce',
				'label'        => __( 'WooCommerce', 'storzen' ),
				'status'       => 'ok',
				'detail'       => '',
				'action_url'   => '',
				'action_label' => '',
			);

			if ( ! defined( 'WC_VERSION' ) ) {
				$row['status'] = 'error';
				$row['detail'] = __( 'Not active. Storzen needs WooCommerce to work.', 'storzen' );
				if ( current_user_can( 'install_plugins' ) ) {
					$row['action_url']   = admin_url( 'plugin-install.php?s=woocommerce&tab=search&type=term' );
					$row['action_label'] = __( 'Get WooCommerce', 'storzen' );
				}
				return $row;
			}

			if ( version_compare( WC_VERSION, self::MIN_WOO, '<' ) ) {
				$row['status'] = 'warn';
				$row['detail'] = sprintf(
					/* translators: 1: installed WooCommerce version, 2: minimum supported version. */
					__( 'Version %1$s — Storzen needs %2$s or newer.', 'storzen' ),
					WC_VERSION,
					self::MIN_WOO
				);
				return $row;
			}

			/* translators: %s: installed WooCommerce version. */
			$row['detail'] = sprintf( __( 'Active — version %s', 'storzen' ), WC_VERSION );
			return $row;
		}

		/**
		 * Row: Elementor.
		 *
		 * @return array<string, string>
		 */
		private static function check_elementor() {
			$elementor = self::elementor_state();
			$row       = array(
				'id'           => 'elementor',
				'label'        => __( 'Elementor', 'storzen' ),
				'status'       => 'ok',
				'detail'       => '',
				'action_url'   => $elementor['action_url'],
				'action_label' => $elementor['action_label'],
			);

			switch ( $elementor['status'] ) {
				case 'active':
					if ( '' !== $elementor['version'] ) {
						$row['detail'] = sprintf(
							/* translators: %s: installed Elementor version. */
							__( 'Active — version %s', 'storzen' ),
							$elementor['version']
						);
					} else {
						$row['detail'] = __( 'Active', 'storzen' );
					}
					break;
				case 'outdated':
					$row['status'] = 'warn';
					$row['detail'] = $elementor['message'];
					break;
				default:
					// Elementor is optional: modules work without it, so this is a
					// "needs attention" row, not an error.
					$row['status'] = 'warn';
					$row['detail'] = $elementor['message'];
					break;
			}

			return $row;
		}

		/**
		 * Row: page templates assigned to the core WooCommerce pages.
		 *
		 * @return array<string, string>
		 */
		private static function check_templates() {
			$row = array(
				'id'           => 'templates',
				'label'        => __( 'Page templates', 'storzen' ),
				'status'       => 'ok',
				'detail'       => '',
				'action_url'   => self::page_templates_url(),
				'action_label' => __( 'Assign templates', 'storzen' ),
			);

			if ( ! self::is_elementor_active() ) {
				$row['status']       = 'warn';
				$row['detail']       = __( 'Needs Elementor. Templates are optional — your theme templates are used until you assign one.', 'storzen' );
				$row['action_url']   = '';
				$row['action_label'] = '';
				return $row;
			}

			$settings = class_exists( 'Storzen_WC_Elementor_Templates' )
				? Storzen_WC_Elementor_Templates::get_settings()
				: (array) get_option( 'pk_storzen_templates_page_templates', array() );

			$labels = array(
				'shop_tpl'     => __( 'Shop', 'storzen' ),
				'single_tpl'   => __( 'Single product', 'storzen' ),
				'cart_tpl'     => __( 'Cart', 'storzen' ),
				'checkout_tpl' => __( 'Checkout', 'storzen' ),
			);

			$assigned = 0;
			$missing  = array();
			foreach ( self::CORE_TEMPLATE_SLOTS as $slot ) {
				$post_id = isset( $settings[ $slot ] ) ? absint( $settings[ $slot ] ) : 0;
				$valid   = $post_id > 0
					&& 'elementor_library' === get_post_type( $post_id )
					&& 'publish' === get_post_status( $post_id );
				if ( $valid ) {
					++$assigned;
				} else {
					$missing[] = $labels[ $slot ];
				}
			}

			$total = count( self::CORE_TEMPLATE_SLOTS );
			if ( $assigned === $total ) {
				/* translators: 1: number of assigned templates, 2: total number of core pages. */
				$row['detail'] = sprintf( __( '%1$d of %2$d core pages use a Storzen/Elementor template', 'storzen' ), $assigned, $total );
				return $row;
			}

			$row['status'] = 'warn';
			$row['detail'] = sprintf(
				/* translators: 1: number of assigned templates, 2: total number of core pages, 3: comma-separated page names. */
				__( '%1$d of %2$d core pages assigned — missing: %3$s', 'storzen' ),
				$assigned,
				$total,
				implode( ', ', $missing )
			);
			return $row;
		}

		/**
		 * Row: modules switched on.
		 *
		 * @return array<string, string>
		 */
		private static function check_modules() {
			$row = array(
				'id'           => 'modules',
				'label'        => __( 'Modules', 'storzen' ),
				'status'       => 'ok',
				'detail'       => '',
				'action_url'   => '',
				'action_label' => '',
			);

			if ( ! class_exists( 'Storzen_Modules' ) ) {
				$row['status'] = 'error';
				$row['detail'] = __( 'The modules system could not be loaded.', 'storzen' );
				return $row;
			}

			$modules = Storzen_Modules::instance();
			$defs    = Storzen_Modules::get_module_definitions();
			$active  = array();
			foreach ( $defs as $key => $def ) {
				if ( $modules->is_enabled( $key ) ) {
					$active[] = isset( $def['label'] ) ? (string) $def['label'] : (string) $key;
				}
			}

			$total = count( $defs );
			$count = count( $active );

			if ( 0 === $count ) {
				$row['status']       = 'warn';
				$row['detail']       = sprintf(
					/* translators: %d: total number of available modules. */
					__( 'No modules are on yet — %d are available. Run the Setup Wizard to pick the right ones.', 'storzen' ),
					$total
				);
				$row['action_url']   = admin_url( 'admin.php?page=storzen-setup-wizard' );
				$row['action_label'] = __( 'Run Setup Wizard', 'storzen' );
				return $row;
			}

			$shown  = array_slice( $active, 0, 4 );
			$more   = $count - count( $shown );
			$detail = sprintf(
				/* translators: 1: number of active modules, 2: total number of modules. */
				__( '%1$d of %2$d on', 'storzen' ),
				$count,
				$total
			);
			$detail .= ': ' . implode( ', ', $shown );
			if ( $more > 0 ) {
				/* translators: %d: number of additional active modules not listed. */
				$detail .= ' ' . sprintf( __( '+%d more', 'storzen' ), $more );
			}
			$row['detail'] = $detail;
			return $row;
		}

		/**
		 * URL of the "Page Templates" settings screen.
		 *
		 * The page slug is read from the registered panel so it stays correct if
		 * the menu is ever renamed.
		 *
		 * @return string
		 */
		private static function page_templates_url() {
			global $storzen_panel_instance; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
			$slug = 'storzen';
			if ( isset( $storzen_panel_instance ) && is_object( $storzen_panel_instance ) && method_exists( $storzen_panel_instance, 'get_menus' ) ) {
				foreach ( $storzen_panel_instance->get_menus() as $menu ) {
					if ( 'templates' === $menu->get_slug() ) {
						$slug = $menu->get_page_slug();
						break;
					}
				}
			}
			return admin_url( 'admin.php?page=' . $slug );
		}

		/**
		 * Echo the Setup Health card. Output is fully escaped here.
		 *
		 * @return void
		 */
		public static function render_card() {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}

			$checks = self::get_checks();
			$issues = 0;
			foreach ( $checks as $check ) {
				if ( 'ok' !== $check['status'] ) {
					++$issues;
				}
			}

			$status_text = array(
				'ok'    => __( 'OK', 'storzen' ),
				'warn'  => __( 'Needs attention', 'storzen' ),
				'error' => __( 'Problem', 'storzen' ),
			);
			$status_icon = array(
				'ok'    => '✓',
				'warn'  => '!',
				'error' => '✕',
			);
			?>
			<section class="sz-health" aria-labelledby="sz-health-title">
				<header class="sz-health__head">
					<h3 id="sz-health-title"><?php esc_html_e( 'Setup health', 'storzen' ); ?></h3>
					<p class="sz-health__summary sz-health__summary--<?php echo 0 === $issues ? 'ok' : 'warn'; ?>">
						<?php
						echo 0 === $issues
							? esc_html__( 'Everything looks good.', 'storzen' )
							: esc_html(
								sprintf(
									/* translators: %d: number of checks that need attention. */
									_n( '%d item needs attention.', '%d items need attention.', $issues, 'storzen' ),
									$issues
								)
							);
						?>
					</p>
				</header>
				<ul class="sz-health__list">
					<?php foreach ( $checks as $check ) : ?>
						<li class="sz-health__row sz-health__row--<?php echo esc_attr( $check['status'] ); ?>">
							<span class="sz-health__icon" aria-hidden="true"><?php echo esc_html( $status_icon[ $check['status'] ] ); ?></span>
							<div class="sz-health__body">
								<strong class="sz-health__label"><?php echo esc_html( $check['label'] ); ?></strong>
								<span class="screen-reader-text"><?php echo esc_html( $status_text[ $check['status'] ] . '.' ); ?></span>
								<span class="sz-health__detail"><?php echo esc_html( $check['detail'] ); ?></span>
							</div>
							<?php if ( '' !== $check['action_url'] && '' !== $check['action_label'] ) : ?>
								<a class="sz-health__action" href="<?php echo esc_url( $check['action_url'] ); ?>"><?php echo esc_html( $check['action_label'] ); ?></a>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
				<footer class="sz-health__foot">
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=storzen-setup-wizard' ) ); ?>"><?php esc_html_e( 'Open the Setup Wizard', 'storzen' ); ?></a>
				</footer>
			</section>
			<?php
		}
	}
}
