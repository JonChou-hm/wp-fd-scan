<?php
/**
 * Admin: the "TopoSEO Importer for Substack" settings screen (Settings + Filing tabs),
 * the "Check Substack now" action, and the "Re-file" action.
 *
 * @package toposeo-importer-for-substack
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'toposub_settings' ) ) {
	/**
	 * Core settings with defaults. Blank out of the box: the Substack address is
	 * a required setup field.
	 *
	 * @return array{substack_url:string,link_intent:string,default_category:int}
	 */
	function toposub_settings() {
		$defaults = array(
			'substack_url'            => '',
			'link_intent'             => 'replace', // 'replace'/'none' = self-canonical (WordPress); 'keep' = canonical to Substack.
			'default_category'        => 0,
			'import_external_images'  => 0,     // Off by default: only migrate images on Substack hosts.
		);
		return wp_parse_args( (array) get_option( 'toposub_settings', array() ), $defaults );
	}
}

if ( ! function_exists( 'toposub_terms_accepted' ) ) {
	/**
	 * Whether the site owner has affirmed they own/control the rights to the content
	 * this plugin imports. Until this is true, the plugin does no work: the import
	 * wizard is blocked and the import handlers refuse. Confirmed by ticking the box
	 * on the Settings tab and saving. Stored as an audit record (time/user/version),
	 * or false if never accepted.
	 *
	 * @return array|false The acceptance record, or false.
	 */
	function toposub_terms_accepted() {
		$rec = get_option( 'toposub_terms_accepted', false );
		return ( is_array( $rec ) && ! empty( $rec['time'] ) ) ? $rec : false;
	}
}

/**
 * Capability required to manage the plugin. Filterable so sites can delegate to
 * editors. Importing still uses the core `import` capability.
 */
if ( ! defined( 'TOPOSUB_CAP' ) ) {
	define( 'TOPOSUB_CAP', 'manage_options' );
}

if ( ! function_exists( 'toposub_cap' ) ) {
	/**
	 * The effective management capability (filterable).
	 *
	 * @return string
	 */
	function toposub_cap() {
		return (string) apply_filters( 'toposub_capability', TOPOSUB_CAP );
	}
}

/* ---------- Menu ---------- */

add_action(
	'admin_menu',
	function () {
		add_menu_page(
			__( 'TopoSEO Importer for Substack', 'toposeo-importer-for-substack' ),
			__( 'TopoSEO Importer for Substack', 'toposeo-importer-for-substack' ),
			toposub_cap(),
			'toposeo-importer-for-substack',
			'toposub_admin_page',
			'dashicons-download',
			80
		);
		add_submenu_page(
			'toposeo-importer-for-substack',
			__( 'Import from Substack', 'toposeo-importer-for-substack' ),
			__( 'Import', 'toposeo-importer-for-substack' ),
			'import',
			'toposub-import',
			'toposub_import_page'
		);
	}
);

add_action(
	'admin_init',
	function () {
		register_setting( 'toposub_settings', 'toposub_settings', array( 'sanitize_callback' => 'toposub_sanitize_settings' ) );
		register_setting( 'toposub_filing', 'toposub_filing', array( 'sanitize_callback' => 'toposub_sanitize_filing' ) );
	}
);

add_filter(
	'option_page_capability_toposub_settings',
	function () {
		return toposub_cap();
	}
);
add_filter(
	'option_page_capability_toposub_filing',
	function () {
		return toposub_cap();
	}
);

/* ---------- Sanitizers ---------- */

if ( ! function_exists( 'toposub_sanitize_settings' ) ) {
	/**
	 * Sanitize the core settings form.
	 *
	 * @param array $in Raw input.
	 * @return array
	 */
	function toposub_sanitize_settings( $in ) {
		$in = (array) $in;

		// Ownership gate: record the owner's affirmation the first time they tick the
		// box and save. Acceptance is sticky once given; the required checkbox keeps
		// it ticked on later saves.
		if ( ! empty( $in['agree'] ) && ! toposub_terms_accepted() ) {
			update_option(
				'toposub_terms_accepted',
				array(
					'time'    => time(),
					'user'    => get_current_user_id(),
					'version' => defined( 'TOPOSUB_VERSION' ) ? TOPOSUB_VERSION : '',
				),
				false
			);
		}

		return array(
			'substack_url'     => isset( $in['substack_url'] ) ? untrailingslashit( esc_url_raw( trim( $in['substack_url'] ) ) ) : '',
			'link_intent'      => ( isset( $in['link_intent'] ) && in_array( $in['link_intent'], array( 'keep', 'none', 'replace' ), true ) ) ? $in['link_intent'] : 'replace',
			'default_category' => isset( $in['default_category'] ) ? absint( $in['default_category'] ) : 0,
			'import_external_images' => empty( $in['import_external_images'] ) ? 0 : 1,
		);
	}
}

