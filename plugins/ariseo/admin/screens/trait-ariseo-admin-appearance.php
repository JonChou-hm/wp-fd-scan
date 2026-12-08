<?php
/**
 * Search appearance: home and titles, content types, archives, business and social.
 *
 * Part of AriSEO_Admin, kept in its own file so each screen is easy to find.
 *
 * @package AriSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Search appearance: home and titles, content types, archives, business and social.
 */
trait AriSEO_Admin_Appearance {

	/**
	 * Search appearance → Home & titles tab.
	 */
	private static function tab_general() {
		self::card( __( 'Title separator', 'ariseo' ), __( 'Shown between parts of the title in search results, for example “Opening hours – Oslo Dental”.', 'ariseo' ) );
		$current = AriSEO_Options::separator();
		echo '<fieldset class="ariseo-seps"><legend class="screen-reader-text">' . esc_html__( 'Separator', 'ariseo' ) . '</legend>';
		foreach ( AriSEO_Options::separators() as $sep ) {
			echo '<label class="ariseo-sep"><input type="radio" name="' . esc_attr( self::name( 'separator' ) ) . '" value="' . esc_attr( $sep ) . '"' . checked( $current, $sep, false ) . ' /><span>' . esc_html( $sep ) . '</span></label>';
		}
		echo '</fieldset>';
		self::end_card();

		$front_page = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
		$intro      = __( 'How your home page looks in search results.', 'ariseo' );
		if ( $front_page ) {
			/* translators: %s: edit link */
			$intro .= ' ' . sprintf( __( 'Your home page is a static page; a title or description written on that page (%s) takes priority.', 'ariseo' ), '<a href="' . esc_url( (string) get_edit_post_link( $front_page ) ) . '">' . esc_html__( 'edit it', 'ariseo' ) . '</a>' );
		}
		self::card( __( 'Home page', 'ariseo' ), $intro );
		self::text( 'home_title', __( 'SEO title', 'ariseo' ), '', array( 'vars' => true, 'class' => 'large-text' ) );
		self::textarea( 'home_desc', __( 'Meta description', 'ariseo' ), __( 'About 120–160 characters. Say what the business does and for whom.', 'ariseo' ), array( 'vars' => true ) );
		self::end_card();

	}

	/**
	 * Content types tab.
	 */
	private static function tab_content() {
		echo '<p class="ariseo-lead">' . esc_html__( 'Default titles and descriptions are used whenever a page has none of its own. Each content type also decides whether it is shown in search results and listed in the sitemap.', 'ariseo' ) . '</p>';

		foreach ( AriSEO_Options::post_types() as $name => $obj ) {
			self::card( $obj->labels->name, '', 'ariseo-pt-' . $name );
			echo '<div class="ariseo-cols">';
			self::text( 'pt_' . $name . '_title', __( 'SEO title', 'ariseo' ), '', array( 'vars' => true, 'class' => 'large-text' ) );
			self::text( 'pt_' . $name . '_desc', __( 'Meta description', 'ariseo' ), '', array( 'vars' => true, 'class' => 'large-text' ) );
			echo '</div><div class="ariseo-cols">';
			self::select( 'pt_' . $name . '_schema', __( 'Schema type', 'ariseo' ), AriSEO_Options::schema_types() );
			echo '<div>';
			self::toggle( 'pt_' . $name . '_noindex', __( 'Hide from search results (noindex)', 'ariseo' ) );
			self::toggle( 'pt_' . $name . '_sitemap', __( 'Include in the XML sitemap', 'ariseo' ) );
			self::toggle( 'pt_' . $name . '_box', __( 'Show the AriSEO box in the editor', 'ariseo' ) );
			echo '</div></div>';
			if ( 'attachment' === $name ) {
				self::toggle( 'attachment_redirect', __( 'Redirect attachment pages to the file or the post it belongs to', 'ariseo' ), __( 'Attachment pages are thin pages with only an image. Redirecting them is recommended.', 'ariseo' ) );
			}
			if ( $obj->has_archive ) {
				echo '<h3>' . esc_html(
					/* translators: %s: post type name */
					sprintf( __( '%s archive', 'ariseo' ), $obj->labels->name )
				) . '</h3><div class="ariseo-cols">';
				self::text( 'ptarchive_' . $name . '_title', __( 'SEO title', 'ariseo' ), '', array( 'vars' => true, 'class' => 'large-text' ) );
				self::text( 'ptarchive_' . $name . '_desc', __( 'Meta description', 'ariseo' ), '', array( 'vars' => true, 'class' => 'large-text' ) );
				echo '</div>';
				self::toggle( 'ptarchive_' . $name . '_noindex', __( 'Hide the archive from search results', 'ariseo' ) );
			}
			self::end_card();
		}

		self::image_alt_card();
	}

