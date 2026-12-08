<?php
/**
 * Front-end generator (shortcode + block).
 *
 * @package DisputeCraft
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the dispute letter generator.
 */
class DisputeCraft_Frontend {

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Register assets, shortcode and block.
	 */
	public static function register() {
		wp_register_style( 'disputecraft', DISPUTECRAFT_URL . 'assets/css/disputecraft.css', array(), DISPUTECRAFT_VERSION );
		wp_register_script(
			'disputecraft',
			DISPUTECRAFT_URL . 'assets/js/disputecraft.js',
			array(),
			DISPUTECRAFT_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		add_shortcode( 'disputecraft', array( __CLASS__, 'shortcode' ) );
		register_block_type(
			DISPUTECRAFT_DIR . 'blocks/generator',
			array( 'render_callback' => array( __CLASS__, 'render_block' ) )
		);
	}

	/**
	 * Block render callback.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function render_block( $attributes ) {
		$lang = isset( $attributes['lang'] ) ? $attributes['lang'] : '';
		return self::shortcode( array( 'lang' => $lang ) );
	}

	/**
	 * Shortcode output.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$o    = DisputeCraft_Settings::get();
		$atts = shortcode_atts( array( 'lang' => '' ), $atts, 'disputecraft' );
		$lang = in_array( $atts['lang'], array( 'en', 'es' ), true ) ? $atts['lang'] : $o['default_lang'];

		wp_enqueue_style( 'disputecraft' );
		wp_add_inline_style( 'disputecraft', '.dc-wrap{--dc-accent:' . sanitize_hex_color( $o['accent'] ) . ';}' );
		wp_enqueue_script( 'disputecraft' );

		$config = array(
			'bureaus' => array(
				'equifax'    => array(
					'name'    => 'Equifax',
					'address' => $o['equifax'],
				),
				'experian'   => array(
					'name'    => 'Experian',
					'address' => $o['experian'],
				),
				'transunion' => array(
					'name'    => 'TransUnion',
					'address' => $o['transunion'],
				),
			),
		);

		$id = wp_unique_id( 'dc-' );

		ob_start();
		?>
		<div class="dc-wrap" id="<?php echo esc_attr( $id ); ?>" data-lang="<?php echo esc_attr( $lang ); ?>" data-config="<?php echo esc_attr( wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) ); ?>">
			<div class="dc-hero">
				<div class="dc-langs" role="group" aria-label="<?php esc_attr_e( 'Letter language', 'disputecraft' ); ?>">
					<button type="button" class="dc-lang" data-set-lang="en">English</button>
					<button type="button" class="dc-lang" data-set-lang="es">Español</button>
				</div>
				<p class="dc-kicker" data-i18n="kicker">Free &amp; private</p>
				<h2 class="dc-hero-title" data-i18n="hero">Credit Dispute Letter Generator</h2>
				<p class="dc-hero-sub" data-i18n="hero_sub">Create letters for Equifax, Experian and TransUnion in under 2 minutes.</p>
				<div class="dc-progress" aria-hidden="true"><span class="dc-progress-bar"></span></div>
				<p class="dc-progress-label"><span class="dc-progress-num">0</span>% <span data-i18n="complete">complete</span></p>
			</div>
			<form class="dc-form" method="post" action="#" novalidate>
				<?php do_action( 'disputecraft_form_start', $lang ); ?>

				<fieldset class="dc-step dc-step-you">
					<legend><span class="dc-num">1</span> <span data-i18n="you">Your information</span></legend>
					<div class="dc-grid">
						<label><span data-i18n="name">Full name</span><input type="text" name="dc_name" autocomplete="name" required maxlength="120"></label>
						<label><span data-i18n="street">Street address</span><input type="text" name="dc_street" autocomplete="street-address" required maxlength="160"></label>
						<label><span data-i18n="city">City, State ZIP</span><input type="text" name="dc_city" autocomplete="address-level2" required maxlength="120"></label>
						<label><span data-i18n="dob">Date of birth (optional)</span><input type="text" name="dc_dob" maxlength="40"></label>
					</div>
				</fieldset>

				<fieldset class="dc-step dc-step-bureaus">
					<legend><span class="dc-num">2</span> <span data-i18n="bureaus">Send to</span></legend>
					<div class="dc-checks">
						<label><input type="checkbox" name="dc_bureau[]" value="equifax" checked> Equifax</label>
						<label><input type="checkbox" name="dc_bureau[]" value="experian" checked> Experian</label>
						<label><input type="checkbox" name="dc_bureau[]" value="transunion" checked> TransUnion</label>
					</div>
				</fieldset>

				<fieldset class="dc-step dc-step-item">
					<legend><span class="dc-num">3</span> <span data-i18n="item">Item to dispute</span></legend>
					<div class="dc-grid">
						<label><span data-i18n="reason">Reason</span>
							<select name="dc_reason">
								<option value="not_mine" data-i18n="r_not_mine">This account is not mine</option>
								<option value="paid" data-i18n="r_paid">Account was paid / settled but shows a balance</option>
								<option value="balance" data-i18n="r_balance">Balance or credit limit is wrong</option>
								<option value="late" data-i18n="r_late">Late payment reported incorrectly</option>
								<option value="duplicate" data-i18n="r_duplicate">Account is listed more than once</option>
								<option value="outdated" data-i18n="r_outdated">Item is too old to be reported</option>
								<option value="inquiry" data-i18n="r_inquiry">Hard inquiry I did not authorize</option>
								<option value="identity_theft" data-i18n="r_identity_theft">Result of identity theft</option>
							</select>
						</label>
						<label><span data-i18n="creditor">Creditor / company name</span><input type="text" name="dc_creditor" required maxlength="120"></label>
						<label><span data-i18n="account">Account number (last 4 digits only)</span><input type="text" name="dc_account" inputmode="numeric" maxlength="4" pattern="[0-9]{0,4}"></label>
						<label class="dc-full"><span data-i18n="details">Extra details (optional)</span><textarea name="dc_details" rows="3" maxlength="1000"></textarea></label>
					</div>
				</fieldset>

				<p class="dc-error" role="alert" hidden></p>
				<button type="submit" class="dc-btn" data-i18n="build">Create my letters</button>
			</form>

			<div class="dc-output" hidden>
				<p class="dc-ready"><strong class="dc-ready-num">0</strong> <span data-i18n="ready">letters ready to mail</span></p>
				<div class="dc-actions">
					<button type="button" class="dc-btn" data-action="print" data-i18n="print">Print</button>
					<button type="button" class="dc-btn dc-btn-alt" data-action="download" data-i18n="download">Download .txt</button>
					<button type="button" class="dc-btn dc-btn-alt" data-action="copy" data-i18n="copy">Copy</button>
					<button type="button" class="dc-btn dc-btn-alt" data-action="edit" data-i18n="edit">Edit answers</button>
				</div>
				<div class="dc-letters" aria-live="polite"></div>
				<div class="dc-tips">
					<strong data-i18n="tips_t">Mailing tips</strong>
					<ul>
						<li data-i18n="tip1">Send by certified mail with return receipt and keep copies.</li>
						<li data-i18n="tip2">Include a copy of your ID and a proof of address (never originals).</li>
						<li data-i18n="tip3">Bureaus usually have 30 days to investigate.</li>
					</ul>
				</div>
				<?php do_action( 'disputecraft_output_end', $lang ); ?>
			</div>

			<?php if ( '' !== trim( $o['disclaimer'] ) ) : ?>
				<p class="dc-disclaimer"><?php echo esc_html( $o['disclaimer'] ); ?></p>
			<?php endif; ?>
			<p class="dc-privacy" data-i18n="privacy">Your answers stay in your browser. Nothing is sent or saved.</p>
			<?php if ( ! empty( $o['credit_link'] ) ) : ?>
				<p class="dc-credit"><?php esc_html_e( 'Powered by DisputeCraft', 'disputecraft' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}
