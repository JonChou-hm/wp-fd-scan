<?php
/**
 * Health check: the same kind of checks a marketing audit runs, with a fix link
 * for each. Scores: good = full credit, needs work = half, missing = none.
 *
 * @package NearmarkLocalSEO
 */

defined( 'ABSPATH' ) || exit;

/** Link that opens one Customizer control. */
function nearmark_fix_link( $control ) {
	return admin_url( 'customize.php?autofocus[control]=nearmark_' . $control );
}

/**
 * @return array[] each: [id, group (seo|aeo|geo), status (good|warn|bad|info), title, detail, fix_url]
 */
function nearmark_health_checks() {
	$c    = array();
	$add  = function ( $id, $group, $status, $title, $detail = '', $fix = '' ) use ( &$c ) {
		$c[] = compact( 'id', 'group', 'status', 'title', 'detail', 'fix' );
	};
	$online = nearmark_is_online();
	// Online businesses aren't graded on a town; one entered just shows as "based in".
	$town     = $online ? '' : trim( (string) nearmark_opt( 'city' ) );
	$front_id = (int) get_option( 'page_on_front' );
	$front    = $front_id ? get_post( $front_id ) : null;

	/* ---- SEO: Google search ---- */
	if ( ! get_option( 'blog_public' ) ) {
		$add( 'public', 'seo', 'bad', __( 'Search engines are told to stay away', 'nearmark-local-seo' ), __( 'Settings → Reading → untick "Discourage search engines from indexing this site".', 'nearmark-local-seo' ), admin_url( 'options-reading.php' ) );
	}
	if ( 0 !== strpos( home_url(), 'https://' ) ) {
		$add( 'https', 'seo', 'bad', __( 'The site address is not https', 'nearmark-local-seo' ), __( 'Install an SSL certificate (most hosts do it free) and change both addresses in Settings → General to https://.', 'nearmark-local-seo' ), admin_url( 'options-general.php' ) );
	}

	$name = trim( (string) nearmark_opt( 'name' ) );
	$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	if ( '' === $name ) {
		$add( 'name', 'seo', 'bad', __( 'No business name set', 'nearmark-local-seo' ), '', nearmark_fix_link( 'name' ) );
	} elseif ( strcasecmp( $name, $site ) && false === stripos( $site, $name ) ) {
		$add( 'name', 'seo', 'warn', __( 'The site title doesn\'t match the business name', 'nearmark-local-seo' ), sprintf( /* translators: 1 site title 2 business name */ __( 'Settings → General says "%1$s" but the business is "%2$s". Google and AI tools see two different names. Change the site title, or keep "Use the business name in page titles" on.', 'nearmark-local-seo' ), $site, $name ), admin_url( 'options-general.php' ) );
	} else {
		$add( 'name', 'seo', 'good', __( 'Business name matches the site title', 'nearmark-local-seo' ) );
	}

	if ( $online ) {
		$add( 'online', 'seo', 'info', __( 'Online business: no town, address, phone or opening hours needed', 'nearmark-local-seo' ), __( 'Change "Type of business" if customers visit you or you serve a local area.', 'nearmark-local-seo' ), nearmark_fix_link( 'type' ) );
	} elseif ( '' === $town ) {
		$add( 'town', 'seo', 'bad', __( 'No town set', 'nearmark-local-seo' ), __( 'Local searches ("near me", "in Southbury") need a town.', 'nearmark-local-seo' ), nearmark_fix_link( 'city' ) );
	} else {
		$add( 'town', 'seo', 'good', __( 'Town set', 'nearmark-local-seo' ), nearmark_town_line() );
	}
	if ( $online ) {
		// Nothing to check.
	} elseif ( nearmark_opt( 'street' ) ) {
		$add( 'street', 'seo', 'good', nearmark_opt( 'hide_street' ) ? __( 'Street address set (kept private)', 'nearmark-local-seo' ) : __( 'Street address set', 'nearmark-local-seo' ) );
	} elseif ( nearmark_areas() ) {
		$add( 'street', 'seo', 'warn', __( 'No street address, but service towns are listed', 'nearmark-local-seo' ), __( 'Fine for businesses that travel to customers. If customers come to you (a gym, an office), add the address.', 'nearmark-local-seo' ), nearmark_fix_link( 'street' ) );
	} else {
		$add( 'street', 'seo', 'bad', __( 'No street address or service towns', 'nearmark-local-seo' ), '', nearmark_fix_link( 'street' ) );
	}

	$ht = trim( (string) nearmark_opt( 'home_title' ) );
	if ( '' === $ht ) {
		$add( 'home_title', 'seo', 'bad', __( 'No homepage title for Google', 'nearmark-local-seo' ), sprintf( /* translators: site title */ __( 'Google currently shows "%s".', 'nearmark-local-seo' ), $site ), nearmark_fix_link( 'home_title' ) );
	} elseif ( $town && false === stripos( $ht, $town ) ) {
		$add( 'home_title', 'seo', 'warn', __( 'The homepage title doesn\'t mention the town', 'nearmark-local-seo' ), $ht, nearmark_fix_link( 'home_title' ) );
	} elseif ( strlen( $ht ) > 65 ) {
		$add( 'home_title', 'seo', 'warn', __( 'The homepage title is long and will be cut off', 'nearmark-local-seo' ), sprintf( /* translators: n */ __( '%d characters; aim for 50–60.', 'nearmark-local-seo' ), strlen( $ht ) ), nearmark_fix_link( 'home_title' ) );
	} else {
		$add( 'home_title', 'seo', 'good', __( 'Homepage title', 'nearmark-local-seo' ), $ht );
	}

	$hd = trim( (string) nearmark_opt( 'home_desc' ) );
	if ( '' === $hd ) {
		$add( 'home_desc', 'seo', 'bad', __( 'No homepage description', 'nearmark-local-seo' ), __( 'Google makes one up from whatever text it finds first.', 'nearmark-local-seo' ), nearmark_fix_link( 'home_desc' ) );
	} elseif ( strlen( $hd ) < 70 || strlen( $hd ) > 170 ) {
		$add( 'home_desc', 'seo', 'warn', __( 'Homepage description length', 'nearmark-local-seo' ), sprintf( /* translators: n */ __( '%d characters; aim for 120–160.', 'nearmark-local-seo' ), strlen( $hd ) ), nearmark_fix_link( 'home_desc' ) );
	} else {
		$add( 'home_desc', 'seo', 'good', __( 'Homepage description', 'nearmark-local-seo' ) );
	}

	if ( $front ) {
		$raw = trim( $front->post_title );
		if ( nearmark_opt( 'home_heading' ) ) {
			$add( 'heading', 'seo', 'good', __( 'Homepage heading', 'nearmark-local-seo' ), nearmark_opt( 'home_heading' ) );
		} elseif ( preg_match( '/^(home|homepage|welcome|front page|main)$/i', $raw ) ) {
			$add( 'heading', 'seo', 'bad', sprintf( /* translators: page title */ __( 'The homepage heading says "%s"', 'nearmark-local-seo' ), $raw ), __( 'Set a heading that says what you do and where.', 'nearmark-local-seo' ), nearmark_fix_link( 'home_heading' ) );
		} else {
			$add( 'heading', 'seo', 'good', __( 'Homepage heading', 'nearmark-local-seo' ), $raw );
		}
		if ( $town ) {
			$text = wp_strip_all_tags( $front->post_content . ' ' . nearmark_opt( 'home_heading' ) );
			$bar  = in_array( nearmark_opt( 'locbar' ), array( 'home', 'all' ), true ) && ( nearmark_areas() || nearmark_address_line() );
			if ( false !== stripos( $text, $town ) || $bar ) {
				$add( 'home_town', 'seo', 'good', __( 'The homepage names the town', 'nearmark-local-seo' ) );
			} else {
				$add( 'home_town', 'seo', 'bad', sprintf( /* translators: town */ __( 'The homepage never says "%s"', 'nearmark-local-seo' ), $town ), __( 'Add the town to the homepage heading, a sentence on the page, [nearmark_areas], or switch on the business details bar.', 'nearmark-local-seo' ), nearmark_fix_link( 'home_heading' ) );
			}
		}
	}

	$no_alt = nearmark_count_missing_alt();
	if ( $no_alt ) {
		$add( 'alt', 'seo', nearmark_opt( 'alt_fill' ) ? 'warn' : 'bad', sprintf( /* translators: n */ _n( '%d image has no alt text', '%d images have no alt text', $no_alt, 'nearmark-local-seo' ), $no_alt ), nearmark_opt( 'alt_fill' ) ? __( 'Images with a real title use it for now; camera names like IMG_1234 get nothing. Describe them all on one screen in Media → Alt text (Nearmark Pro), or one at a time in the Media Library.', 'nearmark-local-seo' ) : __( 'Describe them all on one screen in Media → Alt text (Nearmark Pro), or one at a time in the Media Library.', 'nearmark-local-seo' ), nearmark_alt_fix_url() );
	} else {
		$add( 'alt', 'seo', 'good', __( 'All images have alt text', 'nearmark-local-seo' ) );
	}

	$no_desc = nearmark_count_pages_without_desc();
	if ( $no_desc ) {
		$add( 'page_desc', 'seo', 'warn', sprintf( /* translators: n */ _n( '%d page has no written description', '%d pages have no written description', $no_desc, 'nearmark-local-seo' ), $no_desc ), __( 'Their first lines are used instead. Edit each page and fill in "Search engine description" in the Nearmark box.', 'nearmark-local-seo' ), admin_url( 'edit.php?post_type=page' ) );
	}

	if ( ! get_option( 'timezone_string' ) && 0.0 === (float) get_option( 'gmt_offset' ) ) {
		$add( 'tz', 'seo', 'warn', __( 'Site time zone is UTC', 'nearmark-local-seo' ), __( 'Dates and times (events, posts) may show hours off. Settings → General → Timezone: pick your city.', 'nearmark-local-seo' ), admin_url( 'options-general.php' ) );
	}
	if ( nearmark_other_seo_plugin() ) {
		$add( 'other', 'seo', 'info', sprintf( /* translators: plugin */ __( '%s is active', 'nearmark-local-seo' ), nearmark_other_seo_plugin() ), __( 'It handles titles, descriptions and social tags; this plugin adds the local business details, FAQ and AI settings.', 'nearmark-local-seo' ) );
	}

	/* ---- AEO: answer engines & voice ---- */
	$faq = count( nearmark_faq() );
	if ( $faq >= 4 && ( nearmark_opt( 'faq_page' ) || nearmark_faq_shortcode_used() ) ) {
		$add( 'faq', 'aeo', 'good', sprintf( /* translators: n */ __( '%d FAQ answers on the site', 'nearmark-local-seo' ), $faq ) );
	} elseif ( $faq ) {
		$add( 'faq', 'aeo', 'warn', ( nearmark_opt( 'faq_page' ) || nearmark_faq_shortcode_used() ) ? __( 'Only a few FAQ answers', 'nearmark-local-seo' ) : __( 'FAQ written but not shown on a page', 'nearmark-local-seo' ), __( 'Aim for 5–10 real questions, shown on a page.', 'nearmark-local-seo' ), nearmark_fix_link( 'faq' ) );
	} else {
		$add( 'faq', 'aeo', 'bad', __( 'No FAQ section', 'nearmark-local-seo' ), '', nearmark_fix_link( 'faq' ) );
	}
	$add( 'schema', 'aeo', nearmark_opt( 'schema_on' ) && $name ? 'good' : 'bad', nearmark_opt( 'schema_on' ) && $name ? __( 'Business schema on every page', 'nearmark-local-seo' ) : __( 'No business schema', 'nearmark-local-seo' ), '', nearmark_fix_link( 'schema_on' ) );
	if ( $online ) {
		$contact = nearmark_opt( 'email' ) || nearmark_opt( 'phone' ) || get_page_by_path( 'contact' ) || get_page_by_path( 'support' );
		$add( 'contact', 'aeo', $contact ? 'good' : 'bad', $contact ? __( 'Customers can reach you', 'nearmark-local-seo' ) : __( 'No way to contact the business', 'nearmark-local-seo' ), $contact ? '' : __( 'Add a business email, or a Contact or Support page. Shoppers and AI tools look for one before trusting a seller.', 'nearmark-local-seo' ), nearmark_fix_link( 'email' ) );
	} elseif ( nearmark_opt( 'phone' ) ) {
		$add( 'phone', 'aeo', 'good', __( 'Phone number set', 'nearmark-local-seo' ) );
	} else {
		$add( 'phone', 'aeo', 'bad', __( 'No phone number', 'nearmark-local-seo' ), '', nearmark_fix_link( 'phone' ) );
	}
	$hours = nearmark_lines( nearmark_opt( 'hours' ) );
	if ( ! $online && $hours && count( nearmark_hours() ) < count( $hours ) ) {
		$add( 'hours', 'aeo', 'warn', __( 'Some opening-hours lines weren\'t understood', 'nearmark-local-seo' ), __( 'Use the form "Mon-Fri 9:00-17:00".', 'nearmark-local-seo' ), nearmark_fix_link( 'hours' ) );
	}

	/* ---- GEO: AI tools ---- */
	if ( nearmark_opt( 'gbp' ) ) {
		$add( 'gbp', 'geo', 'good', __( 'Google Business Profile linked', 'nearmark-local-seo' ) );
	} elseif ( ! $online ) {
		$add( 'gbp', 'geo', 'bad', __( 'No Google Business Profile linked', 'nearmark-local-seo' ), __( 'Create or claim it at business.google.com, then paste its link. This is what puts a business on Google Maps.', 'nearmark-local-seo' ), nearmark_fix_link( 'gbp' ) );
	}
	if ( nearmark_img( nearmark_opt( 'logo' ) ) ) {
		$add( 'logo', 'geo', 'good', __( 'Logo set', 'nearmark-local-seo' ) );
	} else {
		$add( 'logo', 'geo', 'warn', __( 'No logo set', 'nearmark-local-seo' ), __( 'Google can show the logo next to the business in search results. Square, at least 112 × 112 pixels.', 'nearmark-local-seo' ), nearmark_fix_link( 'logo' ) );
	}
	$socials = count( nearmark_profiles() ) - ( nearmark_opt( 'gbp' ) ? 1 : 0 );
	$add( 'social', 'geo', $socials >= 3 ? 'good' : ( $socials ? 'warn' : 'bad' ), sprintf( /* translators: n */ _n( '%d other profile or listing linked', '%d other profiles or listings linked', $socials, 'nearmark-local-seo' ), $socials ), $socials < 3 ? ( $online ? __( 'Add profiles where the business appears: social accounts, WordPress.org, GitHub, marketplaces, reviews or articles, under "Other listings".', 'nearmark-local-seo' ) : __( 'Add directories, league pages or news stories that mention the business under "Other listings".', 'nearmark-local-seo' ) ) : '', nearmark_fix_link( 'other_links' ) );
	$desc = trim( (string) nearmark_opt( 'description' ) );
	if ( '' === $desc ) {
		$add( 'desc', 'geo', 'bad', __( 'No short business description', 'nearmark-local-seo' ), '', nearmark_fix_link( 'description' ) );
	} elseif ( $town && false === stripos( $desc, $town ) ) {
		$add( 'desc', 'geo', 'warn', __( 'The business description doesn\'t mention the town', 'nearmark-local-seo' ), '', nearmark_fix_link( 'description' ) );
	} else {
		$add( 'desc', 'geo', 'good', __( 'Business description', 'nearmark-local-seo' ) );
	}
	$email = (string) nearmark_opt( 'email' );
	if ( $email && preg_match( '/@(gmail|yahoo|hotmail|outlook|aol|icloud)\./i', $email ) ) {
		$add( 'email', 'geo', 'warn', __( 'Contact email is a free email address', 'nearmark-local-seo' ), __( 'An address at the website\'s own domain looks more established to customers and search tools.', 'nearmark-local-seo' ), nearmark_fix_link( 'email' ) );
	} elseif ( $email ) {
		$add( 'email', 'geo', 'good', __( 'Contact email on the business domain', 'nearmark-local-seo' ) );
	}
	if ( 'block' === nearmark_opt( 'ai_bots' ) ) {
		$add( 'bots', 'geo', 'warn', __( 'AI crawlers are blocked', 'nearmark-local-seo' ), __( 'ChatGPT, Claude and Perplexity can\'t read the site, so they can\'t recommend it.', 'nearmark-local-seo' ), nearmark_fix_link( 'ai_bots' ) );
	} else {
		$add( 'bots', 'geo', 'good', __( 'AI assistants may read the site', 'nearmark-local-seo' ) );
	}
	$add( 'llms', 'geo', nearmark_opt( 'llms' ) ? 'good' : 'warn', nearmark_opt( 'llms' ) ? __( 'llms.txt published', 'nearmark-local-seo' ) : __( 'llms.txt switched off', 'nearmark-local-seo' ), nearmark_opt( 'llms' ) ? home_url( '/llms.txt' ) : '', nearmark_fix_link( 'llms' ) );

	return apply_filters( 'nearmark_health_checks', $c );
}

