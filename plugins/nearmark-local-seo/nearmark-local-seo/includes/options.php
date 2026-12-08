<?php
/**
 * Settings: one option array, `nearmark_options`. Every field is described once
 * in nearmark_fields() and that list drives the Customizer and sanitizing.
 * Add-ons add their own fields through the `nearmark_fields` filter.
 *
 * @package NearmarkLocalSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Business types offered (schema.org types Google understands).
 *
 * @return array
 */
function nearmark_business_types() {
	return array(
		'LocalBusiness'               => __( 'Local business (general)', 'nearmark-local-seo' ),
		'SportsActivityLocation'      => __( 'Sports training / facility', 'nearmark-local-seo' ),
		'SportsClub'                  => __( 'Sports club or team program', 'nearmark-local-seo' ),
		'EducationalOrganization'     => __( 'School, lessons or tutoring', 'nearmark-local-seo' ),
		'ExerciseGym'                 => __( 'Gym or fitness studio', 'nearmark-local-seo' ),
		'ProfessionalService'         => __( 'Professional service', 'nearmark-local-seo' ),
		'HomeAndConstructionBusiness' => __( 'Home services / contractor', 'nearmark-local-seo' ),
		'HVACBusiness'                => __( 'Heating and air conditioning', 'nearmark-local-seo' ),
		'Plumber'                     => __( 'Plumber', 'nearmark-local-seo' ),
		'Electrician'                 => __( 'Electrician', 'nearmark-local-seo' ),
		'AutoRepair'                  => __( 'Auto repair', 'nearmark-local-seo' ),
		'Restaurant'                  => __( 'Restaurant', 'nearmark-local-seo' ),
		'CafeOrCoffeeShop'            => __( 'Café or coffee shop', 'nearmark-local-seo' ),
		'Store'                       => __( 'Shop / retail', 'nearmark-local-seo' ),
		'HealthAndBeautyBusiness'     => __( 'Salon, spa or beauty', 'nearmark-local-seo' ),
		'MedicalBusiness'             => __( 'Medical or health practice', 'nearmark-local-seo' ),
		'Dentist'                     => __( 'Dentist', 'nearmark-local-seo' ),
		'LegalService'                => __( 'Lawyer / legal service', 'nearmark-local-seo' ),
		'AccountingService'           => __( 'Accountant', 'nearmark-local-seo' ),
		'RealEstateAgent'             => __( 'Real estate', 'nearmark-local-seo' ),
		'EntertainmentBusiness'       => __( 'Entertainment / events', 'nearmark-local-seo' ),
		'MusicGroup'                  => __( 'Band or musician', 'nearmark-local-seo' ),
		'OnlineBusiness'              => __( 'Online business (software, courses, services online)', 'nearmark-local-seo' ),
		'OnlineStore'                 => __( 'Online shop (sells online only)', 'nearmark-local-seo' ),
		'Organization'                => __( 'Organization (no storefront)', 'nearmark-local-seo' ),
	);
}

/**
 * Is this an online / no-storefront business (no town, address, phone or
 * opening hours expected)?
 *
 * @return bool
 */
function nearmark_is_online() {
	return in_array( nearmark_opt( 'type' ), array( 'OnlineBusiness', 'OnlineStore', 'Organization' ), true );
}

/**
 * Every setting: key => [type, default, section, label, description].
 * Types: text, textarea, email, url, tel, select, checkbox, media, page, number.
 *
 * @return array
 */