	/**
	 * Archives tab: categories, tags, other taxonomies, authors, dates, search and 404.
	 */
	private static function tab_archives() {
		echo '<p class="ariseo-lead">' . esc_html__( 'Archives are pages that list other content. Hide the ones that only repeat other pages, so search engines spend their time on your real content.', 'ariseo' ) . '</p>';

		foreach ( AriSEO_Options::taxonomies() as $name => $obj ) {
			self::card( $obj->labels->name, '', 'ariseo-tax-' . $name );
			echo '<div class="ariseo-cols">';
			self::text( 'tax_' . $name . '_title', __( 'SEO title', 'ariseo' ), '', array( 'vars' => true, 'class' => 'large-text' ) );
			self::text( 'tax_' . $name . '_desc', __( 'Meta description', 'ariseo' ), '', array( 'vars' => true, 'class' => 'large-text' ) );
			echo '</div>';
			self::toggle( 'tax_' . $name . '_noindex', __( 'Hide from search results (noindex)', 'ariseo' ) );
			self::toggle( 'tax_' . $name . '_sitemap', __( 'Include in the XML sitemap', 'ariseo' ) );
			if ( 'category' === $name ) {
				self::category_base_field();
			}
			self::end_card();
		}

		self::card( __( 'Author archives', 'ariseo' ) );
		echo '<div class="ariseo-cols">';
		self::text( 'author_title', __( 'SEO title', 'ariseo' ), '', array( 'vars' => true, 'class' => 'large-text' ) );
		self::text( 'author_desc', __( 'Meta description', 'ariseo' ), '', array( 'vars' => true, 'class' => 'large-text' ) );
		echo '</div>';
		self::toggle( 'author_noindex', __( 'Hide author archives from search results', 'ariseo' ), __( 'Authors without published posts are always hidden.', 'ariseo' ) );
		self::toggle( 'author_sitemap', __( 'Include authors in the XML sitemap', 'ariseo' ) );
		self::toggle( 'author_disable', __( 'Turn off author archives (redirect to the home page)', 'ariseo' ), __( 'Useful on single-author sites, where the author archive repeats the blog.', 'ariseo' ) );
		self::end_card();

		self::card( __( 'Date archives', 'ariseo' ) );
		self::text( 'date_title', __( 'SEO title', 'ariseo' ), '', array( 'vars' => true, 'class' => 'large-text' ) );
		self::toggle( 'date_noindex', __( 'Hide date archives from search results', 'ariseo' ) );
		self::toggle( 'date_disable', __( 'Turn off date archives (redirect to the home page)', 'ariseo' ) );
		self::end_card();

		self::card( __( 'Search results and 404 pages', 'ariseo' ), __( 'These pages are always hidden from search results.', 'ariseo' ) );
		echo '<div class="ariseo-cols">';
		self::text( 'search_title', __( 'Search results title', 'ariseo' ), '', array( 'vars' => true, 'class' => 'large-text' ) );
		self::text( 'notfound_title', __( '404 page title', 'ariseo' ), '', array( 'vars' => true, 'class' => 'large-text' ) );
		echo '</div>';
		self::end_card();
	}