/** 0–100 per group plus overall. */
function nearmark_health_scores( $checks ) {
	$sum = array();
	foreach ( $checks as $ch ) {
		if ( 'info' === $ch['status'] ) {
			continue;
		}
		$g = $ch['group'];
		if ( ! isset( $sum[ $g ] ) ) {
			$sum[ $g ] = array( 0, 0 );
		}
		$sum[ $g ][1]++;
		$sum[ $g ][0] += 'good' === $ch['status'] ? 1 : ( 'warn' === $ch['status'] ? .5 : 0 );
	}
	$out = array();
	$all = array( 0, 0 );
	foreach ( $sum as $g => $s ) {
		$out[ $g ] = (int) round( 100 * $s[0] / max( 1, $s[1] ) );
		$all[0]   += $out[ $g ];
		$all[1]++;
	}
	$out['all'] = (int) round( $all[0] / max( 1, $all[1] ) );
	return $out;
}

/**
 * Where the "Fix" link for missing alt text goes (Pro points it at its screen).
 *
 * @return string
 */
function nearmark_alt_fix_url() {
	return apply_filters( 'nearmark_alt_fix_url', admin_url( 'upload.php?mode=list' ) );
}

/**
 * SQL (FROM … WHERE) for "images with no alt text that aren't marked decorative".
 * Contains only table names from $wpdb, no user input.
 *
 * @return string
 */