if ( ! function_exists( 'toposub_sanitize_filing' ) ) {
	/**
	 * Sanitize the filing form, including the ordered rules list. Rows marked for
	 * removal, or with an empty pattern or no target, are dropped.
	 *
	 * @param array $in Raw input.
	 * @return array
	 */
	function toposub_sanitize_filing( $in ) {
		$in  = (array) $in;
		$out = array(
			'read_from'          => in_array( isset( $in['read_from'] ) ? $in['read_from'] : '', array( 'subtitle', 'title', 'both' ), true ) ? $in['read_from'] : 'subtitle',
			'smart_match'        => empty( $in['smart_match'] ) ? 0 : 1,
			'smart_match_op'     => ( isset( $in['smart_match_op'] ) && 'exact' === $in['smart_match_op'] ) ? 'exact' : 'contains',
			'create_if_missing'  => empty( $in['create_if_missing'] ) ? 0 : 1,
			'only_uncategorized' => empty( $in['only_uncategorized'] ) ? 0 : 1,
			'fallback_cat'       => isset( $in['fallback_cat'] ) ? absint( $in['fallback_cat'] ) : 0,
			'rules'              => array(),
		);

		if ( ! empty( $in['rules'] ) && is_array( $in['rules'] ) ) {
			foreach ( $in['rules'] as $r ) {
				if ( ! empty( $r['remove'] ) ) {
					continue;
				}
				$pattern = isset( $r['pattern'] ) ? trim( (string) wp_unslash( $r['pattern'] ) ) : '';
				$target  = isset( $r['target_cat'] ) ? absint( $r['target_cat'] ) : 0;
				if ( '' === $pattern || ! $target ) {
					continue;
				}
				$op            = ( isset( $r['op'] ) && in_array( $r['op'], array( 'contains', 'starts_with', 'exact', 'regex' ), true ) ) ? $r['op'] : 'contains';
				$out['rules'][] = array(
					'op'         => $op,
					'pattern'    => sanitize_text_field( $pattern ),
					'target_cat' => $target,
				);
			}
		}
		return $out;
	}
}

/* ---------- Admin page (tabbed) ---------- */

