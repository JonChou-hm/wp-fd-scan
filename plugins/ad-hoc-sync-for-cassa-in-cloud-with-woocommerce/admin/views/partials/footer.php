<?php
/** Piede delle pagine del plugin: un link di cortesia, solo nella sezione di amministrazione. */
defined('ABSPATH') || exit;
?>
<footer class="cassasync-footer">
    <?php
    printf(
        /* translators: %s: link to the author's website */
        esc_html__('Sviluppato da %s', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
        '<a href="' . esc_url('https://adhocweb.it') . '" target="_blank" rel="noopener">AD HOC SRL</a>'
    );
    ?>
</footer>