function nearmark_missing_alt_where() {
	global $wpdb;
	return "FROM {$wpdb->posts} p
		LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_wp_attachment_image_alt'
		LEFT JOIN {$wpdb->postmeta} d ON d.post_id = p.ID AND d.meta_key = '_nearmark_decorative'
		WHERE p.post_type = 'attachment' AND p.post_mime_type LIKE 'image/%'
		AND ( m.meta_value IS NULL OR TRIM(m.meta_value) = '' )
		AND ( d.meta_value IS NULL OR d.meta_value <> '1' )";
}

/**
 * Number of Media Library images with no alt text (cached for a few minutes).
 *
 * @return int
 */
function nearmark_count_missing_alt() {
	global $wpdb;
	$n = wp_cache_get( 'missing_alt', 'nearmark' );
	if ( false === $n ) {
		$n = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- cached below.
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_wp_attachment_image_alt'
				LEFT JOIN {$wpdb->postmeta} d ON d.post_id = p.ID AND d.meta_key = '_nearmark_decorative'
				WHERE p.post_type = 'attachment' AND p.post_mime_type LIKE %s
				AND ( m.meta_value IS NULL OR TRIM(m.meta_value) = '' )
				AND ( d.meta_value IS NULL OR d.meta_value <> '1' )",
				'image/%'
			)
		);
		wp_cache_set( 'missing_alt', $n, 'nearmark', 300 );
	}
	return (int) $n;
}

