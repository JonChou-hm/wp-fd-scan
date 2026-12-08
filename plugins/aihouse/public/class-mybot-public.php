<?php
/**
 * Front-end display area.
 *
 * @package AI House
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class MYBOT_Public
 */
class MYBOT_Public {

	/**
	 * Settings.
	 *
	 * @var MYBOT_Settings
	 */
	protected $settings;

	/**
	 * Counter used to generate a unique ID for each widget.
	 *
	 * @var int
	 */
	protected static $instance_count = 0;

	/**
	 * Constructor.
	 *
	 * @param MYBOT_Settings $settings The settings.
	 */
	public function __construct( $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Whether the widget should be loaded.
	 *
	 * @return bool
	 */
	public static function should_load() {
		$load = mybot()->settings->is_enabled() && ! is_admin();

		/**
		 * Prevents the widget from loading on certain pages.
		 *
		 * @param bool $load The default result.
		 */
		return (bool) apply_filters( 'mybot_should_load', $load );
	}

	/**
	 * Data passed to JavaScript.
	 *
	 * @return array
	 */
	public static function get_config() {
		$plugin    = mybot();
		$languages = $plugin->languages;
		$default   = $languages->default_code();

		return array(
			'chatUrl'         => esc_url_raw( rest_url( MYBOT_REST_NAMESPACE . '/chat' ) ),
			'feedbackUrl'     => esc_url_raw( rest_url( MYBOT_REST_NAMESPACE . '/feedback' ) ),
			'supportUrl'      => esc_url_raw( rest_url( MYBOT_REST_NAMESPACE . '/support' ) ),

			/*
			 * Where a visitor's own details are sent (1.17.0).
			 *
			 * A separate route from `/support` on purpose: that one stores a QUESTION for a human to answer,
			 * this one stores a PERSON. The two have different rules — one needs a question and an email, the
			 * other needs a name and one way to reach them, one is mirrored to nobody and the other is
			 * exported through WordPress' privacy tools — and a route that has to guess which of the two a
			 * request is would eventually guess wrong.
			 */
			'contactUrl'      => esc_url_raw( rest_url( MYBOT_REST_NAMESPACE . '/contact' ) ),

			/*
			 * Used to mint a fresh nonce when a submission is refused for having a stale one. The
			 * nonce below is written into the page, so a cached page hands the visitor a nonce from
			 * whenever that copy was generated — and the widget can then recover on its own instead
			 * of asking the visitor to reload a page they have every reason to think is fine.
			 */
			'configUrl'       => esc_url_raw( rest_url( MYBOT_REST_NAMESPACE . '/config' ) ),

			/*
			 * The help page's search route (1.20.0). `[mybot_help]` needs an address to ask; it searches the
			 * site's published content only, never the imported knowledge base.
			 */
			'searchUrl'       => esc_url_raw( rest_url( MYBOT_REST_NAMESPACE . '/search' ) ),
			'nonce'           => wp_create_nonce( 'wp_rest' ),
			'botName'         => $languages->string( $default, 'bot_name' ),
			'welcome'         => $languages->string( $default, 'welcome' ),
			'placeholder'     => $languages->string( $default, 'placeholder' ),
			'color'           => (string) $plugin->settings->get( 'primary_color' ),
			'ragEnabled'      => $plugin->settings->rag_available(),
			'supportEnabled'  => (bool) $plugin->settings->get( 'support_enabled', 0 ),

			/*
			 * When the widget offers the visitor card (1.22.7).
			 *
			 * It used to be a constant 3 inside the script: three questions, then an offer carrying "Leave your details".
			 * The owner asked for the offer to come WITHOUT waiting for the visitor to ask for a person — which means
			 * sooner — so it is one message by default, and a site that finds that eager can raise the number or set it
			 * to zero to switch the offer off.
			 *
			 * A FILTER rather than a setting, deliberately: this is a matter of taste, and an option would mean a new
			 * string in twelve languages plus another row on a screen that already carries 57.
			 *
			 * @param int $after Number of visitor messages before the offer. 0 or less disables it.
			 */
			'contactInviteAfter' => (int) apply_filters( 'mybot_contact_invite_after', 1 ),

			/*
			 * Seconds before the invitation bubble appears; 0 means there is no bubble. The script
			 * needs the number, and needs it to be a number: a string here would compare as truthy
			 * and turn a switched-off bubble into one that appears immediately.
			 */
			'teaserDelay'     => (int) $plugin->settings->get( 'teaser_delay', 0 ),

			// Languages: every string is sent along, so switching language needs no server call.
			'languages'       => $languages->enabled(),
			'languageOptions' => $languages->switch_options(),
			'defaultLanguage' => $default,
			'showSwitch'      => $languages->show_switch(),
			'stringsByLang'   => $languages->widget_strings(),

			/*
			 * What the browser's speech recognition should listen for, per language (1.13.0).
			 *
			 * The widget cannot guess this: the API wants `vi-VN` while the plugin's codes are `vi`, and
			 * given a two-letter code it listens for nothing useful and returns nothing, with no error.
			 * The tags live in MYBOT_Languages with the rest of the language data, and the whole map is
			 * sent here so switching language needs no request.
			 */
			'speechTags'      => MYBOT_Languages::speech_tags(),

			/*
			 * Whether the widget may offer the picture button (1.14.0), and the ceilings it must respect.
			 *
			 * The first value is the same question the chat route asks before it accepts a picture, asked
			 * through the one safe capability path (`MYBOT_LLM_Factory::can()`, docs/08 muc 3.65): a model
			 * that cannot read an image gets no image, so offering a button that ends in a refusal would
			 * be the "visible button that does nothing" defect this project keeps recording (6.42). When
			 * the question cannot be asked, the answer is false and the button stays hidden.
			 *
			 * The two numbers are sent rather than written into the script so the browser's ceiling and
			 * the server's cannot drift apart — the same rule as the composer's height (6.31).
			 */
			'canAttachImage'  => MYBOT_LLM_Factory::can(
				MYBOT_LLM_Factory::chat_provider( $plugin->settings ),
				'vision',
				(string) $plugin->settings->get( 'llm_model' )
			),
			'attachMaxBytes'  => MYBOT_Attachments::MAX_BYTES,
			'attachMaxSide'   => MYBOT_Attachments::MAX_SIDE,

			'strings'         => array(
				'send'           => __( 'Send', 'aihouse' ),
				'open'           => __( 'Open chat', 'aihouse' ),
				'close'          => __( 'Close chat', 'aihouse' ),
				'thinking'       => __( 'Finding an answer...', 'aihouse' ),
				'searching'      => __( 'Searching the knowledge base...', 'aihouse' ),
				'error'          => __( 'Something went wrong. Please try again.', 'aihouse' ),
				'sources'        => __( 'Sources', 'aihouse' ),
				'helpful'        => __( 'Helpful', 'aihouse' ),
				'notHelpful'     => __( 'Not helpful', 'aihouse' ),
				'thanks'         => __( 'Thanks for your feedback!', 'aihouse' ),
				'language'       => __( 'Language', 'aihouse' ),

				/*
				 * The picture button (1.14.0). English defaults only: the twelve real translations live in
				 * MYBOT_Languages::UI_STRINGS, which is where every visitor-facing word in this widget is
				 * kept — a .po catalogue is loaded for the ADMIN's language, and these are read by the
				 * visitor in the language they chose.
				 */
				'attach'         => __( 'Send a picture', 'aihouse' ),
				'attachRemove'   => __( 'Remove the picture', 'aihouse' ),
				'attachFailed'   => __( 'That picture could not be prepared. Please use a JPEG, PNG or WebP picture.', 'aihouse' ),

				/*
				 * A picture with no question is not sent, and says why.
				 *
				 * Retrieval searches by TEXT (docs/16), so a picture on its own has nothing to look up and
				 * would produce a confident answer about a photo nobody described. Refusing silently was
				 * the other option, and it is the worse one: a visitor who attaches a photo, presses Send
				 * and sees nothing happen has no way to find out that the question is what is missing.
				 */
				'attachNeeds'    => __( 'Please type your question as well — the picture is sent together with it.', 'aihouse' ),

				/*
				 * English defaults for the hand-over form. Per-language versions live in
				 * MYBOT_Languages::support_strings() and win when present; these keep the form
				 * readable instead of showing empty labels on a language nobody has translated yet.
				 */
				'supportTitle'   => __( 'This question needs a person', 'aihouse' ),
				'supportIntro'   => __( 'I am sorry, I do not have the information to answer this one. Leave your email and someone from our team will reply to you directly.', 'aihouse' ),
				'supportName'    => __( 'Your name', 'aihouse' ),
				'supportEmail'   => __( 'Email (required)', 'aihouse' ),
				'supportPhone'   => __( 'Phone (optional)', 'aihouse' ),
				'supportNote'    => __( 'Anything you would like to add? (optional)', 'aihouse' ),
				'supportSend'    => __( 'Send my question to the team', 'aihouse' ),
				'supportSending' => __( 'Sending...', 'aihouse' ),
				'supportDone'    => __( 'Thank you. Your question has been sent to our team, and we will reply by email.', 'aihouse' ),
				'supportMissing' => __( 'Please enter an email address so we can reply to you.', 'aihouse' ),
				'supportError'   => __( 'The question could not be sent. Please try again in a few minutes.', 'aihouse' ),
				'supportLater'   => __( 'Not now', 'aihouse' ),
			),
		);
	}

	/**
	 * Builds the chat widget markup.
	 *
	 * @param array $args Display arguments.
	 * @return string
	 */
	public static function get_widget_markup( $args = array() ) {
		$plugin    = mybot();
		$languages = $plugin->languages;
		$default   = $languages->default_code();

		$args = wp_parse_args(
			$args,
			array(
				'title'     => '',
				'height'    => 480,
				'theme'     => 'light',
				'position'  => 'inline',
				'mode'      => 'auto',
				'lang'      => $default,
				'titleLock' => false,
			)
		);

		/** Filters the widget arguments. */
		$args = apply_filters( 'mybot_widget_args', $args );

		/*
		 * The language this markup is PAINTED in, and it is the same value `data-mybot-lang` declares
		 * below.
		 *
		 * Until 1.9.1 everything here was painted from `$default` while the attribute said
		 * `resolve( $args['lang'] )`, so `[mybot lang="ja"]` produced a widget that announced Japanese
		 * and was painted in English. A sighted visitor never saw it, because the script repaints the
		 * whole widget from the visitor's own choice — which is also why nobody noticed that the
		 * attribute had stopped doing anything (docs/08 muc 6.40).
		 */
		$code = $languages->resolve( $args['lang'] );
		$ui   = MYBOT_Languages::ui_strings( $code );

		/*
		 * An empty title means "the bot's name, in this widget's language". A title the author typed
		 * is kept, and `titleLock` travels to the script so the language repaint cannot overwrite it
		 * (docs/08 muc 6.41).
		 */
		$title = '' !== trim( (string) $args['title'] ) ? (string) $args['title'] : $languages->string( $code, 'bot_name' );

		++self::$instance_count;

		$widget_id = 'mybot-widget-' . self::$instance_count;
		$classes   = array(
			'mybot-widget',
			'mybot-widget--' . ( 'dark' === $args['theme'] ? 'dark' : 'light' ),
			'mybot-widget--' . ( 'inline' === $args['position'] ? 'inline' : 'floating' ),
		);

		$show_switch = $languages->show_switch();

		ob_start();
		?>
		<div id="<?php echo esc_attr( $widget_id ); ?>"
			class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>"
			data-mybot-position="<?php echo esc_attr( $args['position'] ); ?>"
			data-mybot-mode="<?php echo esc_attr( $args['mode'] ); ?>"
			data-mybot-lang="<?php echo esc_attr( $code ); ?>"
			data-mybot-title-lock="<?php echo esc_attr( $args['titleLock'] ? '1' : '0' ); ?>"
			style="--mybot-color: <?php echo esc_attr( (string) $plugin->settings->get( 'primary_color' ) ); ?>; --mybot-height: <?php echo esc_attr( absint( $args['height'] ) ); ?>px;">

			<div class="mybot-widget__header">
				<span class="mybot-widget__avatar" aria-hidden="true">
					<img src="<?php echo esc_url( MYBOT_PLUGIN_URL . 'assets/images/mybot-logo.png' ); ?>" alt="" width="26" height="26" />
				</span>
				<span class="mybot-widget__title"><?php echo esc_html( $title ); ?></span>

				<?php if ( $show_switch ) : ?>
					<div class="mybot-lang" role="group" aria-label="<?php echo esc_attr( $ui['language'] ); ?>">
						<?php foreach ( $languages->switch_options() as $option ) : ?>
							<button type="button"
								class="mybot-lang__btn"
								data-mybot-lang-option="<?php echo esc_attr( $option['code'] ); ?>"
								lang="<?php echo esc_attr( $option['code'] ); ?>"
								title="<?php echo esc_attr( $option['label'] ); ?>"
								aria-pressed="false"><?php echo esc_html( $option['short'] ); ?></button>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>

				<?php
				/*
				 * The × is printed only for the floating widget, because that is the only place
				 * anything listens for it: the click handler lives on `.mybot-floating-panel`. In a
				 * shortcode widget the button used to be drawn, styled, announced by a screen reader as
				 * "Minimise chat" — and did nothing at all when clicked (docs/08 muc 6.42).
				 */
				?>
				<?php if ( 'inline' !== $args['position'] ) : ?>
					<button type="button" class="mybot-widget__minimize" aria-label="<?php echo esc_attr( $ui['close'] ); ?>">&times;</button>
				<?php endif; ?>
			</div>

			<div class="mybot-widget__messages" role="log" aria-live="polite"></div>

			<?php
			/*
			 * The picture that is about to be sent (1.14.0).
			 *
			 * It sits between the conversation and the composer because that is what it is: the next
			 * thing this visitor is going to say, not a setting. `hidden` in the markup, revealed by the
			 * script only once a picture is actually staged, so an empty frame never appears — and it
			 * carries the visitor's own picture, from their own file, so nothing here is a server URL.
			 *
			 * The remove button is a real `<button>` with a label in the widget's language: a × that only
			 * a mouse can reach is the kind of small exclusion this project writes down rather than ships.
			 */
			?>
			<div class="mybot-widget__staged" hidden>
				<img class="mybot-widget__staged-image" src="" alt="" />
				<button type="button" class="mybot-widget__staged-remove"
					aria-label="<?php echo esc_attr( $ui['attachRemove'] ); ?>"
					title="<?php echo esc_attr( $ui['attachRemove'] ); ?>">&times;</button>
			</div>

			<form class="mybot-widget__form" autocomplete="off">
				<label class="screen-reader-text mybot-widget__label" for="<?php echo esc_attr( $widget_id ); ?>-input">
					<?php echo esc_html( $ui['inputLabel'] ); ?>
				</label>
				<?php
				/*
				 * The visitor card (1.17.0), and the first control in the row.
				 *
				 * ⚠️ **This button is NOT hidden, unlike the two beside it, and the difference is the point.**
				 * The microphone and the picture button ship hidden because a browser or a model may make them
				 * impossible; this one depends on nothing — a site that has the widget has a place to store a
				 * visitor's details — so it is drawn for everybody. `tools/check-widget-clicks.mjs` R12 checks
				 * exactly that, because "always available" is the owner's decision of 16/10/2026 and the
				 * easiest thing for a later restyle to break.
				 *
				 * It sits leftmost on purpose: it is the control somebody reaches for when they want a human,
				 * and on a phone the outer edge is the easiest place to hit.
				 *
				 * The form itself is built by the script, not printed here, for the same reason the hand-over
				 * form is: every one of its labels is a string from the language table, and printing it in PHP
				 * would mean printing it twice in two languages.
				 */
				?>
				<button type="button" class="mybot-widget__contact"
					aria-label="<?php echo esc_attr( $ui['contact'] ); ?>"
					title="<?php echo esc_attr( $ui['contact'] ); ?>"><span aria-hidden="true"><?php
					/*
					 * A vector glyph, not the person emoji it replaced (1.22.1).
					 *
					 * The emoji is drawn by the VISITOR's operating system — a blue person on Windows, a grey
					 * silhouette on Android, another weight on macOS. An icon that changes shape per device is
					 * not an icon; the owner asked for the two speech bubbles of the chat mark instead.
					 * `currentColor` keeps it on the site's primary colour, so nothing new needs configuring.
					 */
					?><svg viewBox="0 0 24 24" width="20" height="20" fill="currentColor" focusable="false" aria-hidden="true"><path d="M9 3C5.1 3 2 5.8 2 9.2c0 1.9 1.1 3.6 2.9 4.7L4.2 17l3.2-1.7c.5.1 1 .2 1.6.2 3.9 0 7-2.8 7-6.3S12.9 3 9 3Z"/><path d="M16 8.4c-3.3 0-6 2.3-6 5.2s2.7 5.2 6 5.2c.5 0 1-.1 1.5-.2l2.8 1.5-.6-2.6c1.4-1 2.3-2.4 2.3-3.9 0-2.9-2.7-5.2-6-5.2Z"/></svg></span></button>
				<?php
				/*
				 * The picture button (1.14.0), and the rule is the microphone's rule exactly.
				 *
				 * `hidden` is not decoration. The button is revealed by the script only when BOTH are
				 * true: this browser can read a file and shrink it in a canvas, and the model configured
				 * in the settings can actually read an image (`config.canAttachImage`, answered by
				 * `MYBOT_LLM_Factory::can()`). Either one false means no button — a button that leads to a
				 * certain refusal is the defect recorded as 6.42, and one that uploads a photo the model
				 * then ignores is worse than that.
				 *
				 * The file input stays hidden and is opened by the button: a bare `<input type="file">`
				 * cannot be labelled, styled or translated, and on a phone it is a second, differently
				 * worded "choose file" control sitting next to a Send button.
				 */
				?>
				<button type="button" class="mybot-widget__attach" hidden
					aria-label="<?php echo esc_attr( $ui['attach'] ); ?>"
					title="<?php echo esc_attr( $ui['attach'] ); ?>"><span aria-hidden="true">&#128206;</span></button>
				<input type="file" class="mybot-widget__file" hidden
					accept="image/jpeg,image/png,image/webp" tabindex="-1" aria-hidden="true" />
				<?php
				/*
				 * The microphone, for browsers that have speech recognition (1.13.0).
				 *
				 * ⚠️ **`hidden` is not decoration, it is the whole rule.** Only Chromium and Safari expose
				 * the Web Speech API; Firefox does not. A visible button that does nothing is the defect
				 * this project keeps recording (6.42), so the button ships hidden and the script is the
				 * only thing that can reveal it — and only after it has found the API.
				 *
				 * The label is a string like every other word in this widget: PHP prints it in the
				 * widget's own language, and `applyLang()` repaints it, because a screen reader
				 * announcing "Speak your question" in English over a Japanese chat window is the exact
				 * failure recorded as 6.39.
				 *
				 * **No audio is recorded and none is sent anywhere.** The recognition happens in the
				 * browser's own speech service, and what comes back — a transcript — goes into the text
				 * box for the visitor to read and correct before sending. `tools/check-attachments.mjs`
				 * R12 fails the build if a recorder or an upload appears in this script.
				 *
				 * ⚠️ **Moved to the LEFT of the field in 1.16.0**, at the owner's request — *"I want all
				 * Icon will on the left"*. Until then it sat between the field and Send, which put one of
				 * the two tools on each side of the box and made the row read as three separate things.
				 * All the tools are now on the left, the field takes the rest of the row, and Send stands
				 * alone at the end of it — which is the shape of the composer in the picture he sent.
				 */
				?>
				<button type="button" class="mybot-widget__voice" hidden
					aria-label="<?php echo esc_attr( $ui['voiceStart'] ); ?>"
					title="<?php echo esc_attr( $ui['voiceStart'] ); ?>"><span aria-hidden="true">&#127908;</span></button>
				<?php
				/*
				 * A textarea, not a one-line input.
				 *
				 * A long question typed into a single-line field scrolls out of sight while it is being
				 * written, which is the one moment the visitor needs to read it back. The script grows
				 * this box with its content, up to the ceiling the stylesheet sets (`.mybot-widget__input`
				 * in mybot-public.css), and lets it scroll only past that ceiling.
				 *
				 * It closes on the same line as it opens, on purpose: whitespace inside a textarea IS its
				 * value, so a newline before `</textarea>` would arrive as a blank first line in the
				 * field — and a textarea with content does not show its placeholder either.
				 */
				?>
				<textarea
					id="<?php echo esc_attr( $widget_id ); ?>-input"
					class="mybot-widget__input"
					rows="1"
					placeholder="<?php echo esc_attr( $languages->string( $code, 'placeholder' ) ); ?>"
					maxlength="2000"
					enterkeyhint="send"></textarea>
				<?php
				/*
				 * Send is an ICON, not a word (1.16.0), at the owner's request: *"the send button will have the
				 * icon not text"*.
				 *
				 * ⚠️ **An icon-only button has no name of its own.** The word "Send" therefore does not
				 * disappear — it moves to the three places that carry a name for a control nobody can read:
				 * `aria-label`, `title`, and a `screen-reader-text` span inside the button. All three are
				 * printed in the widget's own language and all three are repainted by `applyLang()`, so a
				 * screen reader announcing "Gửi" over a Vietnamese chat window still happens (the failure
				 * recorded as **6.39** is exactly this being forgotten).
				 *
				 * The arrow is drawn here, as a path, rather than shipped as an image file: it takes its
				 * colour from `currentColor` (so it follows the site's colour and the disabled state), it
				 * stays sharp at any size, and it costs no extra request. `aria-hidden` on the drawing and
				 * on the wrapper, because the name is on the button.
				 */
				?>
				<button type="submit" class="mybot-widget__send"
					aria-label="<?php echo esc_attr( $ui['send'] ); ?>"
					title="<?php echo esc_attr( $ui['send'] ); ?>">
					<span class="mybot-widget__send-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="20" height="20" focusable="false" aria-hidden="true"><path fill="currentColor" d="M21.5 12 3 3.2v6.1l10.2 2.7L3 14.7v6.1z"/></svg></span>
					<span class="screen-reader-text mybot-widget__send-label"><?php echo esc_html( $ui['send'] ); ?></span>
				</button>
			</form>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Prints the floating widget in the footer.
	 *
	 * @return void
	 */
	public function render_launcher() {
		if ( ! self::should_load() ) {
			return;
		}

		$position = (string) $this->settings->get( 'position', 'bottom-right' );

		if ( 'inline' === $position ) {
			return;
		}

		/*
		 * The launcher sits OUTSIDE the widget root, so the widget's own language repaint cannot reach
		 * it by walking up from the root — and it used to be printed with `__()`, which means it
		 * followed the admin locale while the chat beside it followed the visitor. It is painted here
		 * in the widget's default language and corrected by the script on load, from the language the
		 * visitor actually has (docs/08 muc 6.39).
		 */
		$launcher_label = MYBOT_Languages::ui_strings( mybot()->languages->default_code() );

		/*
		 * The button's own words, and the bubble that invites a click (1.9.4).
		 *
		 * Both are the OWNER'S content, per language, and both default to empty: an empty label means
		 * the button is drawn exactly as it was before this existed, and an empty text — or a delay of
		 * zero — means no bubble is printed at all, so nothing appears that nobody asked for.
		 *
		 * The style ends up as a class name, and the class is only added when there is a label to
		 * place: a class that says "put the text under the icon" on a button with no text is a rule
		 * with nothing to do (docs/08 muc 6.47).
		 */
		$languages = mybot()->languages;
		$code      = $languages->default_code();
		$label     = (string) $languages->string( $code, 'launcher_label' );
		$teaser    = (string) $languages->string( $code, 'teaser_text' );
		$delay     = (int) $this->settings->get( 'teaser_delay', 0 );
		$style     = ( 'beside' === (string) $this->settings->get( 'launcher_label_style', 'below' ) ) ? 'beside' : 'below';
		$classes   = 'mybot-launcher mybot-launcher--' . $position;

		if ( '' !== trim( $label ) ) {
			$classes .= ' mybot-launcher--label-' . $style;
		}

		/**
		 * Filters whether the floating button draws attention to itself (1.22.5).
		 *
		 * The owner asked for a button that vibrates, so it is on by default. It is a FILTER rather
		 * than a setting on purpose: a moving element on every page is a taste decision, not a
		 * switch a site owner should have to hunt for, and a filter lets a site that disagrees turn
		 * it off in one line without another option in the database.
		 *
		 * @param bool $vibrate Whether to add the animation class. Default true.
		 */
		$vibrate = (bool) apply_filters( 'mybot_launcher_vibrate', true );
		?>
		<div class="<?php echo esc_attr( $classes ); ?>"
			style="--mybot-color: <?php echo esc_attr( (string) $this->settings->get( 'primary_color' ) ); ?>;">
			<button type="button" class="mybot-launcher__button" aria-expanded="false"
				aria-label="<?php echo esc_attr( $launcher_label['open'] ); ?>">
				<span class="mybot-launcher__icon<?php echo $vibrate ? ' mybot-launcher__icon--vibrate' : ''; ?>" aria-hidden="true">
					<img src="<?php echo esc_url( MYBOT_PLUGIN_URL . 'assets/images/mybot-logo.png' ); ?>" alt="" width="34" height="34" />
				</span>
				<?php if ( '' !== trim( $label ) ) : ?>
					<span class="mybot-launcher__label"><?php echo esc_html( $label ); ?></span>
				<?php endif; ?>
			</button>

			<?php if ( '' !== trim( $teaser ) && $delay > 0 ) : ?>
				<?php
				/*
				 * `hidden` in the markup, not in the script: the bubble must not appear for the moment
				 * between the page painting and the script running, or the "delay" would only be a delay
				 * for people whose browser is slow.
				 */
				?>
				<div class="mybot-launcher__teaser" hidden>
					<button type="button" class="mybot-launcher__teaser-open">
						<span class="mybot-launcher__teaser-text"><?php echo esc_html( $teaser ); ?></span>
					</button>
					<button type="button" class="mybot-launcher__teaser-close" aria-label="<?php echo esc_attr( $launcher_label['close'] ); ?>">&times;</button>
				</div>
			<?php endif; ?>
		</div>

		<div class="mybot-floating-panel" data-mybot-panel="<?php echo esc_attr( $position ); ?>" hidden>
			<?php
			$mybot_panel_html = self::get_widget_markup(
				array(
					'title'    => mybot()->languages->string( mybot()->languages->default_code(), 'bot_name' ),
					'position' => $position,
					'mode'     => 'auto',
				)
			);

			echo $mybot_panel_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_widget_markup() escapes every value it prints.
			?>
		</div>
		<?php
	}

	/**
	 * Registers the shortcode.
	 *
	 * @return void
	 */
	public function register_shortcode() {
		add_shortcode( 'mybot', array( $this, 'render_shortcode' ) );
		add_shortcode( 'mybot_help', array( $this, 'render_help_shortcode' ) );
	}

	/**
	 * Renders the [mybot_help] shortcode: a help-centre hero with a search box, and a way into the chat.
	 *
	 * WHAT IT IS FOR
	 *
	 * A support page usually looks like a help centre: a title, a big "what do you need?" box, results that
	 * appear as the visitor types, and a way to reach a person. `[mybot]` drops the whole chat widget into a
	 * page; this one gives the page the SEARCH half — over the site's own published content — and hands the
	 * visitor to the assistant when the search finds nothing.
	 *
	 * Every visible word is an attribute, because this is page content: the author writes in the language of
	 * their visitors. The defaults are English and translatable; a Vietnamese page is written in Vietnamese
	 * without touching the plugin.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function render_help_shortcode( $atts ) {
		if ( ! self::should_load() ) {
			return '';
		}

		$atts = shortcode_atts(
			array(
				'title'       => __( 'How can we help?', 'aihouse' ),
				'subtitle'    => '',
				'placeholder' => __( 'Search the help pages', 'aihouse' ),
				'button'      => __( 'Search', 'aihouse' ),
				'label'       => __( 'Search the help pages', 'aihouse' ),
				'ask'         => __( 'Ask the assistant instead', 'aihouse' ),
				'topics'      => '',
			),
			$atts,
			'mybot_help'
		);

		wp_enqueue_style(
			'mybot-help',
			MYBOT_PLUGIN_URL . 'public/css/mybot-help.css',
			array( 'mybot-public' ),
			MYBOT_VERSION,
			'all'
		);

		/*
		 * Depends on `mybot-public`: the nonce and the search URL arrive in `window.mybotConfig`, and a search
		 * box that posts without a nonce fails on every cached page.
		 */
		wp_enqueue_script(
			'mybot-help',
			MYBOT_PLUGIN_URL . 'public/js/mybot-help.js',
			array( 'mybot-public' ),
			MYBOT_VERSION,
			true
		);

		$id = 'mybot-help-q-' . wp_unique_id();

		$topics = '';

		foreach ( explode( ',', (string) $atts['topics'] ) as $topic ) {
			$topic = trim( $topic );

			if ( '' === $topic ) {
				continue;
			}

			$parts = explode( '|', $topic, 2 );
			$name  = trim( $parts[0] );
			$url   = isset( $parts[1] ) ? esc_url( trim( $parts[1] ) ) : '';

			// `esc_url()` returns '' for a scheme it refuses, so a `javascript:` topic link cannot be built.
			if ( '' === $name || '' === $url ) {
				continue;
			}

			$topics .= '<li class="mybot-help__topic"><a href="' . $url . '">' . esc_html( $name ) . '</a></li>';
		}

		$html  = '<section class="mybot-help" data-mybot-help>';
		$html .= '<div class="mybot-help__inner">';
		$html .= '<h2 class="mybot-help__title">' . esc_html( $atts['title'] ) . '</h2>';

		if ( '' !== trim( (string) $atts['subtitle'] ) ) {
			$html .= '<p class="mybot-help__subtitle">' . esc_html( $atts['subtitle'] ) . '</p>';
		}

		$html .= '<form class="mybot-help__form" role="search" data-mybot-help-form>';
		$html .= '<label class="screen-reader-text" for="' . esc_attr( $id ) . '">' . esc_html( $atts['label'] ) . '</label>';
		$html .= '<input id="' . esc_attr( $id ) . '" class="mybot-help__input" type="search" name="q"'
			. ' placeholder="' . esc_attr( $atts['placeholder'] ) . '" autocomplete="off" maxlength="120" data-mybot-help-input>';
		$html .= '<button type="submit" class="mybot-help__submit">' . esc_html( $atts['button'] ) . '</button>';
		$html .= '</form>';
		$html .= '<p class="mybot-help__status" role="status" aria-live="polite" data-mybot-help-status></p>';
		$html .= '<ul class="mybot-help__results" data-mybot-help-results hidden></ul>';

		if ( '' !== $topics ) {
			$html .= '<ul class="mybot-help__topics">' . $topics . '</ul>';
		}

		$html .= '<p class="mybot-help__ask"><button type="button" class="mybot-help__ask-button" data-mybot-help-ask>'
			. esc_html( $atts['ask'] ) . '</button></p>';
		$html .= '</div></section>';

		return $html;
	}

	/**
	 * Renders the [mybot] shortcode.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function render_shortcode( $atts ) {
		$default = mybot()->languages->default_code();
		$raw     = is_array( $atts ) ? $atts : array();

		$atts = shortcode_atts(
			array(
				'title'  => '',
				'height' => 480,
				'theme'  => 'light',
				'mode'   => 'auto',
				'lang'   => $default,
			),
			$atts,
			'mybot'
		);

		$atts['height'] = absint( $atts['height'] );
		$atts['theme']  = in_array( $atts['theme'], array( 'light', 'dark' ), true ) ? $atts['theme'] : 'light';
		$atts['mode']   = in_array( $atts['mode'], array( 'auto', 'quick', 'deep' ), true ) ? $atts['mode'] : 'auto';
		$atts['lang']   = mybot()->languages->resolve( $atts['lang'] );

		/*
		 * `[mybot title="Hỗ trợ"]` used to be painted and then replaced a moment later, when the
		 * script repainted the header in the chat language — a documented attribute with no effect
		 * (docs/08 muc 6.41). This flag is what tells the script to leave the author's title alone.
		 */
		$atts['titleLock'] = isset( $raw['title'] ) && '' !== trim( (string) $raw['title'] );

		return self::get_widget_markup( $atts );
	}

	/**
	 * Enqueues the front-end CSS and JS.
	 *
	 * @return void
	 */
	public function enqueue_assets() {
		if ( ! self::should_load() ) {
			return;
		}

		wp_enqueue_style(
			'mybot-public',
			MYBOT_PLUGIN_URL . 'public/css/mybot-public.css',
			array(),
			MYBOT_VERSION,
			'all'
		);

		wp_enqueue_script(
			'mybot-public',
			MYBOT_PLUGIN_URL . 'public/js/mybot-public.js',
			array(),
			MYBOT_VERSION,
			true
		);

		wp_localize_script( 'mybot-public', 'mybotConfig', self::get_config() );
	}
}
