<?php
/**
 * License.
 *
 * Also the onboarding screen: someone who has just installed the plugin lands
 * here, and the first thing they should be able to do is start the Free plan
 * without making an account or entering a card.
 *
 * @var SMSEO_Plugin $plugin
 * @var array        $quota
 *
 * @package StudioMeta_SEO_Audit_Fix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- included from inside a method, so these are local variables, not globals.

$connected = SMSEO_License::is_connected();
$replaced  = (bool) get_option( 'smseo_site_replaced', 0 );
$key       = get_option( 'smseo_license_key', '' );

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only flag on Stripe's return address.
$back_from_checkout = isset( $_GET['checkout'] ) && 'done' === sanitize_key( wp_unslash( $_GET['checkout'] ) );
if ( $connected && ! empty( $quota['pending'] ) ) {
	// This tab decides between plans and billing, so it may wait for the
	// answer once. After a payment SMSEO_Admin::render() has already asked.
	$quota = $plugin->license->quota( false, true );
}
$lapsed    = in_array( $quota['error'] ?? '', array( 'expired', 'license_inactive' ), true );
$has_sub   = ! empty( $quota['has_subscription'] );
// Plans are offered to a Free or lapsed license; one granted by hand is offered nothing.
$offer     = $connected && ! $has_sub && ( $lapsed || 'seo_free' === SMSEO_License::plan() );
?>

<?php if ( ! $connected ) : ?>

	<section class="smseo-card smseo-card-onboard">
		<h2><?php esc_html_e( 'Start auditing this site', 'studiometa-seo-audit-fix' ); ?></h2>
		<p class="smseo-lede">
			<?php
			esc_html_e(
				'Free, no card. SEO Audit & Fix crawls your published pages, scores them across five areas, and writes the replacement titles, meta descriptions and paragraphs for the problems it finds — which you apply with one click and can undo just as easily.',
				'studiometa-seo-audit-fix'
			);
			?>
		</p>

		<ul class="smseo-onboard-points">
			<li><?php esc_html_e( 'Rewrites you can apply and roll back, not a checklist', 'studiometa-seo-audit-fix' ); ?></li>
			<li><?php esc_html_e( 'Tracks whether AI answer engines cite you, and who they cite instead', 'studiometa-seo-audit-fix' ); ?></li>
			<li><?php esc_html_e( 'Audits English, Québec French and Persian with rules written for each', 'studiometa-seo-audit-fix' ); ?></li>
		</ul>

		<p class="smseo-onboard-actions">
			<button type="button" class="smseo-btn smseo-btn-primary smseo-btn-lg" id="smseo-start-free">
				<?php esc_html_e( 'Start free', 'studiometa-seo-audit-fix' ); ?>
			</button>
		</p>

		<p class="smseo-muted smseo-small">
			<?php
			printf(
				/* translators: %s: the site URL that will be registered */
				esc_html__( 'This registers %s and the administrator email on this install. Nothing is published or changed until you click Apply on a suggestion.', 'studiometa-seo-audit-fix' ),
				esc_html( home_url() )
			);
			?>
		</p>

		<details class="smseo-details">
			<summary><?php esc_html_e( 'I already have a license key', 'studiometa-seo-audit-fix' ); ?></summary>
			<div class="smseo-field-row">
				<label for="smseo-license-key" class="screen-reader-text">
					<?php esc_html_e( 'License key', 'studiometa-seo-audit-fix' ); ?>
				</label>
				<input type="text" id="smseo-license-key" class="smseo-input"
					placeholder="SEO-XXXXXXXX-XXXXXXXX-XXXXXXXX"
					autocomplete="off" spellcheck="false" />
				<button type="button" class="smseo-btn" id="smseo-activate">
					<?php esc_html_e( 'Activate', 'studiometa-seo-audit-fix' ); ?>
				</button>
			</div>
		</details>

		<div id="smseo-license-message" class="smseo-message" role="status" aria-live="polite"></div>
	</section>

