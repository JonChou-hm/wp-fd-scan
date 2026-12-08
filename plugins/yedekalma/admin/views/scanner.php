<?php
/**
 * Virüs Taraması Görünüm Şablonu.
 *
 * @package Yedekalma
 */
if ( ! defined( 'ABSPATH' ) ) exit;
?>
<div class="wrap yedekalma-wrap">
    <h1 style="display: flex; align-items: center; gap: 8px;">
        <img src="<?php echo esc_url( plugins_url( 'admin/images/logo.svg', YEDEKALMA_PLUGIN_FILE ) ); ?>" alt="Yedekalma" style="width: 32px; height: 32px; vertical-align: middle;" />
        <?php esc_html_e( 'Virüs Taraması', 'yedekalma' ); ?>
    </h1>

    <p style="font-size: 13.5px; color: #475569; margin-bottom: 20px; line-height: 1.5;">
        <?php esc_html_e( 'Sitenizdeki PHP ve JS dosyalarını, htaccess dosyalarını şüpheli enjeksiyonlara, web shellere, arka kapılara (backdoor) ve zararlı kod desenlerine karşı tarayın.', 'yedekalma' ); ?>
    </p>

    <div class="ya-cards" style="grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 25px;">
        <!-- Tarayıcı Kontrol Kartı -->
        <div class="ya-card" style="display: flex; flex-direction: column; justify-content: space-between;">
            <div>
                <h2 style="margin-top: 0; margin-bottom: 15px; font-size: 16px; font-weight: 600; display: flex; align-items: center; gap: 8px; color: #1e293b;">
                    <span class="dashicons dashicons-performance" style="color: #2563eb;"></span>
                    <?php esc_html_e( 'Tarama Kontrolü', 'yedekalma' ); ?>
                </h2>
                
                <div style="display: flex; gap: 15px; margin-bottom: 20px; flex-wrap: wrap;">
                    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px 20px; min-width: 120px; flex: 1;">
                        <span style="display: block; font-size: 11px; font-weight: 600; color: #64748b; text-transform: uppercase;"><?php esc_html_e( 'Taranan Dosya', 'yedekalma' ); ?></span>
                        <strong id="ya-scanner-count" style="font-size: 22px; color: #0f172a; font-family: monospace;">0</strong>
                    </div>
                    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px 20px; min-width: 120px; flex: 1;">
                        <span style="display: block; font-size: 11px; font-weight: 600; color: #64748b; text-transform: uppercase;"><?php esc_html_e( 'Bulunan Tehdit', 'yedekalma' ); ?></span>
                        <strong id="ya-threat-count" style="font-size: 22px; color: #dc2626; font-family: monospace;">0</strong>
                    </div>
                </div>

                <div id="ya-scanner-progress-section" style="display: none; margin-bottom: 20px;">
                    <div style="display: flex; justify-content: space-between; font-size: 12px; font-weight: 600; color: #334155; margin-bottom: 6px;">
                        <span id="ya-scanner-status-text"><?php esc_html_e( 'Hazırlanıyor...', 'yedekalma' ); ?></span>
                        <span id="ya-scanner-pct">0%</span>
                    </div>
                    <div class="ya-progress-bar" style="height: 10px; background: #e2e8f0; border-radius: 5px; overflow: hidden; margin-bottom: 10px;">
                        <div id="ya-scanner-progress-fill" class="ya-progress-fill" style="width: 0%; height: 100%; background: linear-gradient(90deg, #2563eb, #4f46e5); transition: width 0.1s linear;"></div>
                    </div>
                </div>
            </div>

            <div style="display: flex; gap: 10px; align-items: center;">
                <button type="button" id="ya-start-scan-btn" class="button button-primary button-hero" style="background: #2563eb; border-color: #2563eb; color: #fff; display: inline-flex; align-items: center; gap: 6px; height: auto; padding: 10px 20px; font-weight: 600;">
                    <span class="dashicons dashicons-search" style="font-size: 20px; width: 20px; height: 20px; color: #fff; margin: 0; line-height: 1;"></span>
                    <span><?php esc_html_e( 'Taramayı Başlat', 'yedekalma' ); ?></span>
                </button>
                <button type="button" id="ya-stop-scan-btn" class="button button-hero" style="display: none; border-color: #dc2626; color: #dc2626; align-items: center; gap: 6px; height: auto; padding: 10px 20px; font-weight: 600;">
                    <span class="dashicons dashicons-dismiss" style="font-size: 20px; width: 20px; height: 20px; color: #dc2626; margin: 0; line-height: 1;"></span>
                    <span><?php esc_html_e( 'Taramayı Durdur', 'yedekalma' ); ?></span>
                </button>
            </div>
        </div>

        <!-- Terminal Konsol Kartı -->
        <div class="ya-card" style="padding: 15px; display: flex; flex-direction: column;">
            <h2 style="margin-top: 0; margin-bottom: 12px; font-size: 14px; font-weight: 600; display: flex; align-items: center; gap: 6px; color: #1e293b;">
                <span class="dashicons dashicons-editor-code" style="color: #64748b;"></span>
                <?php esc_html_e( 'Tarama Günlüğü', 'yedekalma' ); ?>
            </h2>
            <div id="ya-scanner-console" class="ya-scanner-console">
                <div style="color: #16a34a;"><?php esc_html_e( '[Sistem] Tarayıcı hazır. Başlat butonuna basarak taramayı başlatın.', 'yedekalma' ); ?></div>
            </div>
        </div>
    </div>

    <!-- Tehditler Listesi Tablosu -->
    <div class="ya-card" id="ya-threats-card" style="margin-top: 20px;">
        <h2 style="margin-top: 0; margin-bottom: 15px; font-size: 16px; font-weight: 600; display: flex; align-items: center; gap: 8px; color: #1e293b;">
            <span class="dashicons dashicons-warning" style="color: #dc2626;"></span>
            <?php esc_html_e( 'Tespit Edilen Tehditler', 'yedekalma' ); ?>
        </h2>

        <?php
        $saved_threats = get_option( 'yedekalma_scan_threats', [] );
        if ( ! is_array( $saved_threats ) ) {
            $saved_threats = [];
        }
        $has_saved = ! empty( $saved_threats );
        ?>

        <div id="ya-scanner-no-threats" class="ya-empty" style="padding: 30px; text-align: center; background: #f8fafc; border: 1px dashed #cbd5e1; border-radius: 8px; <?php echo $has_saved ? 'display: none;' : ''; ?>">
            <span class="dashicons dashicons-shield-alt" style="display: block; font-size: 40px; width: 40px; height: 40px; color: #16a34a; margin: 0 auto 8px;"></span>
            <p style="margin: 0; font-size: 13.5px; font-weight: 500; color: #334155;"><?php esc_html_e( 'Herhangi bir tehdit bulunmadı.', 'yedekalma' ); ?></p>
        </div>

        <!-- Filtre: yalnızca silinebilir (seçilebilir) tehditleri öncelikli göster -->
        <div id="ya-scanner-filter-bar" style="margin: 4px 0 12px; display: <?php echo $has_saved ? 'flex' : 'none'; ?>; align-items: center; gap: 8px; flex-wrap: wrap;">
            <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; color: #334155; cursor: pointer; user-select: none;">
                <input type="checkbox" id="ya-scanner-only-selectable" checked />
                <span><?php esc_html_e( 'Yalnızca silinebilir tehditleri göster', 'yedekalma' ); ?></span>
            </label>
            <span id="ya-scanner-hidden-count" style="font-size: 12px; color: #94a3b8;"></span>
        </div>

        <!-- Toplu İşlemler Bölümü -->
        <div class="ya-scanner-bulk-actions" style="margin: 10px 0 15px; display: none; align-items: center; gap: 10px;">
            <button type="button" id="ya-scanner-delete-selected-btn" class="button" style="background: #dc2626; border-color: #dc2626; color: #fff; display: inline-flex; align-items: center; gap: 4px; padding: 6px 12px; height: auto;">
                <span class="dashicons dashicons-trash" style="font-size: 17px; width: 17px; height: 17px; color: #fff; margin: 0; line-height: 1;"></span>
                <span><?php esc_html_e( 'Seçilen Tehditleri Sil', 'yedekalma' ); ?></span>
            </button>
            <span class="ya-scanner-bulk-selection-count" style="font-weight: 600; color: #475569; font-size: 13px;"></span>
        </div>

        <div class="ya-table-responsive" style="overflow-x: auto; -webkit-overflow-scrolling: touch; width: 100%;">
            <table class="widefat striped ya-table" id="ya-scanner-threats-table" style="display: <?php echo $has_saved ? 'table;' : 'none;'; ?>; width: 100%; min-width: 900px; table-layout: fixed;">
                <colgroup>
                    <col style="width: 38px;" />
                    <col style="width: 28%;" />
                    <col style="width: 20%;" />
                    <col style="width: 18%;" />
                    <col style="width: 75px;" />
                    <col style="width: 130px;" />
                    <col style="width: 110px;" />
                </colgroup>
                <thead>
                    <tr>
                        <th class="manage-column column-cb check-column" style="width: 38px; padding: 8px 10px;"><input type="checkbox" id="ya-scanner-select-all" /></th>
                        <th><?php esc_html_e( 'Dosya Yolu', 'yedekalma' ); ?></th>
                        <th><?php esc_html_e( 'Tehdit Tipi', 'yedekalma' ); ?></th>
                        <th><?php esc_html_e( 'Eşleşen Desen', 'yedekalma' ); ?></th>
                        <th><?php esc_html_e( 'Boyut', 'yedekalma' ); ?></th>
                        <th><?php esc_html_e( 'Düzenlenme Tarihi', 'yedekalma' ); ?></th>
                        <th style="padding-right: 10px;"><?php esc_html_e( 'İşlem', 'yedekalma' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ( $has_saved ) : ?>
                        <?php foreach ( $saved_threats as $t ) : ?>
                            <?php
                            $t_path = is_array( $t ) ? ( $t['file_path'] ?? '' ) : ( $t->file_path ?? '' );
                            $t_type = is_array( $t ) ? ( $t['threat_type'] ?? '' ) : ( $t->threat_type ?? '' );
                            $t_pattern = is_array( $t ) ? ( $t['pattern'] ?? '' ) : ( $t->pattern ?? '' );
                            $t_size = is_array( $t ) ? ( $t['file_size'] ?? '' ) : ( $t->file_size ?? '' );
                            $t_time = is_array( $t ) ? ( $t['modified_time'] ?? '' ) : ( $t->modified_time ?? '' );
                            if ( empty( $t_path ) ) continue;
                            // WordPress'in çalışması için kritik dosyalar korunur → silme engellenir.
                            $t_reason = ( $t_path === 'Database (wp_options)' ) ? '' : $this->ya_protection_reason( $t_path );
                            $t_protected = ( $t_reason !== '' );
                            // Ağırlık: 'suspicious' (yanlış-pozitif olabilir → incelenmeli) vs 'critical'.
                            $t_sev = is_array( $t ) ? ( $t['severity'] ?? '' ) : ( $t->severity ?? '' );
                            if ( $t_sev === '' && class_exists( 'Yedekalma_Rest_Bridge' ) ) {
                                $t_slug = is_array( $t ) ? ( $t['threat'] ?? '' ) : '';
                                $t_sev = $t_slug ? Yedekalma_Rest_Bridge::ya_threat_severity( $t_slug ) : 'critical';
                            }
                            $t_suspicious = ( $t_sev === 'suspicious' );
                            ?>
                            <tr data-filepath="<?php echo esc_attr( $t_path ); ?>"<?php echo $t_protected ? ' data-protected="1"' : ''; ?><?php echo $t_suspicious ? ' data-severity="suspicious"' : ''; ?>>
                                <th class="check-column" style="padding: 8px 10px;">
                                    <?php if ( ! $t_protected ) : ?>
                                        <input type="checkbox" class="ya-scanner-select-threat"<?php echo $t_suspicious ? ' data-suspicious="1"' : ''; ?> value="<?php echo esc_attr( $t_path ); ?>" />
                                    <?php else : ?>
                                        <span class="dashicons dashicons-lock" title="<?php echo esc_attr( $t_reason ); ?>" style="color: #94a3b8; font-size: 16px; width: 16px; height: 16px;"></span>
                                    <?php endif; ?>
                                </th>
                                <td><code style="font-family: monospace; font-size: 12px; color: #334155; word-break: break-all; white-space: normal; display: block;"><?php echo esc_html( $t_path ); ?></code></td>
                                <?php if ( $t_suspicious ) : ?>
                                <td><span class="ya-badge" title="<?php esc_attr_e( 'Bu imza meşru eklenti/tema kodunda da görülebilir. Silmeden önce inceleyin.', 'yedekalma' ); ?>" style="background: rgba(217, 119, 6, 0.12); color: #b45309; font-weight: 700; padding: 2px 6px; border-radius: 4px; font-size: 11px; cursor: help;">⚠ <?php esc_html_e( 'Şüpheli', 'yedekalma' ); ?>: <?php echo esc_html( $t_type ); ?></span></td>
                                <?php else : ?>
                                <td><span class="ya-badge ya-err" style="background: rgba(220, 38, 38, 0.1); color: #b91c1c; font-weight: 700; padding: 2px 6px; border-radius: 4px; font-size: 11px;"><?php echo esc_html( $t_type ); ?></span></td>
                                <?php endif; ?>
                                <td><code style="font-family: monospace; font-size: 11px; background: #fee2e2; color: #991b1b; padding: 2px 6px; border-radius: 4px; word-break: break-all; white-space: normal; display: block;"><?php echo esc_html( $t_pattern ); ?></code></td>
                                <td style="color: #64748b; font-size: 12px;"><?php echo esc_html( $t_size ); ?></td>
                                <td style="color: #64748b; font-size: 12px;"><?php echo esc_html( $t_time ); ?></td>
                                <td>
                                    <?php if ( $t_protected ) : ?>
                                        <span class="ya-badge" title="<?php echo esc_attr( $t_reason ); ?>" style="display: inline-flex; align-items: center; gap: 4px; background: #f1f5f9; color: #475569; font-weight: 600; padding: 4px 8px; border-radius: 4px; font-size: 11px; cursor: help;">
                                            <span class="dashicons dashicons-shield" style="font-size: 13px; width: 13px; height: 13px;"></span>
                                            <?php esc_html_e( 'Korumalı', 'yedekalma' ); ?>
                                        </span>
                                    <?php else : ?>
                                        <button type="button" class="button button-small ya-scanner-delete-btn" style="background: #dc2626; border-color: #dc2626; color: #fff;" data-filepath="<?php echo esc_attr( $t_path ); ?>"><?php esc_html_e( 'Sil', 'yedekalma' ); ?></button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php
    $ya_quarantine = get_option( 'yedekalma_quarantine', [] );
    if ( ! is_array( $ya_quarantine ) ) { $ya_quarantine = []; }
    ?>
    <div class="ya-card" id="ya-quarantine-card" style="margin-top: 20px; <?php echo empty( $ya_quarantine ) ? 'display: none;' : ''; ?>">
        <h2 style="display: flex; align-items: center; gap: 8px; font-size: 15px; color: #1e293b; margin: 0 0 6px;">
            <span class="dashicons dashicons-shield-alt" style="color: #2563eb;"></span>
            <?php esc_html_e( 'Karantina (Geri Alınabilir)', 'yedekalma' ); ?>
        </h2>
        <p style="margin: 0 0 15px; font-size: 12.5px; color: #64748b; line-height: 1.5;">
            <?php esc_html_e( 'Temizlenen dosyalar kalıcı olarak silinmez; buraya taşınır. Siteniz veya bir eklenti/tema bozulduysa dosyayı "Geri Yükle" ile eski konumuna döndürebilirsiniz. Sitenizin sorunsuz çalıştığından eminseniz "Kalıcı Sil" ile temizleyebilirsiniz.', 'yedekalma' ); ?>
        </p>
        <div style="display: flex; gap: 10px; margin-bottom: 12px; flex-wrap: wrap;">
            <button type="button" id="ya-quarantine-restore-all-btn" class="button" style="border-color: #16a34a; color: #16a34a; font-weight: 600; display: inline-flex; align-items: center; gap: 4px;">
                <span class="dashicons dashicons-undo" style="font-size: 15px; width: 15px; height: 15px;"></span>
                <?php esc_html_e( 'Tümünü Geri Yükle', 'yedekalma' ); ?>
            </button>
            <button type="button" id="ya-quarantine-purge-all-btn" class="button" style="border-color: #dc2626; color: #dc2626; font-weight: 600;">
                <?php esc_html_e( 'Tümünü Kalıcı Sil', 'yedekalma' ); ?>
            </button>
        </div>
        <table class="widefat striped ya-table" id="ya-quarantine-table" style="width: 100%;">
            <thead>
                <tr>
                    <th><?php esc_html_e( 'Orijinal Konum', 'yedekalma' ); ?></th>
                    <th style="width: 22%;"><?php esc_html_e( 'Tehdit', 'yedekalma' ); ?></th>
                    <th style="width: 18%;"><?php esc_html_e( 'Tarih', 'yedekalma' ); ?></th>
                    <th style="width: 200px;"><?php esc_html_e( 'İşlem', 'yedekalma' ); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ( $ya_quarantine as $q ) :
                    $q_id = is_array( $q ) ? ( $q['id'] ?? '' ) : '';
                    if ( $q_id === '' ) continue;
                    ?>
                    <tr data-qid="<?php echo esc_attr( $q_id ); ?>">
                        <td><code style="font-family: monospace; font-size: 12px; color: #334155; word-break: break-all;"><?php echo esc_html( $q['orig_rel'] ?? '' ); ?></code></td>
                        <td style="font-size: 12px; color: #64748b;"><?php echo esc_html( $q['threat_type'] ?? '—' ); ?></td>
                        <td style="font-size: 12px; color: #64748b;"><?php echo esc_html( $q['time'] ?? '' ); ?></td>
                        <td>
                            <button type="button" class="button button-small ya-quarantine-restore-btn" data-qid="<?php echo esc_attr( $q_id ); ?>" style="border-color: #16a34a; color: #16a34a;">
                                <span class="dashicons dashicons-undo" style="font-size: 14px; width: 14px; height: 14px;"></span>
                                <?php esc_html_e( 'Geri Yükle', 'yedekalma' ); ?>
                            </button>
                            <button type="button" class="button button-small ya-quarantine-purge-btn" data-qid="<?php echo esc_attr( $q_id ); ?>" style="border-color: #dc2626; color: #dc2626;">
                                <?php esc_html_e( 'Kalıcı Sil', 'yedekalma' ); ?>
                            </button>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Dosya Silme Onay Modalı -->
<div class="ya-modal-overlay" id="ya-scanner-delete-modal" style="display: none;">
    <div class="ya-modal" style="max-width: 500px;">
        <div class="ya-modal-header" style="border-bottom: 1px solid #f1f5f9; padding-bottom: 15px;">
            <h3 style="color: #dc2626; display: flex; align-items: center; gap: 8px; margin: 0; font-size: 16px;">
                <span class="dashicons dashicons-warning" style="font-size: 22px; width: 22px; height: 22px;"></span>
                <span class="ya-scanner-modal-title-text"><?php esc_html_e( 'Önemli Güvenlik Uyarısı', 'yedekalma' ); ?></span>
            </h3>
            <button type="button" class="ya-modal-close" id="ya-scanner-modal-close-x"><span class="dashicons dashicons-no-alt"></span></button>
        </div>
        <div class="ya-modal-body" style="padding: 20px 0;">
            <div style="background: #eff6ff; border-left: 4px solid #2563eb; padding: 12px 15px; border-radius: 4px; margin-bottom: 15px; font-size: 13px; color: #1e40af; line-height: 1.5;">
                <strong><?php esc_html_e( 'Bu dosya silinmez, KARANTİNAYA alınır (geri alınabilir).', 'yedekalma' ); ?></strong>
                <br>
                <?php esc_html_e( 'Site veya bir eklenti/tema bozulursa aşağıdaki "Karantina" bölümünden dosyayı tek tıkla eski yerine geri yükleyebilirsiniz. WordPress\'in çalışması için kritik dosyalar zaten korunur ve karantinaya alınmaz.', 'yedekalma' ); ?>
            </div>

            <p style="font-size: 13.5px; color: #334155; line-height: 1.5; margin: 0 0 15px 0;">
                <?php esc_html_e( 'Yine de güvenlik için işlemden önce tam bir yedek almanız önerilir.', 'yedekalma' ); ?>
            </p>

            <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 10px 12px;">
                <span style="display: block; font-size: 11px; font-weight: 600; color: #64748b; text-transform: uppercase; margin-bottom: 3px;"><?php esc_html_e( 'Silinecek Dosya:', 'yedekalma' ); ?></span>
                <code id="ya-scanner-delete-path" style="font-size: 11.5px; color: #0f172a; word-break: break-all; font-family: monospace;"></code>
            </div>
        </div>
        <div class="ya-modal-footer" style="border-top: 1px solid #f1f5f9; padding-top: 15px; display: flex; justify-content: space-between; align-items: center; gap: 10px;">
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=yedekalma-backups' ) ); ?>" target="_blank" class="button" style="border-color: #2563eb; color: #2563eb;">
                <span class="dashicons dashicons-backup"></span>
                <?php esc_html_e( 'Şimdi Yedek Al (Yeni Sekme)', 'yedekalma' ); ?>
            </a>
            <div style="display: flex; gap: 8px;">
                <button type="button" class="button ya-modal-cancel" id="ya-scanner-modal-cancel"><?php esc_html_e( 'İptal', 'yedekalma' ); ?></button>
                <button type="button" class="button ya-modal-confirm" id="ya-scanner-modal-confirm" style="background: #dc2626; border-color: #dc2626; color: #fff;">
                    <?php esc_html_e( 'Dosyayı Doğrudan Sil', 'yedekalma' ); ?>
                </button>
            </div>
        </div>
    </div>
</div>