	/**
	 * Image alt text card (Content types tab).
	 */
	private static function image_alt_card() {
		self::card( __( 'Image alt text', 'ariseo' ), __( 'Alt text describes an image to people using screen readers and to search engines. AriSEO only adds it when the page is shown; nothing in your content is changed, and alt text you wrote is never replaced.', 'ariseo' ) );
		self::toggle( 'img_alt_library', __( 'Use the image’s Alt Text from the Media Library when the content has none', 'ariseo' ), __( 'Covers images inserted before their alt text was written in the Media Library.', 'ariseo' ) );
		self::text( 'img_alt_template', __( 'For images with no alt text at all', 'ariseo' ), sprintf( /* translators: 1: the %title% variable, 2: the %filename% variable */ __( 'Optional. For example %1$s or %2$s. Leave empty to add nothing: a vague alt text is worse for screen-reader users than none. Images marked as decorative (role="presentation" or the class <code>ariseo-decorative</code>) are always left alone.', 'ariseo' ), '<code>%title%</code>', '<code>%filename%</code>' ), array( 'vars' => true, 'class' => 'large-text', 'placeholder' => '%title%' ) );
		$missing = AriSEO_Images::missing_alt_count();
		if ( $missing ) {
			/* translators: %s: number of images */
			echo '<p class="description">' . esc_html( sprintf( _n( '%s image in your Media Library has no alt text.', '%s images in your Media Library have no alt text.', $missing, 'ariseo' ), number_format_i18n( $missing ) ) ) . ' <a href="' . esc_url( admin_url( 'upload.php?mode=list&ariseo_alt=missing' ) ) . '">' . esc_html__( 'Show them', 'ariseo' ) . '</a></p>';
		}
		self::end_card();
	}

	/**
	 * "Remove /category/" switch, inside the Categories card. Plain permalinks have no
	 * category base to remove, so the switch is shown off and cannot be turned on there.
	 */
	private static function category_base_field() {
		$base   = AriSEO_Permalinks::base();
		$pretty = '' !== (string) get_option( 'permalink_structure' );
		echo '<h3>' . esc_html__( 'Category links', 'ariseo' ) . '</h3>';
		if ( ! $pretty ) {
			echo '<div class="ariseo-field ariseo-toggle is-disabled"><input type="checkbox" id="ariseo-strip_category_base" disabled aria-describedby="ariseo-strip_category_base-help" />';
			/* translators: %s: category base such as "category" */
			echo '<label for="ariseo-strip_category_base">' . esc_html( sprintf( __( 'Remove /%s/ from category links', 'ariseo' ), $base ) ) . '</label>';
			echo '<p class="description" id="ariseo-strip_category_base-help">' . esc_html__( 'Needs readable permalinks. Choose “Post name” in Settings → Permalinks first.', 'ariseo' ) . '</p></div>';
			return;
		}
		self::toggle(
			'strip_category_base',
			/* translators: %s: category base such as "category" */
			sprintf( __( 'Remove /%s/ from category links', 'ariseo' ), $base ),
			/* translators: 1: example address with base, 2: example address without base */
			sprintf( __( '%1$s becomes %2$s. Old links are sent to the new address with a permanent (301) redirect. Keep this on if your old SEO plugin did it, so the links search engines know keep working.', 'ariseo' ), '<code>' . esc_html( '/' . $base . '/news/' ) . '</code>', '<code>/news/</code>' )
		);
	}

	/**
	 * Business & social tab.
	 */
	private static function tab_business() {
		self::identity_card();
		self::local_card();
		if ( AriSEO_WooCommerce::active() || '' !== (string) AriSEO_Options::get( 'shop_return_category' ) ) {
			self::returns_card();
		}
		self::sharing_card();
	}

