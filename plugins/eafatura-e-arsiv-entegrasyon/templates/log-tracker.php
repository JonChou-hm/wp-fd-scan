<?php
if (!defined('ABSPATH')) exit;

if (!function_exists('eaee_render_dev_logs_page')) :
    function eaee_render_dev_logs_page()
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Bu sayfaya erişim yetkiniz yok.', 'eafatura-e-arsiv-entegrasyon'));
        }

        global $wpdb;
        $table = $wpdb->prefix . 'eaee_logs';

        if (isset($_POST['eaee_clear_logs']) && check_admin_referer('eaee_dev_logs_clear')) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Admin-triggered maintenance cleanup; table name is a validated internal identifier.
            $wpdb->query("TRUNCATE TABLE {$table}");
            // Bump cache buster so any cached counts/rows are invalidated
            $buster = (int) get_option('eaee_cache_buster', 0);
            update_option('eaee_cache_buster', $buster + 1);
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Loglar başarıyla temizlendi.', 'eafatura-e-arsiv-entegrasyon') . '</p></div>';
        }

        $level    = isset($_GET['level'])    ? sanitize_text_field(wp_unslash($_GET['level']))    : '';
        $endpoint = isset($_GET['endpoint']) ? sanitize_text_field(wp_unslash($_GET['endpoint'])) : '';
        $q        = isset($_GET['q'])        ? sanitize_text_field(wp_unslash($_GET['q']))        : '';

        // Cache buster for invalidating cached queries on destructive actions
        $eaee_cache_buster = (int) get_option('eaee_cache_buster', 0);

        $where  = ' WHERE 1=1 ';
        $params = [];

        if ($level !== '') {
            $where   .= ' AND level = %s ';
            $params[] = $level;
        }
        if ($endpoint !== '') {
            $where   .= ' AND endpoint LIKE %s ';
            $params[] = '%' . $wpdb->esc_like($endpoint) . '%';
        }
        if ($q !== '') {
            $like     = '%' . $wpdb->esc_like($q) . '%';
            $where   .= ' AND (message LIKE %s OR context LIKE %s) ';
            $params[] = $like;
            $params[] = $like;
        }

        // --- Sayfalama ayarları
        $per_page = 20;
        $paged    = isset($_GET['paged']) ? max(1, absint($_GET['paged'])) : 1;
        $offset   = ($paged - 1) * $per_page;

        // Toplam log sayısını çek
        $query_count   = "SELECT COUNT(*) FROM {$table} {$where}";
        $prepared_count = ! empty($params) ? $wpdb->prepare($query_count, $params) : $query_count;
        $cache_key_total = 'eaee_logs_total_' . md5($prepared_count) . '_' . $eaee_cache_buster;
        $total = wp_cache_get($cache_key_total, 'eaee');
        if (false === $total) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Aggregation query; prepared above or literal with no placeholders.
            $total = (int) $wpdb->get_var($prepared_count);
            wp_cache_set($cache_key_total, $total, 'eaee', 60);
        }

        // Logları çek
        $query_rows  = "SELECT * FROM {$table} {$where} ORDER BY id DESC LIMIT %d OFFSET %d";
        $params_rows = array_merge($params, [$per_page, $offset]);
        $prepared_rows = $wpdb->prepare($query_rows, $params_rows);
        $cache_key_rows = 'eaee_logs_rows_' . md5($prepared_rows) . '_' . $eaee_cache_buster;
        $rows = wp_cache_get($cache_key_rows, 'eaee');
        if (false === $rows) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Paged select; prepared above.
            $rows = $wpdb->get_results($prepared_rows, ARRAY_A);
            wp_cache_set($cache_key_rows, $rows, 'eaee', 60);
        }

