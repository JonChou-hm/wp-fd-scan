<?php
/**
 * Settings → Conversion Tracking.
 *
 * Written for someone who has never heard the phrase "conversion label", and
 * laid out against Nielsen and Molich's usability heuristics as the
 * Interaction Design Foundation teaches them. The four that shaped this
 * screen, named where they apply below:
 *
 *  1. Visibility of system status — a panel that says, in present tense, what
 *     this site is doing right now and what it will report, including the
 *     exact send_to value. Not "you have saved settings": what is happening.
 *  2. Match between the system and the real world — the fields are in the
 *     order Google hands the values over, and every heading is a question a
 *     person would actually ask.
 *  5. Error prevention — the two formats are checked in the browser as the
 *     person leaves the field, before anything is submitted.
 *  9. Recognise, diagnose, recover — when the server refuses a value it says
 *     which field, what shape it wanted, and hands back what was typed, so
 *     the fix is an edit rather than a re-hunt through Google Ads.
 *
 * @package MeetAdmiralConversionTrackingForGoogleAds
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_menu', 'admiral_ctga_menu' );
/**
 * Add the settings page.
 */
function admiral_ctga_menu() {
	add_options_page(
		__( 'MeetAdmiral Conversion Tracking for Google Ads', 'meetadmiral-conversion-tracking-google-ads' ),
		__( 'Conversion Tracking', 'meetadmiral-conversion-tracking-google-ads' ),
		'manage_options',
		'admiral-ctga',
		'admiral_ctga_render_page'
	);
}

add_filter( 'plugin_action_links_' . plugin_basename( ADMIRAL_CTGA_FILE ), 'admiral_ctga_action_links' );
/**
 * A Settings link on the Plugins screen.
 *
 * @param array $links Existing links.
 * @return array
 */
function admiral_ctga_action_links( $links ) {
	$settings = '<a href="' . esc_url( admin_url( 'options-general.php?page=admiral-ctga' ) ) . '">' .
		esc_html__( 'Settings', 'meetadmiral-conversion-tracking-google-ads' ) . '</a>';
	array_unshift( $links, $settings );
	return $links;
}

add_action( 'admin_enqueue_scripts', 'admiral_ctga_admin_assets' );
/**
 * Styles and the field checker, on this one screen only.
 *
 * Both files ship with the plugin. Nothing is fetched from a CDN, a font
 * service or anywhere else, so the screen looks the same on a site with no
 * outbound network as it does on one with.
 *
 * @param string $hook Current admin page.
 */
function admiral_ctga_admin_assets( $hook ) {
	if ( 'settings_page_admiral-ctga' !== $hook ) {
		return;
	}
	wp_enqueue_style(
		'admiral-ctga-admin',
		plugins_url( 'assets/admin.css', ADMIRAL_CTGA_FILE ),
		array(),
		ADMIRAL_CTGA_VERSION
	);
	wp_enqueue_script(
		'admiral-ctga-admin',
		plugins_url( 'assets/admin.js', ADMIRAL_CTGA_FILE ),
		array(),
		ADMIRAL_CTGA_VERSION,
		true
	);
	wp_add_inline_script(
		'admiral-ctga-admin',
		'window.admiralCtgaRules=' . wp_json_encode(
			array(
				'id'       => ADMIRAL_CTGA_ID_RE,
				'label'    => ADMIRAL_CTGA_LABEL_RE,
				'idError'  => __( 'This does not look like a Conversion ID yet. Google writes it as AW- then 9 to 11 digits, like AW-123456789.', 'meetadmiral-conversion-tracking-google-ads' ),
				'lblError' => __( 'A label is up to 40 letters, numbers, hyphens or underscores, like AbC-D_efGh. If you pasted the whole value, keep only the part after the slash.', 'meetadmiral-conversion-tracking-google-ads' ),
			)
		) . ';',
		'before'
	);
}

/**
 * A small inline icon.
 *
 * @param string $name One of 'warn', 'ok', 'info'.
 * @return string SVG markup, already safe.
 */