	/**
	 * Card: who is behind the site, and social profiles.
	 */
	private static function identity_card() {
		self::card( __( 'Who is behind this site?', 'ariseo' ), __( 'Search engines use this for your knowledge panel and to connect your pages to you.', 'ariseo' ) );
		$type = AriSEO_Options::get( 'kg_type' );
		echo '<fieldset class="ariseo-field ariseo-radios"><legend>' . esc_html__( 'This site represents', 'ariseo' ) . '</legend>';
		echo '<label><input type="radio" name="' . esc_attr( self::name( 'kg_type' ) ) . '" value="organization"' . checked( $type, 'organization', false ) . ' data-ariseo-show=".ariseo-kg-org" data-ariseo-hide=".ariseo-kg-person" /> ' . esc_html__( 'A business or organization', 'ariseo' ) . '</label>';
		echo '<label><input type="radio" name="' . esc_attr( self::name( 'kg_type' ) ) . '" value="person"' . checked( $type, 'person', false ) . ' data-ariseo-show=".ariseo-kg-person" data-ariseo-hide=".ariseo-kg-org" /> ' . esc_html__( 'A person', 'ariseo' ) . '</label></fieldset>';

		echo '<div class="ariseo-kg-org"' . ( 'person' === $type ? ' hidden' : '' ) . '>';
		self::text( 'org_name', __( 'Business name', 'ariseo' ), '', array( 'placeholder' => AriSEO_Vars::site_name() ) );
		self::image( 'org_logo_id', __( 'Logo', 'ariseo' ), __( 'Square or wide, at least 112 × 112 pixels. Falls back to the theme logo or site icon.', 'ariseo' ) );
		echo '</div><div class="ariseo-kg-person"' . ( 'person' === $type ? '' : ' hidden' ) . '>';
		$users   = get_users(
			array(
				'capability' => 'edit_posts',
				'fields'     => array( 'ID', 'display_name' ),
				'number'     => 200,
			)
		);
		$choices = array( 0 => __( '— Choose a user —', 'ariseo' ) );
		foreach ( $users as $user ) {
			$choices[ $user->ID ] = $user->display_name;
		}
		// Only 200 users are listed; the saved one must stay selectable or a save would clear it.
		$saved_user = (int) AriSEO_Options::get( 'person_user_id' );
		if ( $saved_user && ! isset( $choices[ $saved_user ] ) ) {
			$user = get_userdata( $saved_user );
			if ( $user ) {
				$choices[ $saved_user ] = $user->display_name;
			}
		}
		self::select( 'person_user_id', __( 'Person', 'ariseo' ), $choices, __( 'Their name, bio, avatar and the profile links on their user profile are used.', 'ariseo' ) );
		echo '</div>';
		self::textarea( 'social_profiles', __( 'Social profiles', 'ariseo' ), __( 'One URL per line: Facebook, Instagram, LinkedIn, YouTube, Wikipedia and so on.', 'ariseo' ), array( 'rows' => 4, 'placeholder' => "https://www.facebook.com/…\nhttps://www.linkedin.com/company/…" ) );
		self::end_card();
	}

