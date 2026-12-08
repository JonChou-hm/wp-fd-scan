<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wpccf_Backend' ) ) {
	class Wpccf_Backend {
		protected static $instance = null;

		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		function __construct() {
			add_action( 'admin_init', [ $this, 'register_settings' ] );
			add_action( 'admin_menu', [ $this, 'admin_menu' ] );
			add_action( 'admin_enqueue_scripts', [ $this, 'admin_enqueue_scripts' ] );
			add_filter( 'plugin_action_links', [ $this, 'action_links' ], 10, 2 );

			// AJAX handlers
			add_action( 'wp_ajax_wpccf_save_fields', [ $this, 'ajax_save_fields' ] );
			add_action( 'wp_ajax_wpccf_save_settings', [ $this, 'ajax_save_settings' ] );
			add_action( 'wp_ajax_wpccf_reset_fields', [ $this, 'ajax_reset_fields' ] );
			add_action( 'wp_ajax_wpccf_save_custom_sections', [ $this, 'ajax_save_custom_sections' ] );
			add_action( 'wp_ajax_wpccf_apply_template', [ $this, 'ajax_apply_template' ] );
			add_action( 'wp_ajax_wpccf_search_products', [ $this, 'ajax_search_products' ] );
			add_action( 'wp_ajax_wpccf_search_term', [ $this, 'ajax_search_term' ] );
			add_action( 'wp_ajax_wpccf_add_condition', [ $this, 'ajax_add_condition' ] );
		}

		function register_settings() {
			register_setting( 'wpccf_settings', 'wpccf_settings', [
				'type'              => 'array',
				'sanitize_callback' => [ Wpccf_Helper::class, 'sanitize_array' ],
			] );
		}

		function admin_menu() {
			add_submenu_page(
                    'wpclever',
				esc_html__( 'WPC Checkout Fields', 'fieldcraft-for-woocommerce' ),
				esc_html__( 'Checkout Fields', 'fieldcraft-for-woocommerce' ),
				'manage_woocommerce',
				'wpclever-wpccf',
				[ $this, 'admin_menu_content' ]
			);
		}

		function admin_enqueue_scripts( $hook ) {
			if ( strpos( $hook, 'wpclever-wpccf' ) === false ) {
				return;
			}

			wp_enqueue_style( 'hint-css', WPCCF_URI . 'assets/css/hint.min.css', [], '2.7' );

			wp_enqueue_style( 'wpccf-backend', WPCCF_URI . 'assets/css/backend.css', [
				'woocommerce_admin_styles',
				'hint-css',
				'wp-jquery-ui-dialog',
			], WPCCF_VERSION );

			wp_enqueue_script( 'wpccf-backend', WPCCF_URI . 'assets/js/backend.js', [
				'jquery',
				'jquery-ui-sortable',
				'jquery-ui-dialog',
				'wc-enhanced-select',
				'selectWoo',
			], WPCCF_VERSION, true );

			wp_localize_script( 'wpccf-backend', 'wpccf_admin', [
				'ajax_url'          => admin_url( 'admin-ajax.php' ),
				'nonce'             => wp_create_nonce( 'wpccf_admin' ),
				'field_types'       => Wpccf_Helper::get_field_types(),
				'is_block_checkout' => Wpccf_Block_Checkout::is_block_checkout(),
				'condition_types' => Wpccf_Helper::get_condition_types(),
				'pricing_types'  => Wpccf_Helper::get_pricing_types(),
				'premium_pricing_types' => Wpccf_Helper::get_premium_pricing_types(),
				'field_options'  => Wpccf_Helper::get_all_field_options(),
				'positions'      => Wpccf_Helper::get_section_positions(),
				'i18n'           => [
					'saved'               => esc_html__( 'Saved successfully!', 'fieldcraft-for-woocommerce' ),
					'error'               => esc_html__( 'Error saving. Please try again.', 'fieldcraft-for-woocommerce' ),
					'confirm_delete'      => esc_html__( 'Are you sure you want to delete this field?', 'fieldcraft-for-woocommerce' ),
					'confirm_reset'       => esc_html__( 'This will reset all fields to WooCommerce defaults. Are you sure?', 'fieldcraft-for-woocommerce' ),
					'import_success'      => esc_html__( 'Import completed successfully!', 'fieldcraft-for-woocommerce' ),
					'import_error'        => esc_html__( 'Invalid import file.', 'fieldcraft-for-woocommerce' ),
					'field_key'           => esc_html__( 'Field Key', 'fieldcraft-for-woocommerce' ),
					'required'            => esc_html__( 'Required', 'fieldcraft-for-woocommerce' ),
					'add_field'           => esc_html__( 'Add Field', 'fieldcraft-for-woocommerce' ),
					'remove'              => esc_html__( 'Remove', 'fieldcraft-for-woocommerce' ),
					'add_condition'       => esc_html__( 'Add Condition', 'fieldcraft-for-woocommerce' ),
					'add_option'          => esc_html__( 'Add Option', 'fieldcraft-for-woocommerce' ),
				],
			] );
		}

		function action_links( $links, $file ) {
			if ( plugin_basename( WPCCF_FILE ) === $file ) {
				$settings_link = '<a href="' . esc_url( admin_url( 'admin.php?page=wpclever-wpccf' ) ) . '">' . esc_html__( 'Settings', 'fieldcraft-for-woocommerce' ) . '</a>';
				if ( ! defined( 'WPCCF_PREMIUM' ) ) {
					$links['wpc-premium'] = '<a href="' . esc_url( admin_url( 'admin.php?page=wpclever-wpccf&tab=premium' ) ) . '">' . esc_html__( 'Premium Version', 'fieldcraft-for-woocommerce' ) . '</a>';
				}
				array_unshift( $links, $settings_link );
			}

			return $links;
		}

		function admin_menu_content() {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab navigation on an admin page (capability-gated by the menu); the value is only compared against known tab slugs after sanitize_key() and no data is changed.
			$active_tab = sanitize_key( wp_unslash( $_GET['tab'] ?? 'billing' ) );
			?>
			<div class="wrap wpccf-settings-wrap">
				<div class="wpccf-settings-header">
					<div class="wpccf-settings-header-inner">
						<div class="wpccf-header-left">
							<div class="wpccf-logo">
								<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"
								     stroke-linecap="round" stroke-linejoin="round">
									<path d="M9 11l3 3L22 4"/>
									<path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>
								</svg>
							</div>
							<div>
								<h1>
									<?php echo esc_html__( 'WPC FieldCraft - Checkout Field Editor', 'fieldcraft-for-woocommerce' ) . ' ' . esc_html( WPCCF_VERSION ); ?>
								</h1>
								<p class="wpccf-tagline">
									<?php esc_html_e( 'Customize your WooCommerce checkout fields with ease.', 'fieldcraft-for-woocommerce' ); ?>
								</p>
							</div>
						</div>
						<?php
						$title_badges = [
							'billing'   => __( 'Billing Fields', 'fieldcraft-for-woocommerce' ),
							'shipping'  => __( 'Shipping Fields', 'fieldcraft-for-woocommerce' ),
							'order'     => __( 'Additional Fields', 'fieldcraft-for-woocommerce' ),
							'sections'  => __( 'Custom Sections', 'fieldcraft-for-woocommerce' ),
							'templates' => __( 'Templates', 'fieldcraft-for-woocommerce' ),
							'settings'  => __( 'Settings', 'fieldcraft-for-woocommerce' ),
							'premium'   => __( 'Premium', 'fieldcraft-for-woocommerce' ),
						];
						$title_badge = $title_badges[ $active_tab ] ?? '';

						// Resolve custom section title badge
						if ( empty( $title_badge ) ) {
							$custom_sections = Wpccf_Helper::get_custom_sections();
							foreach ( $custom_sections as $cs ) {
								if ( ( $cs['key'] ?? '' ) === $active_tab ) {
									/* translators: %s: section title */
								$title_badge = sprintf( __( 'Section: %s', 'fieldcraft-for-woocommerce' ), $cs['title'] ?? $active_tab );
									break;
								}
							}
							if ( empty( $title_badge ) ) {
								$title_badge = __( 'Billing Fields', 'fieldcraft-for-woocommerce' );
							}
						}
						?>
						<div class="wpccf-settings-status-badge">
							<?php echo esc_html( $title_badge ); ?>
						</div>
					</div>
				</div>

				<div class="wpccf-admin-nav">
					<div class="wpccf-nav-container">
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=wpclever-wpccf&tab=billing' ) ); ?>"
						   class="wpccf-nav-item <?php echo $active_tab === 'billing' ? 'active' : ''; ?>">
							<?php esc_html_e( 'Billing', 'fieldcraft-for-woocommerce' ); ?>
						</a>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=wpclever-wpccf&tab=shipping' ) ); ?>"
						   class="wpccf-nav-item <?php echo $active_tab === 'shipping' ? 'active' : ''; ?>">
							<?php esc_html_e( 'Shipping', 'fieldcraft-for-woocommerce' ); ?>
						</a>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=wpclever-wpccf&tab=order' ) ); ?>"
						   class="wpccf-nav-item <?php echo $active_tab === 'order' ? 'active' : ''; ?>">
							<?php esc_html_e( 'Additional', 'fieldcraft-for-woocommerce' ); ?>
						</a>
						<?php
						// Highlight 'Custom Sections' nav when editing a custom section's fields
						$is_custom_section_tab = $active_tab === 'sections';
						if ( ! $is_custom_section_tab && ! in_array( $active_tab, [ 'billing', 'shipping', 'order', 'templates', 'settings', 'premium' ], true ) ) {
							$is_custom_section_tab = true;
						}
						?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=wpclever-wpccf&tab=sections' ) ); ?>"
						   class="wpccf-nav-item <?php echo $is_custom_section_tab ? 'active' : ''; ?>">
							<?php esc_html_e( 'Custom Sections', 'fieldcraft-for-woocommerce' ); ?>
						</a>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=wpclever-wpccf&tab=templates' ) ); ?>"
						   class="wpccf-nav-item <?php echo $active_tab === 'templates' ? 'active' : ''; ?>">
							<?php esc_html_e( 'Templates', 'fieldcraft-for-woocommerce' ); ?>
						</a>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=wpclever-wpccf&tab=settings' ) ); ?>"
						   class="wpccf-nav-item <?php echo $active_tab === 'settings' ? 'active' : ''; ?>">
							<?php esc_html_e( 'Settings', 'fieldcraft-for-woocommerce' ); ?>
						</a>
						<?php if ( ! defined( 'WPCCF_PREMIUM' ) ) : ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=wpclever-wpccf&tab=premium' ) ); ?>"
							   class="wpccf-nav-item wpc-premium <?php echo $active_tab === 'premium' ? 'active' : ''; ?>">
								<?php esc_html_e( 'Premium Version', 'fieldcraft-for-woocommerce' ); ?>
							</a>
						<?php endif; ?>
					</div>
				</div>

				<div class="wpccf-settings-page-content">
					<?php
					if ( in_array( $active_tab, [ 'billing', 'shipping', 'order' ], true ) ) {
						$this->render_field_editor( $active_tab );
					} elseif ( $active_tab === 'sections' ) {
						$this->render_sections_tab();
					} elseif ( $active_tab === 'templates' ) {
						$this->render_templates_tab();
					} elseif ( $active_tab === 'settings' ) {
						$this->render_settings_tab();
					} elseif ( $active_tab === 'premium' ) {
						$this->render_premium_tab();
					} else {
						// Check if it's a custom section key
						$custom_sections = Wpccf_Helper::get_custom_sections();
						$is_valid_section = false;
						foreach ( $custom_sections as $cs ) {
							if ( ( $cs['key'] ?? '' ) === $active_tab ) {
								$is_valid_section = true;
								break;
							}
						}

						if ( $is_valid_section ) {
							$this->render_field_editor( $active_tab );
						}
					}
					?>
				</div>
			</div>
			<?php
		}

		/**
		 * Render the field editor for a section (billing, shipping, order).
		 */
		protected function render_field_editor( $section ) {
			$fields      = Wpccf_Helper::get_fields( $section );
			$field_types = Wpccf_Helper::get_field_types();
			?>
			<div class="wpccf-field-editor" data-section="<?php echo esc_attr( $section ); ?>">
				<div class="wpccf-editor-toolbar">
					<div class="wpccf-toolbar-left">
						<h2 class="wpccf-card-title">
						<?php
						$section_labels = [
							'billing'  => __( 'Billing Fields', 'fieldcraft-for-woocommerce' ),
							'shipping' => __( 'Shipping Fields', 'fieldcraft-for-woocommerce' ),
							'order'    => __( 'Additional Fields', 'fieldcraft-for-woocommerce' ),
						];

						if ( isset( $section_labels[ $section ] ) ) {
							echo esc_html( $section_labels[ $section ] );
						} else {
							// Custom section — find title and position from saved sections
							$custom_sections = Wpccf_Helper::get_custom_sections();
							$section_title   = $section;
							$section_pos     = '';
							$positions       = Wpccf_Helper::get_section_positions();
							foreach ( $custom_sections as $cs ) {
								if ( ( $cs['key'] ?? '' ) === $section ) {
									$section_title = $cs['title'] ?? $section;
									$section_pos   = $cs['position'] ?? '';
									break;
								}
							}
							echo esc_html( $section_title );
							echo ' <code>' . esc_html( $section ) . '</code>';
							if ( $section_pos ) {
								echo ' <span class="wpccf-section-position-badge">' . esc_html( $positions[ $section_pos ] ?? $section_pos ) . '</span>';
							}
						}
						?>
					</h2>
						<p class="wpccf-card-desc">
							<?php esc_html_e( 'Drag and drop to reorder. Click a field to edit its properties.', 'fieldcraft-for-woocommerce' ); ?>
						</p>
					</div>
					<div class="wpccf-toolbar-right">
						<?php if ( in_array( $section, [ 'billing', 'shipping', 'order' ], true ) ): ?>
						<button type="button" class="wpccf-btn-admin wpccf-reset-fields hint--bottom hint--bounce"
						        aria-label="<?php esc_attr_e( 'Reset to Default', 'fieldcraft-for-woocommerce' ); ?>">
							<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"
							     stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
								<path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/>
								<path d="M3 3v5h5"/>
							</svg>
							<?php esc_html_e( 'Reset', 'fieldcraft-for-woocommerce' ); ?>
						</button>
					<?php endif; ?>
						<button type="button" class="wpccf-btn-admin primary wpccf-add-field">
							<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"
							     stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
								<line x1="12" x2="12" y1="5" y2="19"/>
								<line x1="5" x2="19" y1="12" y2="12"/>
							</svg>
							<?php esc_html_e( 'Add Field', 'fieldcraft-for-woocommerce' ); ?>
						</button>
					</div>
				</div>

				<!-- Block Checkout Notice -->
				<?php if ( class_exists( 'Wpccf_Block_Checkout' ) && Wpccf_Block_Checkout::is_block_checkout() ) : ?>
					<div class="wpccf-block-notice">
						<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
							<circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/>
						</svg>
						<?php
						printf(
							/* translators: %s: ✓ Block badge */
							esc_html__( 'Your checkout page is using WooCommerce Checkout Block. Only fields marked %s will appear on the checkout page.', 'fieldcraft-for-woocommerce' ),
							'<strong>✓ Block</strong>'
						);
						?>
					</div>
				<?php endif; ?>

				<!-- Fields List -->
				<div class="wpccf-fields-list">
					<?php
					if ( ! empty( $fields ) ) {
						$priority = 0;
						foreach ( $fields as $key => $field ) {
							$priority += 10;
							$this->render_field_row( $key, $field, $section, $field_types, $priority );
						}
					}
					?>
				</div>

				<button type="button" class="wpccf-add-field-bottom wpccf-add-field">
					+ <?php esc_html_e( 'Add New Field', 'fieldcraft-for-woocommerce' ); ?>
				</button>
			</div>

			<!-- Save bar -->
			<div class="wpccf-submit-row">
				<span class="wpccf-save-status"></span>
				<button type="button" class="wpccf-btn-admin primary wpccf-save-fields">
					<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"
					     stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
						<path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/>
						<polyline points="17 21 17 13 7 13 7 21"/>
						<polyline points="7 3 7 8 15 8"/>
					</svg>
					<?php esc_html_e( 'Save Changes', 'fieldcraft-for-woocommerce' ); ?>
				</button>
			</div>

			<!-- Field row template for JS -->
			<script type="text/html" id="wpccf-field-row-template">
				<?php $this->render_field_row( '{{field_key}}', [], $section, $field_types, 0, true ); ?>
			</script>
			<?php
		}

		/**
		 * Render a single field row in the editor.
		 */
		protected function render_field_row( $key, $field, $section, $field_types, $priority, $is_template = false ) {
			$is_default = ! empty( $field['default'] );
			$is_enabled = $field['enabled'] ?? true;
			$field_type = $field['type'] ?? 'text';
			$has_conditions = ! empty( $field['conditions'] );
			$has_pricing = ! empty( $field['pricing'] ) && ( $field['pricing']['type'] ?? 'none' ) !== 'none';
			?>
			<div class="wpccf-field-row <?php echo ! $is_enabled ? 'wpccf-field-disabled' : ''; ?> <?php echo $is_default ? 'wpccf-field-default' : 'wpccf-field-custom'; ?>"
			     data-field-key="<?php echo esc_attr( $key ); ?>">
				<div class="wpccf-field-header">
					<span class="wpccf-field-drag" title="<?php esc_attr_e( 'Drag to reorder', 'fieldcraft-for-woocommerce' ); ?>">
						<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
						     stroke-width="2" stroke-linecap="round">
							<line x1="8" y1="6" x2="8" y2="6.01"/>
							<line x1="16" y1="6" x2="16" y2="6.01"/>
							<line x1="8" y1="12" x2="8" y2="12.01"/>
							<line x1="16" y1="12" x2="16" y2="12.01"/>
							<line x1="8" y1="18" x2="8" y2="18.01"/>
							<line x1="16" y1="18" x2="16" y2="18.01"/>
						</svg>
					</span>

					<label class="wpccf-field-enable">
						<input type="checkbox" class="wpccf-toggle-enable"
						       <?php checked( $is_enabled ); ?> />
					</label>

					<span class="wpccf-field-label-text"><?php echo esc_html( $field['label'] ?? __( 'New Field', 'fieldcraft-for-woocommerce' ) ); ?></span>

					<span class="wpccf-field-key-badge"><?php echo esc_html( $key ); ?></span>

					<span class="wpccf-field-type-badge"><?php echo esc_html( $field_types[ $field_type ]['label'] ?? $field_type ); ?></span>

					<span class="wpccf-field-required-badge" <?php echo empty( $field['required'] ) ? 'style="display:none;"' : ''; ?>>*</span>

					<span class="wpccf-field-cond-badge hint--top hint--bounce"
					      aria-label="<?php esc_attr_e( 'Has conditional logic', 'fieldcraft-for-woocommerce' ); ?>"
					      <?php echo ! $has_conditions ? 'style="display:none;"' : ''; ?>>
						<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor"
						     stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
							<path d="M6 3v12"/>
							<circle cx="18" cy="6" r="3"/>
							<circle cx="6" cy="18" r="3"/>
							<path d="M18 9a9 9 0 0 1-9 9"/>
						</svg>
					</span>

						<span class="wpccf-field-price-badge hint--top hint--bounce"
					      aria-label="<?php esc_attr_e( 'Has pricing', 'fieldcraft-for-woocommerce' ); ?>"
					      style="<?php echo $has_pricing ? '' : 'display:none;'; ?>">$</span>

					<?php
					if ( Wpccf_Block_Checkout::is_block_checkout() ) :
						$type_info   = $field_types[ $field_type ] ?? [];
						$is_block_ok = ! empty( $type_info['block_compatible'] );
					?>
						<span class="wpccf-block-badge <?php echo $is_block_ok ? 'wpccf-block-badge--ok' : 'wpccf-block-badge--no'; ?> hint--top hint--bounce"
						      aria-label="<?php echo $is_block_ok ? esc_attr__( 'Block Checkout compatible', 'fieldcraft-for-woocommerce' ) : esc_attr__( 'Not compatible with Block Checkout', 'fieldcraft-for-woocommerce' ); ?>">
							<?php echo $is_block_ok ? '&#x2713; Block' : '&#x2717; Block'; ?>
						</span>
					<?php endif; ?>

					<?php if ( $is_default ) : ?>
						<span class="wpccf-field-default-badge"><?php esc_html_e( 'Default', 'fieldcraft-for-woocommerce' ); ?></span>
					<?php endif; ?>

					<div class="wpccf-field-actions">
						<button type="button" class="wpccf-field-summary wpccf-summary-btn hint--top hint--bounce"
						        aria-label="<?php esc_attr_e( 'Summary', 'fieldcraft-for-woocommerce' ); ?>">
							<svg width="14" height="14" viewBox="0 0 24 24" fill="none"
							     stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
								<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
								<polyline points="14 2 14 8 20 8"/>
								<line x1="16" y1="13" x2="8" y2="13"/>
								<line x1="16" y1="17" x2="8" y2="17"/>
								<polyline points="10 9 9 9 8 9"/>
							</svg>
						</button>
						<button type="button" class="wpccf-field-toggle hint--top hint--bounce"
						        aria-label="<?php esc_attr_e( 'Edit', 'fieldcraft-for-woocommerce' ); ?>">
							<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
							     stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
								<polyline points="6 9 12 15 18 9"/>
							</svg>
						</button>
						<?php if ( ! $is_default ): ?>
							<button type="button" class="wpccf-field-remove hint--top hint--bounce"
							        aria-label="<?php esc_attr_e( 'Delete', 'fieldcraft-for-woocommerce' ); ?>">
								<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
								     stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
									<path d="M3 6h18"/>
									<path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/>
									<path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/>
								</svg>
							</button>
						<?php endif; ?>
					</div>
				</div>

				<!-- Field Settings Panel (collapsed by default) -->
				<div class="wpccf-field-body" style="display:none;">
					<div class="wpccf-field-settings-grid">
						<!-- Left column -->
						<div class="wpccf-field-col">
							<div class="wpccf-field-group">
								<label><?php esc_html_e( 'Label', 'fieldcraft-for-woocommerce' ); ?></label>
								<input type="text" class="wpccf-input wpccf-field-label"
								       value="<?php echo esc_attr( $field['label'] ?? '' ); ?>"
								       placeholder="<?php esc_attr_e( 'Field Label', 'fieldcraft-for-woocommerce' ); ?>"/>
							</div>

							<div class="wpccf-field-group">
								<label><?php esc_html_e( 'Type', 'fieldcraft-for-woocommerce' ); ?></label>
								<select class="wpccf-input wpccf-field-type" <?php echo $is_default ? 'disabled' : ''; ?>>
									<?php
									$categories = [
										'text'      => __( 'Text Input', 'fieldcraft-for-woocommerce' ),
										'selection' => __( 'Selection', 'fieldcraft-for-woocommerce' ),
										'datetime'  => __( 'Date & Time', 'fieldcraft-for-woocommerce' ),
										'upload'    => __( 'Upload', 'fieldcraft-for-woocommerce' ),
										'display'   => __( 'Display', 'fieldcraft-for-woocommerce' ),
										'special'   => __( 'Special', 'fieldcraft-for-woocommerce' ),
									];

									foreach ( $categories as $cat_key => $cat_label ) {
										$cat_types = array_filter( $field_types, function ( $t ) use ( $cat_key ) {
											return ( $t['category'] ?? '' ) === $cat_key;
										} );

										if ( ! empty( $cat_types ) ) {
											echo '<optgroup label="' . esc_attr( $cat_label ) . '">';
											foreach ( $cat_types as $type_key => $type_data ) {
												$type_disabled = ! empty( $type_data['disabled'] ) ? ' disabled' : '';
												echo '<option value="' . esc_attr( $type_key ) . '" ' . selected( $field_type, $type_key, false ) . $type_disabled . '>' . esc_html( $type_data['label'] ) . '</option>';
											}
											echo '</optgroup>';
										}
									}
									?>
								</select>
							</div>

							<?php
							$is_display_type = ( $field_type === 'paragraph' );
							?>

							<div class="wpccf-field-group wpccf-placeholder-group" style="<?php echo $is_display_type ? 'display:none;' : ''; ?>">
								<label><?php esc_html_e( 'Placeholder', 'fieldcraft-for-woocommerce' ); ?></label>
								<input type="text" class="wpccf-input wpccf-field-placeholder"
								       value="<?php echo esc_attr( $field['placeholder'] ?? '' ); ?>"/>
							</div>

							<div class="wpccf-field-group wpccf-default-value-group" style="<?php echo $is_display_type ? 'display:none;' : ''; ?>">
								<label><?php esc_html_e( 'Default Value', 'fieldcraft-for-woocommerce' ); ?></label>
								<input type="text" class="wpccf-input wpccf-field-default-value"
								       value="<?php echo esc_attr( $field['default_value'] ?? '' ); ?>"/>
							</div>

							<div class="wpccf-field-group wpccf-display-text-group" style="<?php echo $is_display_type ? '' : 'display:none;'; ?>">
								<label><?php esc_html_e( 'Text', 'fieldcraft-for-woocommerce' ); ?></label>
								<textarea class="wpccf-input wpccf-field-display-text" rows="3"><?php echo esc_textarea( $field['display_text'] ?? '' ); ?></textarea>
								<small class="wpccf-field-hint"><?php echo wp_kses( __( 'Allowed HTML: <code>&lt;h1&gt;-&lt;h6&gt;</code> <code>&lt;p&gt;</code> <code>&lt;br&gt;</code> <code>&lt;strong&gt;</code> <code>&lt;em&gt;</code> <code>&lt;a&gt;</code> <code>&lt;img&gt;</code> <code>&lt;ul&gt;</code> <code>&lt;ol&gt;</code> <code>&lt;li&gt;</code> <code>&lt;span&gt;</code> <code>&lt;blockquote&gt;</code>', 'fieldcraft-for-woocommerce' ), [ 'code' => [] ] ); ?></small>
							</div>

							<!-- Options (for select, radio, multi-checkbox, multiselect) -->
							<div class="wpccf-field-group wpccf-options-group"
							     style="<?php echo in_array( $field_type, [ 'select', 'radio', 'multiselect', 'multicheckbox' ], true ) ? '' : 'display:none;'; ?>">
								<label><?php esc_html_e( 'Options', 'fieldcraft-for-woocommerce' ); ?>
									<small><?php esc_html_e( '(one per line, use value|label for custom values)', 'fieldcraft-for-woocommerce' ); ?></small>
								</label>
								<textarea class="wpccf-input wpccf-field-options"
								          rows="4"
								          placeholder="<?php esc_attr_e( "Option 1\nOption 2\nvalue|Custom Label", 'fieldcraft-for-woocommerce' ); ?>"><?php echo esc_textarea( $field['options'] ?? '' ); ?></textarea>
							</div>
						</div>

						<!-- Right column -->
						<div class="wpccf-field-col">
							<div class="wpccf-field-group">
								<label><?php esc_html_e( 'Width', 'fieldcraft-for-woocommerce' ); ?></label>
								<select class="wpccf-input wpccf-field-width">
									<option value="full" <?php selected( $field['width'] ?? 'full', 'full' ); ?>>
										<?php esc_html_e( 'Full Width', 'fieldcraft-for-woocommerce' ); ?>
									</option>
									<option value="half-left" <?php selected( $field['width'] ?? '', 'half-left' ); ?>>
										<?php esc_html_e( 'Half (Left)', 'fieldcraft-for-woocommerce' ); ?>
									</option>
									<option value="half-right" <?php selected( $field['width'] ?? '', 'half-right' ); ?>>
										<?php esc_html_e( 'Half (Right)', 'fieldcraft-for-woocommerce' ); ?>
									</option>
									<option value="one-third" <?php selected( $field['width'] ?? '', 'one-third' ); ?>>
										<?php esc_html_e( 'One Third', 'fieldcraft-for-woocommerce' ); ?>
									</option>
								</select>
							</div>

							<div class="wpccf-field-group">
								<label><?php esc_html_e( 'CSS Class', 'fieldcraft-for-woocommerce' ); ?></label>
								<input type="text" class="wpccf-input wpccf-field-css-class"
								       value="<?php echo esc_attr( $field['css_class'] ?? '' ); ?>"
								       placeholder="<?php esc_attr_e( 'my-custom-class', 'fieldcraft-for-woocommerce' ); ?>"/>
							</div>

							<div class="wpccf-field-inline-checks wpccf-required-group" style="<?php echo $is_display_type ? 'display:none;' : ''; ?>">
								<label class="wpccf-checkbox-label">
									<input type="checkbox" class="wpccf-field-required"
									       <?php checked( ! empty( $field['required'] ) ); ?> />
									<?php esc_html_e( 'Required', 'fieldcraft-for-woocommerce' ); ?>
								</label>
							</div>
						</div>
					<?php
						// Determine which validation panel to show based on field type
						$text_types = [ 'text', 'textarea', 'email', 'tel', 'url', 'password' ];
						$number_types = [ 'number' ];
						$multi_types = [ 'multiselect', 'multicheckbox' ];
						$show_text = in_array( $field_type, $text_types, true );
						$show_number = in_array( $field_type, $number_types, true );
						$show_multi = in_array( $field_type, $multi_types, true );
						$show_any = $show_text || $show_number || $show_multi;
						?>
					<div class="wpccf-field-group wpccf-validation-group" style="<?php echo $show_any ? '' : 'display:none;'; ?>">
						<label><?php esc_html_e( 'Validation', 'fieldcraft-for-woocommerce' ); ?></label>
							<!-- Text validation: min/max length -->
							<div class="wpccf-validation-panel wpccf-validation-text" style="<?php echo $show_text ? '' : 'display:none;'; ?>">
								<div class="wpccf-validation-row">
									<input type="number" class="wpccf-input wpccf-field-min-length"
									       value="<?php echo esc_attr( $field['min_length'] ?? '' ); ?>"
									       placeholder="<?php esc_attr_e( 'Min length', 'fieldcraft-for-woocommerce' ); ?>"
									       min="0" style="width:48%;"/>
									<input type="number" class="wpccf-input wpccf-field-max-length"
									       value="<?php echo esc_attr( $field['max_length'] ?? '' ); ?>"
									       placeholder="<?php esc_attr_e( 'Max length', 'fieldcraft-for-woocommerce' ); ?>"
									       min="0" style="width:48%;"/>
								</div>
							</div>
							<!-- Number validation: min/max/step -->
							<div class="wpccf-validation-panel wpccf-validation-number" style="<?php echo $show_number ? '' : 'display:none;'; ?>">
								<div class="wpccf-validation-row">
									<input type="number" class="wpccf-input wpccf-field-num-min"
									       value="<?php echo esc_attr( $field['num_min'] ?? '' ); ?>"
									       placeholder="<?php esc_attr_e( 'Min', 'fieldcraft-for-woocommerce' ); ?>"
									       style="width:31%;"/>
									<input type="number" class="wpccf-input wpccf-field-num-max"
									       value="<?php echo esc_attr( $field['num_max'] ?? '' ); ?>"
									       placeholder="<?php esc_attr_e( 'Max', 'fieldcraft-for-woocommerce' ); ?>"
									       style="width:31%;"/>
									<input type="number" class="wpccf-input wpccf-field-num-step"
									       value="<?php echo esc_attr( $field['num_step'] ?? '' ); ?>"
									       placeholder="<?php esc_attr_e( 'Step', 'fieldcraft-for-woocommerce' ); ?>"
									       min="0" step="any" style="width:31%;"/>
								</div>
							</div>
							<!-- Multi-selection validation: min/max selections -->
							<div class="wpccf-validation-panel wpccf-validation-multi" style="<?php echo $show_multi ? '' : 'display:none;'; ?>">
								<div class="wpccf-validation-row">
									<input type="number" class="wpccf-input wpccf-field-min-selections"
									       value="<?php echo esc_attr( $field['min_selections'] ?? '' ); ?>"
									       placeholder="<?php esc_attr_e( 'Min selections', 'fieldcraft-for-woocommerce' ); ?>"
									       min="0" style="width:48%;"/>
									<input type="number" class="wpccf-input wpccf-field-max-selections"
									       value="<?php echo esc_attr( $field['max_selections'] ?? '' ); ?>"
									       placeholder="<?php esc_attr_e( 'Max selections', 'fieldcraft-for-woocommerce' ); ?>"
									       min="0" style="width:48%;"/>
								</div>
							</div>
						</div>
					</div>

					<!-- Dynamic Pricing Section -->
					<div class="wpccf-section-separator"></div>
					<div class="wpccf-pricing-section">
						<h4>
							<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
							     stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
								<line x1="12" x2="12" y1="2" y2="22"/>
								<path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>
							</svg>
							<?php esc_html_e( 'Dynamic Pricing', 'fieldcraft-for-woocommerce' ); ?>
						</h4>
						<div class="wpccf-pricing-controls">
							<div class="wpccf-field-group">
								<label><?php esc_html_e( 'Price Type', 'fieldcraft-for-woocommerce' ); ?></label>
								<select class="wpccf-input wpccf-pricing-type">
									<?php
									$pricing_types         = Wpccf_Helper::get_pricing_types();
									$premium_pricing_types = Wpccf_Helper::get_premium_pricing_types();
									$current_type  = $field['pricing']['type'] ?? 'none';
									foreach ( $pricing_types as $pkey => $plabel ) {
										$pricing_disabled = in_array( $pkey, $premium_pricing_types, true ) ? ' disabled' : '';
										echo '<option value="' . esc_attr( $pkey ) . '"' . selected( $current_type, $pkey, false ) . $pricing_disabled . '>' . esc_html( $plabel ) . '</option>';
									}
									?>
								</select>
							</div>
							<div class="wpccf-pricing-amount-group"
							     style="<?php echo $current_type !== 'none' ? '' : 'display:none;'; ?>">
								<div class="wpccf-field-group">
									<label><?php esc_html_e( 'Amount', 'fieldcraft-for-woocommerce' ); ?></label>
									<input type="number" class="wpccf-input wpccf-pricing-amount"
									       value="<?php echo esc_attr( $field['pricing']['amount'] ?? '' ); ?>"
									       step="0.01" min="0"/>
								</div>
								<div class="wpccf-field-group">
									<label><?php esc_html_e( 'Fee Label', 'fieldcraft-for-woocommerce' ); ?></label>
									<input type="text" class="wpccf-input wpccf-pricing-label"
									       value="<?php echo esc_attr( $field['pricing']['label'] ?? '' ); ?>"
									       placeholder="<?php esc_attr_e( 'Extra Fee', 'fieldcraft-for-woocommerce' ); ?>"/>
								</div>
								<label class="wpccf-checkbox-label">
									<input type="checkbox" class="wpccf-pricing-taxable"
									       <?php checked( ! empty( $field['pricing']['taxable'] ) ); ?> />
									<?php esc_html_e( 'Taxable', 'fieldcraft-for-woocommerce' ); ?>
								</label>
							</div>
						</div>
					</div>

					<!-- Conditional Logic Section -->
					<div class="wpccf-section-separator"></div>
					<div class="wpccf-conditions-section">
						<div class="wpccf-conditions-header">
							<h4>
								<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
								     stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
									<path d="M6 3v12"/>
									<circle cx="18" cy="6" r="3"/>
									<circle cx="6" cy="18" r="3"/>
									<path d="M18 9a9 9 0 0 1-9 9"/>
								</svg>
								<?php esc_html_e( 'Conditional Logic', 'fieldcraft-for-woocommerce' ); ?>
							</h4>
							<div class="wpccf-conditions-controls">
								<select class="wpccf-input wpccf-conditions-action" style="width:auto;">
									<option value="show" <?php selected( $field['conditions_action'] ?? 'show', 'show' ); ?>>
										<?php esc_html_e( 'Show', 'fieldcraft-for-woocommerce' ); ?>
									</option>
									<option value="hide" <?php selected( $field['conditions_action'] ?? '', 'hide' ); ?>>
										<?php esc_html_e( 'Hide', 'fieldcraft-for-woocommerce' ); ?>
									</option>
								</select>
								<span><?php esc_html_e( 'this field if', 'fieldcraft-for-woocommerce' ); ?></span>
								<select class="wpccf-input wpccf-conditions-logic" style="width:auto;">
									<option value="and" <?php selected( $field['conditions_logic'] ?? 'and', 'and' ); ?>>
										<?php esc_html_e( 'ALL', 'fieldcraft-for-woocommerce' ); ?>
									</option>
									<option value="or" <?php selected( $field['conditions_logic'] ?? '', 'or' ); ?>>
										<?php esc_html_e( 'ANY', 'fieldcraft-for-woocommerce' ); ?>
									</option>
								</select>
								<span><?php esc_html_e( 'conditions match:', 'fieldcraft-for-woocommerce' ); ?></span>
							</div>
						</div>

						<div class="wpccf-conditions-list">
							<?php
							$conditions = $field['conditions'] ?? [];
							if ( ! empty( $conditions ) ) {
								foreach ( $conditions as $idx => $condition ) {
									$this->render_condition_row( $condition, $idx );
								}
							}
							?>
						</div>
						<button type="button" class="wpccf-add-condition">
							+ <?php esc_html_e( 'Add Condition', 'fieldcraft-for-woocommerce' ); ?>
						</button>
					</div>
				</div>
			</div>
			<?php
		}

		/**
		 * Render a condition row.
		 */
		protected function render_condition_row( $condition = [], $index = 0 ) {
			$types      = Wpccf_Helper::get_condition_types();
			$cond_type  = $condition['type'] ?? 'cart_subtotal';
			$compare    = $condition['compare'] ?? 'equal';
			$value      = $condition['value'] ?? '';
			$value_arr  = (array) ( $condition['value_arr'] ?? [] );

			// Determine if current type is a number type
			$type_data  = $types[ $cond_type ] ?? [];
			$is_number  = ( $type_data['input'] ?? '' ) === 'number';

			// Get all product taxonomies for dynamic rendering
			$taxonomies = get_object_taxonomies( 'product', 'objects' );

			// Determine tax for terms input
			$current_tax = '';
			if ( ! empty( $type_data['tax'] ) ) {
				$current_tax = $type_data['tax'];
			} elseif ( isset( $taxonomies[ $cond_type ] ) ) {
				$current_tax = $cond_type;
			} elseif ( $cond_type === 'shipping_class' ) {
				$current_tax = 'product_shipping_class';
			}
			?>
			<div class="wpccf-condition-row">
				<span class="wpccf-condition-type-wrap">
					<select class="wpccf-input wpccf-condition-type">
						<?php // Cart group ?>
						<optgroup label="<?php esc_attr_e( 'Cart', 'fieldcraft-for-woocommerce' ); ?>">
							<?php
							foreach ( $types as $type_key => $type_info ) {
								if ( ( $type_info['group'] ?? '' ) !== 'cart' ) continue;
								echo '<option data-input="' . esc_attr( $type_info['input'] ) . '" value="' . esc_attr( $type_key ) . '" ' . selected( $cond_type, $type_key, false ) . '>' . esc_html( $type_info['label'] ) . '</option>';
							}
							?>
						</optgroup>

						<?php // Products group — dynamic taxonomies ?>
						<optgroup label="<?php esc_attr_e( 'Products', 'fieldcraft-for-woocommerce' ); ?>">
							<option data-input="products" value="products" <?php selected( $cond_type, 'products' ); ?>>
								<?php esc_html_e( 'Specific products', 'fieldcraft-for-woocommerce' ); ?>
							</option>
							<?php
							foreach ( $taxonomies as $taxonomy ) {
								echo '<option data-input="terms" data-tax="' . esc_attr( $taxonomy->name ) . '" value="' . esc_attr( $taxonomy->name ) . '" ' . selected( $cond_type, $taxonomy->name, false ) . '>' . esc_html( $taxonomy->label ) . '</option>';
							}
							?>
							<option data-input="terms" data-tax="product_shipping_class" value="shipping_class" <?php selected( $cond_type, 'shipping_class' ); ?>>
								<?php esc_html_e( 'Shipping classes', 'fieldcraft-for-woocommerce' ); ?>
							</option>
						</optgroup>

						<?php // Customer group ?>
						<optgroup label="<?php esc_attr_e( 'Customer', 'fieldcraft-for-woocommerce' ); ?>">
							<?php
							foreach ( $types as $type_key => $type_info ) {
								if ( ( $type_info['group'] ?? '' ) !== 'customer' ) continue;
								echo '<option data-input="' . esc_attr( $type_info['input'] ) . '" value="' . esc_attr( $type_key ) . '" ' . selected( $cond_type, $type_key, false ) . '>' . esc_html( $type_info['label'] ) . '</option>';
							}
							?>
						</optgroup>

						<?php // Other group ?>
						<optgroup label="<?php esc_attr_e( 'Other', 'fieldcraft-for-woocommerce' ); ?>">
							<?php
							foreach ( $types as $type_key => $type_info ) {
								if ( ( $type_info['group'] ?? '' ) !== 'other' ) continue;
								echo '<option data-input="' . esc_attr( $type_info['input'] ) . '" value="' . esc_attr( $type_key ) . '" ' . selected( $cond_type, $type_key, false ) . '>' . esc_html( $type_info['label'] ) . '</option>';
							}
							?>
						</optgroup>

						<?php // Time group ?>
						<optgroup label="<?php esc_attr_e( 'Time', 'fieldcraft-for-woocommerce' ); ?>">
							<?php
							foreach ( $types as $type_key => $type_info ) {
								if ( ( $type_info['group'] ?? '' ) !== 'time' ) continue;
								echo '<option data-input="' . esc_attr( $type_info['input'] ) . '" value="' . esc_attr( $type_key ) . '" ' . selected( $cond_type, $type_key, false ) . '>' . esc_html( $type_info['label'] ) . '</option>';
							}
							?>
						</optgroup>

						<?php // Checkout Fields group ?>
						<?php
						$field_options = Wpccf_Helper::get_all_field_options();
						if ( ! empty( $field_options ) ):
						?>
						<optgroup label="<?php esc_attr_e( 'Checkout Fields', 'fieldcraft-for-woocommerce' ); ?>">
							<?php
							foreach ( $field_options as $fo_key => $fo_info ) {
								echo '<option data-input="field_value"' . ( ! empty( $fo_info['options'] ) ? ' data-field-options="' . esc_attr( wp_json_encode( $fo_info['options'] ) ) . '"' : '' ) . ' value="' . esc_attr( $fo_key ) . '" ' . selected( $cond_type, $fo_key, false ) . '>' . esc_html( $fo_info['label'] ) . '</option>';
							}
							?>
						</optgroup>
						<?php endif; ?>
					</select>
				</span>
				<span class="wpccf-condition-compare-wrap">
					<select class="wpccf-input wpccf-condition-compare">
						<option value="equal" <?php selected( $compare, 'equal' ); ?>>
							<?php echo $is_number ? esc_html__( 'equal', 'fieldcraft-for-woocommerce' ) : esc_html__( 'is', 'fieldcraft-for-woocommerce' ); ?>
						</option>
						<option value="not_equal" <?php selected( $compare, 'not_equal' ); ?>>
							<?php echo $is_number ? esc_html__( 'not equal', 'fieldcraft-for-woocommerce' ) : esc_html__( 'is not', 'fieldcraft-for-woocommerce' ); ?>
						</option>
						<option value="greater" <?php selected( $compare, 'greater' ); ?> <?php echo ! $is_number ? 'class="wpccf-hide" disabled' : ''; ?>>
							<?php esc_html_e( 'greater than', 'fieldcraft-for-woocommerce' ); ?>
						</option>
						<option value="less" <?php selected( $compare, 'less' ); ?> <?php echo ! $is_number ? 'class="wpccf-hide" disabled' : ''; ?>>
							<?php esc_html_e( 'less than', 'fieldcraft-for-woocommerce' ); ?>
						</option>
						<option value="greater_equal" <?php selected( $compare, 'greater_equal' ); ?> <?php echo ! $is_number ? 'class="wpccf-hide" disabled' : ''; ?>>
							<?php esc_html_e( 'greater or equal', 'fieldcraft-for-woocommerce' ); ?>
						</option>
						<option value="less_equal" <?php selected( $compare, 'less_equal' ); ?> <?php echo ! $is_number ? 'class="wpccf-hide" disabled' : ''; ?>>
							<?php esc_html_e( 'less or equal', 'fieldcraft-for-woocommerce' ); ?>
						</option>
					</select>
				</span>
					<span class="wpccf-condition-value-wrap">
					<?php // Number input ?>
					<span class="wpccf-val wpccf-val-number">
						<input type="number" step="any" class="wpccf-input wpccf-condition-value wpccf-input-number"
						       value="<?php echo esc_attr( $value ); ?>" />
					</span>

					<?php // Products search (AJAX multi-select) ?>
					<span class="wpccf-val wpccf-val-products">
						<select class="wpccf-condition-value wpccf-input-products" multiple="multiple"
						        data-placeholder="<?php esc_attr_e( 'Search for a product…', 'fieldcraft-for-woocommerce' ); ?>">
							<?php
							if ( $cond_type === 'products' && ! empty( $value_arr ) ) {
								foreach ( $value_arr as $_pid ) {
									if ( $_product = wc_get_product( $_pid ) ) {
										echo '<option value="' . esc_attr( $_pid ) . '" selected>' . esc_html( $_product->get_formatted_name() ) . '</option>';
									}
								}
							}
							?>
						</select>
					</span>

					<?php // Terms search (AJAX multi-select) ?>
					<span class="wpccf-val wpccf-val-terms">
						<select class="wpccf-condition-value wpccf-input-terms" multiple="multiple"
						        data-placeholder="<?php esc_attr_e( 'Search for a term…', 'fieldcraft-for-woocommerce' ); ?>">
							<?php
							if ( $current_tax && taxonomy_exists( $current_tax ) && ! empty( $value_arr ) ) {
								foreach ( $value_arr as $_slug ) {
									if ( $term = get_term_by( 'slug', $_slug, $current_tax ) ) {
										echo '<option value="' . esc_attr( $_slug ) . '" selected>' . esc_html( $term->name ) . '</option>';
									}
								}
							}
							?>
						</select>
					</span>

					<?php // Roles (static multi-select) ?>
					<span class="wpccf-val wpccf-val-roles">
						<select class="wpccf-condition-value wpccf-input-roles" multiple="multiple">
							<?php
							echo '<option value="wpccf_guest" ' . ( in_array( 'wpccf_guest', $value_arr ) ? 'selected' : '' ) . '>' . esc_html__( 'Guest (not logged in)', 'fieldcraft-for-woocommerce' ) . '</option>';
							foreach ( wp_roles()->roles as $role => $details ) {
								echo '<option value="' . esc_attr( $role ) . '" ' . ( in_array( $role, $value_arr ) ? 'selected' : '' ) . '>' . esc_html( $details['name'] ) . '</option>';
							}
							?>
						</select>
					</span>

					<?php // Countries (static multi-select) ?>
					<span class="wpccf-val wpccf-val-countries">
						<select class="wpccf-condition-value wpccf-input-countries" multiple="multiple">
							<?php
							if ( function_exists( 'WC' ) ) {
								$countries = WC()->countries->get_countries();
								foreach ( $countries as $c_code => $c_name ) {
									echo '<option value="' . esc_attr( $c_code ) . '" ' . ( in_array( $c_code, $value_arr ) ? 'selected' : '' ) . '>' . esc_html( $c_name ) . '</option>';
								}
							}
							?>
						</select>
					</span>

					<?php // Payment methods (static multi-select) ?>
					<span class="wpccf-val wpccf-val-payment_methods">
						<select class="wpccf-condition-value wpccf-input-payment_methods" multiple="multiple">
							<?php
							if ( function_exists( 'WC' ) && WC()->payment_gateways() ) {
								foreach ( WC()->payment_gateways()->payment_gateways() as $gw ) {
									echo '<option value="' . esc_attr( $gw->id ) . '" ' . ( in_array( $gw->id, $value_arr ) ? 'selected' : '' ) . '>' . esc_html( $gw->get_title() ) . '</option>';
								}
							}
							?>
						</select>
					</span>

					<?php // Shipping methods (static multi-select) ?>
					<span class="wpccf-val wpccf-val-shipping_methods">
						<select class="wpccf-condition-value wpccf-input-shipping_methods" multiple="multiple">
							<?php
							if ( function_exists( 'WC' ) ) {
								$shipping_methods = WC()->shipping()->get_shipping_methods();
								foreach ( $shipping_methods as $method ) {
									echo '<option value="' . esc_attr( $method->id ) . '" ' . ( in_array( $method->id, $value_arr ) ? 'selected' : '' ) . '>' . esc_html( $method->get_method_title() ) . '</option>';
								}
							}
							?>
						</select>
					</span>

					<?php // Date input (single date) ?>
					<span class="wpccf-val wpccf-val-date">
						<input type="date" class="wpccf-input wpccf-condition-value wpccf-input-date"
						       value="<?php echo esc_attr( $value ); ?>" />
					</span>

					<?php // Date range (two date inputs) ?>
					<span class="wpccf-val wpccf-val-date_range">
						<?php
						$dr_parts = $cond_type === 'date_range' ? array_map( 'trim', explode( '~', $value ) ) : [ '', '' ];
						?>
						<input type="date" class="wpccf-input wpccf-input-date-from"
						       value="<?php echo esc_attr( $dr_parts[0] ?? '' ); ?>" />
						<span style="margin:0 4px;">—</span>
						<input type="date" class="wpccf-input wpccf-input-date-to"
						       value="<?php echo esc_attr( $dr_parts[1] ?? '' ); ?>" />
					</span>

					<?php // Time input (single time) ?>
					<span class="wpccf-val wpccf-val-time">
						<input type="time" class="wpccf-input wpccf-condition-value wpccf-input-time"
						       value="<?php echo esc_attr( $value ); ?>" />
					</span>

					<?php // Time range (two time inputs) ?>
					<span class="wpccf-val wpccf-val-time_range">
						<?php
						$tr_parts = $cond_type === 'time_range' ? array_map( 'trim', explode( '~', $value ) ) : [ '', '' ];
						?>
						<input type="time" class="wpccf-input wpccf-input-time-from"
						       value="<?php echo esc_attr( $tr_parts[0] ?? '' ); ?>" />
						<span style="margin:0 4px;">—</span>
						<input type="time" class="wpccf-input wpccf-input-time-to"
						       value="<?php echo esc_attr( $tr_parts[1] ?? '' ); ?>" />
					</span>

					<?php // Day of week selector ?>
					<span class="wpccf-val wpccf-val-day_of_week">
						<select class="wpccf-input wpccf-condition-value wpccf-input-day-of-week">
							<?php
							$days = [
								'mon' => __( 'Monday', 'fieldcraft-for-woocommerce' ),
								'tue' => __( 'Tuesday', 'fieldcraft-for-woocommerce' ),
								'wed' => __( 'Wednesday', 'fieldcraft-for-woocommerce' ),
								'thu' => __( 'Thursday', 'fieldcraft-for-woocommerce' ),
								'fri' => __( 'Friday', 'fieldcraft-for-woocommerce' ),
								'sat' => __( 'Saturday', 'fieldcraft-for-woocommerce' ),
								'sun' => __( 'Sunday', 'fieldcraft-for-woocommerce' ),
							];
							foreach ( $days as $d_key => $d_label ) {
								echo '<option value="' . esc_attr( $d_key ) . '" ' . selected( $value, $d_key, false ) . '>' . esc_html( $d_label ) . '</option>';
							}
							?>
						</select>
					</span>

					<?php // Month selector ?>
					<span class="wpccf-val wpccf-val-month">
						<select class="wpccf-input wpccf-condition-value wpccf-input-month">
							<?php
							for ( $m = 1; $m <= 12; $m++ ) {
								$month_name = wp_date( 'F', mktime( 0, 0, 0, $m, 1 ) );
								echo '<option value="' . esc_attr( $m ) . '" ' . selected( $value, (string) $m, false ) . '>' . esc_html( $month_name ) . '</option>';
							}
							?>
						</select>
					</span>

					<?php // Field value (text input or select if field has options) ?>
					<span class="wpccf-val wpccf-val-field_value">
						<?php
						$is_field_type = strpos( $cond_type, 'field:' ) === 0;
						$field_has_options = $is_field_type && ! empty( $field_options[ $cond_type ]['options'] );
						?>
						<input type="text" class="wpccf-input wpccf-condition-value wpccf-input-field-text"
						       value="<?php echo $is_field_type && ! $field_has_options ? esc_attr( $value ) : ''; ?>"
						       placeholder="<?php esc_attr_e( 'Value or wildcard, e.g. *@gmail.com', 'fieldcraft-for-woocommerce' ); ?>"
						       style="<?php echo $field_has_options ? 'display:none;' : ''; ?>" />
						<select class="wpccf-condition-value wpccf-input-field-options"
						        style="<?php echo $field_has_options ? '' : 'display:none;'; ?>">
							<option value=""><?php esc_html_e( '— Select —', 'fieldcraft-for-woocommerce' ); ?></option>
							<?php
							if ( $field_has_options ) {
								foreach ( $field_options[ $cond_type ]['options'] as $opt_val => $opt_label ) {
									echo '<option value="' . esc_attr( $opt_val ) . '" ' . selected( $value, $opt_val, false ) . '>' . esc_html( $opt_label ) . '</option>';
								}
							}
							?>
						</select>
					</span>
				</span>
				<span class="wpccf-condition-remove">&times;</span>
			</div>
			<?php
		}

		/**
		 * Render Custom Sections tab.
		 */
		protected function render_sections_tab() {
			$sections  = Wpccf_Helper::get_custom_sections();
			$positions = Wpccf_Helper::get_section_positions();
			?>
			<div class="wpccf-card">
				<div class="wpccf-editor-toolbar">
					<div class="wpccf-toolbar-left">
						<h2 class="wpccf-card-title"><?php esc_html_e( 'Custom Checkout Sections', 'fieldcraft-for-woocommerce' ); ?></h2>
						<p class="wpccf-card-desc">
							<?php esc_html_e( 'Create custom sections and place them at strategic positions on the checkout page.', 'fieldcraft-for-woocommerce' ); ?>
						</p>
					</div>
					<div class="wpccf-toolbar-right">
						<button type="button" class="wpccf-btn-admin primary" id="wpccf-add-section">
							+ <?php esc_html_e( 'Add Section', 'fieldcraft-for-woocommerce' ); ?>
						</button>
					</div>
				</div>

				<div class="wpccf-sections-list" id="wpccf-sections-list">
					<?php if ( empty( $sections ) ): ?>
						<div class="wpccf-empty-state">
							<svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor"
							     stroke-width="1" stroke-linecap="round" stroke-linejoin="round">
								<rect x="3" y="3" width="18" height="18" rx="2"/>
								<line x1="3" x2="21" y1="9" y2="9"/>
								<line x1="9" x2="9" y1="9" y2="21"/>
							</svg>
							<p><?php esc_html_e( 'No custom sections yet. Add your first section to start customizing checkout layout.', 'fieldcraft-for-woocommerce' ); ?></p>
						</div>
					<?php else: ?>
						<?php foreach ( $sections as $idx => $section ): ?>
							<?php $is_section_enabled = $section['enabled'] ?? true; ?>
							<div class="wpccf-section-item <?php echo ! $is_section_enabled ? 'wpccf-section-disabled' : ''; ?>" data-index="<?php echo esc_attr( $idx ); ?>" data-key="<?php echo esc_attr( $section['key'] ?? '' ); ?>">
								<div class="wpccf-section-item-header">
									<span class="wpccf-section-drag" title="<?php esc_attr_e( 'Drag to reorder', 'fieldcraft-for-woocommerce' ); ?>">
										<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
										     stroke-width="2" stroke-linecap="round">
											<line x1="8" y1="6" x2="8" y2="6.01"/>
											<line x1="16" y1="6" x2="16" y2="6.01"/>
											<line x1="8" y1="12" x2="8" y2="12.01"/>
											<line x1="16" y1="12" x2="16" y2="12.01"/>
											<line x1="8" y1="18" x2="8" y2="18.01"/>
											<line x1="16" y1="18" x2="16" y2="18.01"/>
										</svg>
									</span>

									<label class="wpccf-section-enable">
										<input type="checkbox" class="wpccf-toggle-enable wpccf-section-enabled"
										       <?php checked( $is_section_enabled ); ?> />
									</label>

									<div class="wpccf-section-info">
										<strong><?php echo esc_html( $section['title'] ?? __( 'Untitled Section', 'fieldcraft-for-woocommerce' ) ); ?></strong>
										<code><?php echo esc_html( $section['key'] ?? '' ); ?></code>
										<span class="wpccf-section-position-badge">
											<?php echo esc_html( $positions[ $section['position'] ?? '' ] ?? $section['position'] ); ?>
										</span>
										<?php
										$section_fields = Wpccf_Helper::get_fields( $section['key'] ?? '' );
										$field_count    = is_array( $section_fields ) ? count( $section_fields ) : 0;
										?>
										<span class="wpccf-section-count-badge"><?php echo esc_html( $field_count ); ?> <?php echo esc_html( _n( 'field', 'fields', $field_count, 'fieldcraft-for-woocommerce' ) ); ?></span>
									</div>
									<div class="wpccf-section-actions">
										<a href="<?php echo esc_url( admin_url( 'admin.php?page=wpclever-wpccf&tab=' . ( $section['key'] ?? '' ) ) ); ?>"
										   class="wpccf-btn-admin small">
											<?php esc_html_e( 'Edit Fields', 'fieldcraft-for-woocommerce' ); ?>
										</a>
										<button type="button" class="wpccf-section-remove wpccf-btn-admin small danger">
											<?php esc_html_e( 'Delete', 'fieldcraft-for-woocommerce' ); ?>
										</button>
									</div>
								</div>
								<div class="wpccf-section-item-body">
									<div class="wpccf-field-group">
										<label><?php esc_html_e( 'Title', 'fieldcraft-for-woocommerce' ); ?></label>
										<input type="text" class="wpccf-input wpccf-section-title"
										       value="<?php echo esc_attr( $section['title'] ?? '' ); ?>"/>
									</div>
									<div class="wpccf-field-group">
										<label><?php esc_html_e( 'Position', 'fieldcraft-for-woocommerce' ); ?></label>
										<select class="wpccf-input wpccf-section-position">
											<?php foreach ( $positions as $pos_key => $pos_label ): ?>
												<option value="<?php echo esc_attr( $pos_key ); ?>"
													<?php selected( $section['position'] ?? '', $pos_key ); ?>>
													<?php echo esc_html( $pos_label ); ?>
												</option>
											<?php endforeach; ?>
										</select>
									</div>
								</div>
							</div>
						<?php endforeach; ?>
					<?php endif; ?>
				</div>
			</div>

			<div class="wpccf-submit-row">
				<span class="wpccf-save-status"></span>
				<button type="button" class="wpccf-btn-admin primary" id="wpccf-save-sections">
					<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"
					     stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
						<path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/>
						<polyline points="17 21 17 13 7 13 7 21"/>
						<polyline points="7 3 7 8 15 8"/>
					</svg>
					<?php esc_html_e( 'Save Sections', 'fieldcraft-for-woocommerce' ); ?>
				</button>
			</div>
			<?php
		}

		/**
		 * Render Templates tab.
		 */
		protected function render_templates_tab() {
			$templates = Wpccf_Export_Import::get_templates();
			?>
			<div class="wpccf-card">
				<h2 class="wpccf-card-title"><?php esc_html_e( 'Field Templates', 'fieldcraft-for-woocommerce' ); ?></h2>
				<p class="wpccf-card-desc">
					<?php esc_html_e( 'Quick-start with pre-built field configurations for common use cases. Templates add fields to the appropriate section.', 'fieldcraft-for-woocommerce' ); ?>
				</p>

				<div class="wpccf-templates-grid">
					<?php foreach ( $templates as $template_key => $template ): ?>
						<div class="wpccf-template-card">
							<div class="wpccf-template-icon"><?php echo esc_html( $template['icon'] ); ?></div>
							<h3><?php echo esc_html( $template['name'] ); ?></h3>
							<p><?php echo esc_html( $template['description'] ); ?></p>
							<button type="button" class="wpccf-btn-admin primary small wpccf-apply-template"
							        data-template="<?php echo esc_attr( $template_key ); ?>">
								<?php esc_html_e( 'Apply Template', 'fieldcraft-for-woocommerce' ); ?>
							</button>
						</div>
					<?php endforeach; ?>
				</div>
			</div>

			<!-- Import/Export Section -->
			<div class="wpccf-card">
				<h2 class="wpccf-card-title"><?php esc_html_e( 'Import / Export', 'fieldcraft-for-woocommerce' ); ?></h2>
				<p class="wpccf-card-desc">
					<?php esc_html_e( 'Backup your field configurations or migrate them between sites.', 'fieldcraft-for-woocommerce' ); ?>
				</p>

				<div class="wpccf-import-export-grid">
					<div class="wpccf-ie-section">
						<h3>
							<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
							     stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
								<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
								<polyline points="7 10 12 15 17 10"/>
								<line x1="12" x2="12" y1="15" y2="3"/>
							</svg>
							<?php esc_html_e( 'Export', 'fieldcraft-for-woocommerce' ); ?>
						</h3>
						<p><?php esc_html_e( 'Download all field configurations as a JSON file.', 'fieldcraft-for-woocommerce' ); ?></p>
						<button type="button" class="wpccf-btn-admin" id="wpccf-export-btn">
							<?php esc_html_e( 'Export Configuration', 'fieldcraft-for-woocommerce' ); ?>
						</button>
					</div>
					<div class="wpccf-ie-section">
						<h3>
							<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
							     stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
								<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
								<polyline points="17 8 12 3 7 8"/>
								<line x1="12" x2="12" y1="3" y2="15"/>
							</svg>
							<?php esc_html_e( 'Import', 'fieldcraft-for-woocommerce' ); ?>
						</h3>
						<p><?php esc_html_e( 'Upload a JSON file to restore field configurations.', 'fieldcraft-for-woocommerce' ); ?></p>
						<div class="wpccf-import-controls">
							<select class="wpccf-input" id="wpccf-import-mode" style="margin-bottom:10px;">
								<option value="overwrite"><?php esc_html_e( 'Overwrite existing', 'fieldcraft-for-woocommerce' ); ?></option>
								<option value="merge"><?php esc_html_e( 'Merge (keep existing, add new)', 'fieldcraft-for-woocommerce' ); ?></option>
							</select>
							<button type="button" class="wpccf-btn-admin" id="wpccf-import-btn">
								<?php esc_html_e( 'Choose File & Import', 'fieldcraft-for-woocommerce' ); ?>
							</button>
							<input type="file" id="wpccf-import-file" accept=".json" style="display:none;"/>
						</div>
					</div>
				</div>
			</div>
			<?php
		}

		/**
		 * Render Settings tab.
		 */
		protected function render_settings_tab() {
			$settings = Wpccf_Helper::get_settings();
			?>
			<div class="wpccf-card">
				<h2 class="wpccf-card-title"><?php esc_html_e( 'General Settings', 'fieldcraft-for-woocommerce' ); ?></h2>
				<p class="wpccf-card-desc">
					<?php esc_html_e( 'Configure global options for checkout field display, emails, and plugin behavior.', 'fieldcraft-for-woocommerce' ); ?>
				</p>
				<table class="wpccf-form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'Show in Admin Order', 'fieldcraft-for-woocommerce' ); ?></th>
						<td>
							<label class="wpccf-checkbox-label">
								<input type="checkbox" id="wpccf-set-show-admin"
								       <?php checked( $settings['show_in_admin'] ?? 'yes', 'yes' ); ?> />
								<?php esc_html_e( 'Display custom field values on admin order detail page.', 'fieldcraft-for-woocommerce' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Show in Order Emails', 'fieldcraft-for-woocommerce' ); ?></th>
						<td>
							<label class="wpccf-checkbox-label">
								<input type="checkbox" id="wpccf-set-show-email"
								       <?php checked( $settings['show_in_email'] ?? 'yes', 'yes' ); ?> />
								<?php esc_html_e( 'Include custom field values in order confirmation emails.', 'fieldcraft-for-woocommerce' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Show on Thank You Page', 'fieldcraft-for-woocommerce' ); ?></th>
						<td>
							<label class="wpccf-checkbox-label">
								<input type="checkbox" id="wpccf-set-show-order"
								       <?php checked( $settings['show_in_order'] ?? 'yes', 'yes' ); ?> />
								<?php esc_html_e( 'Display custom field values on the order received page.', 'fieldcraft-for-woocommerce' ); ?>
							</label>
						</td>
					</tr>
				</table>
			</div>

			<div class="wpccf-submit-row">
				<span class="wpccf-save-status"></span>
				<button type="button" class="wpccf-btn-admin primary" id="wpccf-save-settings">
					<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"
					     stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
						<path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/>
						<polyline points="17 21 17 13 7 13 7 21"/>
						<polyline points="7 3 7 8 15 8"/>
					</svg>
					<?php esc_html_e( 'Save Settings', 'fieldcraft-for-woocommerce' ); ?>
				</button>
			</div>
			<?php
		}

		/**
		 * Render Premium Version tab.
		 */
		protected function render_premium_tab() {
			?>
			<div class="wpccf-card">
				<h2 class="wpccf-card-title"><?php esc_html_e( 'Premium Version', 'fieldcraft-for-woocommerce' ); ?></h2>
				<p class="wpccf-card-desc">
					<?php esc_html_e( 'Get the Premium Version to unlock more features!', 'fieldcraft-for-woocommerce' ); ?>
					<a href="https://wpclever.net/downloads/checkout-field-editor/?utm_source=pro&utm_medium=wpccf&utm_campaign=wporg" target="_blank" rel="noopener">https://wpclever.net/downloads/checkout-field-editor/</a>
				</p>
				<p><strong><?php esc_html_e( 'Extra features for Premium Version:', 'fieldcraft-for-woocommerce' ); ?></strong></p>
				<ul class="wpccf-premium-features">
					<li>- <?php esc_html_e( 'File Upload field with secure storage, allowed file types and maximum file size.', 'fieldcraft-for-woocommerce' ); ?></li>
					<li>- <?php esc_html_e( 'Uploaded Files manager to view, download and delete files uploaded at checkout.', 'fieldcraft-for-woocommerce' ); ?></li>
					<li>- <?php esc_html_e( 'Percentage-based dynamic pricing: % of Subtotal, % of Subtotal (excl. tax) and % of Cart Total.', 'fieldcraft-for-woocommerce' ); ?></li>
					<li>- <?php esc_html_e( 'Get lifetime update & premium support.', 'fieldcraft-for-woocommerce' ); ?></li>
				</ul>
				<p>
					<a class="wpccf-btn-admin primary" href="https://wpclever.net/downloads/checkout-field-editor/?utm_source=pro&utm_medium=wpccf&utm_campaign=wporg" target="_blank" rel="noopener"><?php esc_html_e( 'Get Premium Version', 'fieldcraft-for-woocommerce' ); ?></a>
				</p>
			</div>
			<?php
		}

		// =====================
		// AJAX Handlers
		// =====================

		function ajax_save_fields() {
			check_ajax_referer( 'wpccf_admin', 'nonce' );

			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				wp_send_json_error( [ 'message' => 'Permission denied.' ] );
			}

			$section = sanitize_key( wp_unslash( $_POST['section'] ?? '' ) );
			$fields  = isset( $_POST['fields'] ) ? json_decode( sanitize_text_field( wp_unslash( $_POST['fields'] ?? '' ) ), true ) : [];

			if ( $section === '' || ! is_array( $fields ) ) {
				wp_send_json_error( [ 'message' => 'Invalid data.' ] );
			}

			// Sanitize field data
			$sanitized = [];
			foreach ( $fields as $key => $field ) {
				$clean_key = sanitize_key( $key );
				$sanitized[ $clean_key ] = Wpccf_Helper::sanitize_array( $field );
			}

			Wpccf_Helper::save_fields( $section, $sanitized );

			wp_send_json_success( [ 'message' => __( 'Fields saved successfully!', 'fieldcraft-for-woocommerce' ) ] );
		}

		function ajax_save_settings() {
			check_ajax_referer( 'wpccf_admin', 'nonce' );

			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				wp_send_json_error( [ 'message' => 'Permission denied.' ] );
			}

			$settings = isset( $_POST['settings'] ) ? json_decode( sanitize_text_field( wp_unslash( $_POST['settings'] ?? '' ) ), true ) : [];

			if ( is_array( $settings ) ) {
				$settings = Wpccf_Helper::sanitize_array( $settings );
				update_option( 'wpccf_settings', $settings );
			}

			wp_send_json_success( [ 'message' => __( 'Settings saved!', 'fieldcraft-for-woocommerce' ) ] );
		}

		function ajax_reset_fields() {
			check_ajax_referer( 'wpccf_admin', 'nonce' );

			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				wp_send_json_error( [ 'message' => 'Permission denied.' ] );
			}

			$section  = sanitize_key( wp_unslash( $_POST['section'] ?? '' ) );
			$defaults = Wpccf_Helper::get_default_fields();

			if ( isset( $defaults[ $section ] ) ) {
				$fields = $defaults[ $section ];
				foreach ( $fields as &$field ) {
					$field['enabled'] = true;
				}
				Wpccf_Helper::save_fields( $section, $fields );
			}

			wp_send_json_success( [ 'message' => __( 'Fields reset to defaults!', 'fieldcraft-for-woocommerce' ) ] );
		}

		function ajax_save_custom_sections() {
			check_ajax_referer( 'wpccf_admin', 'nonce' );

			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				wp_send_json_error( [ 'message' => 'Permission denied.' ] );
			}

			$sections = isset( $_POST['sections'] ) ? json_decode( sanitize_text_field( wp_unslash( $_POST['sections'] ?? '' ) ), true ) : [];

			if ( is_array( $sections ) ) {
				$sanitized = [];
				foreach ( $sections as $section ) {
				$sanitized[] = [
						'key'      => sanitize_key( $section['key'] ?? Wpccf_Helper::generate_field_key( 'section' ) ),
						'title'    => sanitize_text_field( $section['title'] ?? '' ),
						'position' => sanitize_key( $section['position'] ?? 'after_order_notes' ),
						'enabled'  => ! empty( $section['enabled'] ),
					];
				}
				Wpccf_Helper::save_custom_sections( $sanitized );
			}

			wp_send_json_success( [ 'message' => __( 'Sections saved!', 'fieldcraft-for-woocommerce' ) ] );
		}

		function ajax_apply_template() {
			check_ajax_referer( 'wpccf_admin', 'nonce' );

			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				wp_send_json_error( [ 'message' => 'Permission denied.' ] );
			}

			$template_key = sanitize_key( wp_unslash( $_POST['template'] ?? '' ) );
			$templates    = Wpccf_Export_Import::get_templates();

			if ( ! isset( $templates[ $template_key ] ) ) {
				wp_send_json_error( [ 'message' => 'Template not found.' ] );
			}

			$template = $templates[ $template_key ];
			$fields   = $template['fields'] ?? [];

			// Determine target section based on field key prefix
			$sections_to_update = [];
			foreach ( $fields as $key => $field ) {
				if ( strpos( $key, 'billing_' ) === 0 ) {
					$sections_to_update['billing'][ $key ] = $field;
				} elseif ( strpos( $key, 'shipping_' ) === 0 ) {
					$sections_to_update['shipping'][ $key ] = $field;
				} else {
					$sections_to_update['order'][ $key ] = $field;
				}
			}

			foreach ( $sections_to_update as $section => $new_fields ) {
				$existing = Wpccf_Helper::get_fields( $section );
				foreach ( $new_fields as $key => $field ) {
					if ( ! isset( $existing[ $key ] ) ) {
						$existing[ $key ] = $field;
					}
				}
				Wpccf_Helper::save_fields( $section, $existing );
			}

			wp_send_json_success( [
				'message' => sprintf(
					/* translators: %s: template name */
					__( 'Template "%s" applied successfully! Fields have been added.', 'fieldcraft-for-woocommerce' ),
					$template['name']
				),
			] );
		}

		/**
		 * AJAX handler: search products for condition value selectWoo.
		 */
		function ajax_search_products() {
			check_ajax_referer( 'wpccf_admin', 'nonce' );

			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				wp_send_json( [] );
			}

			$term = isset( $_GET['term'] ) ? sanitize_text_field( wp_unslash( $_GET['term'] ?? '' ) ) : '';

			if ( empty( $term ) ) {
				wp_send_json( [] );
			}

			$products = wc_get_products( [
				'limit'  => 20,
				'status' => 'publish',
				's'      => $term,
				'return' => 'ids',
			] );

			$results = [];
			foreach ( $products as $product_id ) {
				$product = wc_get_product( $product_id );
				if ( $product ) {
					$results[] = [
						'id'   => $product_id,
						'text' => $product->get_formatted_name(),
					];
				}
			}

			wp_send_json( $results );
		}

		/**
		 * AJAX handler: search taxonomy terms for condition value selectWoo.
		 */
		function ajax_search_term() {
			check_ajax_referer( 'wpccf_admin', 'nonce' );

			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				wp_send_json( [] );
			}

			$q        = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ?? '' ) ) : '';
			$taxonomy = isset( $_GET['taxonomy'] ) ? sanitize_text_field( wp_unslash( $_GET['taxonomy'] ?? '' ) ) : '';

			if ( empty( $q ) || empty( $taxonomy ) || ! taxonomy_exists( $taxonomy ) ) {
				wp_send_json( [] );
			}

			$terms = get_terms( [
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'search'     => $q,
				'number'     => 20,
			] );

			$results = [];
			if ( ! is_wp_error( $terms ) ) {
				foreach ( $terms as $term ) {
					$results[] = [ $term->slug, $term->name ];
				}
			}

			wp_send_json( $results );
		}

		/**
		 * AJAX handler: add a new condition row (returns rendered HTML).
		 */
		function ajax_add_condition() {
			check_ajax_referer( 'wpccf_admin', 'nonce' );

			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				wp_send_json_error( 'Permission denied.' );
			}

			ob_start();
			$this->render_condition_row();
			$html = ob_get_clean();

			wp_send_json_success( $html );
		}

	}
}