function nearmark_fields() {
	static $f = null;
	if ( null !== $f ) {
		return $f;
	}
	$f = array(
		/* Business details */
		'name'          => array( 'text', '', 'business', __( 'Business name', 'nearmark-local-seo' ), __( 'Exactly how it should appear on Google. Use the same name everywhere (site, Google, Facebook).', 'nearmark-local-seo' ) ),
		'type'          => array( 'select', 'LocalBusiness', 'business', __( 'Type of business', 'nearmark-local-seo' ), __( 'Sell online only (software, courses, downloads)? Choose "Online business" or "Online shop": the health check then stops asking for a town, address, phone and opening hours.', 'nearmark-local-seo' ) ),
		'description'   => array( 'textarea', '', 'business', __( 'Short description', 'nearmark-local-seo' ), __( 'One or two sentences: what you do, for whom, and where. Search engines and AI tools quote this.', 'nearmark-local-seo' ) ),
		'phone'         => array( 'tel', '', 'business', __( 'Phone', 'nearmark-local-seo' ), __( 'Shown publicly.', 'nearmark-local-seo' ) ),
		'email'         => array( 'email', '', 'business', __( 'Email', 'nearmark-local-seo' ), __( 'Shown publicly (in the page code Google reads and in llms.txt). Use a business address, not a personal one, or leave it blank.', 'nearmark-local-seo' ) ),
		'street'        => array( 'text', '', 'business', __( 'Street address', 'nearmark-local-seo' ), '' ),
		'city'          => array( 'text', '', 'business', __( 'Town / city', 'nearmark-local-seo' ), __( 'Online business: optional. Fill in town and state only if you want "based in" shown.', 'nearmark-local-seo' ) ),
		'region'        => array( 'text', '', 'business', __( 'State', 'nearmark-local-seo' ), __( 'Two-letter code, e.g. CT.', 'nearmark-local-seo' ) ),
		'postcode'      => array( 'text', '', 'business', __( 'ZIP code', 'nearmark-local-seo' ), '' ),
		'country'       => array( 'text', 'US', 'business', __( 'Country', 'nearmark-local-seo' ), '' ),
		'hide_street'   => array( 'checkbox', '', 'business', __( 'Don\'t show the street address publicly', 'nearmark-local-seo' ), __( 'For businesses that travel to customers or work from home. Town and service areas are still shown.', 'nearmark-local-seo' ) ),
		'areas'         => array( 'textarea', '', 'business', __( 'Towns you serve', 'nearmark-local-seo' ), __( 'One per line, e.g. "Southbury, CT".', 'nearmark-local-seo' ) ),
		'hours'         => array( 'textarea', '', 'business', __( 'Opening hours', 'nearmark-local-seo' ), __( 'One line each, e.g. "Mon-Fri 9:00-17:00" or "Sat 10am-2pm". Leave blank for by-appointment businesses.', 'nearmark-local-seo' ) ),
		'price_range'   => array( 'text', '', 'business', __( 'Price range', 'nearmark-local-seo' ), __( 'e.g. $$ or "$40-$200".', 'nearmark-local-seo' ) ),
		'logo'          => array( 'media', 0, 'business', __( 'Logo', 'nearmark-local-seo' ), __( 'Square works best, at least 112 × 112 pixels.', 'nearmark-local-seo' ) ),
		'image'         => array( 'media', 0, 'business', __( 'Main photo', 'nearmark-local-seo' ), __( 'Used when the site is shared on social media and in search results. 1200 × 630 is ideal.', 'nearmark-local-seo' ) ),

		/* Profiles */
		'gbp'           => array( 'url', '', 'profiles', __( 'Google Business Profile link', 'nearmark-local-seo' ), __( 'In Google Maps, open your business, click Share and paste the link here.', 'nearmark-local-seo' ) ),
		'facebook'      => array( 'url', '', 'profiles', 'Facebook', '' ),
		'instagram'     => array( 'url', '', 'profiles', 'Instagram', '' ),
		'youtube'       => array( 'url', '', 'profiles', 'YouTube', '' ),
		'tiktok'        => array( 'url', '', 'profiles', 'TikTok', '' ),
		'x'             => array( 'url', '', 'profiles', 'X (Twitter)', '' ),
		'linkedin'      => array( 'url', '', 'profiles', 'LinkedIn', '' ),
		'yelp'          => array( 'url', '', 'profiles', 'Yelp', '' ),
		'other_links'   => array( 'textarea', '', 'profiles', __( 'Other listings', 'nearmark-local-seo' ), __( 'One link per line: directories, league pages, news articles about you. These tell Google and AI tools these pages are about the same business.', 'nearmark-local-seo' ) ),

		/* Homepage */
		'home_title'    => array( 'text', '', 'home', __( 'Homepage title (shown in Google)', 'nearmark-local-seo' ), __( 'About 50–60 characters. Include what you do and the town, e.g. "Smith Plumbing | Emergency Plumber in Southbury, CT".', 'nearmark-local-seo' ) ),
		'home_desc'     => array( 'textarea', '', 'home', __( 'Homepage description (shown in Google)', 'nearmark-local-seo' ), __( 'About 120–160 characters. A sales line with the town in it.', 'nearmark-local-seo' ) ),
		'home_heading'  => array( 'text', '', 'home', __( 'Homepage main heading', 'nearmark-local-seo' ), __( 'Replaces a page heading like "Home" on the front page. Say what you do and where.', 'nearmark-local-seo' ) ),
		'title_brand'   => array( 'checkbox', '1', 'home', __( 'Use the business name in page titles', 'nearmark-local-seo' ), __( 'Titles become "Services – Business name" instead of using the site title from Settings → General.', 'nearmark-local-seo' ) ),
		'title_sep'     => array( 'select', '–', 'home', __( 'Title separator', 'nearmark-local-seo' ), '' ),
		'locbar'        => array( 'select', 'off', 'home', __( 'Business details bar', 'nearmark-local-seo' ), __( 'Adds a small line at the very bottom of every page with your name, town and phone. Or place [nearmark_contact] wherever you want it.', 'nearmark-local-seo' ) ),

		/* FAQ */
		'faq'           => array( 'textarea', '', 'faq', __( 'Questions and answers', 'nearmark-local-seo' ), __( 'Write the question on one line and the answer underneath. Leave an empty line between questions. Real questions customers ask work best ("How much does it cost?", "Where are you?").', 'nearmark-local-seo' ) ),
		'faq_page'      => array( 'page', 0, 'faq', __( 'Show the questions on this page', 'nearmark-local-seo' ), __( 'Added under the page content. Or place [nearmark_faq] anywhere.', 'nearmark-local-seo' ) ),
		'faq_title'     => array( 'text', __( 'Frequently asked questions', 'nearmark-local-seo' ), 'faq', __( 'Heading above the questions', 'nearmark-local-seo' ), '' ),

		/* Search engines & AI */
		'meta_on'       => array( 'checkbox', '1', 'search', __( 'Add titles, descriptions and social tags', 'nearmark-local-seo' ), __( 'Switch off if another SEO plugin (Yoast, Rank Math…) handles these. The business schema, FAQ and AI settings keep working.', 'nearmark-local-seo' ) ),
		'schema_on'     => array( 'checkbox', '1', 'search', __( 'Add business schema (structured data)', 'nearmark-local-seo' ), '' ),
		'llms'          => array( 'checkbox', '1', 'search', __( 'Publish /llms.txt for AI tools', 'nearmark-local-seo' ), __( 'A plain-text summary of the business for ChatGPT, Claude, Perplexity and others, built from these settings.', 'nearmark-local-seo' ) ),
		'ai_bots'       => array( 'select', 'allow', 'search', __( 'AI search crawlers', 'nearmark-local-seo' ), __( 'Allowing them lets AI assistants read and recommend the site.', 'nearmark-local-seo' ) ),
		'hide_users'    => array( 'checkbox', '1', 'search', __( 'Keep author pages out of Google', 'nearmark-local-seo' ), __( 'Removes the user list from the sitemap and asks search engines not to index author archives.', 'nearmark-local-seo' ) ),
		'noindex_thin'  => array( 'checkbox', '1', 'search', __( 'Keep search results, tag and date pages out of Google', 'nearmark-local-seo' ), '' ),
		'attach_redir'  => array( 'checkbox', '1', 'search', __( 'Send image/attachment pages to the file itself', 'nearmark-local-seo' ), '' ),
		'alt_fill'      => array( 'checkbox', '1', 'search', __( 'Fill in missing image alt text', 'nearmark-local-seo' ), __( 'Images with no description use the image title (unless it looks like a camera file name) until you write one.', 'nearmark-local-seo' ) ),
		'verify_google' => array( 'text', '', 'search', __( 'Google Search Console code', 'nearmark-local-seo' ), __( 'Paste the whole meta tag or just the content code.', 'nearmark-local-seo' ) ),
		'verify_bing'   => array( 'text', '', 'search', __( 'Bing Webmaster code', 'nearmark-local-seo' ), '' ),
		'delete_data'   => array( 'checkbox', '', 'search', __( 'Delete all Nearmark settings when the plugin is deleted', 'nearmark-local-seo' ), __( 'Off: settings and page SEO fields stay in the database, so nothing is lost if you reinstall.', 'nearmark-local-seo' ) ),
	);

	/**
	 * Add or change settings fields (used by Nearmark Local SEO Pro).
	 *
	 * @param array $f key => [type, default, section, label, description].
	 */
	$f = apply_filters( 'nearmark_fields', $f );
	return $f;
}