	/**
	 * Card: local business details.
	 */
	private static function local_card() {
		self::card( __( 'Local business', 'ariseo' ), __( 'For businesses customers visit or call: clinics, salons, shops, restaurants, tradespeople. Adds your address, phone and opening hours to the schema Google reads.', 'ariseo' ) );
		echo '<div class="ariseo-field ariseo-toggle"><input type="hidden" name="' . esc_attr( self::name( 'local_enabled' ) ) . '" value="0" /><input type="checkbox" id="ariseo-local_enabled" name="' . esc_attr( self::name( 'local_enabled' ) ) . '" value="1"' . checked( (bool) AriSEO_Options::get( 'local_enabled' ), true, false ) . ' data-ariseo-toggle=".ariseo-local" /><label for="ariseo-local_enabled">' . esc_html__( 'This is a local business', 'ariseo' ) . '</label></div>';
		echo '<div class="ariseo-local"' . ( AriSEO_Options::get( 'local_enabled' ) ? '' : ' hidden' ) . '>';
		self::select( 'local_type', __( 'Type of business', 'ariseo' ), AriSEO_Options::local_types() );

		echo '<fieldset class="ariseo-group"><legend>' . esc_html__( 'Address', 'ariseo' ) . '</legend>';
		self::text( 'local_street', __( 'Street address', 'ariseo' ), '', array( 'class' => 'large-text', 'autocomplete' => 'street-address' ) );
		echo '<div class="ariseo-split is-narrow-first">';
		self::text( 'local_postcode', __( 'Postcode', 'ariseo' ), '', array( 'autocomplete' => 'postal-code' ) );
		self::text( 'local_city', __( 'City', 'ariseo' ), '', array( 'autocomplete' => 'address-level2' ) );
		echo '</div><div class="ariseo-split is-narrow-last">';
		self::text( 'local_region', __( 'Region or county', 'ariseo' ), '', array( 'autocomplete' => 'address-level1' ) );
		self::text( 'local_country', __( 'Country code', 'ariseo' ), __( 'Two letters: NO, SE, GB…', 'ariseo' ), array( 'autocomplete' => 'country', 'maxlength' => 2 ) );
		echo '</div></fieldset>';

		echo '<fieldset class="ariseo-group"><legend>' . esc_html__( 'Contact', 'ariseo' ) . '</legend><div class="ariseo-split">';
		self::text( 'local_phone', __( 'Phone', 'ariseo' ), __( 'With country code: +47 22 12 34 56.', 'ariseo' ), array( 'type' => 'tel', 'autocomplete' => 'tel' ) );
		self::text( 'local_email', __( 'Email', 'ariseo' ), '', array( 'type' => 'email', 'autocomplete' => 'email' ) );
		echo '</div><div class="ariseo-split is-narrow-first">';
		self::text( 'local_price', __( 'Price range', 'ariseo' ), __( 'Optional: $$ or 500–1500 NOK.', 'ariseo' ) );
		echo '</div></fieldset>';

		echo '<fieldset class="ariseo-group"><legend>' . esc_html__( 'Map position', 'ariseo' ) . '</legend>';
		echo '<p class="description ariseo-group-intro">' . esc_html__( 'Optional. Helps Google show you on the map.', 'ariseo' ) . '</p>';
		echo '<div class="ariseo-field ariseo-maplink" hidden><label for="ariseo-maplink">' . esc_html__( 'Paste a Google Maps link', 'ariseo' ) . '</label>';
		echo '<input type="url" id="ariseo-maplink" class="large-text" aria-describedby="ariseo-maplink-help" />';
		echo '<p class="description" id="ariseo-maplink-help" aria-live="polite">' . esc_html__( 'Open your business in Google Maps and copy the link from the address bar. Latitude and longitude are filled in for you.', 'ariseo' ) . '</p></div>';
		echo '<div class="ariseo-split">';
		self::text( 'local_lat', __( 'Latitude', 'ariseo' ), '', array( 'inputmode' => 'decimal' ) );
		self::text( 'local_lng', __( 'Longitude', 'ariseo' ), '', array( 'inputmode' => 'decimal' ) );
		echo '</div></fieldset>';

		echo '<fieldset class="ariseo-group"><legend>' . esc_html__( 'Opening hours', 'ariseo' ) . '</legend>';
		// Filled by admin.js from the text below; the text stays the saved value and works without JavaScript.
		echo '<div class="ariseo-hours" data-target="ariseo-local_hours" hidden></div>';
		echo '<div class="ariseo-hours-text">';
		self::textarea( 'local_hours', __( 'Opening hours as text', 'ariseo' ), __( 'One rule per line with English day abbreviations, for example <code>Mo-Fr 08:00-16:00</code> and <code>Sa 10:00-14:00</code>. Leave out days you are closed.', 'ariseo' ), array( 'rows' => 4, 'code' => true ) );
		echo '</div></fieldset>';
		echo '</div>';
		self::end_card();
	}