function admiral_ctga_icon( $name ) {
	$paths = array(
		'warn' => '<path d="M8 1.5 15 14H1L8 1.5Z" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/><path d="M8 6.2v3.4" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/><circle cx="8" cy="11.6" r=".9" fill="currentColor"/>',
		'ok'   => '<circle cx="8" cy="8" r="6.5" fill="none" stroke="currentColor" stroke-width="1.4"/><path d="M5.2 8.2 7.1 10.1l3.7-4" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>',
	);
	$body  = isset( $paths[ $name ] ) ? $paths[ $name ] : $paths['warn'];
	return '<svg width="15" height="15" viewBox="0 0 16 16" aria-hidden="true" focusable="false">' . $body . '</svg>';
}

/**
 * The Admiral mark, drawn rather than loaded — see the note about outbound
 * requests in admiral_ctga_admin_assets().
 *
 * Copied from apps/web/src/app/icon.svg, which is the one Admiral actually
 * wears: a hexagon in the accent orange with a centred dot. It is not
 * redrawn here to fit the space. A plugin that carried a nearly-Admiral
 * logo would look like somebody else's plugin claiming to be ours, which is
 * the opposite of the reason for putting a mark on it at all.
 *
 * @return string
 */
function admiral_ctga_mark() {
	return '<svg class="admiral-ctga__mark" viewBox="0 0 36 36" role="img" aria-label="Admiral" focusable="false">' .
		'<rect width="36" height="36" rx="8" fill="#faf8f4"/>' .
		'<polygon points="18,4.5 30.5,11.5 30.5,24.5 18,31.5 5.5,24.5 5.5,11.5" ' .
		'stroke="#c2410c" stroke-width="2.4" fill="none"/>' .
		'<circle cx="18" cy="18" r="3" fill="#c2410c"/>' .
		'</svg>';
}

/**
 * What this site is doing right now, as a list of [ tone, sentence ] pairs.
 *
 * Heuristic 1. Every branch describes the present, not the configuration:
 * somebody reading this should not have to work out what the settings imply.
 *
 * @param array $settings Current settings.
 * @return array List of [ 'tone', 'message' ] pairs.
 */
function admiral_ctga_status_lines( $settings ) {
	$lines = array();

	if ( '' === $settings['conversion_id'] || '' === $settings['conversion_label'] ) {
		$lines[] = array(
			'warn',
			__( 'Nothing is being reported yet. Fill in the two boxes and save.', 'meetadmiral-conversion-tracking-google-ads' ),
		);
		return $lines;
	}

	$other = admiral_ctga_other_tag();
	$name  = admiral_ctga_other_tag_name( $other );

	if ( 'yes' === $settings['load_google_tag'] ) {
		$lines[] = array( 'ok', __( 'This plugin is loading the Google tag on every page.', 'meetadmiral-conversion-tracking-google-ads' ) );
	} elseif ( 'no' === $settings['load_google_tag'] ) {
		$lines[] = array( 'ok', __( 'Something else on this site loads the Google tag. This plugin only reports the conversion.', 'meetadmiral-conversion-tracking-google-ads' ) );
	} elseif ( '' !== $other['source'] ) {
		$lines[] = array(
			'ok',
			sprintf(
				/* translators: %s: the name of the other plugin loading a Google tag. */
				__( '%s already loads the Google tag, so this plugin is not adding a second one. It adds the part that was missing: reporting the conversion.', 'meetadmiral-conversion-tracking-google-ads' ),
				$name
			),
		);
	} else {
		$lines[] = array( 'ok', __( 'Nothing else on this site loads the Google tag, so this plugin is loading it.', 'meetadmiral-conversion-tracking-google-ads' ) );
	}

	if ( empty( $settings['thank_you_paths'] ) && ! $settings['track_tel']
		&& ! $settings['track_whatsapp'] && ! $settings['track_cf7'] ) {
		$lines[] = array(
			'warn',
			__( 'No conversion can be reported yet, because nothing is set to trigger one. Add the page people land on after they get in touch, or tick one of the boxes.', 'meetadmiral-conversion-tracking-google-ads' ),
		);
	}

	if ( '' !== $settings['install_id'] ) {
		$lines[] = array(
			'note',
			__( 'Admiral set this up and keeps it in step with your Google Ads account. You can change anything here, and Admiral may write over it next time it sets up a tag.', 'meetadmiral-conversion-tracking-google-ads' ),
		);
	}

	return $lines;
}