/**
 * Customizer sections: id => [title, description].
 *
 * @return array
 */
function nearmark_sections() {
	return apply_filters(
		'nearmark_sections',
		array(
			'business' => array( __( 'Business details', 'nearmark-local-seo' ), __( 'Fill these in first. They power the schema Google reads, the contact shortcode, llms.txt and the health check.', 'nearmark-local-seo' ) ),
			'profiles' => array( __( 'Google & social profiles', 'nearmark-local-seo' ), __( 'Links to the same business elsewhere. Matching profiles help Google Maps and AI tools trust the details.', 'nearmark-local-seo' ) ),
			'home'     => array( __( 'Homepage & titles', 'nearmark-local-seo' ), __( 'What Google shows for the homepage, and the heading visitors see first.', 'nearmark-local-seo' ) ),
			'faq'      => array( __( 'FAQ', 'nearmark-local-seo' ), __( 'Answer engines (Google, Siri, Alexa, ChatGPT) love clear questions and answers.', 'nearmark-local-seo' ) ),
			'search'   => array( __( 'Search engines & AI', 'nearmark-local-seo' ), '' ),
		)
	);
}

/**
 * Choices for select fields.
 *
 * @param string $key Field key.
 * @return array
 */
function nearmark_select_choices( $key ) {
	switch ( $key ) {
		case 'type':
			return nearmark_business_types();
		case 'title_sep':
			return array(
				'–' => '–',
				'|' => '|',
				'-' => '-',
				'·' => '·',
				'•' => '•',
			);
		case 'ai_bots':
			return array(
				'allow' => __( 'Allow (recommended for local businesses)', 'nearmark-local-seo' ),
				'block' => __( 'Block AI training and search crawlers', 'nearmark-local-seo' ),
			);
		case 'locbar':
			return array(
				'off'  => __( 'Off', 'nearmark-local-seo' ),
				'home' => __( 'Homepage only', 'nearmark-local-seo' ),
				'all'  => __( 'Every page', 'nearmark-local-seo' ),
			);
	}
	return apply_filters( 'nearmark_select_choices', array(), $key );
}