	/**
	 * Card: the shop's return policy.
	 */
	private static function returns_card() {
		self::card( __( 'Returns', 'ariseo' ), __( 'Google can show your return terms next to products in search and shopping results. Return settings you have made in Google Merchant Center or Search Console take priority over these.', 'ariseo' ) );
		$c = AriSEO_WooCommerce::choices();
		self::select( 'shop_return_category', __( 'Return policy', 'ariseo' ), $c['category'] );
		echo '<div class="ariseo-split is-narrow-first">';
		self::text( 'shop_return_days', __( 'Days to return', 'ariseo' ), __( 'Used when returns are accepted within a number of days.', 'ariseo' ), array( 'type' => 'number', 'class' => 'small-text', 'inputmode' => 'numeric' ) );
		$fallback = AriSEO_Options::get( 'shop_return_country' ) ? '' : AriSEO_WooCommerce::country();
		self::text(
			'shop_return_country',
			__( 'Country the policy covers', 'ariseo' ),
			$fallback
				/* translators: %s: two-letter country code */
				? sprintf( __( 'Two letters. Empty uses your shop country, %s.', 'ariseo' ), '<code>' . esc_html( $fallback ) . '</code>' )
				: __( 'Two letters: NO, SE, GB…', 'ariseo' ),
			array( 'maxlength' => 2, 'autocomplete' => 'country', 'class' => 'small-text' )
		);
		echo '</div><div class="ariseo-split">';
		self::select( 'shop_return_fees', __( 'Return shipping', 'ariseo' ), $c['fees'] );
		$currency = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '';
		self::text(
			'shop_return_fee',
			__( 'Fixed return fee', 'ariseo' ),
			$currency
				/* translators: %s: currency code */
				? sprintf( __( 'In %s. Used with "A fixed return shipping fee".', 'ariseo' ), esc_html( $currency ) )
				: __( 'Needs WooCommerce for the currency.', 'ariseo' ),
			array( 'inputmode' => 'decimal', 'class' => 'small-text' )
		);
		echo '</div><div class="ariseo-split">';
		self::select( 'shop_return_method', __( 'How items come back', 'ariseo' ), $c['method'] );
		self::select( 'shop_return_refund', __( 'Customers get', 'ariseo' ), $c['refund'] );
		echo '</div>';
		$pages = array( 0 => __( '— No page —', 'ariseo' ) );
		foreach ( get_pages( array( 'post_status' => 'publish', 'number' => 500 ) ) as $page ) {
			$pages[ $page->ID ] = $page->post_title;
		}
		$saved_page = (int) AriSEO_Options::get( 'shop_return_page' );
		if ( $saved_page && ! isset( $pages[ $saved_page ] ) && get_post( $saved_page ) ) {
			$pages[ $saved_page ] = get_the_title( $saved_page );
		}
		self::select( 'shop_return_page', __( 'Return policy page', 'ariseo' ), $pages, __( 'Optional. Linked from the policy; on its own it is also enough for Google.', 'ariseo' ) );
		self::end_card();
	}

	/**
	 * Card: social sharing defaults.
	 */
	private static function sharing_card() {
		self::card( __( 'Social sharing', 'ariseo' ), __( 'Controls how links look when shared on Facebook, LinkedIn, X, Slack, WhatsApp and Messenger.', 'ariseo' ) );
		self::image( 'default_og_image_id', __( 'Default share image', 'ariseo' ), __( 'Used when a page has no featured image. 1200 × 630 pixels works everywhere.', 'ariseo' ) );
		self::text( 'twitter_site', __( 'X (Twitter) username', 'ariseo' ), '', array( 'placeholder' => '@yourbusiness' ) );
		self::toggle( 'og_enabled', __( 'Add Open Graph tags', 'ariseo' ) );
		self::toggle( 'twitter_enabled', __( 'Add X (Twitter) card tags', 'ariseo' ) );
		self::toggle( 'schema_enabled', __( 'Add schema.org structured data (JSON-LD)', 'ariseo' ) );
		self::end_card();
	}
}