/**
 * The things that will report a conversion, in plain sentences.
 *
 * @param array $settings Current settings.
 * @return array List of strings.
 */
function admiral_ctga_trigger_lines( $settings ) {
	$out = array();
	foreach ( (array) $settings['thank_you_paths'] as $path ) {
		$out[] = sprintf(
			/* translators: %s: a page path on this site, e.g. /thank-you */
			__( 'Somebody reaches %s', 'meetadmiral-conversion-tracking-google-ads' ),
			$path
		);
	}
	if ( $settings['track_tel'] ) {
		$out[] = __( 'Somebody taps a phone number', 'meetadmiral-conversion-tracking-google-ads' );
	}
	if ( $settings['track_whatsapp'] ) {
		$out[] = __( 'Somebody taps a WhatsApp link', 'meetadmiral-conversion-tracking-google-ads' );
	}
	if ( $settings['track_cf7'] ) {
		$out[] = __( 'Somebody sends a Contact Form 7 form', 'meetadmiral-conversion-tracking-google-ads' );
	}
	return $out;
}

/**
 * The right-hand status panel.
 *
 * @param array $settings Current settings.
 */
function admiral_ctga_render_status( $settings ) {
	$triggers = admiral_ctga_trigger_lines( $settings );
	$ready    = '' !== $settings['conversion_id'] && '' !== $settings['conversion_label'];
	?>
	<aside class="admiral-ctga__status" aria-labelledby="admiral-ctga-status-h">
		<h2 id="admiral-ctga-status-h"><?php echo esc_html__( 'What your site is doing now', 'meetadmiral-conversion-tracking-google-ads' ); ?></h2>
		<div class="admiral-ctga__statusbody">
			<?php foreach ( admiral_ctga_status_lines( $settings ) as $line ) : ?>
				<p class="admiral-ctga__line">
					<span class="admiral-ctga__dot admiral-ctga__dot--<?php echo esc_attr( $line[0] ); ?>"></span>
					<span><?php echo esc_html( $line[1] ); ?></span>
				</p>
			<?php endforeach; ?>

			<?php if ( $ready ) : ?>
				<div class="admiral-ctga__sendto">
					<strong><?php echo esc_html__( 'Reported to Google as', 'meetadmiral-conversion-tracking-google-ads' ); ?></strong>
					<code><?php echo esc_html( $settings['conversion_id'] . '/' . $settings['conversion_label'] ); ?></code>
				</div>
				<div class="admiral-ctga__sendto">
					<strong><?php echo esc_html__( 'When', 'meetadmiral-conversion-tracking-google-ads' ); ?></strong>
					<?php if ( empty( $triggers ) ) : ?>
						<p class="admiral-ctga__none"><?php echo esc_html__( 'Nothing yet. Pick a trigger.', 'meetadmiral-conversion-tracking-google-ads' ); ?></p>
					<?php else : ?>
						<ul class="admiral-ctga__triggers">
							<?php foreach ( $triggers as $trigger ) : ?>
								<li><?php echo esc_html( $trigger ); ?></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
	</aside>
	<?php
}

/**
 * The settings screen.
 */