/**
 * Default value of every field.
 *
 * @return array
 */
function nearmark_defaults() {
	$d = array();
	foreach ( nearmark_fields() as $k => $f ) {
		$d[ $k ] = $f[1];
	}
	return $d;
}

/**
 * One setting, or all of them.
 *
 * @param string|null $key Field key, or null for all.
 * @return mixed
 */
function nearmark_opt( $key = null ) {
	global $nearmark_opt_cache;
	if ( ! is_array( $nearmark_opt_cache ) || is_customize_preview() ) {
		$saved              = get_option( 'nearmark_options', array() );
		$nearmark_opt_cache = array_merge( nearmark_defaults(), is_array( $saved ) ? $saved : array() );
	}
	if ( null === $key ) {
		return $nearmark_opt_cache;
	}
	return isset( $nearmark_opt_cache[ $key ] ) ? $nearmark_opt_cache[ $key ] : '';
}

/**
 * Forget the cached copy (after saving).
 */
function nearmark_flush() {
	global $nearmark_opt_cache;
	$nearmark_opt_cache = null;
}
add_action( 'update_option_nearmark_options', 'nearmark_flush' );
add_action( 'add_option_nearmark_options', 'nearmark_flush' );

/**
 * Clean one value according to its field type.
 *
 * @param string $key   Field key.
 * @param mixed  $value Raw value.
 * @return mixed|null Null for unknown keys.
 */
function nearmark_sanitize_value( $key, $value ) {
	$fields = nearmark_fields();
	if ( ! isset( $fields[ $key ] ) ) {
		return null;
	}
	$type = $fields[ $key ][0];
	if ( is_array( $value ) || is_object( $value ) ) {
		$value = '';
	}
	switch ( $type ) {
		case 'checkbox':
			return ( ! empty( $value ) && 'false' !== $value ) ? '1' : '';
		case 'media':
		case 'page':
		case 'number':
			return absint( $value );
		case 'email':
			return sanitize_email( $value );
		case 'url':
			return esc_url_raw( trim( (string) $value ), array( 'http', 'https' ) );
		case 'textarea':
			return sanitize_textarea_field( (string) $value );
		case 'select':
			$choices = nearmark_select_choices( $key );
			return isset( $choices[ $value ] ) ? (string) $value : $fields[ $key ][1];
		case 'text':
			if ( 0 === strpos( $key, 'verify_' ) ) {
				return nearmark_clean_verify( $value );
			}
			return sanitize_text_field( (string) $value );
		case 'tel':
		default:
			return sanitize_text_field( (string) $value );
	}
}

/**
 * Accept either the whole <meta …> tag or just the code.
 *
 * @param string $value Pasted value.
 * @return string
 */
function nearmark_clean_verify( $value ) {
	$value = trim( (string) $value );
	if ( preg_match( '/content=["\']([^"\']+)["\']/i', $value, $m ) ) {
		$value = $m[1];
	}
	return preg_replace( '/[^A-Za-z0-9_\-=.]/', '', $value );
}

/**
 * Clean a whole settings array. Unknown keys are dropped.
 *
 * @param array $in Raw settings.
 * @return array
 */
function nearmark_sanitize_all( $in ) {
	$out = array();
	if ( ! is_array( $in ) ) {
		return $out;
	}
	foreach ( nearmark_fields() as $k => $f ) {
		if ( array_key_exists( $k, $in ) ) {
			$out[ $k ] = nearmark_sanitize_value( $k, $in[ $k ] );
		}
	}
	return $out;
}
