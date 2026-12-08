<?php
/** Settings form presentation. Controller prepares $settings and $choices. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
?>
		<div class="wrap cbah-settings-wrap">
			<h1><?php echo esc_html( $this->get_settings_page_title() ); ?></h1>
			<p class="description">
				<?php echo esc_html__( 'Manage display preferences for the frontend and research administration. Shortcodes are listed under Research Hub → Shortcodes & Help; legacy instruments are handled under Data Migration.', 'spindle-market-research' ); ?>
			</p>

			<div class="notice notice-info inline cbah-settings-editor-notice">
				<p><strong><?php esc_html_e( 'Data editing mode', 'spindle-market-research' ); ?>:</strong>
				<?php echo cbah_acf_pro_ready()
					? esc_html__( 'ACF PRO enhanced editor is active. ACF PRO is supported but optional.', 'spindle-market-research' )
					: esc_html__( 'Native WordPress editor is active. ACF PRO is not required to add or edit reports.', 'spindle-market-research' ); ?>
				</p>
				<p><?php esc_html_e( 'Both editors use the existing WordPress post metadata. Deactivating ACF PRO does not delete stored fields. Back up your database before upgrading or running historical migration.', 'spindle-market-research' ); ?></p>
			</div>
			<div class="cbah-settings-card">
				<h2><?php esc_html_e( 'Research content overview', 'spindle-market-research' ); ?></h2>
				<p><?php esc_html_e( 'Existing records remain in WordPress regardless of which editor is enabled.', 'spindle-market-research' ); ?></p>
				<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Content type', 'spindle-market-research' ); ?></th><th><?php esc_html_e( 'Published', 'spindle-market-research' ); ?></th><th><?php esc_html_e( 'Drafts', 'spindle-market-research' ); ?></th></tr></thead><tbody>
				<?php foreach ( array( 'cbah_market_report', 'cbah_equity', 'cbah_sector', 'cbah_macro', 'cbah_corporate', 'cbah_dividend', 'cbah_fixed_income' ) as $cbah_content_type ) :
					$cbah_counts = wp_count_posts( $cbah_content_type );
					$cbah_object = get_post_type_object( $cbah_content_type );
				?>
				<tr><td><?php echo esc_html( $cbah_object && isset( $cbah_object->labels->name ) ? $cbah_object->labels->name : $cbah_content_type ); ?></td><td><?php echo esc_html( (string) ( isset( $cbah_counts->publish ) ? $cbah_counts->publish : 0 ) ); ?></td><td><?php echo esc_html( (string) ( isset( $cbah_counts->draft ) ? $cbah_counts->draft : 0 ) ); ?></td></tr>
				<?php endforeach; ?>
				</tbody></table>
			</div>
			<p><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=cbah-shortcodes' ) ); ?>"><?php esc_html_e( 'View Shortcodes & Help', 'spindle-market-research' ); ?></a> <a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=cbah-fi-migration' ) ); ?>"><?php esc_html_e( 'Historical Data Migration', 'spindle-market-research' ); ?></a></p>
			<form method="post" action="options.php">
				<?php settings_fields( 'cbah_settings_group' ); ?>

				<div class="cbah-settings-card">
					<h2><?php echo esc_html__( 'Typography', 'spindle-market-research' ); ?></h2>
					<p><?php echo esc_html__( 'Defaults: Josefin Sans for Body / Text and Poppins for Heading Font. Select a Google Fonts family from either dropdown; each selected family is applied consistently to the plugin frontend and, when its admin toggle is enabled, the plugin administration screens.', 'spindle-market-research' ); ?></p>

					<p class="description"><?php echo esc_html__( 'Josefin Sans and Poppins are bundled with the plugin and load from your own site. Choosing any other family loads it from Google Fonts, which means visitors\' browsers contact Google.', 'spindle-market-research' ); ?></p>

					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="cbah-body-font"><?php echo esc_html__( 'Body / Text Font', 'spindle-market-research' ); ?></label></th>
							<td>
								<select id="cbah-body-font" name="<?php echo esc_attr( CBAH_Settings::OPTION_KEY ); ?>[body_font]" class="regular-text cbah-google-font-select">
									<?php foreach ( $choices as $cbah_font ) : ?>
										<option value="<?php echo esc_attr( $cbah_font ); ?>" <?php selected( $settings['body_font'], $cbah_font ); ?>><?php echo esc_html( $cbah_font ) . ( in_array( $cbah_font, CBAH_Settings::get_bundled_fonts(), true ) ? ' ' . esc_html__( '(bundled)', 'spindle-market-research' ) : '' ); ?></option>
									<?php endforeach; ?>
								</select>
								<p class="description"><?php echo esc_html__( 'Used for dashboard text, ticker text, snapshot text, tables, controls and other body content.', 'spindle-market-research' ); ?></p>
								<label><input type="checkbox" name="<?php echo esc_attr( CBAH_Settings::OPTION_KEY ); ?>[body_font_admin]" value="1" <?php checked( ! empty( $settings['body_font_admin'] ) ); ?> /> <?php echo esc_html__( 'Use this selected font in the plugin admin area', 'spindle-market-research' ); ?></label>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="cbah-heading-font"><?php echo esc_html__( 'Heading Font', 'spindle-market-research' ); ?></label></th>
							<td>
								<select id="cbah-heading-font" name="<?php echo esc_attr( CBAH_Settings::OPTION_KEY ); ?>[heading_font]" class="regular-text cbah-google-font-select">
									<?php foreach ( $choices as $cbah_font ) : ?>
										<option value="<?php echo esc_attr( $cbah_font ); ?>" <?php selected( $settings['heading_font'], $cbah_font ); ?>><?php echo esc_html( $cbah_font ) . ( in_array( $cbah_font, CBAH_Settings::get_bundled_fonts(), true ) ? ' ' . esc_html__( '(bundled)', 'spindle-market-research' ) : '' ); ?></option>
									<?php endforeach; ?>
								</select>
								<p class="description"><?php echo esc_html__( 'Used for headings, card headers and other prominent labels.', 'spindle-market-research' ); ?></p>
								<label><input type="checkbox" name="<?php echo esc_attr( CBAH_Settings::OPTION_KEY ); ?>[heading_font_admin]" value="1" <?php checked( ! empty( $settings['heading_font_admin'] ) ); ?> /> <?php echo esc_html__( 'Use this selected font in the plugin admin area', 'spindle-market-research' ); ?></label>
							</td>
						</tr>
					</table>
				</div>

                <div class="cbah-settings-card">
                    <h2><?php esc_html_e( 'Appearance & button colours', 'spindle-market-research' ); ?></h2>
                    <p class="description"><?php esc_html_e( 'These colours are shared between the frontend research dashboard and the Research Hub admin interface. WordPress core controls outside the plugin are unaffected.', 'spindle-market-research' ); ?></p>
                    <table class="form-table" role="presentation">
                        <tr><th scope="row"><label for="cbah-primary-color"><?php esc_html_e( 'Primary / action buttons', 'spindle-market-research' ); ?></label></th><td><input id="cbah-primary-color" type="color" name="<?php echo esc_attr( CBAH_Settings::OPTION_KEY ); ?>[primary_color]" value="<?php echo esc_attr( $settings['primary_color'] ); ?>" /> <code><?php echo esc_html( $settings['primary_color'] ); ?></code><p class="description"><?php esc_html_e( 'Used for report actions, download buttons, and plugin admin primary actions.', 'spindle-market-research' ); ?></p></td></tr>
                        <tr><th scope="row"><label for="cbah-accent-color"><?php esc_html_e( 'Accent / active state', 'spindle-market-research' ); ?></label></th><td><input id="cbah-accent-color" type="color" name="<?php echo esc_attr( CBAH_Settings::OPTION_KEY ); ?>[accent_color]" value="<?php echo esc_attr( $settings['accent_color'] ); ?>" /> <code><?php echo esc_html( $settings['accent_color'] ); ?></code><p class="description"><?php esc_html_e( 'Used for active navigation and focus indicators.', 'spindle-market-research' ); ?></p></td></tr>
                        <tr>
                            <th scope="row"><label for="cbah-button-radius"><?php esc_html_e( 'Button corner radius', 'spindle-market-research' ); ?></label></th>
                            <td>
                                <input id="cbah-button-radius" type="number" class="small-text" min="0" max="24" step="1" name="<?php echo esc_attr( CBAH_Settings::OPTION_KEY ); ?>[button_radius]" value="<?php echo esc_attr( self::sanitize_button_radius( $settings['button_radius'] ) ); ?>" />
                                <span><?php esc_html_e( 'px', 'spindle-market-research' ); ?></span>
                                <p class="description"><?php esc_html_e( '0 = square buttons (default). Applies only to Research Hub buttons and controls, not card corners or WordPress menus.', 'spindle-market-research' ); ?></p>
                            </td>
                        </tr>
                    </table>
                </div>

				<div class="cbah-settings-card">
					<h2><?php echo esc_html__( 'Ticker Settings', 'spindle-market-research' ); ?></h2>
					<p><?php echo esc_html__( 'Configure the movement speed of the market ticker independently from typography settings.', 'spindle-market-research' ); ?></p>

					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="cbah-ticker-speed"><?php echo esc_html__( 'Ticker Speed', 'spindle-market-research' ); ?></label></th>
							<td>
								<input id="cbah-ticker-speed" name="<?php echo esc_attr( CBAH_Settings::OPTION_KEY ); ?>[ticker_speed]" type="number" class="small-text" min="10" max="200" step="1" value="<?php echo esc_attr( $settings['ticker_speed'] ); ?>" />
								<span><?php echo esc_html__( 'pixels per second', 'spindle-market-research' ); ?></span>
								<p class="description"><?php echo esc_html__( 'Controls the ticker movement independently of how many gainers or losers are entered. Higher values scroll faster. Recommended range: 30–120 px/s.', 'spindle-market-research' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php echo esc_html__( 'Admin dashboard ticker', 'spindle-market-research' ); ?></th>
							<td>
								<input type="hidden" name="<?php echo esc_attr( CBAH_Settings::OPTION_KEY ); ?>[admin_tradingview_ticker]" value="0" />
								<label><input type="checkbox" name="<?php echo esc_attr( CBAH_Settings::OPTION_KEY ); ?>[admin_tradingview_ticker]" value="1" <?php checked( ! empty( $settings['admin_tradingview_ticker'] ) ); ?> /> <?php echo esc_html__( 'Show the TradingView ticker on the Research Hub dashboard', 'spindle-market-research' ); ?></label>
								<p class="description"><?php echo esc_html__( 'When enabled, the WordPress admin loads a script from TradingView\'s servers, so TradingView receives the administrator\'s IP address and browser details. Turn this off to make no TradingView request in the admin. The public chart has its own setting below.', 'spindle-market-research' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php echo esc_html__( 'Public Market Data Search', 'spindle-market-research' ); ?></th>
							<td>
							<input type="hidden" name="<?php echo esc_attr( CBAH_Settings::OPTION_KEY ); ?>[public_tradingview]" value="0" />
								<label><input type="checkbox" name="<?php echo esc_attr( CBAH_Settings::OPTION_KEY ); ?>[public_tradingview]" value="1" <?php checked( ! empty( $settings['public_tradingview'] ) ); ?> /> <?php echo esc_html__( 'Show the Market Data Search tab with TradingView price charts on the public dashboard', 'spindle-market-research' ); ?></label>
								<p class="description"><?php echo esc_html__( 'When enabled, a visitor\'s browser loads TradingView\'s chart script only after the visitor opens the Market Data Search tab, so TradingView receives that visitor\'s IP address and browser details at that point. Turn this off to hide the tab and make no TradingView request on the public site.', 'spindle-market-research' ); ?></p>
							</td>
						</tr>
					</table>
				</div>

				<div class="cbah-settings-card cbah-pagination-card">
					<h2><?php esc_html_e( 'List Pagination', 'spindle-market-research' ); ?></h2>
					<p><?php esc_html_e( 'Number of records per page (5–100) for each public research tab.', 'spindle-market-research' ); ?></p>
					<table class="form-table" role="presentation">
					<?php foreach ( array( 'reports' => __( 'Equity research', 'spindle-market-research' ), 'sector' => __( 'Sector reports', 'spindle-market-research' ), 'macro' => __( 'Economic & macro', 'spindle-market-research' ), 'fixed' => __( 'Fixed income', 'spindle-market-research' ), 'corporate' => __( 'Corporate results', 'spindle-market-research' ), 'dividend' => __( 'Dividend tracker', 'spindle-market-research' ), 'pricelists' => __( 'Price lists', 'spindle-market-research' ), 'summaries' => __( 'Market summaries', 'spindle-market-research' ) ) as $cbah_tab => $cbah_tab_label ) : $cbah_count = isset( $settings['list_page_sizes'][ $cbah_tab ] ) ? $settings['list_page_sizes'][ $cbah_tab ] : 15; ?>
						<tr><th scope="row"><label for="cbah-pages-<?php echo esc_attr( $cbah_tab ); ?>"><?php echo esc_html( $cbah_tab_label ); ?></label></th>
						<td><input id="cbah-pages-<?php echo esc_attr( $cbah_tab ); ?>" type="number" min="5" max="100" step="1" class="small-text" name="<?php echo esc_attr( CBAH_Settings::OPTION_KEY ); ?>[list_page_sizes][<?php echo esc_attr( $cbah_tab ); ?>]" value="<?php echo esc_attr( $cbah_count ); ?>" /></td></tr>
					<?php endforeach; ?>
					</table>
				</div>

				<?php submit_button(); ?>
			</form>
		</div>