/**
 * Published pages with no written description or excerpt.
 *
 * @return int
 */
function nearmark_count_pages_without_desc() {
	global $wpdb;
	$front = (int) get_option( 'page_on_front' );
	return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin report, run on demand.
		$wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->posts} p
			LEFT JOIN {$wpdb->postmeta} d ON d.post_id = p.ID AND d.meta_key = '_nearmark_desc'
			LEFT JOIN {$wpdb->postmeta} n ON n.post_id = p.ID AND n.meta_key = '_nearmark_noindex'
			WHERE p.post_type = 'page' AND p.post_status = 'publish' AND p.ID <> %d
			AND ( d.meta_value IS NULL OR d.meta_value = '' ) AND p.post_excerpt = '' AND ( n.meta_value IS NULL OR n.meta_value <> '1' )",
			$front
		)
	);
}

/**
 * Is the FAQ shortcode used on any published post?
 *
 * @return bool
 */
function nearmark_faq_shortcode_used() {
	global $wpdb;
	return (bool) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin report, run on demand.
		$wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND ( post_content LIKE %s OR post_content LIKE %s ) LIMIT 1",
			'%' . $wpdb->esc_like( '[nearmark_faq' ) . '%',
			'%' . $wpdb->esc_like( '[findable_faq' ) . '%'
		)
	);
}

