<?php
/**
 * Settings page interface.
 *
 * Two variables are available: $settings (MYBOT_Settings) and $plugin (MYBOT_Plugin).
 *
 * @package AI House
 */

defined( 'ABSPATH' ) || exit;

$mybot_options   = $settings->all();
$mybot_stats     = $plugin->logger->stats();
$mybot_queue     = $plugin->queue->stats();
$mybot_progress  = $plugin->indexer->get_progress();
$mybot_crypto_ok = MYBOT_Crypto::is_available();
$mybot_has_react = file_exists( MYBOT_PLUGIN_DIR . 'admin/build/index.js' );
$mybot_languages = $plugin->languages;
$mybot_enabled   = $mybot_languages->enabled();
$mybot_default   = $mybot_languages->default_code();

/**
 * Renders a text input row.
 *
 * @param string $key         Field name.
 * @param string $label       Label.
 * @param string $description Description.
 * @param array  $options     Current options.
 * @return void
 */
function mybot_field_text( $key, $label, $description, $options ) {
	printf(
		'<tr><th scope="row"><label for="mybot-%1$s">%2$s</label></th>
		<td><input type="text" id="mybot-%1$s" name="%3$s[%1$s]" value="%4$s" class="regular-text" />
		<p class="description">%5$s</p></td></tr>',
		esc_attr( $key ),
		esc_html( $label ),
		esc_attr( MYBOT_OPTION_KEY ),
		esc_attr( isset( $options[ $key ] ) ? $options[ $key ] : '' ),
		esc_html( $description )
	);
}

/**
 * Renders a number input row.
 *
 * @param string $key         Field name.
 * @param string $label       Label.
 * @param string $description Description.
 * @param array  $options     Current options.
 * @param int    $min         Minimum.
 * @param int    $max         Maximum.
 * @return void
 */
function mybot_field_number( $key, $label, $description, $options, $min, $max ) {
	printf(
		'<tr><th scope="row"><label for="mybot-%1$s">%2$s</label></th>
		<td><input type="number" id="mybot-%1$s" name="%3$s[%1$s]" value="%4$s" min="%5$d" max="%6$d" class="small-text" />
		<p class="description">%7$s</p></td></tr>',
		esc_attr( $key ),
		esc_html( $label ),
		esc_attr( MYBOT_OPTION_KEY ),
		esc_attr( isset( $options[ $key ] ) ? $options[ $key ] : '' ),
		(int) $min,
		(int) $max,
		esc_html( $description )
	);
}

/**
 * Renders a decimal input row.
 *
 * The plain number helper casts its bounds to int, which cannot express a score between
 * 0 and 1, so the score fields get their own renderer with a 0.01 step.
 *
 * @param string $key         Field name.
 * @param string $label       Label.
 * @param string $description Description.
 * @param array  $options     Current options.
 * @param float  $min         Minimum.
 * @param float  $max         Maximum.
 * @return void
 */
function mybot_field_decimal( $key, $label, $description, $options, $min, $max ) {
	printf(
		'<tr><th scope="row"><label for="mybot-%1$s">%2$s</label></th>
		<td><input type="number" step="0.01" id="mybot-%1$s" name="%3$s[%1$s]" value="%4$s" min="%5$s" max="%6$s" class="small-text" />
		<p class="description">%7$s</p></td></tr>',
		esc_attr( $key ),
		esc_html( $label ),
		esc_attr( MYBOT_OPTION_KEY ),
		esc_attr( isset( $options[ $key ] ) ? $options[ $key ] : '' ),
		esc_attr( $min ),
		esc_attr( $max ),
		esc_html( $description )
	);
}

/**
 * Renders a select row.
 *
 * @param string $key         Field name.
 * @param string $label       Label.
 * @param string $description Description.
 * @param array  $options     Current options.
 * @param array  $choices     List of choices.
 * @return void
 */
function mybot_field_select( $key, $label, $description, $options, $choices ) {
	$current = isset( $options[ $key ] ) ? (string) $options[ $key ] : '';

	printf(
		'<tr><th scope="row"><label for="mybot-%1$s">%2$s</label></th><td><select id="mybot-%1$s" name="%3$s[%1$s]">',
		esc_attr( $key ),
		esc_html( $label ),
		esc_attr( MYBOT_OPTION_KEY )
	);

	foreach ( $choices as $value => $choice_label ) {
		printf(
			'<option value="%1$s" %2$s>%3$s</option>',
			esc_attr( $value ),
			selected( $current, (string) $value, false ),
			esc_html( $choice_label )
		);
	}

	printf( '</select><p class="description">%s</p></td></tr>', esc_html( $description ) );
}

/**
 * Renders a masked secret input row.
 *
 * @param string         $key         Field name.
 * @param string         $label       Label.
 * @param string         $description Description.
 * @param MYBOT_Settings $settings The settings.
 * @return void
 */