function admiral_ctga_render_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$settings = admiral_ctga_settings();

	// Heuristic 9: what the person typed comes back to them, so a rejected
	// value is something to correct rather than something to go and find
	// again. Only ever their own, and only for a few minutes.
	$rejected = admiral_ctga_take_rejected();
	$id_value = isset( $rejected['conversion_id'] ) ? $rejected['conversion_id'] : $settings['conversion_id'];
	$lb_value = isset( $rejected['conversion_label'] ) ? $rejected['conversion_label'] : $settings['conversion_label'];
	// Core files its own "Settings saved." under the slug `general`, not under
	// this option, so filtering by the option name alone would show every
	// complaint and never the confirmation.
	$errors = array();
	foreach ( get_settings_errors() as $error ) {
		if ( ADMIRAL_CTGA_OPTION === $error['setting'] || 'settings_updated' === $error['code'] ) {
			$errors[] = $error;
		}
	}
	?>
	<div class="wrap admiral-ctga">

		<header class="admiral-ctga__head">
			<?php echo admiral_ctga_mark(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- hand-written SVG constant. ?>
			<div class="admiral-ctga__titles">
				<h1><?php echo esc_html__( 'MeetAdmiral Conversion Tracking for Google Ads', 'meetadmiral-conversion-tracking-google-ads' ); ?></h1>
				<p><?php echo esc_html__( 'Tell Google Ads which clicks turned into enquiries.', 'meetadmiral-conversion-tracking-google-ads' ); ?></p>
			</div>
		</header>

		<?php
		// The screen shows its own messages in its own styling; core's copy
		// at the top of the page would say the same thing twice.
		foreach ( $errors as $error ) :
			$is_error = 'error' === $error['type'];
			?>
			<div class="admiral-ctga__notice admiral-ctga__notice--<?php echo esc_attr( $is_error ? 'error' : 'saved' ); ?>"
				role="<?php echo esc_attr( $is_error ? 'alert' : 'status' ); ?>">
				<?php echo admiral_ctga_icon( $is_error ? 'warn' : 'ok' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- hand-written SVG constant. ?>
				<span><?php echo esc_html( $error['message'] ); ?></span>
			</div>
			<?php
		endforeach;
		?>

		<form method="post" action="options.php" id="admiral-ctga-form">
			<?php settings_fields( 'admiral_ctga' ); ?>
			<?php
			// Carried through every save. Admiral uses this to tell its own
			// configuration from somebody else's before it undoes anything;
			// dropping it here would make an ordinary edit on this screen look
			// like a stranger's, or worse, make a stranger's look like ours.
			?>
			<input type="hidden" name="admiral_tag[install_id]"
				value="<?php echo esc_attr( $settings['install_id'] ); ?>" />

			<div class="admiral-ctga__cols">
				<div>

					<section class="admiral-ctga__card">
						<h2>
							<span class="admiral-ctga__step">1</span>
							<?php echo esc_html__( 'Which conversion is this?', 'meetadmiral-conversion-tracking-google-ads' ); ?>
						</h2>
						<p class="admiral-ctga__lede">
							<?php echo esc_html__( 'In Google Ads open Goals → Conversions → Summary, click the conversion you want to report, then Tag setup → Use Google Tag Manager. Google shows two values. Copy them here.', 'meetadmiral-conversion-tracking-google-ads' ); ?>
						</p>

						<div class="admiral-ctga__field">
							<label for="admiral-ctga-id"><?php echo esc_html__( 'Conversion ID', 'meetadmiral-conversion-tracking-google-ads' ); ?></label>
							<input name="admiral_tag[conversion_id]" id="admiral-ctga-id" type="text"
								class="admiral-ctga--mono" placeholder="AW-123456789"
								spellcheck="false" autocapitalize="off" autocomplete="off"
								data-admiral-check="id"
								aria-describedby="admiral-ctga-id-hint"
								<?php echo isset( $rejected['conversion_id'] ) ? 'aria-invalid="true"' : ''; ?>
								value="<?php echo esc_attr( $id_value ); ?>" />
							<p class="admiral-ctga__hint" id="admiral-ctga-id-hint">
								<?php
								printf(
									/* translators: %s: an example conversion ID. */
									esc_html__( 'Begins with AW-, then 9 to 11 digits. For example %s.', 'meetadmiral-conversion-tracking-google-ads' ),
									'<code>AW-123456789</code>'
								);
								?>
							</p>
						</div>

						<div class="admiral-ctga__field">
							<label for="admiral-ctga-label"><?php echo esc_html__( 'Conversion label', 'meetadmiral-conversion-tracking-google-ads' ); ?></label>
							<input name="admiral_tag[conversion_label]" id="admiral-ctga-label" type="text"
								class="admiral-ctga--mono" placeholder="AbC-D_efGh"
								spellcheck="false" autocapitalize="off" autocomplete="off"
								data-admiral-check="label"
								aria-describedby="admiral-ctga-label-hint"
								<?php echo isset( $rejected['conversion_label'] ) ? 'aria-invalid="true"' : ''; ?>
								value="<?php echo esc_attr( $lb_value ); ?>" />
							<p class="admiral-ctga__hint" id="admiral-ctga-label-hint">
								<?php echo esc_html__( 'Google may show this as one value with a slash in it, like AW-123456789/AbC-D_efGh. If so, the label is the part after the slash.', 'meetadmiral-conversion-tracking-google-ads' ); ?>
							</p>
						</div>
					</section>

					<section class="admiral-ctga__card">
						<h2>
							<span class="admiral-ctga__step">2</span>
							<?php echo esc_html__( 'When should a conversion be reported?', 'meetadmiral-conversion-tracking-google-ads' ); ?>
						</h2>
						<p class="admiral-ctga__lede">
							<?php echo esc_html__( 'Pick the moments that mean somebody actually got in touch. Anything you tick shows up in the panel on the right.', 'meetadmiral-conversion-tracking-google-ads' ); ?>
						</p>

						<div class="admiral-ctga__field">
							<label for="admiral-ctga-paths"><?php echo esc_html__( 'Pages people reach after getting in touch', 'meetadmiral-conversion-tracking-google-ads' ); ?></label>
							<textarea name="admiral_tag[thank_you_paths]" id="admiral-ctga-paths"
								rows="4" spellcheck="false"
								aria-describedby="admiral-ctga-paths-hint"
								placeholder="/thank-you&#10;/order-received"><?php
								echo esc_textarea( implode( "\n", (array) $settings['thank_you_paths'] ) );
							?></textarea>
							<p class="admiral-ctga__hint" id="admiral-ctga-paths-hint">
								<?php echo esc_html__( 'One per line, up to ten. Your thank-you or confirmation page: a page somebody only ever sees once they have actually got in touch. You can paste the full address; only the path is kept.', 'meetadmiral-conversion-tracking-google-ads' ); ?>
							</p>
						</div>

						<div class="admiral-ctga__field">
							<fieldset class="admiral-ctga__checks">
								<legend class="admiral-ctga__legend"><?php echo esc_html__( 'Taps and clicks', 'meetadmiral-conversion-tracking-google-ads' ); ?></legend>
								<label class="admiral-ctga__check">
									<input type="checkbox" name="admiral_tag[track_tel]" value="1"
										<?php checked( (bool) $settings['track_tel'] ); ?> />
									<span>
										<?php echo esc_html__( 'Somebody taps a phone number on your site', 'meetadmiral-conversion-tracking-google-ads' ); ?>
										<small><?php echo esc_html__( 'Any link that dials, anywhere on the site.', 'meetadmiral-conversion-tracking-google-ads' ); ?></small>
									</span>
								</label>
								<label class="admiral-ctga__check">
									<input type="checkbox" name="admiral_tag[track_whatsapp]" value="1"
										<?php checked( (bool) $settings['track_whatsapp'] ); ?> />
									<span>
										<?php echo esc_html__( 'Somebody taps a WhatsApp link', 'meetadmiral-conversion-tracking-google-ads' ); ?>
										<small><?php echo esc_html__( 'Links to wa.me or api.whatsapp.com.', 'meetadmiral-conversion-tracking-google-ads' ); ?></small>
									</span>
								</label>
								<label class="admiral-ctga__check">
									<input type="checkbox" name="admiral_tag[track_cf7]" value="1"
										<?php checked( (bool) $settings['track_cf7'] ); ?> />
									<span>
										<?php echo esc_html__( 'Somebody sends a Contact Form 7 form', 'meetadmiral-conversion-tracking-google-ads' ); ?>
										<small><?php echo esc_html__( 'Counted when the form reports that it sent, not when it is submitted.', 'meetadmiral-conversion-tracking-google-ads' ); ?></small>
									</span>
								</label>
							</fieldset>
						</div>
					</section>

					<section class="admiral-ctga__card">
						<h2>
							<span class="admiral-ctga__step">3</span>
							<?php echo esc_html__( 'The Google tag itself', 'meetadmiral-conversion-tracking-google-ads' ); ?>
						</h2>
						<p class="admiral-ctga__lede">
							<?php echo esc_html__( 'Two Google tags for the same account count every lead twice, which is worse than having none at all. Leave this alone unless you know you have another one.', 'meetadmiral-conversion-tracking-google-ads' ); ?>
						</p>
						<div class="admiral-ctga__field">
							<label for="admiral-ctga-load"><?php echo esc_html__( 'Load the Google tag', 'meetadmiral-conversion-tracking-google-ads' ); ?></label>
							<select name="admiral_tag[load_google_tag]" id="admiral-ctga-load" aria-describedby="admiral-ctga-load-hint">
								<option value="auto" <?php selected( 'auto', $settings['load_google_tag'] ); ?>>
									<?php echo esc_html__( 'Only if nothing else is (recommended)', 'meetadmiral-conversion-tracking-google-ads' ); ?>
								</option>
								<option value="yes" <?php selected( 'yes', $settings['load_google_tag'] ); ?>>
									<?php echo esc_html__( 'Always', 'meetadmiral-conversion-tracking-google-ads' ); ?>
								</option>
								<option value="no" <?php selected( 'no', $settings['load_google_tag'] ); ?>>
									<?php echo esc_html__( 'Never (something else already loads it)', 'meetadmiral-conversion-tracking-google-ads' ); ?>
								</option>
							</select>
							<p class="admiral-ctga__hint" id="admiral-ctga-load-hint">
								<?php echo esc_html__( 'On the recommended setting this plugin looks for Site Kit and for other plugins that load the Google tag properly, and steps aside when it finds one. It cannot see a tag that a plugin or your theme prints straight into the page, so if you know you have one, choose Never.', 'meetadmiral-conversion-tracking-google-ads' ); ?>
							</p>
						</div>
					</section>

					<div class="admiral-ctga__actions">
						<button type="submit" class="button admiral-ctga__save">
							<?php echo esc_html__( 'Save changes', 'meetadmiral-conversion-tracking-google-ads' ); ?>
						</button>
					</div>

					<p class="admiral-ctga__foot">
						<?php
						printf(
							/* translators: %s: a link to Admiral. */
							esc_html__( 'This plugin is free and works on its own. It is built by the team behind %s, software that finds what a Google or Meta ad account is wasting and proposes fixes you approve. It can set this screen up for you and check from the outside that the tag really is on your page.', 'meetadmiral-conversion-tracking-google-ads' ),
							'<a href="https://meetadmiral.com/wordpress" target="_blank" rel="noopener noreferrer">Admiral</a>'
						);
						?>
					</p>

				</div>

				<?php admiral_ctga_render_status( $settings ); ?>
			</div>
		</form>

		<?php admiral_ctga_render_business(); ?>
	</div>
	<?php
}

/**
 * The business details, as a form of their own: they are a separate option
 * in a separate settings group, so saving one form never resets the other.
 */
function admiral_ctga_render_business() {
	$business = admiral_ctga_business();
	$printing = null !== admiral_ctga_business_jsonld( $business );
	?>
	<form method="post" action="options.php" id="admiral-ctga-business">
		<?php settings_fields( 'admiral_ctga_business' ); ?>
		<input type="hidden" name="admiral_ctga_business[install_id]"
			value="<?php echo esc_attr( $business['install_id'] ); ?>" />
		<div class="admiral-ctga__cols">
			<div>
				<section class="admiral-ctga__card" aria-labelledby="admiral-ctga-business-h">
					<h2 id="admiral-ctga-business-h">
						<?php echo esc_html__( 'What search engines are told about the business', 'meetadmiral-conversion-tracking-google-ads' ); ?>
					</h2>
					<p class="admiral-ctga__lede">
						<?php echo esc_html__( 'Your home page can tell Google and AI assistants who is behind it: the name, the website, what the business does and where. Leave this empty if an SEO plugin such as Yoast or Rank Math already describes the business, because two descriptions can contradict each other.', 'meetadmiral-conversion-tracking-google-ads' ); ?>
					</p>
					<p class="admiral-ctga__line">
						<span class="admiral-ctga__dot admiral-ctga__dot--<?php echo esc_attr( $printing ? 'ok' : 'warn' ); ?>"></span>
						<span>
							<?php
							echo esc_html(
								$printing
									? __( 'Printed on your home page now.', 'meetadmiral-conversion-tracking-google-ads' )
									: __( 'Nothing is printed until the name and the website are filled in.', 'meetadmiral-conversion-tracking-google-ads' )
							);
							?>
						</span>
					</p>
					<?php if ( '' !== $business['install_id'] ) : ?>
						<p class="admiral-ctga__line">
							<span class="admiral-ctga__dot admiral-ctga__dot--note"></span>
							<span><?php echo esc_html__( 'Admiral added this from the business details you confirmed in Admiral. You can change or clear anything here. Undoing it in Admiral clears these details again, unless you have changed them here: then Admiral leaves your version alone.', 'meetadmiral-conversion-tracking-google-ads' ); ?></span>
						</p>
					<?php endif; ?>

					<div class="admiral-ctga__field">
						<label for="admiral-ctga-bname"><?php echo esc_html__( 'Business name', 'meetadmiral-conversion-tracking-google-ads' ); ?></label>
						<input name="admiral_ctga_business[name]" id="admiral-ctga-bname" type="text"
							maxlength="200" value="<?php echo esc_attr( $business['name'] ); ?>" />
					</div>
					<div class="admiral-ctga__field">
						<label for="admiral-ctga-burl"><?php echo esc_html__( 'Website address', 'meetadmiral-conversion-tracking-google-ads' ); ?></label>
						<input name="admiral_ctga_business[url]" id="admiral-ctga-burl" type="url"
							maxlength="300" placeholder="<?php echo esc_attr( home_url( '/' ) ); ?>"
							value="<?php echo esc_attr( $business['url'] ); ?>" />
					</div>
					<div class="admiral-ctga__field">
						<label for="admiral-ctga-bdesc"><?php echo esc_html__( 'What the business does', 'meetadmiral-conversion-tracking-google-ads' ); ?></label>
						<textarea name="admiral_ctga_business[description]" id="admiral-ctga-bdesc" rows="3" class="admiral-ctga--prose"
							maxlength="500" aria-describedby="admiral-ctga-bdesc-hint"><?php echo esc_textarea( $business['description'] ); ?></textarea>
						<p class="admiral-ctga__hint" id="admiral-ctga-bdesc-hint">
							<?php echo esc_html__( 'One or two sentences, the way you would say it to a customer. Optional.', 'meetadmiral-conversion-tracking-google-ads' ); ?>
						</p>
					</div>
					<div class="admiral-ctga__field">
						<label for="admiral-ctga-bareas"><?php echo esc_html__( 'Places it serves', 'meetadmiral-conversion-tracking-google-ads' ); ?></label>
						<textarea name="admiral_ctga_business[area_served]" id="admiral-ctga-bareas" rows="3" class="admiral-ctga--prose"
							aria-describedby="admiral-ctga-bareas-hint"><?php echo esc_textarea( implode( "\n", (array) $business['area_served'] ) ); ?></textarea>
						<p class="admiral-ctga__hint" id="admiral-ctga-bareas-hint">
							<?php echo esc_html__( 'One per line, up to ten. Leave it empty if the business serves anywhere.', 'meetadmiral-conversion-tracking-google-ads' ); ?>
						</p>
					</div>
					<div class="admiral-ctga__actions">
						<button type="submit" class="button admiral-ctga__save">
							<?php echo esc_html__( 'Save business details', 'meetadmiral-conversion-tracking-google-ads' ); ?>
						</button>
					</div>
				</section>
			</div>
		</div>
	</form>
	<?php
}