/**
 * CSS class for a score.
 *
 * @param int $n Score.
 * @return string
 */
function nearmark_score_class( $n ) {
	return $n >= 70 ? 'is-good' : ( $n >= 50 ? 'is-warn' : 'is-bad' );
}

/**
 * Tags and attributes the health report uses (for wp_kses at output).
 *
 * @return array
 */
function nearmark_report_allowed_html() {
	return array(
		'div'    => array(
			'class' => true,
			'style' => true,
		),
		'b'      => array(),
		'span'   => array( 'class' => true ),
		'small'  => array(),
		'h3'     => array(),
		'ul'     => array( 'class' => true ),
		'li'     => array( 'class' => true ),
		'i'      => array( 'aria-hidden' => true ),
		'strong' => array(),
		'a'      => array(
			'href'   => true,
			'target' => true,
			'class'  => true,
		),
		'p'      => array( 'class' => true ),
	);
}

/**
 * Print the health report, escaped at output.
 *
 * @param bool $compact Customizer version.
 */
function nearmark_print_health( $compact = false ) {
	echo wp_kses( nearmark_health_html( $compact ), nearmark_report_allowed_html() );
}

/**
 * HTML list of the checks (used by the Tools page and the Customizer).
 * Every piece is escaped while building; printed through wp_kses().
 *
 * @param bool $compact Customizer version.
 * @return string
 */