if ( ! function_exists( 'toposub_admin_page' ) ) {
	/**
	 * Render the tabbed admin page.
	 */
	function toposub_admin_page() {
		if ( ! current_user_can( toposub_cap() ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'settings';
		if ( ! in_array( $tab, array( 'settings', 'status', 'filing', 'pro' ), true ) ) {
			$tab = 'settings';
		}
		$base = admin_url( 'admin.php?page=toposeo-importer-for-substack' );
		$tabs = array(
			'settings'  => __( 'Settings', 'toposeo-importer-for-substack' ),
			'status'    => __( 'Status', 'toposeo-importer-for-substack' ),
			'filing'    => __( 'Category Setup', 'toposeo-importer-for-substack' ),
			'pro'       => __( 'Upgrade', 'toposeo-importer-for-substack' ),
		);
		$help = (string) apply_filters( 'toposub_help_url', 'https://toposeo.com' );
		?>
		<div class="wrap toposeo-admin">
			<div class="tsi-brand">
				<span class="tsi-brand-home">
					<img src="<?php echo esc_url( TOPOSUB_PLUGIN_URL . 'assets/topologo.png' ); ?>" alt="" width="28" height="28">
					<span class="tsi-wordmark"><?php esc_html_e( 'TopoSEO', 'toposeo-importer-for-substack' ); ?></span>
					<span class="tsi-badge"><?php esc_html_e( 'Importer for Substack', 'toposeo-importer-for-substack' ); ?></span>
				</span>
				<a class="tsi-help" href="<?php echo esc_url( $help ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Help & docs', 'toposeo-importer-for-substack' ); ?></a>
			</div>
			<div class="tsi-head">
				<h1 class="tsi-title"><?php esc_html_e( 'TopoSEO Importer for Substack', 'toposeo-importer-for-substack' ); ?></h1>
				<p class="tsi-sub"><?php esc_html_e( 'Bring a Substack newsletter into WordPress and decide what happens to the original.', 'toposeo-importer-for-substack' ); ?></p>
			</div>
			<nav class="tsi-tabs">
				<div class="tsi-tabs-row">
					<?php foreach ( $tabs as $key => $label ) : ?>
						<a class="tsi-tab <?php echo $key === $tab ? 'is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'tab', $key, $base ) ); ?>">
							<?php echo esc_html( $label ); ?>
						</a>
					<?php endforeach; ?>
				</div>
			</nav>
			<div class="tsi-body">
				<?php
				if ( ! toposub_terms_accepted() && 'settings' !== $tab ) {
					// Locked: until the ownership agreement is saved on the Settings
					// tab, no other tab does anything — show only the gate.
					echo '<div class="tsi-card"><div class="tsi-card-body">';
					echo '<div class="tsi-notice tsi-notice--warning">' . toposub_icon( 'lock', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					echo '<span>' . esc_html__( 'Please confirm you own the rights to the content you are importing before you continue. Tick the confirmation box on the Settings tab and save.', 'toposeo-importer-for-substack' ) . '</span></div>';
					echo '<p style="margin-top:16px"><a class="tsi-btn tsi-btn--primary" href="' . esc_url( add_query_arg( 'tab', 'settings', $base ) ) . '">' . esc_html__( 'Go to Settings to confirm', 'toposeo-importer-for-substack' ) . ' ' . toposub_icon( 'arrow-right', 18 ) . '</a></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					echo '</div></div>';
				} elseif ( 'status' === $tab ) {
					toposub_render_status_tab();
				} elseif ( 'filing' === $tab ) {
					toposub_render_filing_tab();
				} elseif ( 'pro' === $tab ) {
					toposub_render_pro_tab();
				} else {
					toposub_render_settings_tab();
				}
				?>
			</div>
		</div>
		<?php
	}
}

if ( ! function_exists( 'toposub_render_settings_tab' ) ) {
	/**
	 * The Settings tab: Substack address and default category.
	 */
	function toposub_render_settings_tab() {
		$s       = toposub_settings();
		$terms   = toposub_terms_accepted();

		$cat_dd = wp_dropdown_categories(
			array(
				'show_option_none'  => __( '— Site default —', 'toposeo-importer-for-substack' ),
				'option_none_value' => 0,
				'hide_empty'        => 0,
				'name'              => 'toposub_settings[default_category]',
				'id'                => 'toposub_default_cat',
				'selected'          => (int) $s['default_category'],
				'echo'              => 0,
			)
		);
		$cat_dd = str_replace( '<select', '<select class="tsi-select"', $cat_dd );

		$intents = array(
			'replace' => array( __( 'I am replacing Substack', 'toposeo-importer-for-substack' ), __( 'WordPress is the home', 'toposeo-importer-for-substack' ), __( 'WordPress becomes the new home and stays self-canonical. (The 301 redirect map for old Substack links is a Pro feature.)', 'toposeo-importer-for-substack' ) ),
			'keep'    => array( __( 'I am keeping Substack too', 'toposeo-importer-for-substack' ), __( 'Canonical to Substack', 'toposeo-importer-for-substack' ), __( 'Search engines are pointed back to Substack, so the WordPress copy is not treated as duplicate content.', 'toposeo-importer-for-substack' ) ),
			'none'    => array( __( 'Neither, just import the posts', 'toposeo-importer-for-substack' ), __( 'Self-canonical', 'toposeo-importer-for-substack' ), __( 'No canonical link. WordPress stays self-canonical.', 'toposeo-importer-for-substack' ) ),
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['settings-updated'] ) ) {
			echo '<div class="tsi-notice tsi-notice--success">' . toposub_icon( 'check', 18 ) . '<span>' . esc_html__( 'Settings saved.', 'toposeo-importer-for-substack' ) . '</span></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}

		// Main-screen lock: until the ownership agreement is saved, the Settings tab
		// shows only the Substack address + the confirmation. The rest of this tab and
		// every other tab stay locked until it is confirmed.
		if ( ! $terms ) {
			?>
			<div class="tsi-notice tsi-notice--warning" style="margin-bottom:16px"><?php echo toposub_icon( 'lock', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span><?php esc_html_e( 'Please confirm you own the rights to the content you are importing. Tick the box below and save to continue.', 'toposeo-importer-for-substack' ); ?></span></div>
			<form method="post" action="options.php">
				<?php settings_fields( 'toposub_settings' ); ?>
				<div class="tsi-card tsi-card--clip">
					<div class="tsi-field">
						<label class="tsi-label" for="toposub_substack"><?php esc_html_e( 'Substack address', 'toposeo-importer-for-substack' ); ?></label>
						<div class="tsi-control">
							<input class="tsi-input" type="url" id="toposub_substack" name="toposub_settings[substack_url]" placeholder="https://yourname.substack.com" value="<?php echo esc_attr( $s['substack_url'] ); ?>" required>
							<p class="tsi-hint"><?php esc_html_e( 'Your newsletter address, e.g. https://yourname.substack.com. Used to build each imported post\'s canonical link.', 'toposeo-importer-for-substack' ); ?></p>
						</div>
					</div>
					<div class="tsi-field">
						<span class="tsi-label"><?php esc_html_e( 'Confirmation', 'toposeo-importer-for-substack' ); ?></span>
						<div class="tsi-control tsi-control--wide">
							<label class="tsi-option" style="align-items:flex-start">
								<input type="checkbox" name="toposub_settings[agree]" value="1" required>
								<span class="tsi-check-text">
									<span class="tsi-check-title"><?php esc_html_e( 'I own or control the rights to this content.', 'toposeo-importer-for-substack' ); ?></span>
									<span class="tsi-check-desc"><?php esc_html_e( 'This is my own Substack newsletter, and I am authorized to publish its posts and images on this site. The importer will not run until this is confirmed and saved — you are responsible for having the rights to the content you import.', 'toposeo-importer-for-substack' ); ?></span>
								</span>
							</label>
						</div>
					</div>
					<div class="tsi-card-foot">
						<button type="submit" class="tsi-btn tsi-btn--primary"><?php esc_html_e( 'Confirm & save', 'toposeo-importer-for-substack' ); ?></button>
					</div>
				</div>
			</form>
			<?php
			return;
		}
		?>
		<form method="post" action="options.php">
			<?php settings_fields( 'toposub_settings' ); ?>
			<div class="tsi-card tsi-card--clip">
				<div class="tsi-field">
					<label class="tsi-label" for="toposub_substack"><?php esc_html_e( 'Substack address', 'toposeo-importer-for-substack' ); ?></label>
					<div class="tsi-control">
						<input class="tsi-input" type="url" id="toposub_substack" name="toposub_settings[substack_url]" placeholder="https://yourname.substack.com" value="<?php echo esc_attr( $s['substack_url'] ); ?>" required>
						<p class="tsi-hint"><?php esc_html_e( 'Your newsletter address, e.g. https://yourname.substack.com. Used to build each imported post\'s canonical link.', 'toposeo-importer-for-substack' ); ?></p>
					</div>
				</div>
				<div class="tsi-field">
					<span class="tsi-label"><?php esc_html_e( 'Confirmation', 'toposeo-importer-for-substack' ); ?></span>
					<div class="tsi-control tsi-control--wide">
						<label class="tsi-option" style="align-items:flex-start">
							<input type="checkbox" name="toposub_settings[agree]" value="1" <?php checked( (bool) $terms ); ?> required>
							<span class="tsi-check-text">
								<span class="tsi-check-title"><?php esc_html_e( 'I own or control the rights to this content.', 'toposeo-importer-for-substack' ); ?></span>
								<span class="tsi-check-desc"><?php esc_html_e( 'This is my own Substack newsletter, and I am authorized to publish its posts and images on this site. The importer will not run until this is confirmed and saved — you are responsible for having the rights to the content you import.', 'toposeo-importer-for-substack' ); ?></span>
							</span>
						</label>
						<?php if ( is_array( $terms ) && ! empty( $terms['time'] ) ) : ?>
							<p class="tsi-hint" style="color:#1a7f37">
								<?php echo toposub_icon( 'check', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								<?php
								/* translators: %s: formatted local date and time the terms were agreed. */
								echo esc_html( sprintf( __( 'Agreed on %s.', 'toposeo-importer-for-substack' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $terms['time'] ) ) );
								?>
							</p>
						<?php endif; ?>
					</div>
				</div>
				<div class="tsi-field">
					<label class="tsi-label" for="toposub_default_cat"><?php esc_html_e( 'Default category', 'toposeo-importer-for-substack' ); ?></label>
					<div class="tsi-control">
						<?php echo $cat_dd; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_dropdown_categories markup. ?>
						<p class="tsi-hint"><?php esc_html_e( 'Where imported posts start before any filing rules run. Leave as the site default and let the Category Setup tab sort them.', 'toposeo-importer-for-substack' ); ?></p>
					</div>
				</div>
				<div class="tsi-field">
					<span class="tsi-label"><?php esc_html_e( 'Which posts to import', 'toposeo-importer-for-substack' ); ?></span>
					<div class="tsi-control tsi-control--wide">
						<div class="tsi-locked-row">
							<strong><?php esc_html_e( 'Free (non-paywalled) posts only', 'toposeo-importer-for-substack' ); ?></strong>
						</div>
						<p class="tsi-hint"><?php esc_html_e( 'The importer brings in your free (non-paywalled) posts.', 'toposeo-importer-for-substack' ); ?></p>
					</div>
				</div>
				<div class="tsi-field">
					<span class="tsi-label"><?php esc_html_e( 'After importing', 'toposeo-importer-for-substack' ); ?></span>
					<div class="tsi-control tsi-control--wide">
						<div class="tsi-options">
							<?php foreach ( $intents as $val => $info ) : ?>
								<label class="tsi-option">
									<input type="radio" name="toposub_settings[link_intent]" value="<?php echo esc_attr( $val ); ?>" <?php checked( $s['link_intent'], $val ); ?>>
									<span class="tsi-check-text">
										<span class="tsi-check-title"><?php echo esc_html( $info[0] ); ?> <span class="tsi-tag"><?php echo esc_html( $info[1] ); ?></span></span>
										<span class="tsi-check-desc"><?php echo esc_html( $info[2] ); ?></span>
									</span>
								</label>
							<?php endforeach; ?>
						</div>
						<p class="tsi-hint"><?php esc_html_e( 'Choose the canonical behavior for imported posts. Keeping Substack points search engines back to the original; otherwise WordPress stays self-canonical.', 'toposeo-importer-for-substack' ); ?></p>
					</div>
				</div>
				<div class="tsi-field">
					<span class="tsi-label"><?php esc_html_e( 'External images', 'toposeo-importer-for-substack' ); ?></span>
					<div class="tsi-control tsi-control--wide">
						<label class="tsi-option" style="align-items:flex-start">
							<input type="checkbox" name="toposub_settings[import_external_images]" value="1" <?php checked( ! empty( $s['import_external_images'] ) ); ?>>
							<span class="tsi-check-text">
								<span class="tsi-check-title"><?php esc_html_e( 'Also import images that are not hosted on Substack', 'toposeo-importer-for-substack' ); ?></span>
								<span class="tsi-check-desc"><?php esc_html_e( 'Off by default. Your export\'s photos live on Substack and are always copied in. A few posts may also embed an image from another site — leave this off to keep those linked to their original source, or turn it on to copy them into your Media Library too.', 'toposeo-importer-for-substack' ); ?></span>
							</span>
						</label>
					</div>
				</div>
				<div class="tsi-card-foot">
					<button type="submit" class="tsi-btn tsi-btn--primary"><?php esc_html_e( 'Save changes', 'toposeo-importer-for-substack' ); ?></button>
				</div>
			</div>
		</form>

		<div class="tsi-card">
			<div class="tsi-action">
				<div>
					<h2 class="tsi-h2"><?php esc_html_e( 'Import your back-catalogue', 'toposeo-importer-for-substack' ); ?></h2>
					<p><?php esc_html_e( 'Download your export from Substack, then upload the .zip on the WordPress importer.', 'toposeo-importer-for-substack' ); ?></p>
					<p style="margin-top:12px;display:flex;flex-wrap:wrap;gap:8px 20px">
						<span class="tsi-chip-group"><span class="tsi-tag"><?php esc_html_e( 'Substack', 'toposeo-importer-for-substack' ); ?></span> <span class="tsi-chip">Settings &rarr; Import/Export &rarr; Export</span></span>
						<span class="tsi-chip-group"><span class="tsi-tag"><?php esc_html_e( 'WordPress', 'toposeo-importer-for-substack' ); ?></span> <span class="tsi-chip">TopoSEO Importer for Substack &rarr; Import</span></span>
					</p>
				</div>
				<a class="tsi-btn tsi-btn--secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=toposub-import' ) ); ?>"><?php esc_html_e( 'Go to Import from Substack', 'toposeo-importer-for-substack' ); ?> <?php echo toposub_icon( 'arrow-right', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
			</div>
		</div>
		<?php
	}
}

if ( ! function_exists( 'toposub_render_filing_tab' ) ) {
	/**
	 * The Filing tab: read-from, smart-match, ordered custom rules, fallback,
	 * guardrails, and the "re-file" action.
	 */
	function toposub_render_filing_tab() {
		$f = toposub_filing();

		$op_sel = function ( $name, $op ) {
			$opts = array(
				'contains'    => __( 'contains', 'toposeo-importer-for-substack' ),
				'starts_with' => __( 'starts with', 'toposeo-importer-for-substack' ),
				'exact'       => __( 'is exactly', 'toposeo-importer-for-substack' ),
				'regex'       => __( 'matches pattern', 'toposeo-importer-for-substack' ),
			);
			$h = '<select class="tsi-select tsi-select--sm" name="' . esc_attr( $name ) . '">';
			foreach ( $opts as $v => $lbl ) {
				$h .= '<option value="' . esc_attr( $v ) . '"' . selected( $op, $v, false ) . '>' . esc_html( $lbl ) . '</option>';
			}
			return $h . '</select>';
		};
		$cat_sel = function ( $name, $selected, $none ) {
			$dd = wp_dropdown_categories( array( 'show_option_none' => $none, 'option_none_value' => 0, 'hide_empty' => 0, 'name' => $name, 'selected' => $selected, 'echo' => 0 ) );
			return str_replace( '<select', '<select class="tsi-select tsi-select--sm"', $dd );
		};

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['toposub_refiled'] ) ) {
			echo '<div class="tsi-notice tsi-notice--success">' . toposub_icon( 'check', 18 ) . '<span>' . esc_html( sprintf( /* translators: %d: posts. */ _n( '%d post re-filed. Posts you filed by hand were skipped.', '%d posts re-filed. Posts you filed by hand were skipped.', (int) $_GET['toposub_refiled'], 'toposeo-importer-for-substack' ), (int) $_GET['toposub_refiled'] ) ) . '</span></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped,WordPress.Security.NonceVerification.Recommended
		}
		?>
		<p class="tsi-intro"><?php esc_html_e( 'Filing rules sort incoming posts into your categories using the post\'s subtitle, usually the most descriptive text. Custom rules are checked first, in order, and the first match wins. If none match, smart match looks for a category whose name appears in the text.', 'toposeo-importer-for-substack' ); ?></p>

		<form method="post" action="options.php">
			<?php settings_fields( 'toposub_filing' ); ?>

			<div class="tsi-card tsi-card--clip">
				<div class="tsi-field">
					<label class="tsi-label" for="toposub_read_from"><?php esc_html_e( 'Read text from', 'toposeo-importer-for-substack' ); ?></label>
					<div class="tsi-control">
						<select class="tsi-select" id="toposub_read_from" name="toposub_filing[read_from]">
							<option value="subtitle" <?php selected( $f['read_from'], 'subtitle' ); ?>><?php esc_html_e( 'Subtitle (recommended)', 'toposeo-importer-for-substack' ); ?></option>
							<option value="title" <?php selected( $f['read_from'], 'title' ); ?>><?php esc_html_e( 'Title', 'toposeo-importer-for-substack' ); ?></option>
							<option value="both" <?php selected( $f['read_from'], 'both' ); ?>><?php esc_html_e( 'Both (subtitle, then title)', 'toposeo-importer-for-substack' ); ?></option>
						</select>
						<p class="tsi-hint"><?php esc_html_e( 'Substack subtitles are usually descriptive, while titles are often playful, so the subtitle is the safer signal.', 'toposeo-importer-for-substack' ); ?></p>
					</div>
				</div>
				<div class="tsi-field">
					<span class="tsi-label"><?php esc_html_e( 'Smart match', 'toposeo-importer-for-substack' ); ?></span>
					<div class="tsi-control tsi-control--wide">
						<label class="tsi-check"><input type="checkbox" id="toposub_smart" name="toposub_filing[smart_match]" value="1" <?php checked( (int) $f['smart_match'], 1 ); ?>>
							<span class="tsi-check-text"><span class="tsi-check-title"><?php esc_html_e( 'If the subtitle or title matches a category name, file it there', 'toposeo-importer-for-substack' ); ?></span></span>
						</label>
						<div id="toposub_smart_op" style="margin-left:28px<?php echo (int) $f['smart_match'] ? '' : ';opacity:.45'; ?>">
							<label class="tsi-hint" style="font-weight:600;display:block;margin-bottom:6px"><?php esc_html_e( 'Match type', 'toposeo-importer-for-substack' ); ?></label>
							<select class="tsi-select" name="toposub_filing[smart_match_op]" <?php disabled( (int) $f['smart_match'], 0 ); ?> style="max-width:320px">
								<option value="contains" <?php selected( $f['smart_match_op'], 'contains' ); ?>><?php esc_html_e( 'Contains the category name', 'toposeo-importer-for-substack' ); ?></option>
								<option value="exact" <?php selected( $f['smart_match_op'], 'exact' ); ?>><?php esc_html_e( 'Exactly equals the category name', 'toposeo-importer-for-substack' ); ?></option>
							</select>
						</div>
					</div>
				</div>
			</div>

			<div class="tsi-card tsi-card--clip">
				<div class="tsi-card-head">
					<h2 class="tsi-h2"><?php esc_html_e( 'Custom rules', 'toposeo-importer-for-substack' ); ?></h2>
					<p class="tsi-hint" style="margin:0"><?php esc_html_e( 'Checked in order, first match wins. A row left blank is ignored.', 'toposeo-importer-for-substack' ); ?></p>
				</div>
				<div class="tsi-rules" id="toposub-rules">
					<div class="tsi-rule tsi-rule--head"><span></span><span><?php esc_html_e( 'If the text…', 'toposeo-importer-for-substack' ); ?></span><span><?php esc_html_e( 'this text', 'toposeo-importer-for-substack' ); ?></span><span><?php esc_html_e( 'file into', 'toposeo-importer-for-substack' ); ?></span><span></span></div>
					<div id="toposub-rules-body">
						<?php
						$i = 0;
						foreach ( (array) $f['rules'] as $r ) {
							$op      = isset( $r['op'] ) ? $r['op'] : 'contains';
							$pattern = isset( $r['pattern'] ) ? $r['pattern'] : '';
							$target  = isset( $r['target_cat'] ) ? (int) $r['target_cat'] : 0;
							echo '<div class="tsi-rule">';
							echo '<span class="tsi-rule-num">' . esc_html( sprintf( '%02d', $i + 1 ) ) . '</span>';
							echo $op_sel( 'toposub_filing[rules][' . $i . '][op]', $op ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							echo '<input class="tsi-input tsi-input--sm" type="text" name="toposub_filing[rules][' . (int) $i . '][pattern]" value="' . esc_attr( $pattern ) . '" placeholder="' . esc_attr__( 'e.g. Reviews, or Part \d+', 'toposeo-importer-for-substack' ) . '">';
							echo $cat_sel( 'toposub_filing[rules][' . $i . '][target_cat]', $target, __( '— choose —', 'toposeo-importer-for-substack' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							echo '<button type="button" class="tsi-btn tsi-btn--icon" data-remove aria-label="' . esc_attr__( 'Remove rule', 'toposeo-importer-for-substack' ) . '">' . toposub_icon( 'trash', 18 ) . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							echo '</div>';
							$i++;
						}
						?>
					</div>
					<div style="padding:12px 24px"><button type="button" class="tsi-textbtn" id="toposub-add-rule">+ <?php esc_html_e( 'Add a rule', 'toposeo-importer-for-substack' ); ?></button></div>
				</div>
				<template id="toposub-rule-tpl"><div class="tsi-rule">
					<span class="tsi-rule-num">00</span>
					<?php echo $op_sel( 'toposub_filing[rules][__IDX__][op]', 'contains' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<input class="tsi-input tsi-input--sm" type="text" name="toposub_filing[rules][__IDX__][pattern]" value="" placeholder="<?php esc_attr_e( 'e.g. Reviews, or Part \d+', 'toposeo-importer-for-substack' ); ?>">
					<?php echo $cat_sel( 'toposub_filing[rules][__IDX__][target_cat]', 0, __( '— choose —', 'toposeo-importer-for-substack' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<button type="button" class="tsi-btn tsi-btn--icon" data-remove aria-label="<?php esc_attr_e( 'Remove rule', 'toposeo-importer-for-substack' ); ?>"><?php echo toposub_icon( 'trash', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
				</div></template>
			</div>

			<div class="tsi-card tsi-card--clip">
				<div class="tsi-card-body">
					<div class="tsi-eyebrow"><?php esc_html_e( 'When nothing matches', 'toposeo-importer-for-substack' ); ?></div>
					<div class="tsi-field" style="grid-template-columns:minmax(0,220px) minmax(0,1fr);padding:16px 0 0;border:0">
						<label class="tsi-label" for="toposub_fallback"><?php esc_html_e( 'Fallback category', 'toposeo-importer-for-substack' ); ?></label>
						<div class="tsi-control">
							<?php echo $cat_sel( 'toposub_filing[fallback_cat]', (int) $f['fallback_cat'], __( '— leave in the default category —', 'toposeo-importer-for-substack' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</div>
					</div>
				</div>
				<div class="tsi-card-body" style="border-top:1px solid var(--divider)">
					<div class="tsi-eyebrow" style="margin-bottom:12px"><?php esc_html_e( 'Guardrails', 'toposeo-importer-for-substack' ); ?></div>
					<div class="tsi-checks">
						<label class="tsi-check"><input type="checkbox" name="toposub_filing[only_uncategorized]" value="1" <?php checked( (int) $f['only_uncategorized'], 1 ); ?>>
							<span class="tsi-check-text"><span class="tsi-check-title"><?php esc_html_e( 'Protect manual filing', 'toposeo-importer-for-substack' ); ?></span><span class="tsi-check-desc"><?php esc_html_e( 'When re-filing in bulk, skip posts you have already filed into a category.', 'toposeo-importer-for-substack' ); ?></span></span>
						</label>
						<label class="tsi-check"><input type="checkbox" name="toposub_filing[create_if_missing]" value="1" <?php checked( (int) $f['create_if_missing'], 1 ); ?>>
							<span class="tsi-check-text"><span class="tsi-check-title"><?php esc_html_e( 'Create categories', 'toposeo-importer-for-substack' ); ?> <span class="tsi-tag"><?php esc_html_e( 'Off by default', 'toposeo-importer-for-substack' ); ?></span></span><span class="tsi-check-desc"><?php esc_html_e( 'If smart match finds no category, create one named after the matched text.', 'toposeo-importer-for-substack' ); ?></span></span>
						</label>
					</div>
				</div>
				<div class="tsi-card-foot">
					<button type="submit" class="tsi-btn tsi-btn--primary"><?php esc_html_e( 'Save filing rules', 'toposeo-importer-for-substack' ); ?></button>
				</div>
			</div>
		</form>

		<div class="tsi-card">
			<div class="tsi-action">
				<div>
					<h2 class="tsi-h2"><?php esc_html_e( 'Re-file existing posts', 'toposeo-importer-for-substack' ); ?></h2>
					<p><?php esc_html_e( 'Apply the rules above to posts already imported. Respects the Protect manual filing guardrail.', 'toposeo-importer-for-substack' ); ?></p>
				</div>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="toposub_refile">
					<?php wp_nonce_field( 'toposub_refile' ); ?>
					<button type="submit" class="tsi-btn tsi-btn--secondary"><?php echo toposub_icon( 'refresh', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php esc_html_e( 'Re-file now', 'toposeo-importer-for-substack' ); ?></button>
				</form>
			</div>
		</div>
		<?php
	}
}

/* ---------- Actions ---------- */

add_action(
	'admin_post_toposub_refile',
	function () {
		if ( ! current_user_can( toposub_cap() ) ) {
			wp_die( esc_html__( 'Not allowed.', 'toposeo-importer-for-substack' ) );
		}
		check_admin_referer( 'toposub_refile' );
		$count = toposub_refile_posts();
		wp_safe_redirect( admin_url( 'admin.php?page=toposeo-importer-for-substack&tab=filing&toposub_refiled=' . (int) $count ) );
		exit;
	}
);
