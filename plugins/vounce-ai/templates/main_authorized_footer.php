<?php
if (!defined('ABSPATH')) {
    exit;
}

$flush_pages_url = admin_url(
    'admin-post.php'
);

$diagnostics_url = admin_url(
    'admin.php?page=' .
    VounceAI_Config::VOUNCE_AI_ADMIN_PAGE_DIAGNOSTICS
);

$refresh_button =
    wp_kses( get_submit_button(
	        esc_html__(
	            'Refresh Pages List',
	            'vounce-ai'
        ),
        'secondary',
	        'flush-vounceai-pages',
	        false
	    ), VounceAI_Util::admin_button_kses_allowed_html() );

?>

<div
    class="vai-footer-help"
    style="clear:both; position:relative; z-index:1; margin-top:24px; margin-bottom:40px; padding:0 20px 0 0;"
>
    <details
        style="border:1px solid #dcdcde; border-radius:4px; background:#f9f9f9; padding:12px 16px;"
    >
        <summary
            style="cursor:pointer; font-weight:600; font-size:13px; color:#50575e; user-select:none;"
        >
            <?php
            esc_html_e(
	                'Need Help? Troubleshooting & Diagnostics',
                'vounce-ai'
            );
            ?>
        </summary>

        <div style="margin-top:12px;">

            <form
                method="post"
                action="<?php echo esc_url($flush_pages_url); ?>"
            >
                <input
                    type="hidden"
                    name="action"
                    value="flush_vounceai_pages"
                />
				
				
					<?php
					wp_nonce_field(
						'flush_vounceai_pages_action',
						'flush_vounceai_pages_nonce'
					);
					?>

                <p style="margin-top:0;">
                    <?php
                    esc_html_e(
                        'If your pages are not showing up, try clicking',
                        'vounce-ai'
                    );
                    ?>

                    <?php
                    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core WordPress button HTML.
                    echo $refresh_button;
                    ?>

                    <br>

                    <?php
                    esc_html_e(
                        'If they still do not appear, verify your User Key in',
                        'vounce-ai'
                    );
                    ?>

                    <a
                        href="<?php echo esc_url(admin_url('admin.php?page=vounceai-pages-settings')); ?>"
                    >
                        <?php
                        esc_html_e(
                            'Settings',
                            'vounce-ai'
                        );
                        ?>
                    </a>.

                    <?php
                    esc_html_e(
                        'Also ensure you have entered the correct Project Keys to unlock your projects in the table above.',
                        'vounce-ai'
                    );
                    ?>
                </p>
				<button type="submit">Refresh</button>
            </form>

            <p style="margin:4px 0;">

                <a
                    href="mailto:support@vounceai.com"
                    target="_blank"
                    rel="noopener noreferrer"
                >
                    <?php
                    esc_html_e(
                        'Check out our knowledge base',
                        'vounce-ai'
                    );
                    ?>
                </a>

                &nbsp;&bull;&nbsp;

                <a
                    class="vounce-diagnostics-link"
                    href="<?php echo esc_url($diagnostics_url); ?>"
                >
                    <?php
                    esc_html_e(
                        'Plugin diagnostics',
                        'vounce-ai'
                    );
                    ?>
                </a>

            </p>

            <p
                style="margin:8px 0 0; font-size:11px; color:#999;"
            >
                <?php
                printf(
                    /* translators: %s: plugin version number */
                    esc_html__(
                        'Vounce AI Version %s',
                        'vounce-ai'
                    ),
                    esc_html(
                        '1.0'
                    )
                );
                ?>
            </p>

        </div>
    </details>
</div>
