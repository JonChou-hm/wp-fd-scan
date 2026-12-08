<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static wrapper HTML.
echo '<div class="wrap">';

// Plugin is "authorized" if a Folder Key has been configured.
$is_authorized = (bool) get_option(
	VounceAI_Config::VOUNCE_USER_API_KEY_KEY
);

// Sanitize values before rendering.
$sanitized_authorization = sanitize_text_field(
	(string) VounceAI_Util::get_flash(
		'authorization'
	)
);

$sanitized_show_warning = (bool) VounceAI_Diagnostics::should_show_warning(
	sanitize_text_field(
		(string) $domain
	),
	(array) $domain_info
);

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Internal template renderer outputs trusted plugin admin HTML.
echo VounceAI_Template::render(
	'main_header',
	array(
		'is_authorized' => (bool) $is_authorized,

		'authorization' => esc_attr(
			$sanitized_authorization
		),

		'show_warning' => (bool) $sanitized_show_warning,
	)
);

if ( $is_authorized ) {

	$proxyable_url_set = VounceAI_Util::array_fetch(
		$domain_info,
		'proxyable_url_set',
		array()
	);

	$proxyable_url_set_fetched_at = VounceAI_Util::array_fetch(
		$domain_info,
		'proxyable_url_set_fetched_at'
	);

	$last_refreshed = sanitize_text_field(
		VounceAI_Util::time_ago(
			$proxyable_url_set_fetched_at
		)
	);

	$sanitized_domain = sanitize_text_field(
		(string) $domain
	);

	$sanitized_proxyable_url_set = array();

	foreach ( (array) $proxyable_url_set as $url ) {
		// Stored URLs are host+path only (no scheme). Force https:// here so the
		// admin list always shows the correct protocol instead of relying on
		// esc_url()'s http:// default.
		$sanitized_proxyable_url_set[] = sanitize_url( 'https://' . ltrim( (string) $url, '/' ) );
	}

	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Internal template renderer outputs trusted plugin admin HTML.
	echo VounceAI_Template::render(
		'main_authorized',
		array(
			'domain' => esc_attr(
				$sanitized_domain
			),

			'proxyable_url_set' => array_map(
				'esc_url',
				$sanitized_proxyable_url_set
			),

			'last_refreshed' => esc_html(
				$last_refreshed
			),
		)
	);

	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Internal template renderer outputs trusted plugin admin HTML.
	echo VounceAI_Template::render(
		'main_authorized_footer'
	);

} else {

	$sanitized_domain = sanitize_text_field(
		(string) $domain
	);

	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Internal template renderer outputs trusted plugin admin HTML.
	echo VounceAI_Template::render(
		'main_unauthorized',
		array(
			'domain' => esc_attr(
				$sanitized_domain
			),
		)
	);

	add_action(
		'in_admin_footer',
		function () {

			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Internal template renderer outputs trusted plugin admin HTML.
			echo VounceAI_Template::render(
				'main_unauthorized_footer'
			);
		}
	);
}

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static wrapper HTML.
echo '</div>';
