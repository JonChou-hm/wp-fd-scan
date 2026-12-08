<?php
/**
 * GDPR / privacy: policy suggestions, Settings disclosure, personal-data tools.
 *
 * @package BoorsucSEO
 */

namespace BoorsucSEO;

defined( 'ABSPATH' ) || exit;

final class Privacy {

	public static function boot(): void {
		add_action( 'admin_init', array( self::class, 'register_privacy_policy_content' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( self::class, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( self::class, 'register_eraser' ) );
	}

	public static function register_privacy_policy_content(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		wp_add_privacy_policy_content(
			__( 'Boorsuc SEO', 'boorsuc-seo' ),
			wp_kses_post( self::policy_html() )
		);
	}

	public static function policy_html(): string {
		$days = self::pro_history_retention_days();

		$parts = array(
			'<p><strong>' . esc_html__( 'What this plugin does', 'boorsuc-seo' ) . '</strong></p>',
			'<p>' . esc_html__( 'Boorsuc SEO audits your published content for SEO health (titles, meta, headings, thin/stale content, links) and can optionally output meta description / JSON-LD. It is primarily an admin tool. Front-end output is standard SEO markup for search engines, not visitor tracking.', 'boorsuc-seo' ) . '</p>',
			'<p><strong>' . esc_html__( 'Data stored on your site', 'boorsuc-seo' ) . '</strong></p>',
			'<ul>',
			'<li>' . esc_html__( 'Audit results and issue status in WordPress options. Multi-run history is stored by the optional Pro add-on.', 'boorsuc-seo' ) . '</li>',
			'<li>' . esc_html__( 'Settings including optional OpenRouter API key. Pro alert email (site owner contact) is stored by the Pro add-on when used.', 'boorsuc-seo' ) . '</li>',
			'</ul>',
			'<p><strong>' . esc_html__( 'Retention', 'boorsuc-seo' ) . '</strong></p>',
			'<p>' . esc_html(
				sprintf(
					/* translators: %d: days */
					__( 'The free plugin keeps the latest audit summary. Pro multi-run history retention is configurable (about %d days when set).', 'boorsuc-seo' ),
					max( 0, $days )
				)
			) . '</p>',
			'<p><strong>' . esc_html__( 'Optional AI', 'boorsuc-seo' ) . '</strong></p>',
			'<p>' . esc_html__( 'If AI suggestions are enabled, selected page titles/content snippets and issue codes may be sent to the Boorsuc AI proxy and/or OpenRouter to draft improvements.', 'boorsuc-seo' ) . '</p>',
			'<p><strong>' . esc_html__( 'Pro add-on, license &amp; alerts', 'boorsuc-seo' ) . '</strong></p>',
			'<p>' . esc_html__( 'Optional Boorsuc SEO Pro (separate plugin) may send a license key and site URL to the Boorsuc license server. Scheduled audits may email the configured alert address (defaults to the site admin email).', 'boorsuc-seo' ) . '</p>',
			'<p><strong>' . esc_html__( 'Personal data tools', 'boorsuc-seo' ) . '</strong></p>',
			'<p>' . esc_html__( 'Stored license customer email and Pro alert email are included in Tools → Export/Erase Personal Data when the requested address matches.', 'boorsuc-seo' ) . '</p>',
			'<p><em>' . wp_kses_post(
				sprintf(
					/* translators: %s: disclaimer URL */
					__( 'This suggested text is product documentation, not legal advice. AI suggestions are advisory — see <a href="%s" target="_blank" rel="noopener noreferrer">Disclaimer &amp; limitations</a>.', 'boorsuc-seo' ),
					esc_url( self::disclaimer_url() )
				)
			) . '</em></p>',
		);

		return implode( "\n", $parts );
	}

	/**
	 * @param array<string, callable> $exporters Exporters.
	 * @return array<string, callable>
	 */
	public static function register_exporter( array $exporters ): array {
		$exporters['boorsuc-seo'] = array(
			'exporter_friendly_name' => __( 'Boorsuc SEO', 'boorsuc-seo' ),
			'callback'               => array( self::class, 'export_personal_data' ),
		);

		return $exporters;
	}

	/**
	 * @param array<string, callable> $erasers Erasers.
	 * @return array<string, callable>
	 */
	public static function register_eraser( array $erasers ): array {
		$erasers['boorsuc-seo'] = array(
			'eraser_friendly_name' => __( 'Boorsuc SEO', 'boorsuc-seo' ),
			'callback'             => array( self::class, 'erase_personal_data' ),
		);

		return $erasers;
	}

	/**
	 * @return array{data: list<array<string, mixed>>, done: bool}
	 */
	public static function export_personal_data( string $email_address, int $page = 1 ): array {
		unset( $page );
		$email   = strtolower( trim( $email_address ) );
		$data    = array();
		$license = get_option( 'boorsuc_seo_license', array() );
		if ( ! is_array( $license ) ) {
			$license = array();
		}
		$stored      = strtolower( trim( (string) ( $license['customer_email'] ?? '' ) ) );
		$alert_email = self::pro_alert_email();
		$alert       = strtolower( trim( $alert_email ) );

		$fields = array();
		if ( '' !== $stored && $email === $stored ) {
			$fields[] = array(
				'name'  => __( 'License customer email', 'boorsuc-seo' ),
				'value' => (string) $license['customer_email'],
			);
			$fields[] = array(
				'name'  => __( 'License status', 'boorsuc-seo' ),
				'value' => (string) ( $license['status'] ?? '' ),
			);
		}
		if ( '' !== $alert && $email === $alert ) {
			$fields[] = array(
				'name'  => __( 'Pro alert email', 'boorsuc-seo' ),
				'value' => $alert_email,
			);
		}

		if ( $fields ) {
			$data[] = array(
				'group_id'    => 'boorsuc-seo-contact',
				'group_label' => __( 'Boorsuc SEO', 'boorsuc-seo' ),
				'item_id'     => 'boorsuc-seo-contact-1',
				'data'        => $fields,
			);
		}

		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * @return array{items_removed: bool, items_retained: bool, messages: list<string>, done: bool}
	 */
	public static function erase_personal_data( string $email_address, int $page = 1 ): array {
		unset( $page );
		$email    = strtolower( trim( $email_address ) );
		$messages = array();
		$removed  = false;
		$retained = false;

		$license = get_option( 'boorsuc_seo_license', array() );
		if ( ! is_array( $license ) ) {
			$license = array();
		}
		$stored = strtolower( trim( (string) ( $license['customer_email'] ?? '' ) ) );
		if ( '' !== $stored && $email === $stored ) {
			$license['customer_email'] = '';
			update_option( 'boorsuc_seo_license', $license, false );
			$removed    = true;
			$retained   = true;
			$messages[] = __( 'Boorsuc SEO: cleared stored license customer email.', 'boorsuc-seo' );
		}

		$alert = strtolower( trim( self::pro_alert_email() ) );
		if ( '' !== $alert && $email === $alert ) {
			$pro = get_option( 'boorsuc_seo_pro_settings', array() );
			if ( ! is_array( $pro ) ) {
				$pro = array();
			}
			$pro['alert_email'] = '';
			update_option( 'boorsuc_seo_pro_settings', $pro, false );

			// Also clear leftover legacy free-option key if present.
			$free = get_option( Settings::OPTION_KEY, array() );
			if ( is_array( $free ) && array_key_exists( 'alert_email', $free ) ) {
				$free['alert_email'] = '';
				update_option( Settings::OPTION_KEY, $free, false );
			}

			$removed    = true;
			$messages[] = __( 'Boorsuc SEO: cleared Pro alert email setting.', 'boorsuc-seo' );
		}

		$messages[] = __( 'Boorsuc SEO: audit history is site content metadata and was not erased via this tool.', 'boorsuc-seo' );

		return array(
			'items_removed'  => $removed,
			'items_retained' => $retained || true,
			'messages'       => $messages,
			'done'           => true,
		);
	}

	/**
	 * Alert email from Pro settings (with legacy free-option fallback).
	 */
	private static function pro_alert_email(): string {
		$pro = get_option( 'boorsuc_seo_pro_settings', array() );
		if ( is_array( $pro ) && array_key_exists( 'alert_email', $pro ) ) {
			return sanitize_email( (string) $pro['alert_email'] );
		}

		$legacy = get_option( Settings::OPTION_KEY, array() );
		if ( is_array( $legacy ) ) {
			return sanitize_email( (string) ( $legacy['alert_email'] ?? '' ) );
		}

		return '';
	}

	/**
	 * History retention days from Pro settings (with legacy fallback).
	 */
	private static function pro_history_retention_days(): int {
		$pro = get_option( 'boorsuc_seo_pro_settings', array() );
		if ( is_array( $pro ) && array_key_exists( 'history_retention_days', $pro ) ) {
			return max( 0, min( 3650, (int) $pro['history_retention_days'] ) );
		}

		$legacy = get_option( Settings::OPTION_KEY, array() );
		if ( is_array( $legacy ) && array_key_exists( 'history_retention_days', $legacy ) ) {
			return max( 0, min( 3650, (int) $legacy['history_retention_days'] ) );
		}

		return 365;
	}

	public static function render_settings_panel(): void {
		$days    = self::pro_history_retention_days();
		$privacy = admin_url( 'options-privacy.php' );
		?>
		<div class="boorsuc-seo-privacy-panel" id="boorsuc-seo-privacy">
			<div class="boorsuc-seo-privacy-panel__header">
				<h2><?php esc_html_e( 'Data &amp; privacy', 'boorsuc-seo' ); ?></h2>
			</div>
			<p class="boorsuc-seo-privacy-panel__lead">
				<?php esc_html_e( 'Boorsuc SEO audits your content for site owners. It does not track visitors. Disclose AI, license, and alert email processing if you use those features.', 'boorsuc-seo' ); ?>
			</p>
			<table class="widefat striped boorsuc-seo-privacy-panel__table">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Category', 'boorsuc-seo' ); ?></th>
						<th scope="col"><?php esc_html_e( 'What happens', 'boorsuc-seo' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<tr>
						<td><?php esc_html_e( 'Visitor tracking', 'boorsuc-seo' ); ?></td>
						<td><?php esc_html_e( 'None. Optional front-end meta/JSON-LD is SEO markup only.', 'boorsuc-seo' ); ?></td>
					</tr>
					<tr>
						<td><?php esc_html_e( 'Stored on this site', 'boorsuc-seo' ); ?></td>
						<td><?php esc_html_e( 'Audit results, issue status, history, settings, and API keys.', 'boorsuc-seo' ); ?></td>
					</tr>
					<tr>
						<td><?php esc_html_e( 'Retention', 'boorsuc-seo' ); ?></td>
						<td>
							<?php
							printf(
								/* translators: %d: days */
								esc_html__( 'History retention about %d days when configured (Pro).', 'boorsuc-seo' ),
								esc_html( (string) max( 0, $days ) )
							);
							?>
						</td>
					</tr>
					<tr>
						<td><?php esc_html_e( 'AI (optional)', 'boorsuc-seo' ); ?></td>
						<td><?php esc_html_e( 'Titles / content snippets + issue codes → Boorsuc AI proxy / OpenRouter.', 'boorsuc-seo' ); ?></td>
					</tr>
					<tr>
						<td><?php esc_html_e( 'Pro license &amp; alerts', 'boorsuc-seo' ); ?></td>
						<td><?php esc_html_e( 'License key + site URL → license server. Alert emails go to the address you configure.', 'boorsuc-seo' ); ?></td>
					</tr>
					<tr>
						<td><?php esc_html_e( 'WordPress Privacy', 'boorsuc-seo' ); ?></td>
						<td>
							<?php
							printf(
								/* translators: %s: URL to Settings → Privacy */
								wp_kses_post( __( 'Suggested policy text is under <a href="%s">Settings → Privacy</a>. Matching license/alert emails are exportable/erasable.', 'boorsuc-seo' ) ),
								esc_url( $privacy )
							);
							?>
						</td>
					</tr>
				</tbody>
			</table>
			<?php self::render_disclaimer_note(); ?>
		</div>
		<?php
	}

	/**
	 * Public Disclaimer & limitations page on boorsuc.com.
	 */
	public static function disclaimer_url(): string {
		/**
		 * Override the Disclaimer & limitations URL.
		 *
		 * @param string $url Default production URL.
		 */
		return (string) apply_filters( 'boorsuc_seo_disclaimer_url', 'https://boorsuc.com/disclaimer-limitations/' );
	}

	/**
	 * Short advisory note with link to the public disclaimer.
	 */
	public static function render_disclaimer_note(): void {
		$url = self::disclaimer_url();
		if ( '' === $url ) {
			return;
		}
		?>
		<p class="description">
			<?php
			printf(
				/* translators: %s: disclaimer URL */
				wp_kses_post( __( 'AI suggestions and scores are advisory and can change between analyses. Apply / Resolve with AI is not a guaranteed perfect fix. See our <a href="%s" target="_blank" rel="noopener noreferrer">Disclaimer &amp; limitations</a>. Product documentation — not legal advice.', 'boorsuc-seo' ) ),
				esc_url( $url )
			);
			?>
		</p>
		<?php
	}
}
