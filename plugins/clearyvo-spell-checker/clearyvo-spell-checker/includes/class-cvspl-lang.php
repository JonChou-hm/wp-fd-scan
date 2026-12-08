<?php
/**
 * Spell Checker 0.4.0: text in other languages and names.
 *
 * Other languages: a page, sentence or title written in another language than the dictionary (a Dutch post on an
 * English site, a Dutch sentence in an English post) is left out of the check instead of being reported word by word.
 * The language of a page comes from Polylang or WPML when they set it, else from the common words of the text; the
 * language of a sentence from its common words. Pages and sentences left out are counted per language and shown above
 * the results, with a link to add a dictionary for that language.
 *
 * Names: product and company names of the WordPress world, and the names of the installed plugins and themes, are known
 * words. After a check, words that are always written with a capital letter and appear three times or more are listed
 * separately as "possibly names" (no suggestions, no Replace everywhere) instead of as misspellings.
 *
 * @package CVSPL
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'CVSPL_Lang', false ) ) {

	final class CVSPL_Lang {

		const NAMES_OPTION    = 'cvspl_names';      // Lower-case words of the last check that are probably names or terms.
		const VARIANTS_OPTION = 'cvspl_variants';   // 0.4.1: lower-case words right in the other English spelling.

		/**
		 * Common words that are typical of one language (words that are also common English words are left out of the
		 * other lists, so an English sentence never looks foreign).
		 */
		const WORDS = array(
			'en' => 'the and of to that with for this are was you your have from not but which can will be on or an as at by they their we our if what when how more there been has would should about into than',
			'nl' => 'het een van zijn voor niet met ook maar wordt deze dit naar bij kan worden heeft hebben wat hoe jouw uw nog dan door tot uit aan meer welke wanneer omdat geen waar veel hier alleen elke kunt moet zoals daarom wel',
			'de' => 'der das und ist nicht mit sich auf für ein eine einen dem den des auch wird werden oder aber wie wenn noch nur sind bei zum zur über wir ich kann können mehr sehr dass durch nach vom diese dieser ihre',
			'fr' => 'le la les des du une est et que qui pour dans pas sur avec ce cette sont nous vous leur mais comme être avoir aux où très sans peut tout faire votre vos aussi',
			'es' => 'el los las del una que por para con como pero más está también este esta puede hay cuando muy sobre entre todo hacer usted nuestro ya fue ser tiene lo sus',
			'it' => 'il gli della delle dei che è una con non sono anche più questo questa nel nella alla del ma molto può essere tutti ogni già dove quando loro cui',
			'pt' => 'os da das do dos um uma que não com para por mais como são está também mas isso este esta pode muito quando já seu sua ao foi ser tem',
			'hu' => 'az és hogy nem egy van meg csak ez azt ami már még vagy ha kell lehet nagyon minden után között például amely amikor itt ott lesz volt vannak akkor mert',
			'pl' => 'się nie jest że jak ale od po dla oraz są czy tak przez przy jego jej który która które może tylko już bardzo tym ten',
			'cs' => 'je se na že jsou ale jak pro nebo který která které jeho také jen už velmi při podle být může tak této tento',
			'sv' => 'och att det som är för på med inte av har kan om från eller också denna detta vara blir mycket alla när så vi ni sig',
		);

		/** English names of the languages above. */
		public static function name( $code ) {
			$n = array(
				'en' => __( 'English', 'clearyvo-spell-checker' ),
				'nl' => __( 'Dutch', 'clearyvo-spell-checker' ),
				'de' => __( 'German', 'clearyvo-spell-checker' ),
				'fr' => __( 'French', 'clearyvo-spell-checker' ),
				'es' => __( 'Spanish', 'clearyvo-spell-checker' ),
				'it' => __( 'Italian', 'clearyvo-spell-checker' ),
				'pt' => __( 'Portuguese', 'clearyvo-spell-checker' ),
				'hu' => __( 'Hungarian', 'clearyvo-spell-checker' ),
				'pl' => __( 'Polish', 'clearyvo-spell-checker' ),
				'cs' => __( 'Czech', 'clearyvo-spell-checker' ),
				'sv' => __( 'Swedish', 'clearyvo-spell-checker' ),
			);
			if ( '?' === $code ) {
				return __( 'Other language', 'clearyvo-spell-checker' );
			}
			return isset( $n[ $code ] ) ? $n[ $code ] : strtoupper( $code );
		}

		/** @var array lang => [ posts => n, parts => n ] of the batch being prepared. */
		public static $skipped = array();

		/** @var array|null lang => word set. */
		private static $sets = null;

		private static function sets() {
			if ( null === self::$sets ) {
				self::$sets = array();
				foreach ( self::WORDS as $l => $w ) {
					self::$sets[ $l ] = array_flip( explode( ' ', $w ) );
				}
			}
			return self::$sets;
		}

		/** Language of the dictionary (en_US → en). */
		public static function base() {
			$s = CVSPL_Store::settings();
			return strtolower( substr( (string) $s['lang'], 0, 2 ) );
		}

		private static function tokens( $text ) {
			$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
			return preg_match_all( '/[\p{L}\p{M}]+/u', $text, $m ) ? $m[0] : array();
		}

		/**
		 * Language of a piece of text, or '' when the common words do not tell it clearly.
		 *
		 * @param string $text Text.
		 * @param int    $min  Fewest common words needed.
		 * @return string
		 */
		public static function detect( $text, $min = 2 ) {
			$tok = self::tokens( $text );
			if ( count( $tok ) < 4 ) {
				return '';
			}
			$score = array();
			foreach ( self::sets() as $l => $set ) {
				$n = 0;
				foreach ( $tok as $t ) {
					if ( isset( $set[ $t ] ) ) {
						++$n;
					}
				}
				$score[ $l ] = $n;
			}
			arsort( $score );
			$best   = (int) reset( $score );
			$lang   = (string) key( $score );
			$second = (int) next( $score );
			if ( $best < $min || $best < 2 * $second || $best / count( $tok ) < 0.08 ) {
				return '';
			}
			return $lang;
		}

		/** Language Polylang or WPML gives the post ('' none). */
		private static function post_lang( $post ) {
			if ( function_exists( 'pll_get_post_language' ) ) {
				$l = pll_get_post_language( $post->ID, 'slug' );
				if ( is_string( $l ) && '' !== $l ) {
					return strtolower( substr( $l, 0, 2 ) );
				}
			}
			$d = apply_filters( 'wpml_post_language_details', null, $post->ID );
			if ( is_array( $d ) && ! empty( $d['language_code'] ) ) {
				return strtolower( substr( (string) $d['language_code'], 0, 2 ) );
			}
			return '';
		}

		private static function count( $lang, $what ) {
			if ( ! isset( self::$skipped[ $lang ] ) ) {
				self::$skipped[ $lang ] = array( 'posts' => 0, 'parts' => 0 );
			}
			++self::$skipped[ $lang ][ $what ];
		}

		/**
		 * The text of a post without the parts written in another language than the dictionary.
		 *
		 * @param string  $text Text of the post (parts separated by new lines).
		 * @param WP_Post $post Post.
		 * @return string
		 */
		public static function filter( $text, $post ) {
			$base = self::base();
			if ( ! isset( self::WORDS[ $base ] ) || ! apply_filters( 'cvspl_skip_other_languages', true ) ) {
				return $text;
			}
			$pl = $post instanceof WP_Post ? self::post_lang( $post ) : '';
			if ( '' !== $pl && $pl !== $base ) {
				self::count( $pl, 'posts' );
				return '';
			}
			if ( '' === $pl && count( self::tokens( $text ) ) >= 40 ) {
				$l = self::detect( $text, 6 );
				if ( '' !== $l && $l !== $base ) {
					self::count( $l, 'posts' );
					return '';
				}
			}
			// Sentence by sentence (and every line, e.g. a title): a sentence in another language is left out.
			$parts = preg_split( '/(?<=[.!?:;])\s+|\R+/u', $text );
			$keep  = array();
			foreach ( (array) $parts as $p ) {
				$l = self::detect( $p );
				if ( '' !== $l && $l !== $base ) {
					self::count( $l, 'parts' );
					continue;
				}
				$keep[] = $p;
			}
			return implode( "\n", $keep );
		}

		/** Adds the counts of a batch to the state of the check. */
		public static function save_counts() {
			if ( ! self::$skipped ) {
				return;
			}
			$st  = CVSPL_Store::state();
			$all = isset( $st['other'] ) && is_array( $st['other'] ) ? $st['other'] : array();
			foreach ( self::$skipped as $l => $c ) {
				$all[ $l ]['posts'] = (int) ( $all[ $l ]['posts'] ?? 0 ) + $c['posts'];
				$all[ $l ]['parts'] = (int) ( $all[ $l ]['parts'] ?? 0 ) + $c['parts'];
			}
			$st['other'] = $all;
			CVSPL_Store::save_state( $st );
			self::$skipped = array();
		}

		/** The note above the results: what was left out, per language. */
		public static function render_note() {
			$st = CVSPL_Store::state();
			if ( empty( $st['other'] ) || ! is_array( $st['other'] ) ) {
				return;
			}
			$bits = array();
			foreach ( $st['other'] as $l => $c ) {
				$b = array();
				if ( ! empty( $c['posts'] ) ) {
					/* translators: %s: number of pages. */
					$b[] = sprintf( _n( '%s page', '%s pages', (int) $c['posts'], 'clearyvo-spell-checker' ), number_format_i18n( (int) $c['posts'] ) );
				}
				if ( ! empty( $c['parts'] ) ) {
					/* translators: %s: number of sentences or titles. */
					$b[] = sprintf( _n( '%s sentence', '%s sentences', (int) $c['parts'], 'clearyvo-spell-checker' ), number_format_i18n( (int) $c['parts'] ) );
				}
				if ( $b ) {
					/* translators: 1: language, 2: "3 pages and 12 sentences". */
					$bits[] = sprintf( __( '%1$s: %2$s', 'clearyvo-spell-checker' ), self::name( $l ), implode( ', ', $b ) );
				}
			}
			if ( ! $bits ) {
				return;
			}
			WPSiteChecker_UI::notice(
				/* translators: 1: list like "Dutch: 3 pages, 12 sentences", 2: dictionary language. */
				sprintf( __( 'Not checked, written in another language than the %2$s dictionary – %1$s. To check them too, add a dictionary of that language under Settings and check with it.', 'clearyvo-spell-checker' ), implode( '; ', $bits ), self::name( self::base() ) ),
				'info',
				false
			);
		}

		/* ------------------------------------------------------------------------------------------------ names */

		/** Product and company names of the WordPress world that dictionaries do not know. */
		const BRANDS = 'WordPress WooCommerce Gutenberg Elementor Divi Beaver Oxygen Bricks Kadence Astra GeneratePress Avada Blocksy Spectra Yoast RankMath Rank Math AIOSEO SEOPress Jetpack Akismet Wordfence Sucuri iThemes Solid UpdraftPlus Duplicator BackWPup Jetpack Smush Imagify ShortPixel EWWW Optimole TinyPNG Cloudflare Cloudinary BunnyCDN Bunny KeyCDN LiteSpeed WP Rocket Autoptimize Perfmatters NitroPack Hostinger SiteGround Kinsta WPEngine Bluehost GoDaddy Namecheap Websupport cPanel Plesk phpMyAdmin MySQL MariaDB PHP JavaScript jQuery WebP AVIF SVG PNG JPEG Hunspell DeepL Polylang WPML TranslatePress Weglot Loco GTranslate Complianz CookieYes Borlabs Iubenda Termly Mailchimp Brevo Sendinblue Klaviyo ConvertKit MailPoet FluentCRM Fluent WPForms Gravity Ninja Formidable Contact Form ACF Pods Toolset Metabox CPT Stripe PayPal Klarna Barion SimplePay Lemon Squeezy LemonSqueezy Gumroad Shopify Wix Squarespace Webflow Joomla Drupal Magento PrestaShop OpenCart Etsy Amazon eBay Google Gmail YouTube Vimeo Spotify SoundCloud Instagram Facebook Meta WhatsApp Messenger TikTok LinkedIn Pinterest Reddit Twitter Bluesky Mastodon Threads Telegram Viber Slack Discord Zoom Calendly Trello Asana Notion Airtable Zapier Make IFTTT ChatGPT OpenAI Claude Anthropic Gemini Copilot Midjourney Perplexity Bing Yandex Baidu DuckDuckGo Semrush Ahrefs Moz Screaming Frog Lighthouse PageSpeed Analytics Tag Manager Search Console Merchant AdSense AdWords Hotjar Clarity Matomo Plausible Fathom Mailgun SendGrid Postmark SparkPost Brevo GitHub GitLab Bitbucket npm Composer Docker Kubernetes Vercel Netlify Heroku Hetzner DigitalOcean Linode Vultr AWS Azure macOS iOS iPadOS iPhone iPad Android Chrome Firefox Safari Edge Opera Brave Clearyvo Lemon Backblaze Wasabi DreamObjects OpenStack Rackspace Cyberduck FileZilla WinSCP Transmit Gravatar Heroicons Lucide Tabler Phosphor Feather Fontawesome Imagick ImageMagick Poedit Wayback Equalize Jordy Meow Compari Pazaruvaj Árukereső Arukereso Flesch Kincaid Contentful Microdata Redis Memcached Varnish OPcache Nginx Apache HPOS Ctrl Cmd WPMU Updraft UpdraftPlus Query Monitor Kinsta Pressable Flywheel Hetzner Cloudways Freemius Envato ThemeForest CodeCanyon Mailpoet Omnisend Shopify Vimeo Unsplash Pexels Pixabay Figma Canva Photoshop Lightroom Gimp Inkscape';

		/**
		 * Known names: the list above and the words of the installed plugins' and themes' names.
		 *
		 * @return string[]
		 */
		public static function names() {
			$out = array();
			foreach ( explode( ' ', self::BRANDS ) as $w ) {
				$out[ $w ] = true;
			}
			if ( ! function_exists( 'get_plugins' ) && is_file( ABSPATH . 'wp-admin/includes/plugin.php' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			$src = array();
			if ( function_exists( 'get_plugins' ) ) {
				foreach ( (array) get_plugins() as $p ) {
					$src[] = (string) ( $p['Name'] ?? '' );
					$src[] = (string) ( $p['Author'] ?? '' );
				}
			}
			foreach ( wp_get_themes() as $t ) {
				$src[] = (string) $t->get( 'Name' );
				$src[] = (string) $t->get( 'Author' );
			}
			foreach ( $src as $s ) {
				if ( preg_match_all( '/[\p{Lu}][\p{L}\p{M}]+/u', wp_strip_all_tags( $s ), $m ) ) {
					foreach ( $m[0] as $w ) {
						$out[ $w ] = true;
					}
				}
			}
			return array_keys( $out );
		}

		/**
		 * Letters of the dictionary's language: a word with another letter (á or ő on an English site) is a name or a
		 * word of another language, not a misspelling. Letters a – z always count; others when the dictionary uses them.
		 *
		 * @return array letter => true
		 */
		public static function alphabet() {
			$s    = CVSPL_Store::settings();
			$lang = CVSPL_Store::languages()[ $s['lang'] ];
			$key  = 'cvspl_abc_' . md5( $s['lang'] . '|' . ( $lang['ver'] ?? CVSPL_VERSION ) );
			$abc  = get_transient( $key );
			if ( is_array( $abc ) ) {
				return $abc;
			}
			$abc = array_fill_keys( range( 'a', 'z' ), true );
			$f   = $lang['dir'] . $s['lang'] . '.dic';
			$txt = is_readable( $f ) ? (string) file_get_contents( $f ) : '';   // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local dictionary file.
			if ( '' !== $txt && preg_match_all( '/[^\x00-\x7F]/u', $txt, $m ) ) {
				$words = max( 1, substr_count( $txt, "\n" ) );
				foreach ( array_count_values( $m[0] ) as $ch => $n ) {
					if ( $n >= max( 3, $words / 5000 ) ) {
						$abc[ function_exists( 'mb_strtolower' ) ? mb_strtolower( $ch, 'UTF-8' ) : $ch ] = true;
					}
				}
			}
			set_transient( $key, $abc, WEEK_IN_SECONDS );
			return $abc;
		}

		/**
		 * After a check, the words listed apart as "possibly names and terms" (no suggestions, no Replace everywhere):
		 * - always written with a capital letter and found three times or more (a name);
		 * - written with a letter the dictionary's language does not use (Árukereső on an English site);
		 * - 0.4.1: found five times or more on three pages or more, written the same way (a term of the site).
		 * Words right in the other English spelling are listed apart as that, not here.
		 */
		public static function find_names() {
			global $wpdb;
			$t = CVSPL_Store::table();
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
			$rows  = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT word, SUM(hits) AS h FROM %i GROUP BY BINARY word', $t ), ARRAY_A );
			$pages = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT LOWER(word) AS w, COUNT(DISTINCT post_id) AS p FROM %i GROUP BY LOWER(word)', $t ), ARRAY_A );
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$on = array();
			foreach ( $pages as $r ) {
				$on[ CVSPL_Store::lower( (string) $r['w'] ) ] = (int) $r['p'];
			}
			$abc  = self::alphabet();
			$vars = array_flip( self::variants() );
			$agg  = array();
			foreach ( $rows as $r ) {
				$w = (string) $r['word'];
				$k = CVSPL_Store::lower( $w );
				if ( ! isset( $agg[ $k ] ) ) {
					$agg[ $k ] = array( 'hits' => 0, 'lower' => false, 'forms' => 0 );
				}
				$agg[ $k ]['hits'] += (int) $r['h'];
				++$agg[ $k ]['forms'];
				if ( ! preg_match( '/^\p{Lu}/u', $w ) ) {
					$agg[ $k ]['lower'] = true;
				}
			}
			$names = array();
			foreach ( $agg as $k => $a ) {
				if ( isset( $vars[ $k ] ) ) {
					continue;
				}
				$foreign = false;
				if ( preg_match_all( '/\p{L}/u', $k, $m ) ) {
					foreach ( $m[0] as $ch ) {
						if ( ! isset( $abc[ $ch ] ) ) {
							$foreign = true;
							break;
						}
					}
				}
				$name = ! $a['lower'] && $a['hits'] >= 3;
				$term = $a['hits'] >= 5 && ( $on[ $k ] ?? 0 ) >= 3;
				if ( ! $foreign && ( $name || $term ) && self::near_word( $k ) ) {
					continue;   // 0.4.2: one letter away from a dictionary word (Proccess, sentance): a repeated mistake.
				}
				if ( $foreign || $name || $term ) {
					$names[] = (string) $k;
				}
			}
			update_option( self::NAMES_OPTION, array_slice( $names, 0, 2000 ), false );
		}

		/**
		 * 0.4.2: whether a dictionary word is one letter away (added, removed, changed or two swapped) – then a word
		 * repeated on several pages is a repeated mistake, not a name or term.
		 *
		 * @param string $w Lower-case word.
		 * @return bool
		 */
		private static function near_word( $w ) {
			static $by_len = null;
			if ( null === $by_len ) {
				$by_len = array();
				$s      = CVSPL_Store::settings();
				$lang   = CVSPL_Store::languages()[ $s['lang'] ];
				$f      = $lang['dir'] . $s['lang'] . '.dic';
				$txt    = is_readable( $f ) ? (string) file_get_contents( $f ) : '';   // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local dictionary file.
				$lines = explode( "\n", $txt );
				if ( ! empty( $s['terms'] ) ) {
					$lines = array_merge( $lines, CVSPL_Terms::words() );   // Ostheotomy is near osteotomy
				}
				foreach ( $lines as $line ) {
					$stem = strtolower( trim( (string) strtok( $line, '/' ) ) );
					if ( '' !== $stem && ! ctype_digit( $stem ) ) {
						$by_len[ strlen( $stem ) ][] = $stem;
					}
				}
			}
			$len = strlen( $w );
			if ( $len < 4 || $len > 255 ) {
				return false;
			}
			foreach ( array( $len - 1, $len, $len + 1 ) as $l ) {
				foreach ( $by_len[ $l ] ?? array() as $d ) {
					if ( levenshtein( $w, $d ) <= 1 ) {
						return true;
					}
					if ( $l === $len && count_chars( $w, 1 ) === count_chars( $d, 1 ) && levenshtein( $w, $d ) === 2 ) {
						$diff = 0;
						for ( $i = 0; $i < $len; $i++ ) {
							$diff += (int) ( $w[ $i ] !== $d[ $i ] );
						}
						if ( 2 === $diff ) {
							return true;   // two letters swapped
						}
					}
				}
			}
			return false;
		}

		/**
		 * 0.4.1: words the browser found right in the other English spelling (optimize with a UK dictionary).
		 *
		 * @param mixed $words Words from the browser.
		 */
		public static function add_variants( $words ) {
			if ( ! is_array( $words ) || ! $words ) {
				return;
			}
			$all = self::variants();
			foreach ( array_slice( $words, 0, 500 ) as $w ) {
				$w = CVSPL_Store::clean_word( is_string( $w ) ? $w : '' );
				if ( '' !== $w ) {
					$all[] = CVSPL_Store::lower( $w );
				}
			}
			update_option( self::VARIANTS_OPTION, array_slice( array_values( array_unique( $all ) ), 0, 2000 ), false );
		}

		/** @return string[] Lower-case words right in the other English spelling. */
		public static function variants() {
			$n = get_option( self::VARIANTS_OPTION, array() );
			return is_array( $n ) ? array_map( 'strval', $n ) : array();
		}

		/** 0.4.1: the "Other English spelling" table: real findings, with Fix and Replace everywhere. */
		public static function render_variants() {
			if ( ! self::variants() ) {
				return;
			}
			$data = CVSPL_Store::grouped( '', 0, 200, 'variants' );
			if ( ! $data['rows'] ) {
				return;
			}
			$s     = CVSPL_Store::settings();
			$langs = CVSPL_Store::languages();
			$other = 'en_US' === $s['lang'] ? 'British' : 'American';
			$other = 'British' === $other ? __( 'British', 'clearyvo-spell-checker' ) : __( 'American', 'clearyvo-spell-checker' );
			WPSiteChecker_UI::heading( __( 'Other English spelling', 'clearyvo-spell-checker' ), 'cvspl-variants' );
			WPSiteChecker_UI::html(
				'<p class="cvf-detail">' . esc_html(
					sprintf(
						/* translators: 1: "American" or "British", 2: dictionary name. */
						__( 'Right in %1$s English, but your dictionary is %2$s. Fix them to keep one spelling on the site, or choose the other dictionary in Settings.', 'clearyvo-spell-checker' ),
						$other,
						$langs[ $s['lang'] ]['label']
					)
				) . '</p>'
			);
			CVSPL_Admin::render_table( $data['rows'], 'cvspl-variants-table', __( 'Other English spelling', 'clearyvo-spell-checker' ) );
		}

		/** @return string[] Lower-case "possibly names" of the last check. */
		public static function possible_names() {
			$n = get_option( self::NAMES_OPTION, array() );
			return is_array( $n ) ? array_map( 'strval', $n ) : array();
		}

		/** The "Possibly names" table (no suggestions, no Replace everywhere). */
		public static function render_names() {
			$names = self::possible_names();
			if ( ! $names ) {
				return;
			}
			$data = CVSPL_Store::grouped( '', 0, 200, 'names' );
			if ( ! $data['rows'] ) {
				return;
			}
			WPSiteChecker_UI::heading( __( 'Possibly names and terms', 'clearyvo-spell-checker' ), 'cvspl-names' );
			WPSiteChecker_UI::html( '<p class="cvf-detail">' . esc_html__( 'Not in the dictionary, but probably not a mistake: always written with a capital letter, written with letters of another language, or used the same way on several pages. Add the real names and terms to the dictionary; a true mistake can be fixed on its page.', 'clearyvo-spell-checker' ) . '</p>' );
			WPSiteChecker_UI::table_open( array( 'id' => 'cvspl-names-table', 'label' => __( 'Possibly names and terms', 'clearyvo-spell-checker' ) ) );
			WPSiteChecker_UI::table_head(
				array(
					'word'    => __( 'Word', 'clearyvo-spell-checker' ),
					'pages'   => __( 'Found on', 'clearyvo-spell-checker' ),
					'actions' => __( 'Actions', 'clearyvo-spell-checker' ),
				)
			);
			echo '<tbody>';
			foreach ( $data['rows'] as $r ) {
				echo '<tr data-cvspl-word="' . esc_attr( $r['word'] ) . '"><td class="column-word"><strong class="cvspl-word">' . esc_html( $r['word'] ) . '</strong>';
				/* translators: %s: number of times. */
				echo '<span class="cvf-detail">' . esc_html( sprintf( _n( '%s time', '%s times', $r['hits'], 'clearyvo-spell-checker' ), number_format_i18n( $r['hits'] ) ) ) . '</span></td><td class="column-pages">';
				$links = array();
				foreach ( array_slice( $r['posts'], 0, 3 ) as $p ) {
					$title   = get_the_title( $p[0] );
					$edit    = get_edit_post_link( $p[0], 'raw' );
					$links[] = $edit ? '<a href="' . esc_url( $edit ) . '">' . esc_html( '' !== $title ? $title : __( '(no title)', 'clearyvo-spell-checker' ) ) . '</a>' : esc_html( $title );
				}
				echo wp_kses( implode( ', ', $links ), array( 'a' => array( 'href' => array() ) ) );
				if ( $r['count'] > 3 ) {
					/* translators: %s: number of pages. */
					echo ' ' . esc_html( sprintf( __( 'and %s more', 'clearyvo-spell-checker' ), number_format_i18n( $r['count'] - 3 ) ) );
				}
				echo '</td><td class="column-actions"><button type="button" class="button button-small" data-cvspl-act="dict">' . esc_html__( 'Add to dictionary', 'clearyvo-spell-checker' ) . '</button> ';
				echo '<button type="button" class="button-link" data-cvspl-act="ignore">' . esc_html__( 'Ignore everywhere', 'clearyvo-spell-checker' ) . '</button></td></tr>';
			}
			echo '</tbody>';
			WPSiteChecker_UI::table_close();
		}
	}
}
