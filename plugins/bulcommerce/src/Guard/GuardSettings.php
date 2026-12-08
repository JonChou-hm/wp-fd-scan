<?php
/**
 * The Guard settings screen, shown in the plugin's Add-ons tab.
 *
 * Saves through the WordPress Settings API into the single `bulcom_guard`
 * option (see Guard::sanitize). The licence key is a password field that keeps
 * its stored value when left empty. Every buyer-facing text is editable, with a
 * sensible default when left empty. Styled with the plugin's admin cards and
 * toggles for a consistent look.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Guard;

final class GuardSettings {

	public static function render(): void {
		$s    = Guard::settings();
		$name = static fn( string $key ): string => Guard::OPTION . '[' . $key . ']';

		$toggle = static function ( string $key, string $label, string $help = '' ) use ( $name, $s ): void {
			printf(
				'<label class="bulcom-inline-toggle"><span><strong style="display:block;font-size:13px">%1$s</strong>%2$s</span><input type="checkbox" class="bulcom-switch" name="%3$s" value="yes" %4$s></label>',
				esc_html( $label ),
				'' !== $help ? '<span class="bulcom-muted" style="display:block">' . esc_html( $help ) . '</span>' : '',
				esc_attr( $name( $key ) ),
				checked( 'yes', $s[ $key ], false )
			);
		};
		$textarea = static function ( string $key, string $label, string $help ) use ( $name, $s ): void {
			printf(
				'<div style="margin:14px 0 4px"><label style="display:block;font-weight:600;font-size:13px;margin-bottom:5px">%1$s</label><textarea class="large-text" rows="2" maxlength="300" style="height:62px" name="%2$s">%3$s</textarea><span class="bulcom-muted" style="display:block;margin-top:4px">%4$s</span></div>',
				esc_html( $label ),
				esc_attr( $name( $key ) ),
				esc_textarea( $s[ $key ] ),
				esc_html( $help )
			);
		};
		?>
		<div class="bulcom-intro" style="align-items:center;margin-bottom:6px">
			<div>
				<h2 style="font-size:17px;display:flex;align-items:center;gap:9px;margin:0"><?php esc_html_e( 'BulCommerce Guard', 'bulcommerce' ); ?> <span class="bulcom-badge bulcom-badge--amber"><?php esc_html_e( 'Beta', 'bulcommerce' ); ?></span></h2>
				<p class="bulcom-muted" style="margin-top:10px;line-height:1.6"><?php esc_html_e( 'Flags risky cash-on-delivery customers using BulCommerce\'s shared risk network plus nepostop.com coverage through our key - no key of your own to enter, free with your licence. At the checkout the buyer\'s phone is checked against the shared history of refused and returned cash-on-delivery parcels, so you catch problem orders before you ship and cut return losses. Only the phone is sent, hashed on the server, and a check that cannot be made never blocks the order. Mention the check in your privacy policy.', 'bulcommerce' ); ?></p>
			</div>
		</div>

		<div class="bulcom-info bulcom-info--warn" style="margin:0 0 16px;display:flex;gap:14px;align-items:flex-start;flex-wrap:wrap">
			<div style="flex:1 1 320px">
				<strong><?php esc_html_e( 'Test numbers - check the blocking yourself', 'bulcommerce' ); ?></strong>
				<p style="margin:6px 0 0"><?php esc_html_e( 'Place a test order with one of these phones and cash on delivery selected. BulCommerce Guard always treats them as risky, so cash on delivery drops and your message or pop-up appears - exactly what a really flagged customer sees. The numbers are demo only; no real customer is affected.', 'bulcommerce' ); ?></p>
			</div>
			<div style="display:flex;gap:10px;flex-wrap:wrap">
				<?php foreach ( Guard::TEST_PHONES as $phone ) : ?>
					<code style="white-space:nowrap;padding:8px 14px;border:1px solid #e3e6ec;border-radius:9px;background:#fff;font-size:14.5px;letter-spacing:1px;font-weight:600"><?php echo esc_html( wp_sprintf( '%s %s %s', substr( $phone, 0, 4 ), substr( $phone, 4, 3 ), substr( $phone, 7 ) ) ); ?></code>
				<?php endforeach; ?>
			</div>
		</div>

		<?php
		// The free edition needs a connected free account for the network key. The Add-ons list gates
		// this behind a padlock first; if this screen is reached without one, connect here (its form is
		// standalone, so it must sit outside the settings form below).
		if ( ! \BulCommerce\Edition::is_pro() && '' === Guard::license_key() ) {
			\BulCommerce\Account\FreeLicense::render_connect( __( 'BulCommerce Guard uses the shared risk network, so connect your free BulCommerce account first.', 'bulcommerce' ) );
			return;
		}
		?>

		<form method="post" action="options.php">
			<?php settings_fields( 'bulcom_guard_group' ); ?>

			<section class="bulcom-card" style="margin-bottom:16px">
				<?php $toggle( 'enabled', __( 'Enable', 'bulcommerce' ), __( 'Check cash-on-delivery orders against the network.', 'bulcommerce' ) ); ?>
				<?php $pro_licensed = \BulCommerce\Edition::is_pro() && '' !== (string) apply_filters( 'bulcommerce_guard_network_key', '' ) && ! \BulCommerce\Account\FreeLicense::active(); ?>
					<?php if ( \BulCommerce\Account\FreeLicense::active() && ! \BulCommerce\Edition::is_pro() ) : ?>
						<p class="bulcom-muted" style="margin-top:2px"><?php echo esc_html( sprintf( /* translators: %s: the last characters of the key */ __( 'Guard uses your free BulCommerce account (%s) - no separate key needed.', 'bulcommerce' ), \BulCommerce\Account\FreeLicense::key_hint() ) ); ?></p>
					<?php elseif ( $pro_licensed ) : ?>
						<p class="bulcom-muted" style="margin-top:2px"><?php echo wp_kses_post( sprintf( /* translators: %s: link to the Licence page */ __( 'Guard uses your BulCommerce Pro licence - no separate key needed. Manage it on the %s page.', 'bulcommerce' ), '<a href="' . esc_url( admin_url( 'admin.php?page=bulcom-license' ) ) . '">' . esc_html__( 'Licence', 'bulcommerce' ) . '</a>' ) ); ?></p>
					<?php else : ?>
					<div style="margin-top:12px;max-width:520px">
					<label for="bulcom-guard-license" style="display:block;font-weight:600;font-size:13px;margin-bottom:5px"><?php esc_html_e( 'Licence key', 'bulcommerce' ); ?></label>
					<span style="position:relative;display:inline-block">
						<input id="bulcom-guard-license" class="regular-text" type="password" autocomplete="off" spellcheck="false" style="padding-right:38px" name="<?php echo esc_attr( $name( 'license_key' ) ); ?>" value="<?php echo esc_attr( $s['license_key'] ); ?>">
						<button type="button" class="bulcom-eye" aria-label="<?php esc_attr_e( 'Show the licence key', 'bulcommerce' ); ?>" aria-pressed="false" onclick="var i=document.getElementById(&quot;bulcom-guard-license&quot;),p=i.type===&quot;password&quot;;i.type=p?&quot;text&quot;:&quot;password&quot;;this.setAttribute(&quot;aria-pressed&quot;,p?&quot;true&quot;:&quot;false&quot;);this.children[0].style.display=p?&quot;none&quot;:&quot;&quot;;this.children[1].style.display=p?&quot;&quot;:&quot;none&quot;;" style="position:absolute;top:4px;right:6px;display:inline-flex;align-items:center;justify-content:center;width:28px;height:28px;padding:0;border:0;background:none;cursor:pointer;color:#646970">
							<span style="display:inline-flex"><?php echo \BulCommerce\Admin\Icon::svg( 'eye', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
							<span style="display:none"><?php echo \BulCommerce\Admin\Icon::svg( 'eye-off', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
						</button>
					</span>
					<span class="bulcom-muted" style="display:block;margin-top:4px"><?php esc_html_e( 'Your BulCommerce licence key, for the shared network.', 'bulcommerce' ); ?></span>
					<div style="margin-top:10px;display:flex;align-items:center;gap:12px;flex-wrap:wrap">
						<button type="button" id="bulcom-guard-test" class="bulcom-btn bulcom-btn--ghost bulcom-btn--small"><?php esc_html_e( 'Test the key', 'bulcommerce' ); ?></button>
						<span id="bulcom-guard-test-result" role="status" aria-live="polite" style="display:none;align-items:center;gap:7px;font-size:13px;font-weight:600"><span class="dot" style="width:9px;height:9px;border-radius:50%;flex:0 0 auto"></span><span class="txt"></span></span>
					</div>
						<?php
						$verify_nonce = wp_create_nonce( 'bulcom_guard_verify' );
						$unreachable  = __( 'The network could not be reached - try again in a moment.', 'bulcommerce' );
						$verify_js    = '(function(){var b=document.getElementById("bulcom-guard-test"),r=document.getElementById("bulcom-guard-test-result"),d=r.querySelector(".dot"),t=r.querySelector(".txt");if(!b)return;'
						. 'var C={ok:"#1e8e3e",invalid:"#d63638",unreachable:"#d9910d",busy:"#646970"},T={ok:"#1e6b34",invalid:"#8a2424",unreachable:"#7a4a08",busy:"#646970"};'
						. 'function show(s,msg){r.style.display="inline-flex";d.style.background=C[s]||C.busy;t.textContent=msg;t.style.color=T[s]||T.busy;}'
						. 'b.addEventListener("click",function(){var k=(document.getElementById("bulcom-guard-license")||{}).value||"";b.disabled=true;show("busy",' . wp_json_encode( __( 'Checking…', 'bulcommerce' ) ) . ');'
						. 'var body="action=bulcom_guard_verify&_ajax_nonce=' . rawurlencode( $verify_nonce ) . '&key="+encodeURIComponent(k);'
						. 'fetch(ajaxurl,{method:"POST",credentials:"same-origin",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:body}).then(function(x){return x.json();}).then(function(j){b.disabled=false;if(j&&j.success&&j.data){show(j.data.status,j.data.message);}else{show("unreachable",' . wp_json_encode( $unreachable ) . ');}}).catch(function(){b.disabled=false;show("unreachable",' . wp_json_encode( $unreachable ) . ');});});})();';
						echo '<script>' . $verify_js . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from wp_json_encode-escaped strings and a static handler.
						?>
				</div>
				<?php endif; ?>
			</section>

			<div class="bulcom-divider-title"><h3><?php esc_html_e( 'BulCommerce network', 'bulcommerce' ); ?></h3></div>
			<section class="bulcom-card" style="margin-bottom:16px">
				<label for="bulcom-guard-threshold" style="display:block;font-weight:600;font-size:13px;margin-bottom:5px"><?php esc_html_e( 'Warning threshold', 'bulcommerce' ); ?></label>
				<input id="bulcom-guard-threshold" type="number" min="0" max="100" class="small-text" name="<?php echo esc_attr( $name( 'threshold' ) ); ?>" value="<?php echo esc_attr( $s['threshold'] ); ?>"> %
				<span class="bulcom-muted" style="display:block;margin-top:4px"><?php esc_html_e( 'What share of not-collected parcels triggers a warning or stops cash on delivery for the customer. A phone in two or more shops also counts as risky.', 'bulcommerce' ); ?></span>
			</section>

			<div class="bulcom-divider-title"><h3><?php esc_html_e( 'Customer risk reports', 'bulcommerce' ); ?></h3></div>
			<section class="bulcom-card">
				<div class="bulcom-grid bulcom-grid--2" style="gap:12px 32px">
					<?php $toggle( 'insight', __( 'Customer status in the orders list', 'bulcommerce' ), __( 'In the "Delivery" column show the customer\'s status: how many orders they have in your shop, how many parcels they did not collect, the shared-network warning, and your note about them.', 'bulcommerce' ) ); ?>
					<?php $toggle( 'report_allow_cod', __( 'Let customers you reported keep cash on delivery', 'bulcommerce' ), __( 'By default a customer you reported as a problem loses cash on delivery when they order again (they can prepay). Turn this on to leave them cash on delivery - you still see the warning on the order.', 'bulcommerce' ) ); ?>
				</div>

				<hr style="border:0;border-top:1px solid var(--bulcom-field,#e3e6ec);margin:18px 0">

				<div class="bulcom-grid bulcom-grid--2" style="gap:0 32px">
					<div>
						<?php $toggle( 'block', __( 'Block cash on delivery', 'bulcommerce' ), __( 'Stop cash on delivery at the checkout for a risky customer (the buyer can pay another way).', 'bulcommerce' ) ); ?>
						<?php $toggle( 'remove_cod', __( 'Hide cash on delivery instead', 'bulcommerce' ), __( 'Take the cash-on-delivery option off the checkout for a risky customer, so it is simply not offered rather than showing an error when they try to place the order.', 'bulcommerce' ) ); ?>
						<?php $textarea( 'block_message', __( 'Message when cash on delivery is stopped', 'bulcommerce' ), __( 'Shown to a flagged customer at the checkout when cash on delivery is stopped, so they know why. Empty = the plugin\'s default message.', 'bulcommerce' ) ); ?>
					</div>
					<div>
						<?php $toggle( 'popup', __( 'Pop-up for a risky customer', 'bulcommerce' ), __( 'Also show a pop-up at the checkout the moment a flagged customer is caught, so it is not missed.', 'bulcommerce' ) ); ?>
						<?php $textarea( 'popup_text', __( 'Pop-up text', 'bulcommerce' ), __( 'The text inside the pop-up. Empty = the "Message when cash on delivery is stopped" above.', 'bulcommerce' ) ); ?>
					</div>
				</div>

				<hr style="border:0;border-top:1px solid var(--bulcom-field,#e3e6ec);margin:18px 0">

				<?php $toggle( 'report', __( 'Auto-report shipments', 'bulcommerce' ), __( 'Send the outcome of cash-on-delivery shipments (delivered / returned) to the network, so it adds to the shared history.', 'bulcommerce' ) ); ?>
			</section>

			<?php submit_button(); ?>
		</form>
		<?php
	}
}