<?php else : ?>

	<?php if ( $replaced ) : ?>
		<div class="smseo-inline-note smseo-inline-warn">
			<?php
			esc_html_e(
				'This license is currently active on a different site. Reactivate it here to resume auditing — the other site will stop.',
				'studiometa-seo-audit-fix'
			);
			?>
			<button type="button" class="smseo-btn smseo-btn-sm" id="smseo-reactivate">
				<?php esc_html_e( 'Reactivate here', 'studiometa-seo-audit-fix' ); ?>
			</button>
		</div>
	<?php endif; ?>

	<?php if ( $back_from_checkout ) : ?>
		<?php if ( $has_sub ) : ?>
			<div class="smseo-inline-note smseo-inline-ok" role="status">
				<?php
				printf(
					/* translators: %s: plan name, e.g. Starter */
					esc_html__( 'Thank you. Your plan is now %s.', 'studiometa-seo-audit-fix' ),
					esc_html( smseo_plan_label( SMSEO_License::plan() ) )
				);
				?>
			</div>
		<?php else : ?>
			<div class="smseo-inline-note" role="status">
				<?php esc_html_e( 'Payment received. Your plan is being updated; reload this page in a minute.', 'studiometa-seo-audit-fix' ); ?>
			</div>
		<?php endif; ?>
	<?php elseif ( $lapsed ) : ?>
		<div class="smseo-inline-note smseo-inline-warn" role="alert">
			<?php
			if ( 'expired' === $quota['error'] ) {
				esc_html_e( 'Your license has expired, so audits and suggestions are paused. Choose a plan below to carry on: your audits, suggestions and settings are kept, and nothing on your site was changed.', 'studiometa-seo-audit-fix' );
			} else {
				esc_html_e( 'Your subscription is not active (a payment failed or it was cancelled), so audits and suggestions are paused. Choose a plan below, or open Manage billing to update your card.', 'studiometa-seo-audit-fix' );
			}
			?>
		</div>
	<?php endif; ?>

	<section class="smseo-card">
		<div class="smseo-card-head">
			<h2><?php esc_html_e( 'Your plan', 'studiometa-seo-audit-fix' ); ?></h2>
			<span class="smseo-badge <?php echo $lapsed ? 'smseo-badge-warn' : 'smseo-badge-ok'; ?>">
				<?php
				echo esc_html( smseo_plan_label( SMSEO_License::plan() ) );
				?>
			</span>
		</div>

		<dl class="smseo-facts">
			<dt><?php esc_html_e( 'License key', 'studiometa-seo-audit-fix' ); ?></dt>
			<dd>
				<code dir="ltr"><?php
				/*
				 * Masked. A license key is a credential, and this screen is
				 * the one people screenshot for support.
				 */
				echo esc_html( substr( $key, 0, 8 ) . str_repeat( '•', 12 ) . substr( $key, -4 ) );
				?></code>
			</dd>

			<?php if ( ! empty( $quota['expires_at'] ) ) : ?>
				<dt><?php esc_html_e( 'Renews', 'studiometa-seo-audit-fix' ); ?></dt>
				<dd><?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $quota['expires_at'] ) ) ); ?></dd>
			<?php endif; ?>

			<?php if ( ! empty( $quota['usage'] ) ) : ?>
				<?php foreach ( array( 'pages' => __( 'Pages audited', 'studiometa-seo-audit-fix' ), 'rewrites' => __( 'Rewrites used', 'studiometa-seo-audit-fix' ) ) as $k => $label ) : ?>
					<?php if ( empty( $quota['usage'][ $k ] ) ) { continue; } ?>
					<dt><?php echo esc_html( $label ); ?></dt>
					<dd>
						<?php
						echo esc_html(
							(int) $quota['usage'][ $k ]['used'] . ' / ' . (int) $quota['usage'][ $k ]['limit']
						);
						?>
					</dd>
				<?php endforeach; ?>

				<dt><?php esc_html_e( 'Period', 'studiometa-seo-audit-fix' ); ?></dt>
				<dd>
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: period start date, 2: period end date */
							__( '%1$s to %2$s', 'studiometa-seo-audit-fix' ),
							date_i18n( get_option( 'date_format' ), strtotime( $quota['usage']['period_start'] ) ),
							date_i18n( get_option( 'date_format' ), strtotime( $quota['usage']['period_end'] ) )
						)
					);
					?>
				</dd>
			<?php endif; ?>
		</dl>

		<p class="smseo-card-foot">
			<?php if ( $has_sub || 'license_inactive' === ( $quota['error'] ?? '' ) ) : ?>
				<button type="button" class="smseo-btn smseo-btn-primary" id="smseo-portal">
					<?php esc_html_e( 'Manage billing', 'studiometa-seo-audit-fix' ); ?>
				</button>
			<?php endif; ?>
			<button type="button" class="smseo-btn smseo-btn-ghost" id="smseo-deactivate">
				<?php esc_html_e( 'Disconnect this site', 'studiometa-seo-audit-fix' ); ?>
			</button>
		</p>
		<?php if ( $has_sub ) : ?>
			<p class="smseo-muted smseo-small">
				<?php esc_html_e( 'Change your plan, update your card, see invoices or cancel on Stripe\'s secure page.', 'studiometa-seo-audit-fix' ); ?>
			</p>
		<?php endif; ?>

		<div id="smseo-license-message" class="smseo-message" role="status" aria-live="polite"></div>
	</section>

	<?php if ( $offer ) : ?>
		<?php $plans = $plugin->license->plans(); ?>
		<section class="smseo-card smseo-mt" id="smseo-plans">
			<h2><?php esc_html_e( 'Choose a plan', 'studiometa-seo-audit-fix' ); ?></h2>
			<p class="smseo-muted">
				<?php esc_html_e( 'Paying upgrades the license this site already uses: there is no new key to enter, and your audits, suggestions and settings stay as they are.', 'studiometa-seo-audit-fix' ); ?>
			</p>

			<?php if ( ! $plans ) : ?>
				<p>
					<?php esc_html_e( 'The plans could not be loaded just now. Reload this page in a moment.', 'studiometa-seo-audit-fix' ); ?>
				</p>
			<?php else : ?>
				<div class="smseo-plan-grid">
					<?php foreach ( $plans as $p ) : ?>
						<div class="smseo-plan-card">
							<h3><?php echo esc_html( smseo_plan_label( $p['id'] ) ); ?></h3>
							<p class="smseo-plan-price">
								<?php
								printf(
									/* translators: %s: monthly price in US dollars, e.g. 12 */
									esc_html__( '$%s / month', 'studiometa-seo-audit-fix' ),
									esc_html( number_format_i18n( (float) $p['price_usd'] ) )
								);
								?>
							</p>
							<ul>
								<li>
									<?php
									echo esc_html(
										sprintf(
											/* translators: %d: number of sites */
											_n( '%d site', 'Up to %d sites', (int) $p['sites'], 'studiometa-seo-audit-fix' ),
											(int) $p['sites']
										)
									);
									?>
								</li>
								<li>
									<?php
									/* translators: %s: number of pages */
									echo esc_html( sprintf( __( '%s pages audited a month', 'studiometa-seo-audit-fix' ), number_format_i18n( (int) $p['pages'] ) ) );
									?>
								</li>
								<li>
									<?php
									/* translators: %s: number of rewrites */
									echo esc_html( sprintf( __( '%s AI rewrites a month', 'studiometa-seo-audit-fix' ), number_format_i18n( (int) $p['rewrites'] ) ) );
									?>
								</li>
								<li>
									<?php
									/* translators: %s: number of questions */
									echo esc_html( sprintf( __( '%s AI visibility questions', 'studiometa-seo-audit-fix' ), number_format_i18n( (int) $p['aeo_prompts'] ) ) );
									?>
								</li>
							</ul>
							<button type="button" class="smseo-btn smseo-btn-primary" data-smseo-checkout="<?php echo esc_attr( $p['id'] ); ?>">
								<?php
								/* translators: %s: plan name, e.g. Starter */
								echo esc_html( sprintf( __( 'Choose %s', 'studiometa-seo-audit-fix' ), smseo_plan_label( $p['id'] ) ) );
								?>
							</button>
						</div>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<p class="smseo-muted smseo-small">
				<?php esc_html_e( 'Payment is taken on Stripe\'s secure page, and you come back here when it is done.', 'studiometa-seo-audit-fix' ); ?>
			</p>
			<div id="smseo-billing-message" class="smseo-message" role="status" aria-live="polite"></div>
		</section>
	<?php endif; ?>

<?php endif; ?>