?>

        <div class="eaee-wrap eaee-log-tracker-page">

            <div class="ea-header">
                <div class="ea-header-left">
                    <img src="<?php echo esc_url(EAEE_URL . 'assets/admin/images/ea1x_logo.png'); ?>" alt="Eafatura" class="ea-logo" />
                    <div class="ea-title-group">
                        <h1><?php esc_html_e('Hata İzleme', 'eafatura-e-arsiv-entegrasyon'); ?></h1>
                        <p><?php esc_html_e('Eklentideki tüm hata, uyarı ve bilgi loglarını buradan görüntüleyin ve yönetin.', 'eafatura-e-arsiv-entegrasyon'); ?></p>
                    </div>
                </div>
            </div>

            <div class="ea-main-content">
                <div class="ea-card">
                    <div class="ea-card-header">
                        <div class="ea-card-header-main">
                            <h2><?php esc_html_e('Hata Kayıtları', 'eafatura-e-arsiv-entegrasyon'); ?></h2>
                            <p><?php esc_html_e('Aşağıdaki filtreleri kullanarak log kayıtlarını daraltabilirsiniz.', 'eafatura-e-arsiv-entegrasyon'); ?></p>
                        </div>
                        <div class="ea-card-header-actions">
                            <form method="post" class="eaee-clear-logs-form">
                                <?php wp_nonce_field('eaee_dev_logs_clear'); ?>
                                <button type="submit" name="eaee_clear_logs" class="button button-secondary eaee-btn eaee-btn-danger">
                                    <span class="dashicons dashicons-trash"></span>
                                    <?php esc_html_e('Tüm Logları Temizle', 'eafatura-e-arsiv-entegrasyon'); ?>
                                </button>
                            </form>
                        </div>
                    </div>

                    <div class="ea-card-body">
                        <div class="eaee-log-filters-wrap">
                            <form method="get" class="eaee-log-filters">
                                <input type="hidden" name="page" value="eaee-dev-logs" />

                                <input class="eaee-input" type="text" name="endpoint" placeholder="<?php esc_attr_e('Endpoint ara...', 'eafatura-e-arsiv-entegrasyon'); ?>" value="<?php echo esc_attr($endpoint); ?>" />
                                <input class="eaee-input" type="text" name="q" placeholder="<?php esc_attr_e('Mesaj veya Context ara...', 'eafatura-e-arsiv-entegrasyon'); ?>" value="<?php echo esc_attr($q); ?>" />
                                <select class="eaee-input" name="level">
                                    <option value="">-- <?php esc_html_e('Seviye (Tümü)', 'eafatura-e-arsiv-entegrasyon'); ?> --</option>
                                    <option value="emergency" <?php selected($level, 'emergency', true); ?>><?php esc_html_e('Emergency', 'eafatura-e-arsiv-entegrasyon'); ?></option>
                                    <option value="alert" <?php selected($level, 'alert', true); ?>><?php esc_html_e('Alert', 'eafatura-e-arsiv-entegrasyon'); ?></option>
                                    <option value="critical" <?php selected($level, 'critical', true); ?>><?php esc_html_e('Critical', 'eafatura-e-arsiv-entegrasyon'); ?></option>
                                    <option value="error" <?php selected($level, 'error', true); ?>><?php esc_html_e('Error', 'eafatura-e-arsiv-entegrasyon'); ?></option>
                                    <option value="warning" <?php selected($level, 'warning', true); ?>><?php esc_html_e('Warning', 'eafatura-e-arsiv-entegrasyon'); ?></option>
                                    <option value="notice" <?php selected($level, 'notice', true); ?>><?php esc_html_e('Notice', 'eafatura-e-arsiv-entegrasyon'); ?></option>
                                    <option value="info" <?php selected($level, 'info', true); ?>><?php esc_html_e('Info', 'eafatura-e-arsiv-entegrasyon'); ?></option>
                                    <option value="debug" <?php selected($level, 'debug', true); ?>><?php esc_html_e('Debug', 'eafatura-e-arsiv-entegrasyon'); ?></option>
                                </select>
                                <button type="submit" class="button button-primary eaee-btn">
                                    <span class="dashicons dashicons-filter"></span>
                                    <?php esc_html_e('Filtrele', 'eafatura-e-arsiv-entegrasyon'); ?>
                                </button>
                                <?php if ($level || $endpoint || $q) : ?>
                                    <a href="<?php echo esc_url(admin_url('admin.php?page=eaee-dev-logs')); ?>" class="button button-secondary eaee-btn eaee-clear-filters-btn">
                                        <span class="dashicons dashicons-no"></span>
                                        <?php esc_html_e('Filtreleri Temizle', 'eafatura-e-arsiv-entegrasyon'); ?>
                                    </a>
                                <?php endif; ?>
                            </form>
                        </div>

                        <div class="eaee-table-wrap">
                            <table class="eaee-table wp-list-table widefat fixed striped">
                                <thead>
                                    <tr>
                                        <th><?php esc_html_e('Zaman', 'eafatura-e-arsiv-entegrasyon'); ?></th>
                                        <th><?php esc_html_e('Seviye', 'eafatura-e-arsiv-entegrasyon'); ?></th>
                                        <th><?php esc_html_e('Endpoint', 'eafatura-e-arsiv-entegrasyon'); ?></th>
                                        <th><?php esc_html_e('Mesaj', 'eafatura-e-arsiv-entegrasyon'); ?></th>
                                        <th><?php esc_html_e('Detay', 'eafatura-e-arsiv-entegrasyon'); ?></th>
                                        <th><?php esc_html_e('Aksiyonlar', 'eafatura-e-arsiv-entegrasyon'); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!empty($rows)) : ?>
                                        <?php foreach ($rows as $r) :
                                            $id         = isset($r['id']) ? (int) $r['id'] : 0;
                                            $created_at = $r['created_at'] ?? '';
                                            $level_val  = $r['level'] ?? '';
                                            $endpoint_v = $r['endpoint'] ?? '';
                                            $message    = $r['message'] ?? '';
                                            $context    = $r['context'] ?? '';

                                            $context_data = [];
                                            if (!empty($context)) {
                                                $context_data = json_decode($context, true);
                                                if (is_string($context_data)) {
                                                    $context_data = json_decode($context_data, true) ?: [];
                                                }
                                                if (!is_array($context_data)) $context_data = [];
                                            }

                                            $human_message =
                                                $context_data['full_response']['message']
                                                ?? $context_data['message']
                                                ?? '';

                                            // 2) API hata kodu (log_event.message)
                                            $api_message =
                                                $context_data['full_response']['log_event']['message']
                                                ?? $context_data['log_event']['message']
                                                ?? '';

                                            $wa_lines = [
                                                "*Merhaba! Eafatura WordPress Eklentisi için sorunum var.*",
                                                "*Sorun Ayrıntısı:* EAEE Log #{$id}",
                                                "*Seviye:* {$level_val}",
                                                "*Endpoint:* {$endpoint_v}",
                                                "*Ana Mesaj:* " . ($human_message !== '' ? $human_message : ($r['message'] ?? '')),
                                            ];

                                            if ($api_message !== '') {
                                                $wa_lines[] = "*API Yanıtı:* {$api_message}";
                                            }

                                            $wa_lines[] = "*Zaman:* {$created_at}";

                                            $wa_text = implode("\r\n", $wa_lines);

                                            $encoded = rawurlencode($wa_text);

                                        ?>
                                            <tr>
                                                <td data-colname="<?php esc_attr_e('Zaman', 'eafatura-e-arsiv-entegrasyon'); ?>"><?php echo esc_html($created_at); ?></td>
                                                <td data-colname="<?php esc_attr_e('Seviye', 'eafatura-e-arsiv-entegrasyon'); ?>">
                                                    <span class="eaee-log-level level-<?php echo esc_attr($level_val); ?>">
                                                        <?php echo esc_html(ucfirst($level_val)); ?>
                                                    </span>
                                                </td>
                                                <td data-colname="<?php esc_attr_e('Endpoint', 'eafatura-e-arsiv-entegrasyon'); ?>"><?php echo esc_html($endpoint_v); ?></td>
                                                <td data-colname="<?php esc_attr_e('Mesaj', 'eafatura-e-arsiv-entegrasyon'); ?>"><?php echo esc_html($message); ?></td>
                                                <td data-colname="<?php esc_attr_e('Detay', 'eafatura-e-arsiv-entegrasyon'); ?>">
                                                    <?php if (!empty($context)) : ?>
                                                        <button type="button" class="button button-small eaee-btn eaee-show-details-btn" data-log-id="<?php echo esc_attr($id); ?>" data-context='<?php echo esc_attr(json_encode(json_decode($context, true))); ?>'>
                                                            <?php esc_html_e('Detayları Göster', 'eafatura-e-arsiv-entegrasyon'); ?>
                                                        </button>
                                                    <?php else : ?>
                                                        —
                                                    <?php endif; ?>
                                                </td>
                                                <td data-colname="<?php esc_attr_e('Aksiyonlar', 'eafatura-e-arsiv-entegrasyon'); ?>">
                                                    <a class="eaee-btn-whatsapp"
                                                        data-text="<?php echo esc_attr(implode("\n", $wa_lines)); ?>"
                                                        target="_blank" rel="noopener noreferrer">
                                                        <span class="dashicons dashicons-whatsapp"></span>
                                                        Eafatura'ya Gönder
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else : ?>
                                        <tr>
                                            <td colspan="6"><?php esc_html_e('Hiç log kaydı bulunamadı.', 'eafatura-e-arsiv-entegrasyon'); ?></td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div> <?php
                                // Sayfalama (pagination)
                                $total_pages = max(1, (int) ceil($total / $per_page));
                                if ($total_pages > 1) {
                                    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- $_SERVER['REQUEST_URI'] is sanitized via esc_url_raw() immediately after.
                                    $request_uri = isset($_SERVER['REQUEST_URI']) ? wp_unslash($_SERVER['REQUEST_URI']) : '';
                                    $base_url = remove_query_arg(['paged'], esc_url_raw($request_uri));
                                    echo '<div class="eaee-pagination tablenav-pages">';
                                    printf(
                                        '<span class="displaying-num">%s</span>',
                                        esc_html(sprintf(
                                            /* translators: %s: kayıt sayısı. */
                                            __('%s kayıt', 'eafatura-e-arsiv-entegrasyon'),
                                            number_format_i18n((int) $total)
                                        ))
                                    );
                                    $page_links = paginate_links(array(
                                        'base'      => add_query_arg('paged', '%#%', $base_url),
                                        'format'    => '',
                                        'add_args'  => false,
                                        'prev_text' => '&laquo;',
                                        'next_text' => '&raquo;',
                                        'total'     => $total_pages,
                                        'current'   => $paged,
                                        'type'      => 'array',
                                    ));

                                    if (is_array($page_links)) {
                                        echo '<span class="pagination-links">';
                                        foreach ($page_links as $link) {
                                            echo wp_kses_post($link);
                                        }
                                        echo '</span>';
                                    }
                                    echo '</div>';
                                }
                                ?>
                    </div>
                </div>
            </div>
        </div>
        <div id="eaee-log-detail-modal" class="eaee-modal">
            <div class="eaee-modal-content">
                <span class="eaee-modal-close-btn">&times;</span>
                <h3><?php esc_html_e('Log Detayları', 'eafatura-e-arsiv-entegrasyon'); ?></h3>
                <pre id="eaee-log-detail-content" class="eaee-code"></pre>
            </div>
        </div>
<?php
    }
endif;
?>