function nearmark_health_html( $compact = false ) {
	$checks = nearmark_health_checks();
	$scores = nearmark_health_scores( $checks );
	$labels = array(
		'seo' => array( 'SEO', __( 'Google search', 'nearmark-local-seo' ) ),
		'aeo' => array( 'AEO', __( 'Answer engines & voice', 'nearmark-local-seo' ) ),
		'geo' => array( 'GEO', __( 'AI tools (ChatGPT etc.)', 'nearmark-local-seo' ) ),
	);
	$icons  = array(
		'good' => '✓',
		'warn' => '!',
		'bad'  => '✕',
		'info' => 'i',
	);
	$h      = '<div class="nearmark-health' . ( $compact ? ' is-compact' : '' ) . '">';
	$h     .= '<div class="nearmark-scores"><div class="nearmark-score nearmark-score-all ' . esc_attr( nearmark_score_class( $scores['all'] ) ) . '" style="--p:' . (int) $scores['all'] . '"><b>' . (int) $scores['all'] . '</b><span>' . esc_html__( 'Overall', 'nearmark-local-seo' ) . '</span></div>';
	foreach ( $labels as $g => $l ) {
		$s  = isset( $scores[ $g ] ) ? $scores[ $g ] : 0;
		$h .= '<div class="nearmark-score ' . esc_attr( nearmark_score_class( $s ) ) . '" style="--p:' . (int) $s . '"><b>' . (int) $s . '</b><span>' . esc_html( $l[0] ) . '<small>' . esc_html( $l[1] ) . '</small></span></div>';
	}
	$h .= '</div>';
	$order = array(
		'bad'  => 0,
		'warn' => 1,
		'info' => 2,
		'good' => 3,
	);
	foreach ( $labels as $g => $l ) {
		$h    .= '<h3>' . esc_html( $l[0] . ' — ' . $l[1] ) . '</h3><ul class="nearmark-checks">';
		$group = array_filter(
			$checks,
			function ( $ch ) use ( $g ) {
				return $ch['group'] === $g;
			}
		);
		usort(
			$group,
			function ( $a, $b ) use ( $order ) {
				return $order[ $a['status'] ] - $order[ $b['status'] ];
			}
		);
		foreach ( $group as $ch ) {
			$status = isset( $icons[ $ch['status'] ] ) ? $ch['status'] : 'info';
			$h     .= '<li class="is-' . esc_attr( $status ) . '"><i aria-hidden="true">' . esc_html( $icons[ $status ] ) . '</i><div><strong>' . esc_html( $ch['title'] ) . '</strong>';
			if ( $ch['detail'] ) {
				$h .= '<span>' . esc_html( $ch['detail'] ) . '</span>';
			}
			$h .= '</div>';
			if ( $ch['fix'] && 'good' !== $status ) {
				$h .= '<a href="' . esc_url( $ch['fix'] ) . '"' . ( $compact ? ' target="_top"' : '' ) . '>' . esc_html__( 'Fix', 'nearmark-local-seo' ) . '</a>';
			}
			$h .= '</li>';
		}
		$h .= '</ul>';
	}
	return $h . '</div>';
}
