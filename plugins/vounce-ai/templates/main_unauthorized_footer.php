<?php
if (!defined('ABSPATH')) {
    exit;
}
?>

<a
    href="https://vounceai.com/"
    target="_blank"
    rel="noopener noreferrer"
>
    <?php
    esc_html_e(
        'Check out our knowledge base.',
        'vounce-ai'
    );
    ?>
</a>

<br/>

<a
    class="ub-diagnostics-link"
    href="<?php echo esc_url(admin_url('admin.php?page=' . VounceAI_Config::VOUNCE_AI_ADMIN_PAGE_DIAGNOSTICS)); ?>"
>
    <?php
    esc_html_e(
        'Click here for troubleshooting and plugin diagnostics',
        'vounce-ai'
    );
    ?>
</a>

<p class="vounce-version">
    <?php
    printf(
        /* translators: %s: plugin version number */
        esc_html__(
            'Vounce AI Version %s',
            'vounce-ai'
        ),
        esc_html('1.0')
    );
    ?>
</p>