function mybot_field_secret( $key, $label, $description, $settings ) {
	$stored      = (string) $settings->get( $key, '' );
	$masked      = ( '' === $stored ) ? '' : MYBOT_Crypto::mask( MYBOT_Crypto::decrypt( $stored ) );
	$placeholder = ( '' === $masked ) ? __( 'Not configured', 'aihouse' ) : $masked;

	/*
	 * Leaving the embedding key empty is the documented way to reuse the key of the embedding
	 * provider, so printing "Not configured" there contradicts the label right above it and
	 * reads like a fault — which is exactly how it was read.
	 */
	if ( '' === $masked && 'embedding_api_key' === $key ) {
		$provider = sanitize_key( (string) $settings->get( 'embedding_provider', 'openai' ) );

		if ( '' !== $settings->provider_key( $provider ) ) {
			$labels      = MYBOT_LLM_Factory::options();
			$placeholder = sprintf(
				/* translators: %s: provider name */
				__( 'Using the %s key', 'aihouse' ),
				isset( $labels[ $provider ] ) ? $labels[ $provider ] : $provider
			);
		}
	}

	printf(
		'<tr><th scope="row"><label for="mybot-%1$s">%2$s</label></th>
		<td><input type="password" id="mybot-%1$s" name="%3$s[%1$s]" value="" class="regular-text" autocomplete="new-password" placeholder="%4$s" />
		<p class="description">%5$s</p></td></tr>',
		esc_attr( $key ),
		esc_html( $label ),
		esc_attr( MYBOT_OPTION_KEY ),
		esc_attr( $placeholder ),
		esc_html( $description )
	);
}
?>
<div class="wrap mybot-admin<?php echo $mybot_has_react ? ' mybot-admin--app' : ''; ?>">
	<?php if ( ! $mybot_has_react ) : ?>
		<?php
		/*
		 * The logo, not a Dashicon. From 1.6.6 every AI House screen opens with the same brand header,
		 * so the plugin is recognisable before anybody reads the title (docs/08 muc 3.36).
		 */
		MYBOT_Admin::brand_header(
			__( 'AI House — Hybrid AI Chat', 'aihouse' ),
			__( 'Quick chat calls the LLM directly. Deep answers use RAG over a vector DB. Every outbound call has a hard timeout and a circuit breaker.', 'aihouse' )
		);
		?>
	<?php endif; ?>

	<?php if ( ! $mybot_crypto_ok ) : ?>
		<div class="notice notice-warning">
			<p>
				<strong><?php esc_html_e( 'Warning:', 'aihouse' ); ?></strong>
				<?php esc_html_e( 'PHP has no OpenSSL, so API keys will be stored in plain text. Define them as constants in wp-config.php instead of entering them here.', 'aihouse' ); ?>
			</p>
		</div>
	<?php endif; ?>

	<?php if ( $mybot_has_react ) : ?>
		<div id="mybot-react-root" class="mybot-react-root">
			<p class="mybot-boot">
				<?php esc_html_e( 'Loading the AI House dashboard. If nothing appears, the settings form will load automatically.', 'aihouse' ); ?>
			</p>
		</div>
	<?php endif; ?>

	<?php if ( $mybot_has_react ) : ?>
		<div id="mybot-php-settings" hidden>
			<p>
				<button type="button" class="button" id="mybot-back-to-dashboard">
					&larr; <?php esc_html_e( 'Back to dashboard', 'aihouse' ); ?>
				</button>
			</p>
			<?php MYBOT_Admin::brand_header( __( 'AI House settings', 'aihouse' ) ); ?>
	<?php endif; ?>

	<?php
	/*
	 * Tabs contributed by add-ons.
	 *
	 * An add-on that needs settings has nowhere to put them otherwise: the core's sections are
	 * written into this file, and docs/13 muc 5 records that "an add-on with no place to show its
	 * settings" is one of the seams that had to exist before the first add-on was written.
	 *
	 * Two guards, because this list is printed into the section sidebar and a bad entry would break
	 * the list for every section after it:
	 *   - a label with no `id` is skipped. A section link whose panel never appears switches to an
	 *     empty screen, which is why `tools/check-settings-tabs.mjs` fails on it.
	 *   - the label is escaped here, so an add-on does not have to be trusted with markup, and the
	 *     panel id is derived from a sanitised key rather than taken as given.
	 */
	$mybot_addon_tabs = apply_filters( 'mybot_settings_tabs', array() );
	$mybot_addon_nav  = array();

	if ( is_array( $mybot_addon_tabs ) ) {
		foreach ( $mybot_addon_tabs as $mybot_tab ) {
			$mybot_id    = isset( $mybot_tab['id'] ) ? sanitize_key( (string) $mybot_tab['id'] ) : '';
			$mybot_label = isset( $mybot_tab['label'] ) ? (string) $mybot_tab['label'] : '';

			// A panel is printed in the same loop, so the id must be unique and non-empty.
			if ( '' === $mybot_id || '' === trim( $mybot_label ) || isset( $mybot_addon_nav[ $mybot_id ] ) ) {
				continue;
			}

			$mybot_addon_nav[ $mybot_id ] = $mybot_label;
		}
	}

	$mybot_printed = array_keys( $mybot_addon_nav );
	?>
	<?php
	/*
	 * The section sidebar (1.11.0; reordered in 1.11.1).
	 *
	 * These were seven WordPress `nav-tab` links in a strip above the form. The strip ran out of width
	 * as soon as an add-on could contribute a tab, and the dashboard next door already navigates with
	 * a left sidebar — two shapes for "where am I" in one plugin. The order below is the order a new
	 * site meets the sections: the four setup steps first, then the settings the steps leave at their
	 * defaults, then what extends AI House and what reports on it.
	 *
	 * **`Knowledge base` sits directly under `Get started` since 1.11.1**, at the owner's request after
	 * they saw 1.11.0 on their own site: two of the four steps are about content — give the assistant
	 * something to answer from, then prove the base can be searched — so the section those steps send
	 * you to belongs next to them, not four items down. `General` is the appearance of the widget and
	 * can wait; a site with no content to answer from cannot chat about anything.
	 *
	 * The links are written out one by one rather than looped over an array on purpose: a name that
	 * only exists inside a PHP array cannot be read by `tools/check-settings-tabs.mjs`, and the rule
	 * that every section link has a panel (and every panel has a link) is worth more than the six
	 * lines a loop would save. The add-on links below ARE a loop, because they are data.
	 *
	 * `start` carries `is-active` and the `start` panel is the one further down without `hidden`:
	 * those are the two halves of "which section is open on load", and R2 of the tool checks they
	 * still agree. It is `start` rather than `general` because a site that has just installed the
	 * plugin needs the setup steps; everybody else has saved this form once already.
	 */
	?>
	<div class="mybot-settings">
		<nav class="mybot-nav" aria-label="<?php esc_attr_e( 'AI House settings sections', 'aihouse' ); ?>">
			<a href="#tab-start" class="mybot-nav__item is-active" data-mybot-tab="start" aria-current="true"><?php esc_html_e( 'Get started', 'aihouse' ); ?></a>
			<a href="#tab-rag" class="mybot-nav__item" data-mybot-tab="rag"><?php esc_html_e( 'Knowledge base', 'aihouse' ); ?></a>
			<a href="#tab-general" class="mybot-nav__item" data-mybot-tab="general"><?php esc_html_e( 'General', 'aihouse' ); ?></a>
			<a href="#tab-language" class="mybot-nav__item" data-mybot-tab="language"><?php esc_html_e( 'Language', 'aihouse' ); ?></a>
			<a href="#tab-llm" class="mybot-nav__item" data-mybot-tab="llm"><?php esc_html_e( 'AI tuning', 'aihouse' ); ?></a>
			<a href="#tab-connections" class="mybot-nav__item" data-mybot-tab="connections"><?php esc_html_e( 'Connections', 'aihouse' ); ?></a>
			<a href="#tab-limits" class="mybot-nav__item" data-mybot-tab="limits"><?php esc_html_e( 'Limits & cost', 'aihouse' ); ?></a>

			<hr class="mybot-nav__rule" />

			<?php
			/*
			 * The Add-ons section is core, so its link is written literally rather than added to the
			 * add-on loop: the one section an add-on developer opens first must not be the one section
			 * that depends on a filter.
			 */
			?>
			<a href="#tab-addons" class="mybot-nav__item" data-mybot-tab="addons"><?php esc_html_e( 'Add-ons', 'aihouse' ); ?></a>

			<?php
			/*
			 * `$mybot_id` is the name the panel loop further down uses too, and that is the point: the
			 * link and the panel are two halves of one thing, and `tools/check-settings-tabs.mjs`
			 * reads both by their attribute to prove every link has a panel. Two loops that name the
			 * same array differently are two loops that can stop corresponding in silence.
			 */
			?>
			<?php foreach ( $mybot_addon_nav as $mybot_id => $mybot_label ) : ?>
				<a href="#tab-<?php echo esc_attr( $mybot_id ); ?>"
					class="mybot-nav__item"
					data-mybot-tab="<?php echo esc_attr( $mybot_id ); ?>"><?php echo esc_html( $mybot_label ); ?></a>
			<?php endforeach; ?>

			<hr class="mybot-nav__rule" />

			<a href="#tab-status" class="mybot-nav__item" data-mybot-tab="status"><?php esc_html_e( 'Status', 'aihouse' ); ?></a>
		</nav>

		<div class="mybot-admin__main">
			<form action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>" method="post">
				<?php settings_fields( 'mybot_settings_group' ); ?>

				<!-- Section: General -->
				<div class="mybot-tab-panel" data-mybot-panel="general" hidden>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Enable chatbot', 'aihouse' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( MYBOT_OPTION_KEY ); ?>[enabled]" value="1" <?php checked( ! empty( $mybot_options['enabled'] ) ); ?> />
									<?php esc_html_e( 'Show the widget across the whole site', 'aihouse' ); ?>
								</label>
							</td>
						</tr>
						<?php
						mybot_field_select(
							'position',
							__( 'Widget position', 'aihouse' ),
							__( 'Choose "Inline" if you only use the shortcode.', 'aihouse' ),
							$mybot_options,
							array(
								'bottom-right' => __( 'Bottom right', 'aihouse' ),
								'bottom-left'  => __( 'Bottom left', 'aihouse' ),
								'inline'       => __( 'Inline (shortcode only)', 'aihouse' ),
							)
						);
						mybot_field_text( 'primary_color', __( 'Primary colour', 'aihouse' ), __( 'Hex colour code, for example #2563eb.', 'aihouse' ), $mybot_options );

						/*
						 * The floating button's label and bubble (1.9.4). The two TEXTS live on the
						 * Language tab with the rest of the visitor-facing content, because they are
						 * words in the visitor's language; what is set here is how the label is laid
						 * out and how long the invitation waits.
						 */
						mybot_field_select(
							'launcher_label_style',
							__( 'Chat button text position', 'aihouse' ),
							__( 'Where the text sits when you give the button a label on the Language tab. Under the icon keeps the button narrow; beside the icon makes the words easier to read.', 'aihouse' ),
							$mybot_options,
							array(
								'below'  => __( 'Under the icon', 'aihouse' ),
								'beside' => __( 'Beside the icon', 'aihouse' ),
							)
						);
						mybot_field_number(
							'teaser_delay',
							__( 'Invitation bubble after (seconds)', 'aihouse' ),
							__( 'Seconds before the invitation bubble appears, and 0 turns it off. It is shown once per visitor, and only while the chat is closed. The bubble text is written on the Language tab, per language.', 'aihouse' ),
							$mybot_options,
							0,
							120
						);
						mybot_field_select(
							'admin_language',
							__( 'Interface language', 'aihouse' ),
							__( 'The language of the AI House admin screens. The choices are the translations that actually ship with the plugin; the chat widget follows the language your visitors choose, not this one.', 'aihouse' ),
							$mybot_options,
							array( '' => __( 'Follow WordPress', 'aihouse' ) ) + MYBOT_Languages::admin_locale_options()
						);
						?>
						<tr>
							<th scope="row"><?php esc_html_e( 'Bot name, welcome message, placeholder, button text', 'aihouse' ); ?></th>
							<td>
								<p class="description">
									<?php
									printf(
										/* translators: %s: link to the Language tab */
										esc_html__( 'These texts are configured per language. Switch to the %s tab to edit them — the bot name is the title at the top of the chat window, so that is where your brand name goes.', 'aihouse' ),
										'<a href="#tab-language" data-mybot-tab="language">' . esc_html__( 'Language', 'aihouse' ) . '</a>'
									);
									?>
								</p>
							</td>
						</tr>
					</table>
				</div>

				<!-- Section: Get started -->
				<?php
				/*
				 * One screen that answers "what is left to do?".
				 *
				 * A new administrator sees seven tabs and no way to tell a required field from a tuning knob.
				 * The measurements this screen reports already existed — `Test connection`, `Index knowledge`,
				 * `Look this up` and the knowledge lock card — but a measurement is only useful if it is read
				 * at the moment it matters, and a new user has no reason to go looking for it.
				 *
				 * Three rules shaped this panel:
				 *   1. Each state is COMPUTED, never promised. The server renders what it can prove from the
				 *      stored settings (a key is configured, content carries a fingerprint, the lock is on).
				 *      A first visit costs no API call at all: nothing here runs a test by itself.
				 *   2. Nothing is DUPLICATED. The three connection fields live here and only here, because two
				 *      inputs with the same name in one form are two sources of truth, and which one wins
				 *      depends on the order they appear in the document (docs/08 muc 6.48, guard R3/R4).
				 *   3. The lock is named out loud. A fresh install arrives with the knowledge lock ON, so the
				 *      bot refuses every question until content exists or the lock is switched off — the
				 *      single most likely reason a new user concludes "this plugin is broken" (muc 6.45).
				 */
				$mybot_llm_provider = isset( $mybot_options['llm_provider'] ) ? (string) $mybot_options['llm_provider'] : 'openai';
				$mybot_llm_key      = $settings->provider_key( $mybot_llm_provider );
				$mybot_lock         = MYBOT_Knowledge_Lock::status();
				$mybot_coverage     = mybot()->indexer->fingerprint_coverage();
				$mybot_published    = (int) $mybot_coverage['published'];
				$mybot_indexed      = (int) $mybot_coverage['indexed'];
				$mybot_pending      = isset( $mybot_progress['pending'] ) ? (int) $mybot_progress['pending'] : 0;

				$mybot_states = array(
					'ai'      => array(
						'state' => '' !== $mybot_llm_key ? 'ok' : 'todo',
						'note'  => '' !== $mybot_llm_key
							? __( 'A key is saved for this provider. Press the button to prove it answers, and to try the model.', 'aihouse' )
							: __( 'No key yet for this provider. Paste one above: it is checked as soon as you paste it, and saved when the provider accepts it.', 'aihouse' ),
					),
					'content' => array(
						'state' => $mybot_pending > 0 ? 'warn' : ( $mybot_indexed > 0 ? 'ok' : 'todo' ),
						'note'  => $mybot_pending > 0
							? sprintf(
								/* translators: %s: number of jobs waiting in the queue */
								__( 'The queue is still working: %s job(s) waiting. Leave this page open, or visit the site a few times so WP-Cron can run.', 'aihouse' ),
								number_format_i18n( $mybot_pending )
							)
							: ( $mybot_indexed > 0
								? __( 'Your content carries an indexing fingerprint, so the assistant can find it.', 'aihouse' )
								: __( 'Nothing is indexed yet, so the assistant can only answer from what it already knows.', 'aihouse' ) ),
					),
					'verify'  => array(
						'state' => ( $mybot_indexed > 0 && $mybot_pending < 1 ) ? 'ok' : 'todo',
						'note'  => ( $mybot_indexed > 0 && $mybot_pending < 1 )
							? __( 'Ready to search. This is the check that matters: it proves the knowledge base can find your own words.', 'aihouse' )
							: __( 'Index your content first — this step searches what step 2 stored.', 'aihouse' ),
					),
					'policy'  => array(
						'state' => ! empty( $mybot_lock['active'] ) ? ( $mybot_indexed > 0 ? 'ok' : 'warn' ) : 'todo',
						'note'  => ! empty( $mybot_lock['active'] )
							? ( $mybot_indexed > 0
								? __( 'The knowledge lock is ON and there is content to answer from, so the assistant stays inside your website and spends no tokens on outside questions.', 'aihouse' )
								: __( '⚠️ The knowledge lock is ON and nothing is indexed yet, so the bot refuses EVERY question — including "hello". Index your content above.', 'aihouse' ) )
							: __( 'The knowledge lock is off, so the assistant may answer from the model\'s general knowledge. Nothing on this screen switches it on: the switch is a file on your server, described on the Knowledge lock card below.', 'aihouse' ),
					),
				);
				?>
				<div class="mybot-tab-panel" data-mybot-panel="start">
					<p class="description">
						<?php esc_html_e( 'Four things stand between a fresh install and a working assistant. Each one below says whether it is done, and what to do if it is not — and nothing on this screen runs a test by itself, so opening it costs nothing.', 'aihouse' ); ?>
					</p>

					<div class="mybot-steps">
						<?php
						$mybot_step_labels = array(
							'ai'      => __( 'Connect an AI provider', 'aihouse' ),
							'content' => __( 'Give the assistant something to answer from', 'aihouse' ),
							'verify'  => __( 'Prove the knowledge base can be searched', 'aihouse' ),
							'policy'  => __( 'Decide what it may answer from', 'aihouse' ),
						);
						$mybot_step_no     = 0;
						?>

						<div class="mybot-step mybot-step--<?php echo esc_attr( $mybot_states['ai']['state'] ); ?>" id="mybot-step-ai">
							<div class="mybot-step__head">
								<span class="mybot-step__no"><?php echo esc_html( number_format_i18n( ++$mybot_step_no ) ); ?></span>
								<strong class="mybot-step__title"><?php echo esc_html( $mybot_step_labels['ai'] ); ?></strong>
								<span class="mybot-step__light" data-mybot-step-light="ai" role="status" aria-live="polite"></span>
							</div>
							<p class="mybot-step__note" data-mybot-step-note="ai"><?php echo esc_html( $mybot_states['ai']['note'] ); ?></p>
							<table class="form-table" role="presentation">
								<?php
								mybot_field_select(
									'llm_provider',
									__( 'Provider', 'aihouse' ),
									__( 'OpenRouter offers free models — a good fit if you do not want to pay for AI yet.', 'aihouse' ),
									$mybot_options,
									MYBOT_LLM_Factory::options()
								);
								?>
								<?php
								/*
								 * One visible API key field, following the Provider dropdown above.
								 *
								 * All three inputs stay in the form and are only hidden when they do not match
								 * the selected provider. A hidden input still submits, and an empty value means
								 * "keep the stored key", so switching providers back and forth never loses a key.
								 */
								?>
								<tr>
									<th scope="row"><?php esc_html_e( 'API key', 'aihouse' ); ?></th>
									<td>
										<?php
										foreach ( MYBOT_LLM_Factory::options() as $mybot_pid => $mybot_plabel ) :
											$mybot_stored = isset( $mybot_options['provider_keys'][ $mybot_pid ] ) ? $mybot_options['provider_keys'][ $mybot_pid ] : '';
											$mybot_mask   = '' === $mybot_stored ? '' : MYBOT_Crypto::mask( MYBOT_Crypto::decrypt( $mybot_stored ) );
											?>
											<div class="mybot-provider-key" data-provider="<?php echo esc_attr( $mybot_pid ); ?>" hidden>
												<input type="password" id="mybot-key-<?php echo esc_attr( $mybot_pid ); ?>"
													name="<?php echo esc_attr( MYBOT_OPTION_KEY ); ?>[provider_keys][<?php echo esc_attr( $mybot_pid ); ?>]"
													value="" class="regular-text" autocomplete="new-password"
													placeholder="<?php echo esc_attr( '' === $mybot_mask ? __( 'Not configured', 'aihouse' ) : $mybot_mask ); ?>" />

												<?php if ( 'openrouter' === $mybot_pid ) : ?>
													<p class="description">
														<?php
														printf(
															/* translators: %s: URL where the key can be created */
															esc_html__( 'Get a key at %s. Accounts that have never purchased credits are limited to 20 requests per minute and 50 per day on free models.', 'aihouse' ),
															'<a href="https://openrouter.ai/keys" target="_blank" rel="noopener noreferrer">openrouter.ai/keys</a>'
														);
														?>
													</p>
												<?php else : ?>
													<p class="description"><?php esc_html_e( 'Leave empty to keep the current value. You can define a constant in wp-config.php instead of storing it in the database.', 'aihouse' ); ?></p>
												<?php endif; ?>

												<p class="description mybot-key-hint">
													<?php esc_html_e( 'This key is checked as soon as you paste it, and saved when the provider accepts it — no need to press Save first.', 'aihouse' ); ?>
												</p>
											</div>
										<?php endforeach; ?>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="mybot-llm-model"><?php esc_html_e( 'Model', 'aihouse' ); ?></label></th>
									<td>
										<input type="text" id="mybot-llm-model" name="<?php echo esc_attr( MYBOT_OPTION_KEY ); ?>[llm_model]"
											value="<?php echo esc_attr( $mybot_options['llm_model'] ); ?>" class="regular-text" />
										<?php
										/*
										 * "Load free models" doubles as the generic button: it is the only model
										 * button for providers whose catalogue is not split into free and paid.
										 * The paid button declares which provider it belongs to, so the script
										 * can hide it and relabel this one without hard-coding a provider name.
										 */
										?>
										<button type="button" class="button" id="mybot-load-models" data-mybot-action="models"><?php esc_html_e( 'Load free models', 'aihouse' ); ?></button>
										<button type="button" class="button" id="mybot-load-models-paid" data-mybot-action="models-paid" data-mybot-provider="openrouter"><?php esc_html_e( 'Load paid models', 'aihouse' ); ?></button>

										<?php
										/*
										 * Real selects, not datalists. A datalist is an autocomplete hint: it stays
										 * invisible until the field is focused and typed into, and Safari does not
										 * support it at all, so "Load free models" looked like it did nothing.
										 * Each picker is revealed once its own list has loaded, and choosing from
										 * one fills the text field above, so typing an ID by hand still works.
										 */
										?>
										<select id="mybot-model-picker-free" class="regular-text" aria-label="<?php echo esc_attr__( 'Free models loaded from OpenRouter', 'aihouse' ); ?>" hidden>
											<option value=""><?php esc_html_e( 'Pick a loaded model…', 'aihouse' ); ?></option>
										</select>
										<select id="mybot-model-picker-paid" class="regular-text" aria-label="<?php echo esc_attr__( 'Paid models loaded from OpenRouter', 'aihouse' ); ?>" hidden>
											<option value=""><?php esc_html_e( 'Pick a loaded model…', 'aihouse' ); ?></option>
										</select>

										<p class="description" id="mybot-model-status" role="status" aria-live="polite"></p>
										<p class="description">
											<?php esc_html_e( 'OpenAI: gpt-4o-mini · Gemini: gemini-2.0-flash · OpenRouter: load the free or the paid list, then pick one. A model ID can always be typed by hand. Picking a model tries it with a real message.', 'aihouse' ); ?>
										</p>
									</td>
								</tr>
							</table>
							<p class="mybot-actions">
								<button type="button" class="button button-primary" data-mybot-action="test"><?php esc_html_e( 'Test connection', 'aihouse' ); ?></button>
							</p>
						</div>

						<div class="mybot-step mybot-step--<?php echo esc_attr( $mybot_states['content']['state'] ); ?>" id="mybot-step-content">
							<div class="mybot-step__head">
								<span class="mybot-step__no"><?php echo esc_html( number_format_i18n( ++$mybot_step_no ) ); ?></span>
								<strong class="mybot-step__title"><?php echo esc_html( $mybot_step_labels['content'] ); ?></strong>
								<span class="mybot-step__light" data-mybot-step-light="content" role="status" aria-live="polite"></span>
							</div>
							<p class="mybot-step__note" data-mybot-step-note="content"><?php echo esc_html( $mybot_states['content']['note'] ); ?></p>
							<p class="description">
								<?php
								printf(
									/* translators: 1: indexed items, 2: published items */
									esc_html__( '%1$s of %2$s published items carry a fingerprint.', 'aihouse' ),
									'<strong id="mybot-start-indexed">' . esc_html( number_format_i18n( $mybot_indexed ) ) . '</strong>',
									'<strong>' . esc_html( number_format_i18n( $mybot_published ) ) . '</strong>'
								);
								?>
								<?php if ( empty( $mybot_coverage['complete'] ) ) : ?>
									<br /><em><?php esc_html_e( 'This is a partial count: the check stops after 2000 items so the page stays fast.', 'aihouse' ); ?></em>
								<?php endif; ?>
							</p>
							<p class="mybot-actions">
								<button type="button" class="button button-primary" data-mybot-action="index"><?php esc_html_e( 'Index knowledge', 'aihouse' ); ?></button>
								<a class="button" href="#tab-rag" data-mybot-tab="rag"><?php esc_html_e( 'Add content or a file', 'aihouse' ); ?></a>
							</p>
							<p class="description">
								<?php esc_html_e( 'This queues one background job per batch and returns immediately. The queue runs on WP-Cron, so visit the site a few times if nothing seems to happen.', 'aihouse' ); ?>
							</p>
						</div>

						<div class="mybot-step mybot-step--<?php echo esc_attr( $mybot_states['verify']['state'] ); ?>" id="mybot-step-verify">
							<div class="mybot-step__head">
								<span class="mybot-step__no"><?php echo esc_html( number_format_i18n( ++$mybot_step_no ) ); ?></span>
								<strong class="mybot-step__title"><?php echo esc_html( $mybot_step_labels['verify'] ); ?></strong>
								<span class="mybot-step__light" data-mybot-step-light="verify" role="status" aria-live="polite"></span>
							</div>
							<p class="mybot-step__note" data-mybot-step-note="verify"><?php echo esc_html( $mybot_states['verify']['note'] ); ?></p>
							<p class="mybot-actions">
								<label class="screen-reader-text" for="mybot-start-lookup"><?php esc_html_e( 'Question to look up', 'aihouse' ); ?></label>
								<input type="text" id="mybot-start-lookup" class="regular-text" value="" placeholder="<?php esc_attr_e( 'Ask something that is written on your site', 'aihouse' ); ?>" />
								<button type="button" class="button" data-mybot-action="start-lookup"><?php esc_html_e( 'Look this up', 'aihouse' ); ?></button>
							</p>
							<p class="description">
								<?php esc_html_e( 'A question the knowledge base can answer should come back with a score above your Minimum score, and the source it came from. If nothing clears the threshold, the wording is not in your content — try the words your pages actually use.', 'aihouse' ); ?>
							</p>
						</div>

						<div class="mybot-step mybot-step--<?php echo esc_attr( $mybot_states['policy']['state'] ); ?>" id="mybot-step-policy">
							<div class="mybot-step__head">
								<span class="mybot-step__no"><?php echo esc_html( number_format_i18n( ++$mybot_step_no ) ); ?></span>
								<strong class="mybot-step__title"><?php echo esc_html( $mybot_step_labels['policy'] ); ?></strong>
								<span class="mybot-step__light" data-mybot-step-light="policy" role="status" aria-live="polite"></span>
							</div>
							<p class="mybot-step__note" data-mybot-step-note="policy"><?php echo esc_html( $mybot_states['policy']['note'] ); ?></p>
							<p class="description">
								<?php
								printf(
									/* translators: %s: link to the Knowledge lock card */
									esc_html__( 'This step has no switch on purpose. The knowledge lock is a file on your server, and %s below shows its path and its current state — nothing in this plugin writes to it any more.', 'aihouse' ),
									'<a href="#mybot-lock-card">' . esc_html__( 'the Knowledge lock card', 'aihouse' ) . '</a>'
								);
								?>
							</p>
						</div>
					</div>

					<p class="description">
						<?php esc_html_e( 'Working through these four steps is the whole setup. Everything on the other tabs has a working default and can be left alone until you want to change it.', 'aihouse' ); ?>
					</p>

					<div id="mybot-start-log" class="mybot-log" role="status" aria-live="polite"></div>
				</div>

				<!-- Tab: Language -->
				<div class="mybot-tab-panel" data-mybot-panel="language" hidden>
					<p class="description">
						<?php esc_html_e( 'Visitors pick a language inside the chat widget, and the bot answers in it.', 'aihouse' ); ?>
					</p>

					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Enabled languages', 'aihouse' ); ?></th>
							<td>
								<fieldset>
									<?php
									foreach ( MYBOT_Languages::supported() as $mybot_code => $mybot_label ) {
										printf(
											'<label style="display:inline-block;min-width:170px;margin-bottom:6px;"><input type="checkbox" name="%1$s[languages][]" value="%2$s" %3$s /> %4$s <code>%2$s</code></label>',
											esc_attr( MYBOT_OPTION_KEY ),
											esc_attr( $mybot_code ),
											checked( in_array( $mybot_code, $mybot_enabled, true ), true, false ),
											esc_html( $mybot_label )
										);
									}
									?>
									<p class="description"><?php esc_html_e( 'Enable at least one language. The switcher appears only when two or more are enabled.', 'aihouse' ); ?></p>
								</fieldset>
							</td>
						</tr>
						<?php
						mybot_field_select(
							'default_language',
							__( 'Default language', 'aihouse' ),
							__( 'Used when the visitor has not chosen, and as the fallback for empty fields.', 'aihouse' ),
							$mybot_options,
							MYBOT_Languages::supported()
						);
						?>
						<tr>
							<th scope="row"><?php esc_html_e( 'Show the switcher', 'aihouse' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( MYBOT_OPTION_KEY ); ?>[show_language_switch]" value="1" <?php checked( ! empty( $mybot_options['show_language_switch'] ) ); ?> />
									<?php esc_html_e( 'Let visitors switch language in the chat widget', 'aihouse' ); ?>
								</label>
							</td>
						</tr>
					</table>

					<?php foreach ( $mybot_enabled as $mybot_code ) : ?>
						<?php $mybot_fields = isset( $mybot_options['lang_strings'][ $mybot_code ] ) ? $mybot_options['lang_strings'][ $mybot_code ] : array(); ?>
						<h3 class="mybot-lang-heading">
							<?php echo esc_html( MYBOT_Languages::supported()[ $mybot_code ] ); ?>
							<code><?php echo esc_html( $mybot_code ); ?></code>
							<?php if ( $mybot_code === $mybot_default ) : ?>
								<span class="mybot-badge"><?php esc_html_e( 'default', 'aihouse' ); ?></span>
							<?php endif; ?>
						</h3>
						<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><label for="mybot-<?php echo esc_attr( $mybot_code ); ?>-bot-name"><?php esc_html_e( 'Bot name', 'aihouse' ); ?></label></th>
								<td>
									<input type="text" id="mybot-<?php echo esc_attr( $mybot_code ); ?>-bot-name"
										name="<?php echo esc_attr( MYBOT_OPTION_KEY ); ?>[lang_strings][<?php echo esc_attr( $mybot_code ); ?>][bot_name]"
										value="<?php echo esc_attr( isset( $mybot_fields['bot_name'] ) ? $mybot_fields['bot_name'] : '' ); ?>" class="regular-text" />
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="mybot-<?php echo esc_attr( $mybot_code ); ?>-welcome"><?php esc_html_e( 'Welcome message', 'aihouse' ); ?></label></th>
								<td>
									<textarea id="mybot-<?php echo esc_attr( $mybot_code ); ?>-welcome" rows="2" class="large-text"
										name="<?php echo esc_attr( MYBOT_OPTION_KEY ); ?>[lang_strings][<?php echo esc_attr( $mybot_code ); ?>][welcome]"><?php echo esc_textarea( isset( $mybot_fields['welcome'] ) ? $mybot_fields['welcome'] : '' ); ?></textarea>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="mybot-<?php echo esc_attr( $mybot_code ); ?>-placeholder"><?php esc_html_e( 'Input placeholder', 'aihouse' ); ?></label></th>
								<td>
									<input type="text" id="mybot-<?php echo esc_attr( $mybot_code ); ?>-placeholder"
										name="<?php echo esc_attr( MYBOT_OPTION_KEY ); ?>[lang_strings][<?php echo esc_attr( $mybot_code ); ?>][placeholder]"
										value="<?php echo esc_attr( isset( $mybot_fields['placeholder'] ) ? $mybot_fields['placeholder'] : '' ); ?>" class="regular-text" />
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="mybot-<?php echo esc_attr( $mybot_code ); ?>-launcher-label"><?php esc_html_e( 'Text on the chat button', 'aihouse' ); ?></label></th>
								<td>
									<input type="text" id="mybot-<?php echo esc_attr( $mybot_code ); ?>-launcher-label"
										name="<?php echo esc_attr( MYBOT_OPTION_KEY ); ?>[lang_strings][<?php echo esc_attr( $mybot_code ); ?>][launcher_label]"
										value="<?php echo esc_attr( isset( $mybot_fields['launcher_label'] ) ? $mybot_fields['launcher_label'] : '' ); ?>" class="regular-text" />
									<p class="description"><?php esc_html_e( 'Shown on the floating button, for example "Contact us". Leave it empty and the button is drawn as a plain round icon — which is what a site that never fills this in keeps seeing.', 'aihouse' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="mybot-<?php echo esc_attr( $mybot_code ); ?>-teaser-text"><?php esc_html_e( 'Invitation bubble', 'aihouse' ); ?></label></th>
								<td>
									<textarea id="mybot-<?php echo esc_attr( $mybot_code ); ?>-teaser-text" rows="2" class="large-text"
										name="<?php echo esc_attr( MYBOT_OPTION_KEY ); ?>[lang_strings][<?php echo esc_attr( $mybot_code ); ?>][teaser_text]"><?php echo esc_textarea( isset( $mybot_fields['teaser_text'] ) ? $mybot_fields['teaser_text'] : '' ); ?></textarea>
									<p class="description"><?php esc_html_e( 'A short invitation shown next to the button after a few seconds, for example "Need help? Ask us anything." It appears once per visitor: closing it, or opening the chat, retires it for good. It is off until you set a delay on the General tab.', 'aihouse' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="mybot-<?php echo esc_attr( $mybot_code ); ?>-prompt"><?php esc_html_e( 'System prompt', 'aihouse' ); ?></label></th>
								<td>
									<textarea id="mybot-<?php echo esc_attr( $mybot_code ); ?>-prompt" rows="3" class="large-text"
										name="<?php echo esc_attr( MYBOT_OPTION_KEY ); ?>[lang_strings][<?php echo esc_attr( $mybot_code ); ?>][system_prompt]"><?php echo esc_textarea( isset( $mybot_fields['system_prompt'] ) ? $mybot_fields['system_prompt'] : '' ); ?></textarea>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="mybot-<?php echo esc_attr( $mybot_code ); ?>-instruction"><?php esc_html_e( 'Language instruction', 'aihouse' ); ?></label></th>
								<td>
									<textarea id="mybot-<?php echo esc_attr( $mybot_code ); ?>-instruction" rows="2" class="large-text"
										placeholder="<?php echo esc_attr( $mybot_languages->instruction( $mybot_code ) ); ?>"
										name="<?php echo esc_attr( MYBOT_OPTION_KEY ); ?>[lang_strings][<?php echo esc_attr( $mybot_code ); ?>][instruction]"><?php echo esc_textarea( isset( $mybot_fields['instruction'] ) ? $mybot_fields['instruction'] : '' ); ?></textarea>
									<p class="description"><?php esc_html_e( 'Forces the LLM to answer in this language. Leave empty to use the default shown in the field hint.', 'aihouse' ); ?></p>
								</td>
							</tr>
						</table>
					<?php endforeach; ?>

					<p class="description">
						<?php esc_html_e( 'Enable a language and save settings to reveal its content fields.', 'aihouse' ); ?>
					</p>
				</div>

				<!-- Tab: LLM -->
				<!-- Tab: AI tuning -->
				<div class="mybot-tab-panel" data-mybot-panel="llm" hidden>
					<?php
					/*
					 * Provider, API key and model moved to Get started, and they are NOT repeated here.
					 *
					 * Two inputs with the same name in one form are two sources of truth: both are submitted and
					 * whichever appears last in the document wins, which is invisible in the interface and
					 * depends on markup order. So each field has exactly one home; this tab keeps the values a
					 * working site may want to tune, and points at the screen that holds the connection.
					 * `tools/check-settings-tabs.mjs` rules R3/R4 exist for exactly this (docs/08 muc 6.48).
					 */
					?>
					<p class="description">
						<?php
						printf(
							/* translators: %s: link to the Get started tab */
							esc_html__( 'The provider, the API key and the model are on the %s tab, because they belong with "get this working". Everything below has a working default — change it only if you know why.', 'aihouse' ),
							'<a href="#tab-start" data-mybot-tab="start">' . esc_html__( 'Get started', 'aihouse' ) . '</a>'
						);
						?>
					</p>
					<table class="form-table" role="presentation">
						<?php
						mybot_field_number( 'llm_timeout', __( 'Timeout (seconds)', 'aihouse' ), __( '20 seconds maximum. On shared hosting, 8 is a good value.', 'aihouse' ), $mybot_options, 3, 20 );
						mybot_field_number( 'llm_max_tokens', __( 'Max tokens', 'aihouse' ), __( 'Maximum length of the reply.', 'aihouse' ), $mybot_options, 64, 4096 );
						mybot_field_number( 'cache_ttl', __( 'Answer cache (seconds)', 'aihouse' ), __( 'Set to 0 to disable. This is the single most effective way to cut load.', 'aihouse' ), $mybot_options, 0, 86400 );
						?>
						<tr>
							<th scope="row"><label for="mybot-system-prompt"><?php esc_html_e( 'Default system prompt', 'aihouse' ); ?></label></th>
							<td>
								<textarea id="mybot-system-prompt" name="<?php echo esc_attr( MYBOT_OPTION_KEY ); ?>[system_prompt]" rows="4" class="large-text"><?php echo esc_textarea( $mybot_options['system_prompt'] ); ?></textarea>
								<p class="description"><?php esc_html_e( 'Used only when the matching language has no instruction of its own on the Language tab.', 'aihouse' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="mybot-fallback"><?php esc_html_e( 'Fallback reply', 'aihouse' ); ?></label></th>
							<td>
								<textarea id="mybot-fallback" name="<?php echo esc_attr( MYBOT_OPTION_KEY ); ?>[fallback_message]" rows="2" class="large-text"><?php echo esc_textarea( $mybot_options['fallback_message'] ); ?></textarea>
								<p class="description"><?php esc_html_e( 'Used when the AI provider fails or the circuit breaker is open.', 'aihouse' ); ?></p>
							</td>
						</tr>
					</table>
				</div>

				<!-- Tab: RAG -->
				<div class="mybot-tab-panel" data-mybot-panel="rag" hidden>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Enable the RAG branch', 'aihouse' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( MYBOT_OPTION_KEY ); ?>[rag_enabled]" value="1" <?php checked( ! empty( $mybot_options['rag_enabled'] ) ); ?> />
									<?php esc_html_e( 'Look up your knowledge base before answering', 'aihouse' ); ?>
								</label>
							</td>
						</tr>
						<?php
						mybot_field_select(
							'rag_mode',
							__( 'When to use RAG', 'aihouse' ),
							__( '"Automatic" is the most cost-effective: it only searches when the question looks like it needs knowledge.', 'aihouse' ),
							$mybot_options,
							array(
								'auto'   => __( 'Automatic (recommended)', 'aihouse' ),
								'always' => __( 'Always', 'aihouse' ),
								'never'  => __( 'Never', 'aihouse' ),
							)
						);
						mybot_field_select( 'embedding_provider', __( 'Embedding provider', 'aihouse' ), '', $mybot_options, MYBOT_LLM_Factory::embedding_options() );
						mybot_field_text( 'embedding_model', __( 'Embedding model', 'aihouse' ), __( 'OpenAI: text-embedding-3-small (1536 dimensions) · Gemini: text-embedding-004 (768 dimensions) · OpenRouter: namespaced IDs such as openai/text-embedding-3-small. The vector column in your database must match the model you pick.', 'aihouse' ), $mybot_options );
						mybot_field_secret( 'embedding_api_key', __( 'Embedding API key', 'aihouse' ), __( 'Leave empty to reuse the key of the embedding provider selected above — not the chat key.', 'aihouse' ), $settings );
						echo '<tr><td colspan="2"><hr /></td></tr>';
						mybot_field_select( 'vector_store', __( 'Vector store', 'aihouse' ), __( 'Supabase is the tidiest option: it stores vectors and can hold logs too.', 'aihouse' ), $mybot_options, MYBOT_Vector_Factory::options() );
						mybot_field_text( 'vector_url', __( 'Vector store URL', 'aihouse' ), __( 'Supabase: https://abc.supabase.co — Pinecone: index host — Qdrant: cluster URL.', 'aihouse' ), $mybot_options );
						mybot_field_secret( 'vector_key', __( 'Vector store API key', 'aihouse' ), '', $settings );
						mybot_field_text( 'vector_namespace', __( 'Namespace', 'aihouse' ), __( 'Used to separate data between sites. Applies to Pinecone and Qdrant only.', 'aihouse' ), $mybot_options );
						?>
						<?php
						/*
						 * The six tuning knobs are still here, and still submit: the disclosure is a checkbox
						 * plus a label, not <details>, because this panel is inside one big <form> — putting an
						 * element between the form and its inputs would silently drop those inputs on save for
						 * everyone who never opened the block. Closed by default: a new administrator has no
						 * reason to touch chunk size, and every reason to be able to find the four things that
						 * actually matter (see the Get started tab).
						 */
						?>
						<tr>
							<th scope="row"><?php esc_html_e( 'Retrieval tuning', 'aihouse' ); ?></th>
							<td>
								<div class="mybot-advanced">
									<input type="checkbox" id="mybot-rag-advanced" />
									<label for="mybot-rag-advanced"><?php esc_html_e( 'Show the tuning options (leave these alone unless something is wrong)', 'aihouse' ); ?></label>
									<div class="mybot-advanced__body">
										<table class="form-table" role="presentation">
											<?php
											mybot_field_number( 'rag_top_k', __( 'Chunks to retrieve', 'aihouse' ), __( 'More chunks means more tokens. 4 is a sensible default.', 'aihouse' ), $mybot_options, 1, 12 );
											mybot_field_decimal( 'rag_min_score', __( 'Minimum score', 'aihouse' ), __( 'How similar a chunk must be before it is used. Lower it (0.3 is a good start) when the bot answers without citing your content; raise it when it cites pages that are not relevant.', 'aihouse' ), $mybot_options, 0, 1 );
											mybot_field_number( 'chunk_size', __( 'Chunk size', 'aihouse' ), __( 'Characters per chunk when splitting content.', 'aihouse' ), $mybot_options, 400, 4000 );
											mybot_field_number( 'chunk_overlap', __( 'Overlap', 'aihouse' ), __( 'Characters repeated between two adjacent chunks.', 'aihouse' ), $mybot_options, 0, 800 );
											mybot_field_number( 'index_batch_size', __( 'Items per batch', 'aihouse' ), __( 'Items processed in one background job.', 'aihouse' ), $mybot_options, 5, 50 );
											mybot_field_number( 'rag_max_context', __( 'Maximum context characters', 'aihouse' ), __( 'How much retrieved text may be sent to the model at once. Raise it only if answers miss details that are in your content.', 'aihouse' ), $mybot_options, 1000, 20000 );
											?>
										</table>
									</div>
								</div>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Conversation log', 'aihouse' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( MYBOT_OPTION_KEY ); ?>[supabase_logging]" value="1" <?php checked( ! empty( $mybot_options['supabase_logging'] ) ); ?> />
									<?php esc_html_e( 'Also copy conversations to Supabase', 'aihouse' ); ?>
								</label>
								<p class="description">
									<?php esc_html_e( 'WordPress always keeps the full log; this adds a second copy in the same Supabase project as the vectors, so the log can be read and queried from outside WordPress. Requires the table and the unique index from sql/supabase-schema.sql. It uses the vector store URL and key above, so it needs the service_role key. Visitor messages leave your WordPress database — only switch this on if that is acceptable for your site.', 'aihouse' ); ?>
								</p>
								<?php
								$mybot_log_attempts = isset( $mybot_options['supabase_logging_attempts'] ) ? (int) $mybot_options['supabase_logging_attempts'] : 0;
								$mybot_log_error    = isset( $mybot_options['supabase_logging_error'] ) ? (string) $mybot_options['supabase_logging_error'] : '';

								if ( '' !== $mybot_log_error ) :
									?>
									<p class="mybot-alert mybot-alert--error">
										<strong><?php esc_html_e( 'Supabase log mirror problem:', 'aihouse' ); ?></strong><br />
										<?php echo esc_html( $mybot_log_error ); ?>
										<?php if ( $mybot_log_attempts >= MYBOT_Supabase_Log::MAX_ATTEMPTS ) : ?>
											<br /><em><?php esc_html_e( 'It is switched off now. The conversation log in WordPress is unaffected.', 'aihouse' ); ?></em>
										<?php endif; ?>
									</p>
									<?php
								endif;
								?>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Customer requests', 'aihouse' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( MYBOT_OPTION_KEY ); ?>[supabase_requests]" value="1" <?php checked( ! empty( $mybot_options['supabase_requests'] ) ); ?> />
									<?php esc_html_e( 'Also copy customer requests to Supabase', 'aihouse' ); ?>
								</label>
								<p class="description">
									<?php esc_html_e( 'Separate from the conversation log, because these rows contain the customer\'s name, email address and phone number. WordPress always keeps every request; this adds a second copy in the same Supabase project, requires the mybot_requests table from sql/supabase-schema.sql, and uses the service_role key. Switching this on sends personal data to a third party — only do it if that is acceptable for your site and your privacy policy says so.', 'aihouse' ); ?>
								</p>
								<?php
								$mybot_requests_attempts = isset( $mybot_options['supabase_requests_attempts'] ) ? (int) $mybot_options['supabase_requests_attempts'] : 0;
								$mybot_requests_error    = isset( $mybot_options['supabase_requests_error'] ) ? (string) $mybot_options['supabase_requests_error'] : '';

								if ( '' !== $mybot_requests_error ) :
									?>
									<p class="mybot-alert mybot-alert--error">
										<strong><?php esc_html_e( 'Supabase request mirror problem:', 'aihouse' ); ?></strong><br />
										<?php echo esc_html( $mybot_requests_error ); ?>
										<?php if ( $mybot_requests_attempts >= MYBOT_Supabase_Requests::MAX_ATTEMPTS ) : ?>
											<br /><em><?php esc_html_e( 'It is switched off now. Every request is still in WordPress.', 'aihouse' ); ?></em>
										<?php endif; ?>
									</p>
									<?php
								endif;
								?>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Content types to index', 'aihouse' ); ?></th>
							<td>
								<?php
								$mybot_types = get_post_types( array( 'public' => true ), 'objects' );

								foreach ( $mybot_types as $mybot_type ) {
									printf(
										'<label style="margin-right:14px;"><input type="checkbox" name="%1$s[index_post_types][]" value="%2$s" %3$s /> %4$s</label>',
										esc_attr( MYBOT_OPTION_KEY ),
										esc_attr( $mybot_type->name ),
										checked( in_array( $mybot_type->name, (array) $mybot_options['index_post_types'], true ), true, false ),
										esc_html( $mybot_type->labels->name )
									);
								}
								?>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'When the bot cannot answer', 'aihouse' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( MYBOT_OPTION_KEY ); ?>[support_enabled]" value="1" <?php checked( ! empty( $mybot_options['support_enabled'] ) ); ?> />
									<?php esc_html_e( 'Ask the visitor for an email address and save the question for a human', 'aihouse' ); ?>
								</label>
								<p class="description">
									<?php esc_html_e( 'Shown inside the chat when the knowledge base has nothing to answer with, or when the model says it does not have the information. The question, the reply that failed and the contact details are stored in WordPress and listed below. How that question reaches a human — email or webhook — is configured on the Connections tab.', 'aihouse' ); ?>
								</p>
							</td>
						</tr>
					</table>
				</div>

				<!-- Tab: Connections -->
				<?php
				/*
				 * Outbound integrations live on their own tab, not inside RAG.
				 *
				 * Where the visitor's unanswered question GOES is a different question from how the
				 * knowledge base is searched, and it was buried in the middle of the RAG table where
				 * nobody looking for "where do the notifications go" would scroll. Keeping the two
				 * apart is also what makes the next integration cheap to add: a new connection is a
				 * new row here, and saying "no third party at all" in one sentence becomes possible,
				 * because everything that leaves the site is on one screen.
				 */
				?>
				<div class="mybot-tab-panel" data-mybot-panel="connections" hidden>
					<p class="description">
						<?php esc_html_e( 'Every way this plugin sends something OUT of your WordPress site, in one place. Nothing here is required: leave all of it empty and the assistant still works — it stores the conversation in WordPress and sends nothing anywhere.', 'aihouse' ); ?>
					</p>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Notifications', 'aihouse' ); ?></th>
							<td>
								<p>
									<label>
										<input type="checkbox" name="<?php echo esc_attr( MYBOT_OPTION_KEY ); ?>[support_notify_email]" value="1" <?php checked( ! empty( $mybot_options['support_notify_email'] ) ); ?> />
										<?php esc_html_e( 'Email me when a new question arrives', 'aihouse' ); ?>
									</label>
								</p>
								<p>
									<label for="mybot-support-notify-to" class="screen-reader-text"><?php esc_html_e( 'Notification addresses', 'aihouse' ); ?></label>
									<input type="text" id="mybot-support-notify-to" class="regular-text" name="<?php echo esc_attr( MYBOT_OPTION_KEY ); ?>[support_notify_to]" value="<?php echo esc_attr( isset( $mybot_options['support_notify_to'] ) ? (string) $mybot_options['support_notify_to'] : '' ); ?>" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>" />
								</p>
								<p class="description">
									<?php esc_html_e( 'One or more addresses, separated by commas. Leave empty to use the site administrator address. ⚠️ On shared hosting wp_mail is often blocked or lands in spam — if no email arrives, set up an SMTP plugin, or use the webhook below, which does not depend on your mail server at all.', 'aihouse' ); ?>
								</p>
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label for="mybot-support-webhook"><?php esc_html_e( 'Webhook URL', 'aihouse' ); ?></label>
							</th>
							<td>
								<input type="url" id="mybot-support-webhook" class="regular-text" name="<?php echo esc_attr( MYBOT_OPTION_KEY ); ?>[support_webhook_url]" value="<?php echo esc_attr( isset( $mybot_options['support_webhook_url'] ) ? (string) $mybot_options['support_webhook_url'] : '' ); ?>" placeholder="https://n8n.example.com/webhook/mybot-support" />
								<p class="description">
									<?php esc_html_e( 'AI House POSTs the request as JSON to this URL. In n8n add a Webhook node, copy its Production URL here, then let the workflow deliver the message to Slack, Telegram, Zalo, a Google Sheet, a CRM — anything. A failing webhook is recorded on the request and never blocks the visitor. Works with n8n, Zapier or Make.', 'aihouse' ); ?>
								</p>
								<p class="description">
									<?php esc_html_e( 'A webhook is sent only when “Ask the visitor for an email address and save the question for a human” is switched on, under RAG (2b).', 'aihouse' ); ?>
								</p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'For developers', 'aihouse' ); ?></th>
							<td>
								<p class="description">
									<?php esc_html_e( 'The WordPress action mybot_support_request_created fires with the saved request, so a plugin can react without a webhook — and without sending the visitor’s details anywhere.', 'aihouse' ); ?>
								</p>
							</td>
						</tr>
					</table>
				</div>

				<!-- Tab: Resource protection -->
				<div class="mybot-tab-panel" data-mybot-panel="limits" hidden>
					<table class="form-table" role="presentation">
						<?php
						mybot_field_number( 'rate_limit', __( 'Questions per window', 'aihouse' ), __( 'Counted separately per visitor.', 'aihouse' ), $mybot_options, 1, 600 );
						mybot_field_number( 'rate_window', __( 'Window length (seconds)', 'aihouse' ), '', $mybot_options, 10, 3600 );
						mybot_field_number( 'circuit_failures', __( 'Failures before opening the breaker', 'aihouse' ), __( 'After this many consecutive failures, the plugin stops calling the provider.', 'aihouse' ), $mybot_options, 1, 50 );
						mybot_field_number( 'circuit_cooldown', __( 'Breaker open duration (seconds)', 'aihouse' ), __( 'It retries after this period.', 'aihouse' ), $mybot_options, 30, 3600 );
						mybot_field_number( 'log_retention_days', __( 'Keep logs (days)', 'aihouse' ), __( 'Older logs are deleted automatically every day.', 'aihouse' ), $mybot_options, 1, 365 );
						?>
						<tr>
							<th scope="row"><?php esc_html_e( 'Asynchronous logging', 'aihouse' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( MYBOT_OPTION_KEY ); ?>[async_logging]" value="1" <?php checked( ! empty( $mybot_options['async_logging'] ) ); ?> />
									<?php esc_html_e( 'Batch logs and write them via cron (recommended)', 'aihouse' ); ?>
								</label>
								<p class="description"><?php esc_html_e( 'Turning this off writes to the database on every message — slightly faster, but heavier on MySQL.', 'aihouse' ); ?></p>
							</td>
						</tr>
					</table>
				</div>

				<!-- Section: Add-ons -->
				<div class="mybot-tab-panel" data-mybot-panel="addons" hidden>
					<?php
					/*
					 * The add-ons screen became a SECTION of Settings in 1.11.0.
					 *
					 * It was a top-level menu item of its own ("AI House → Add-ons"), which put the answer to
					 * "how do I switch this add-on on?" on a different screen from every other setting —
					 * and left the menu with three entries where two describe the same plugin. The list
					 * itself is unchanged and still lives in its own file, because the reasons it was
					 * written (a refused registration must print its reason somewhere) did not change.
					 */
					require MYBOT_PLUGIN_DIR . 'admin/partials/mybot-admin-addons.php';
					?>
				</div>

				<?php
				/*
				 * One panel per add-on tab, in the same loop order as the links in the sidebar above.
				 *
				 * A callback rather than printed markup: the field helper functions in this file are available
				 * to it, and the add-on stays responsible for escaping its own input. The panel is inside the
				 * settings `<form>`, so anything an add-on prints here is saved by the same Save button as
				 * everything else — which is the whole point of putting the tab here rather than on a screen of
				 * its own.
				 */
				foreach ( $mybot_printed as $mybot_id ) {
					?>
					<div class="mybot-tab-panel" data-mybot-panel="<?php echo esc_attr( $mybot_id ); ?>" hidden>
						<?php
						foreach ( $mybot_addon_tabs as $mybot_tab ) {
							$mybot_tab_id = isset( $mybot_tab['id'] ) ? sanitize_key( (string) $mybot_tab['id'] ) : '';

							if ( $mybot_tab_id !== $mybot_id ) {
								continue;
							}

							$mybot_callback = isset( $mybot_tab['callback'] ) ? $mybot_tab['callback'] : null;

							if ( is_callable( $mybot_callback ) ) {
								call_user_func( $mybot_callback, $mybot_options );
							} else {
								printf(
									'<p class="description">%s</p>',
									esc_html__( 'This add-on declared a settings tab but no callback to fill it, so the tab is empty. That is a bug in the add-on, not in AI House.', 'aihouse' )
								);
							}
						}
						?>
					</div>
					<?php
				}
				?>

				<?php
				/*
				 * The Save button belongs to the sections that carry form fields. The Status section does
				 * not: it reports, and every control on it acts immediately over REST. A "Save settings"
				 * button under a page of read-only numbers invites a click that means nothing — the shape
				 * this project keeps recording (`6.31`). `switchTab()` in admin/js/mybot-admin.js hides
				 * this row on that one section, and `check-settings-tabs.mjs` R9 checks both halves of
				 * that arrangement are still present.
				 *
				 * `wrap` is false so the <p> is ours: the id is what the script toggles.
				 */
				?>
				<p id="mybot-save-row"><?php submit_button( __( 'Save settings', 'aihouse' ), 'primary', 'submit', false ); ?></p>
			</form>

			<!-- Section: Status — the report cards, which used to be a right-hand column -->
			<div class="mybot-tab-panel" data-mybot-panel="status" hidden>
				<div class="card">
					<h2><?php esc_html_e( 'Status', 'aihouse' ); ?></h2>
					<ul class="mybot-stats">
						<li><span><?php esc_html_e( 'Stored messages', 'aihouse' ); ?></span><strong><?php echo esc_html( number_format_i18n( $mybot_stats['total'] ) ); ?></strong></li>
						<li><span><?php esc_html_e( 'Sessions', 'aihouse' ); ?></span><strong><?php echo esc_html( number_format_i18n( $mybot_stats['sessions'] ) ); ?></strong></li>
						<li><span><?php esc_html_e( 'Cache hits', 'aihouse' ); ?></span><strong><?php echo esc_html( number_format_i18n( $mybot_stats['cache_hits'] ) ); ?></strong></li>
						<li><span><?php esc_html_e( 'Average latency', 'aihouse' ); ?></span><strong><?php echo esc_html( number_format_i18n( $mybot_stats['avg_latency'] ) ); ?> ms</strong></li>
						<li><span><?php esc_html_e( 'Queue pending', 'aihouse' ); ?></span><strong><?php echo esc_html( number_format_i18n( $mybot_queue['pending'] ) ); ?></strong></li>
						<li><span><?php esc_html_e( 'Queue failed', 'aihouse' ); ?></span><strong><?php echo esc_html( number_format_i18n( $mybot_queue['failed'] ) ); ?></strong></li>
						<?php
						$mybot_support_counts = MYBOT_Requests::counts();
						?>
						<li>
							<span><?php esc_html_e( 'Questions for a human', 'aihouse' ); ?></span>
							<strong><?php echo esc_html( number_format_i18n( $mybot_support_counts['new'] ) ); ?></strong>
							<?php
							printf(
								/* translators: %s: link to the list of requests */
								' <a href="%s">%s</a>',
								esc_url( admin_url( 'admin.php?page=' . MYBOT_Admin::REQUESTS_SLUG ) ),
								esc_html__( 'see the list', 'aihouse' )
							);
							?>
						</li>
					</ul>

					<?php
					/*
					 * Failed background jobs.
					 *
					 * Overview shows a count ("Error 2") and nothing else, and until 1.6.7 there was no
					 * screen anywhere that said WHICH jobs failed or WHY — the reason was returned by
					 * /index/status and rendered by nobody. On 06/10/2026 that cost a real diagnosis: two
					 * indexing jobs had died with "API key expired." at 14:27 while Test connection went
					 * green at 20:33, and the only way to learn the reason was one line typed into a
					 * browser console (docs/08 muc 3.37(h)(i)).
					 *
					 * A count without a reason is the failure shape 3.28 keeps describing, so the reason
					 * lives here: on the screen somebody opens when something looks wrong.
					 */
					$mybot_failed_jobs = $plugin->queue->recent_failures( 5 );

					if ( ! empty( $mybot_failed_jobs ) ) :
						?>
						<p class="mybot-alert mybot-alert--error">
							<strong><?php esc_html_e( 'Background jobs that gave up', 'aihouse' ); ?></strong><br />
							<?php esc_html_e( 'Each of these used up its retries. Run the matching action again — for indexing, "Index knowledge" picks up anything that never got a fingerprint.', 'aihouse' ); ?>
						</p>
						<ul class="mybot-failed">
							<?php foreach ( $mybot_failed_jobs as $mybot_failed_job ) : ?>
								<li>
									<code><?php echo esc_html( (string) $mybot_failed_job['job_type'] ); ?></code>
									<span class="mybot-muted">
										<?php
										printf(
											/* translators: 1: job ID, 2: number of attempts, 3: time difference */
											esc_html__( '#%1$d · %2$d attempts · %3$s ago', 'aihouse' ),
											(int) $mybot_failed_job['id'],
											(int) $mybot_failed_job['attempts'],
											esc_html( human_time_diff( strtotime( (string) $mybot_failed_job['created_at'] ), current_time( 'timestamp' ) ) )
										);
										?>
									</span>
									<br />
									<span class="mybot-failed__reason"><?php echo esc_html( (string) $mybot_failed_job['last_error'] ); ?></span>
								</li>
							<?php endforeach; ?>
						</ul>
						<?php
					endif;
					?>

					<?php
					/*
					 * Where the hand-over stands. A visitor whose request was never saved used to leave
					 * no trace at all on this screen: the row simply was not there, and "I filled the
					 * form and nothing appeared" had no answer anywhere in WordPress (3.32). This line
					 * is the answer — saved, waiting, or failed with the reason.
					 */
					$mybot_support_trace = MYBOT_Requests::trace();
					$mybot_support_error = ! empty( $mybot_support_trace['last_error'] ) && (int) $mybot_support_trace['last_error']['at'] > $mybot_support_trace['last_ok'];
					?>
					<p class="mybot-alert mybot-alert--<?php echo esc_attr( $mybot_support_error ? 'error' : ( $mybot_support_trace['last_ok'] > 0 ? 'ok' : 'info' ) ); ?>">
						<strong><?php esc_html_e( 'Questions for a human:', 'aihouse' ); ?></strong><br />
						<?php echo esc_html( MYBOT_Requests::describe() ); ?>
						<?php if ( $mybot_support_trace['last_ok'] > 0 ) : ?>
							<br />
							<span class="mybot-muted"><?php echo wp_kses_post( MYBOT_Requests::where() ); ?></span>
						<?php endif; ?>
					</p>

					<?php
					$mybot_degraded = get_option( MYBOT_DEGRADED_OPTION, array() );

					if ( is_array( $mybot_degraded ) && ! empty( $mybot_degraded['reason'] ) ) :
						?>
						<p class="mybot-alert">
							<strong><?php esc_html_e( 'Last failure:', 'aihouse' ); ?></strong><br />
							<?php echo esc_html( $mybot_degraded['reason'] ); ?><br />
							<span class="mybot-muted">
								<?php
								printf(
									/* translators: %s: time */
									esc_html__( '%s ago', 'aihouse' ),
									esc_html( human_time_diff( (int) $mybot_degraded['at'], time() ) )
								);
								?>
							</span>
						</p>
					<?php endif; ?>

					<?php
					/*
					 * A second copy that quietly stops working is the failure this project keeps meeting:
					 * the option is on, everything looks configured, and the data simply never arrives.
					 * The reason is repeated here, away from the RAG tab where the option lives, because
					 * this is the card somebody opens when they are wondering what is wrong.
					 */
					$mybot_mirror_error = isset( $mybot_options['supabase_logging_error'] ) ? (string) $mybot_options['supabase_logging_error'] : '';

					if ( '' !== $mybot_mirror_error ) :
						?>
						<p class="mybot-alert mybot-alert--error">
							<strong><?php esc_html_e( 'Supabase log mirror problem:', 'aihouse' ); ?></strong><br />
							<?php echo esc_html( $mybot_mirror_error ); ?>
						</p>
						<?php
					endif;

					/*
					 * The state itself, not just its errors. "Enabled, switched off, or never copied
					 * anything" has up to now only been visible by opening Supabase and finding an
					 * empty table — which is exactly how 1.5.8 shipped a mirror that never ran (3.28).
					 */
					$mybot_mirror_state = MYBOT_Supabase_Log::state();

					if ( ! empty( $mybot_mirror_state['wanted'] ) ) :
						?>
						<p class="mybot-alert mybot-alert--<?php echo esc_attr( $mybot_mirror_state['enabled'] ? 'ok' : 'error' ); ?>">
							<strong><?php esc_html_e( 'Supabase log mirror:', 'aihouse' ); ?></strong><br />
							<?php echo esc_html( MYBOT_Supabase_Log::describe() ); ?>
						</p>
						<?php
					endif;

					/*
					 * And the request mirror, described the same way (1.22.8). It has its own switch and its own counters,
					 * so this line answers about requests and that one answers about conversations — two features that
					 * only look alike.
					 */
					$mybot_requests_state = MYBOT_Supabase_Requests::state();

					if ( ! empty( $mybot_requests_state['wanted'] ) ) :
						?>
						<p class="mybot-alert mybot-alert--<?php echo esc_attr( $mybot_requests_state['enabled'] ? 'ok' : 'error' ); ?>">
							<strong><?php esc_html_e( 'Supabase request mirror:', 'aihouse' ); ?></strong><br />
							<?php echo esc_html( MYBOT_Supabase_Requests::describe() ); ?>
						</p>
						<?php
					endif;

					/*
					 * What the last indexing run proved about the vectors it wrote. The counters show
					 * that chunks were sent; only this line shows that the store can find them again.
					 */
					if ( ! empty( $mybot_progress['self_check']['message'] ) ) :
						$mybot_self_check = $mybot_progress['self_check'];
						?>
						<p class="mybot-alert mybot-alert--<?php echo esc_attr( ! empty( $mybot_self_check['ok'] ) ? 'ok' : 'error' ); ?>">
							<strong><?php esc_html_e( 'Vector check:', 'aihouse' ); ?></strong><br />
							<?php echo esc_html( $mybot_self_check['message'] ); ?><br />
							<span class="mybot-muted">
								<?php
								printf(
									/* translators: %s: time */
									esc_html__( '%s ago', 'aihouse' ),
									esc_html( human_time_diff( (int) $mybot_self_check['at'], time() ) )
								);
								?>
							</span>
						</p>
						<?php
					endif;
					?>

					<?php
					/*
					 * What the knowledge base did on the last answered question. Shown here as well as
					 * on the dashboard because this card is where the RAG controls live, and because a
					 * reply without citations used to leave no trace anywhere at all.
					 */
					$mybot_lookup = get_option( MYBOT_RAG_TRACE_OPTION, array() );

					if ( is_array( $mybot_lookup ) && ! empty( $mybot_lookup['question'] ) ) :
						// ok / error / info comes from MYBOT_Retriever::state(), the same source the
						// log box colours itself from, so the box never contradicts its own sentence.
						$mybot_lookup_state = isset( $mybot_lookup['state'] ) ? sanitize_html_class( (string) $mybot_lookup['state'] ) : 'info';
						?>
						<p class="mybot-alert mybot-alert--<?php echo esc_attr( $mybot_lookup_state ); ?>">
							<strong><?php esc_html_e( 'Last knowledge lookup:', 'aihouse' ); ?></strong><br />
							<em><?php echo esc_html( $mybot_lookup['question'] ); ?></em><br />
							<?php echo esc_html( MYBOT_Retriever::describe( $mybot_lookup ) ); ?><br />
							<span class="mybot-muted">
								<?php
								printf(
									/* translators: %s: time */
									esc_html__( '%s ago', 'aihouse' ),
									esc_html( human_time_diff( (int) $mybot_lookup['at'], time() ) )
								);
								?>
							</span>
						</p>
					<?php endif; ?>
				</div>

				<div class="card">
					<h2><?php esc_html_e( 'Knowledge (RAG)', 'aihouse' ); ?></h2>
					<div id="mybot-index-panel" data-total="<?php echo esc_attr( $mybot_progress['total'] ); ?>" data-processed="<?php echo esc_attr( $mybot_progress['processed'] ); ?>" data-skipped="<?php echo esc_attr( $mybot_progress['skipped'] ); ?>" data-pending="<?php echo esc_attr( $mybot_progress['pending'] ); ?>">
						<?php
						/*
						 * The denominator is `queued`, not `total` — and the skipped items are named.
						 *
						 * "Processed 18 of 42 items" mixed two denominators: `processed` counts only the
						 * items that were QUEUED, while `total` counts every published item. So on every
						 * run that was not forced (i.e. the normal one) the fraction stopped at 18/42 and
						 * read as an unfinished job while `Waiting in queue: 0` right below said it was
						 * done. This is the mirror image of the "84 / 42" bug fixed in 1.6.7 — both are a
						 * fraction whose two sides measure different things (docs/08 muc 6.44).
						 *
						 * `skipped` is wrapped WHOLE in one element so the script can swap the sentence
						 * between the two shapes ("24 unchanged" / "nothing needed re-indexing") instead
						 * of hiding a fragment of a translated string.
						 */
						$mybot_processed = number_format_i18n( $mybot_progress['processed'] );
						$mybot_queued    = number_format_i18n( $mybot_progress['queued'] );
						$mybot_skipped   = number_format_i18n( $mybot_progress['skipped'] );
						?>
						<p>
							<?php
							printf(
								/* translators: 1: items processed, 2: items that were queued for this run */
								esc_html__( 'Processed %1$s of %2$s queued items.', 'aihouse' ),
								'<strong id="mybot-index-processed">' . esc_html( $mybot_processed ) . '</strong>',
								'<strong id="mybot-index-total">' . esc_html( $mybot_queued ) . '</strong>'
							);
							?>
							<span id="mybot-index-skipped" class="mybot-muted">
								<?php
								if ( 0 === (int) $mybot_progress['skipped'] ) {
									esc_html_e( 'Every item needed indexing.', 'aihouse' );
								} else {
									printf(
										/* translators: %s: items whose content was unchanged, so they were not re-indexed */
										/* translators: %s: number of items skipped because their content did not change */
										esc_html__( '%s item(s) unchanged, so they were not indexed again.', 'aihouse' ),
										esc_html( $mybot_skipped )
									);
								}
								?>
							</span>
						</p>
						<p id="mybot-index-pending">
							<?php
							printf(
								/* translators: %s: number of pending jobs */
								/* translators: %s: number of jobs still waiting in the background queue */
								esc_html__( 'Waiting in queue: %s', 'aihouse' ),
								'<strong>' . esc_html( number_format_i18n( $mybot_progress['pending'] ) ) . '</strong>'
							);
							?>
						</p>
						<p class="mybot-actions">
							<button type="button" class="button button-primary" data-mybot-action="index"><?php esc_html_e( 'Index knowledge', 'aihouse' ); ?></button>
							<button type="button" class="button" data-mybot-action="status"><?php esc_html_e( 'Refresh', 'aihouse' ); ?></button>
						</p>
						<p class="mybot-actions">
							<button type="button" class="button" data-mybot-action="test"><?php esc_html_e( 'Test connection', 'aihouse' ); ?></button>
							<button type="button" class="button button-link-delete" data-mybot-action="reset"><?php esc_html_e( 'Clear indexing fingerprint', 'aihouse' ); ?></button>
						</p>
						<p class="description">
							<?php esc_html_e( 'Type a question a visitor would ask, then run the lookup. This searches the vector store straight away and reports what came back: how many chunks cleared the threshold, and the score of the closest chunk. Use it when an answer arrives without citations.', 'aihouse' ); ?>
						</p>
						<p class="mybot-actions">
							<label class="screen-reader-text" for="mybot-lookup-question"><?php esc_html_e( 'Question to look up', 'aihouse' ); ?></label>
							<input type="text" id="mybot-lookup-question" class="regular-text" value="" />
							<button type="button" class="button" data-mybot-action="lookup"><?php esc_html_e( 'Look this up', 'aihouse' ); ?></button>
						</p>
						<div id="mybot-index-log" class="mybot-log" role="status" aria-live="polite"></div>
					</div>
				</div>

				<?php
				/*
				 * The knowledge lock — the one thing on this page that is NOT a setting, and since 1.10.0
				 * not a control either: the card REPORTS the file and never writes to it.
				 *
				 * It lives in a file on the server (uploads/mybot/khoa-tri-thuc.md) because the owner can
				 * edit or delete it there, and because a file in the uploads folder survives plugin
				 * updates while a file inside the plugin does not. The admin code and the two buttons are
				 * gone (docs/08 muc 6.51): an owner who had lost the code could not switch their own lock
				 * off, and the code was guarding a button rather than the file, which was always reachable
				 * by anyone with server access.
				 */
				$mybot_lock = MYBOT_Knowledge_Lock::status();
				?>
				<div class="card" id="mybot-lock-card">
					<h2><?php esc_html_e( 'Knowledge lock', 'aihouse' ); ?></h2>

					<p>
						<?php
						if ( $mybot_lock['active'] ) {
							esc_html_e( 'The lock is ON. Every message is searched against the knowledge base, a question with nothing above the score floor is refused without calling the AI, and the model is told to use nothing but this website\'s content. Short greetings are still answered, under a stricter instruction.', 'aihouse' );
						} else {
							esc_html_e( 'The lock is OFF. Without it, a short question or one the knowledge base cannot answer is still sent to the model, which then replies from its own general knowledge — the token cost the lock exists to stop.', 'aihouse' );
						}
						?>
					</p>

					<p class="description">
						<?php
						printf(
							/* translators: %s: absolute path of the lock file */
							esc_html__( 'Lock file: %s', 'aihouse' ),
							'<code>' . esc_html( (string) $mybot_lock['path'] ) . '</code>'
						);
						?>
					</p>

					<p class="description">
						<?php esc_html_e( 'The file is the switch, and this screen never writes to it: there is no button, no admin code, and nothing to lose. Two edits on the server change it — set the "che-do" line to "che-do: off" to pause the lock while keeping the file, or delete the file to remove the lock completely.', 'aihouse' ); ?>
					</p>

					<?php if ( empty( $mybot_lock['exists'] ) ) : ?>
						<p class="description">
							<?php esc_html_e( 'That file is not there, so the lock is off, and the plugin never creates it: a new install no longer arrives locked. To switch the lock on, make a file at that path containing the four-line MYBOT-LOCK block shown in the plugin readme — or upload this site\'s own policy file, which is what the lock is really for.', 'aihouse' ); ?>
						</p>
					<?php endif; ?>

					<?php foreach ( (array) $mybot_lock['warnings'] as $mybot_warning ) : ?>
						<p class="mybot-alert mybot-alert--error"><?php echo esc_html( (string) $mybot_warning ); ?></p>
					<?php endforeach; ?>
				</div>

				<?php
				/*
				 * The list of questions waiting for a person used to live here, at the bottom of this
				 * page. In 1.6.6 it moved to its own screen under the same menu, because it is not a
				 * setting and because the way to find a customer's phone number should not be to scroll
				 * past four tabs of configuration (docs/08 muc 3.36).
				 *
				 * What is left here is one line saying where it went, with a link. That is deliberate:
				 * removing it silently would leave anybody who remembers finding it here wondering
				 * whether the feature was deleted.
				 */
				?>
				<div class="card">
					<h2><?php esc_html_e( 'Questions for a human', 'aihouse' ); ?></h2>
					<p>
						<?php
						printf(
							/* translators: %s: link to the Requests screen */
							esc_html__( 'Visitor questions and their contact details now live on their own screen: %s.', 'aihouse' ),
							'<a href="' . esc_url( admin_url( 'admin.php?page=' . MYBOT_Admin::REQUESTS_SLUG ) ) . '">' . esc_html__( 'Requests', 'aihouse' ) . '</a>'
						);
						?>
					</p>
					<p class="mybot-muted">
						<?php
						printf(
							/* translators: 1: number of new questions, 2: number of answered questions, 3: number of closed questions */
							esc_html__( 'New: %1$s · Answered: %2$s · Closed: %3$s', 'aihouse' ),
							esc_html( number_format_i18n( MYBOT_Requests::counts()['new'] ) ),
							esc_html( number_format_i18n( MYBOT_Requests::counts()['answered'] ) ),
							esc_html( number_format_i18n( MYBOT_Requests::counts()['closed'] ) )
						);
						?>
					</p>
				</div>

				<div class="card">
					<h2><?php esc_html_e( 'Embed the chat widget', 'aihouse' ); ?></h2>
					<p><code>[mybot]</code></p>
					<p><code>[mybot title="Support agent" theme="dark" mode="deep"]</code></p>
				</div>

				<div class="card">
					<h2><?php esc_html_e( 'REST API', 'aihouse' ); ?></h2>
					<p><code>POST <?php echo esc_html( rest_url( MYBOT_REST_NAMESPACE . '/chat' ) ); ?></code></p>
					<p><code>GET <?php echo esc_html( rest_url( MYBOT_REST_NAMESPACE . '/config' ) ); ?></code></p>
					<p><code>POST <?php echo esc_html( rest_url( MYBOT_REST_NAMESPACE . '/index' ) ); ?></code></p>
				</div>
			</div><!-- /the Status section -->
		</div><!-- /.mybot-admin__main -->
	</div><!-- /.mybot-settings -->

	<?php if ( $mybot_has_react ) : ?>
		</div><!-- /#mybot-php-settings -->
	<?php endif; ?>
</div>
