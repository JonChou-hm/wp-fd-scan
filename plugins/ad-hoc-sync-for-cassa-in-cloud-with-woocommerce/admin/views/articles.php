<?php
defined('ABSPATH') || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- vista inclusa dentro un metodo: le variabili sono locali, non globali.

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- filtri di sola lettura nella pagina dell'elenco.

global $wpdb;
$table = $wpdb->prefix . 'cassasync_articolo';
$variants = $wpdb->prefix . 'cassasync_articolo_variante';
$pv = CassaSync_Importer::active_sales_point();

$per_page = 50;
$paged = isset($_GET['paged']) ? max(1, absint($_GET['paged'])) : 1;
$search = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';

$where = 'a.is_cancellato = %d';
$args = [0];
if ($pv) {
    $where .= ' AND (a.id_punto_vendita = %s OR a.id_punto_vendita IS NULL)';
    $args[] = (string) $pv->id_punto_vendita;
}
if ($search !== '') {
    $where .= ' AND (a.nome LIKE %s OR a.ean LIKE %s)';
    $like = '%' . $wpdb->esc_like($search) . '%';
    array_push($args, $like, $like);
}

$total = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} a WHERE {$where}", $args)); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- tabella del plugin, condizioni con segnaposto

$counts = $wpdb->get_row($wpdb->prepare("SELECT SUM(a.stock > 0) AS available, SUM(a.stock <= 0) AS sold_out FROM {$table} a WHERE {$where}", $args)); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- tabella del plugin, condizioni con segnaposto

$rows = $wpdb->get_results($wpdb->prepare("SELECT a.*, (SELECT COUNT(0) FROM {$variants} av WHERE av.id_articolo = a.id) AS varianti FROM {$table} a WHERE {$where} ORDER BY a.nome ASC LIMIT %d OFFSET %d", array_merge($args, [$per_page, ($paged - 1) * $per_page]))); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- tabelle del plugin, condizioni con segnaposto
$total_cic = $pv ? (int) get_option('cassasync_import_' . $pv->id_punto_vendita . '_n_products') : 0;
$pages = max(1, (int) ceil($total / $per_page));
$base_url = add_query_arg(['page' => 'cassasync_articoli', 's' => $search], admin_url('admin.php'));
?>
<div class="cassasync-grid cassasync-grid-4">
    <div class="cassasync-stat"><span class="cassasync-stat-label"><?php esc_html_e('Su Cassa in Cloud', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></span><span class="cassasync-stat-value"><?php echo esc_html(number_format_i18n($total_cic)); ?></span></div>
    <div class="cassasync-stat"><span class="cassasync-stat-label"><?php esc_html_e('Importati', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></span><span class="cassasync-stat-value"><?php echo esc_html(number_format_i18n($total)); ?></span></div>
    <div class="cassasync-stat"><span class="cassasync-stat-label"><?php esc_html_e('Disponibili', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></span><span class="cassasync-stat-value"><?php echo esc_html(number_format_i18n((int) ($counts->available ?? 0))); ?></span></div>
    <div class="cassasync-stat"><span class="cassasync-stat-label"><?php esc_html_e('Esauriti', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></span><span class="cassasync-stat-value"><?php echo esc_html(number_format_i18n((int) ($counts->sold_out ?? 0))); ?></span></div>
</div>

<section class="cassasync-card">
    <div class="cassasync-card-head">
        <h2><?php esc_html_e('Articoli importati', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></h2>
        <form method="get" class="cassasync-search">
            <input type="hidden" name="page" value="cassasync_articoli">
            <input type="search" name="s" value="<?php echo esc_attr($search); ?>" placeholder="<?php esc_attr_e('Cerca per nome o codice…', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?>">
            <button class="cassasync-btn cassasync-btn-ghost"><?php esc_html_e('Cerca', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></button>
        </form>
    </div>

    <div class="cassasync-table-wrap">
        <table class="cassasync-table">
            <thead>
                <tr>
                    <th><?php esc_html_e('Nome', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></th>
                    <th><?php esc_html_e('Codice', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></th>
                    <th><?php esc_html_e('Prezzo', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></th>
                    <th><?php esc_html_e('Quantità', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></th>
                    <th><?php esc_html_e('Varianti', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></th>
                    <th><?php esc_html_e('Descrizione', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$rows) : ?>
                    <tr><td colspan="6" class="cassasync-empty"><?php esc_html_e('Nessun articolo trovato.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></td></tr>
                <?php endif; ?>
                <?php foreach ($rows as $row) : ?>
                    <tr>
                        <?php $edit_link = (int) $row->id_wp ? (string) get_edit_post_link((int) $row->id_wp, 'raw') : ''; ?>
                        <td><?php if ($edit_link !== '') : ?><a href="<?php echo esc_url($edit_link); ?>" target="_blank" rel="noopener"><?php echo esc_html($row->nome); ?></a><?php else : echo esc_html($row->nome); endif; ?></td>
                        <td><code><?php echo esc_html($row->ean); ?></code></td>
                        <td>
                            <?php echo wp_kses_post(wc_price($row->prezzo_scontato)); ?>
                            <?php if ($row->prezzo > $row->prezzo_scontato) : ?><small class="line-through"><?php echo wp_kses_post(wc_price($row->prezzo)); ?></small><?php endif; ?>
                        </td>
                        <td><span class="cassasync-stock<?php echo (int) $row->stock <= 0 ? ' is-out' : ''; ?>"><?php echo (int) $row->stock; ?></span></td>
                        <td><?php echo (int) $row->varianti; ?></td>
                        <?php
                        // Le descrizioni di CiC contengono HTML e a capo: si separano i blocchi con uno spazio prima di togliere i tag.
                        $full = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags(html_entity_decode(preg_replace('#<(br|/p|/div|/li|/h[1-6])[^>]*>#i', ' ', (string) $row->descrizione), ENT_QUOTES | ENT_HTML5, 'UTF-8'))));
                        $full = trim(preg_replace('/([a-zà-ÿ0-9])([.!?])([A-ZÀ-Ý])/u', '$1$2 $3', $full));
                        ?>
                        <td><span class="cassasync-desc" title="<?php echo esc_attr($full); ?>"><?php echo $full === '' ? '—' : esc_html(wp_trim_words($full, 18, '…')); ?></span></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($pages > 1) : ?>
        <div class="cassasync-pagination">
            <?php
            echo wp_kses_post(paginate_links([
                'base'      => add_query_arg('paged', '%#%', $base_url),
                'format'    => '',
                'current'   => $paged,
                'total'     => $pages,
                'prev_text' => '‹',
                'next_text' => '›',
            ]));
            ?>
        </div>
    <?php endif; ?>
</section>
