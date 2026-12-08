<?php
if (!defined('ABSPATH')) {
    exit;
}

$domain_is_authorized = sprintf(
    '<p>%s</p>
    <p>%s</p>
    <ul class="causes">
        <li>%s</li>
        <li>%s</li>
        <li>%s</li>
        <li>%s</li>
    </ul>
    <p>%s</p>',
    esc_html(
        sprintf(
            /* translators: %s: domain name */
            __('The plugin is not able to verify that your domain (%s) is added to your account in Vounce AI.', 'vounce-ai'),
            esc_html($domain)
        )
    ),
    esc_html__('Possible causes:', 'vounce-ai'),
    esc_html__('Log in & out of Vounce AI. It is possible that your session has expired.', 'vounce-ai'),
    esc_html__('Domain is not added in the Vounce AI account you are using to authorize. Make sure the domain is present in a client you own or administer.', 'vounce-ai'),
    esc_html__('Domain in Vounce AI does not match the WordPress configured domain (i.e. has, or does not have www.). The domain listed in Vounce AI must match the WordPress domain exactly.', 'vounce-ai'),
    esc_html__('To connect with Vounce AI, we validate the certificate for proxy.vounceaipages.com. Ensure your CA Cert file is up to date.', 'vounce-ai'),
    wp_kses_post(
        sprintf(
            /* translators: %s: support article URL */
            __('For more troubleshooting information please read our <a href="%s" target="_blank" rel="noopener noreferrer">Support Article</a>.', 'vounce-ai'),
            esc_url('https://documentation.vounceai.com/hc/en-us/articles/360000393623-Troubleshooting-WordPress-Plugin-Technical-Issues')
        )
    )
);

$can_fetch_page_listing = wp_kses_post(
    '<p>' . esc_html__(
        'We are unable to fetch the page listing from Vounce AI. There are a few possible reasons for this issue.',
        'vounce-ai'
    ) . '</p>
    <ul class="causes">
        <li>' . esc_html__(
            'Occasionally the domain in Vounce AI can be added improperly and the sitemap file does not exist on our servers. Remove and re-add the domain in Vounce AI.',
            'vounce-ai'
        ) . '</li>
        <li>' . esc_html__(
            'Your plugin may need to re-authorize with Vounce AI. Try clicking "Update Published Page List".',
            'vounce-ai'
        ) . '</li>
        <li>' . esc_html__(
            'If your WordPress install is behind a proxy or firewall, the plugin may have difficulty connecting to Vounce AI servers.',
            'vounce-ai'
        ) . '</li>
        <li>' . esc_html__(
            'The plugin uses cURL to fetch the published page list. Ensure php-curl is installed.',
            'vounce-ai'
        ) . '</li>
    </ul>
    <p>
        <a href="' . esc_url('https://documentation.vounceai.com/hc/en-us/articles/360000393623-Troubleshooting-WordPress-Plugin-Technical-Issues') . '" target="_blank" rel="noopener noreferrer">'
        . esc_html__('Support Article', 'vounce-ai') .
        '</a>
    </p>'
);

$curl_support = esc_html__(
    'The Vounce AI plugin uses cURL to fetch page listing information. Either the version of cURL installed is not supported, or php-curl is not installed.',
    'vounce-ai'
);

$xml_support = esc_html__(
    'The Vounce AI plugin requires the php-xml extension to be installed.',
    'vounce-ai'
);

$permalink_structure = sprintf(
    '<p>%s</p>
    <p>%s</p>',
    esc_html__(
        'Default WordPress permalink structure will not work with the Vounce AI plugin.',
        'vounce-ai'
    ),
    wp_kses_post(
        sprintf(
            /* translators: %s: WordPress permalink settings URL */
            __('Please update your <a href="%s" target="_blank" rel="noopener noreferrer">WordPress Permalink Structure</a>.', 'vounce-ai'),
            esc_url($permalink_url)
        )
    )
);

$supported_php_version = esc_html__(
    'The Vounce AI Pages plugin is supported on PHP version 5.6 or higher.',
    'vounce-ai'
);

$supported_wordpress_version = esc_html__(
    'The Vounce AI Pages plugin is supported on WordPress version 4.0 or higher.',
    'vounce-ai'
);

$sni_support = esc_html__(
    'The Vounce AI plugin communicates using TLS 1.2 and requires SNI support.',
    'vounce-ai'
);

$dynamic_config_retrieval = esc_html__(
    'The Vounce AI plugin is unable to retrieve the dynamic configuration.',
    'vounce-ai'
);

$domain_uuid = esc_html__(
    'Plugin requests are not sent to Vounce AI servers with the UUID added as a subdomain.',
    'vounce-ai'
);

$diagnostic_descriptions = array(
    'Curl Support'                => $curl_support,
    'XML Support'                 => $xml_support,
    'Permalink Structure'         => $permalink_structure,
    'Domain is Authorized'        => $domain_is_authorized,
    'Can Fetch Page Listing'      => $can_fetch_page_listing,
    'Supported PHP Version'       => $supported_php_version,
    'Supported Wordpress Version' => $supported_wordpress_version,
    'SNI Support'                 => $sni_support,
    'Dynamic Config Retrieval'    => $dynamic_config_retrieval,
    'Domain UUID'                 => $domain_uuid,
);

?>

<div class="wrap">
    <?php
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Template renderer outputs escaped admin HTML.
    echo VounceAI_Template::render('title');
    ?>

    <ul class="vounce-diagnostics-checks">
        <?php foreach ($checks as $check => $success) : ?>
            <?php $css_class = ($success ? 'dashicons-yes' : 'dashicons-no-alt'); ?>

            <li>
                <span class="dashicons <?php echo esc_attr($css_class); ?>"></span>

                <?php echo esc_html($check); ?>

                <?php
                if (!$success) {
                    foreach ($diagnostic_descriptions as $title => $description) {
                        if ($title === $check) {
                           printf(
								'<div class="vounce-diagnostics-check-description">%s</div>',
								wp_kses_post( $description )
							);
                        }
                    }
                }
                ?>
            </li>
        <?php endforeach; ?>
    </ul>

    <h2><?php esc_html_e('Troubleshooting Information', 'vounce-ai'); ?></h2>

    <p>
        <?php
        esc_html_e(
            'There are a number of known issues with the Vounce AI WordPress plugin and different possible causes.',
            'vounce-ai'
        );
        ?>
    </p>

    <textarea
        id="vounce-diagnostics-text"
        rows="10"
        cols="100"
    ><?php
foreach ($details as $detail_name => $detail) {
    printf(
        "[%s] %s\n",
        esc_html($detail_name),
        esc_html($detail)
    );
}
?></textarea>

    <div id="vounce-ai-diagnostics-copy-result"></div>

    <?php
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress core function outputs safe HTML.
    echo wp_kses( get_submit_button(
		esc_html__(
			'Copy to Clipboard',
			'vounce-ai'
		),
		'primary',
		'vounce-ai-diagnostics-copy',
		false,
		array(
			'data-clipboard-target' => '#vounce-diagnostics-text',
		)
	), VounceAI_Util::admin_button_kses_allowed_html() );
    ?>
</div>
