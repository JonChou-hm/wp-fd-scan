<?php
/**
 * Ayarlar sayfası — Dil Seçeneği vb.
 *
 * @package Yedekalma
 */
if ( ! defined( 'ABSPATH' ) ) exit;

// Save settings if posted
if ( isset( $_POST['yedekalma_settings_save'] ) ) {
    check_admin_referer( 'yedekalma_settings_nonce' );
    
    $selected_lang = isset( $_POST['yedekalma_language'] ) ? sanitize_text_field( wp_unslash( $_POST['yedekalma_language'] ) ) : '';
    if ( in_array( $selected_lang, [ '', 'en_US', 'tr_TR', 'ar', 'de_DE', 'ru_RU' ], true ) ) {
        update_option( 'yedekalma_language', $selected_lang );
    }

    // Eklenti silinince yerel yedek dosyalarını da sil (opt-in — veri kaybını önlemek için varsayılan KAPALI).
    $opt = get_option( YEDEKALMA_OPTION_KEY, [] );
    if ( ! is_array( $opt ) ) { $opt = []; }
    $opt['delete_backups_on_uninstall'] = ! empty( $_POST['yedekalma_delete_backups_on_uninstall'] ) ? 1 : 0;
    update_option( YEDEKALMA_OPTION_KEY, $opt, false );

    // Otomatik güncelleme — çekirdeğin 'auto_update_plugins' kaydına yazılır (Eklentiler
    // ekranındaki bağlantıyla aynı yer). Yalnız yetkiliyse: update_plugins kapasitesi
    // olmayan bir rol bu formu açsa bile filo genelinde etkili bir ayarı değiştiremez.
    // is_supported() koşulu ŞART: destek yoksa kutu HİÇ çizilmez, o hâlde kaydetmek
    // "işaretlenmemiş" sayılıp başka yerde açılmış tercihi sessizce KAPATIRDI.
    if ( class_exists( 'Yedekalma_Auto_Update' ) && current_user_can( 'update_plugins' )
         && Yedekalma_Auto_Update::is_supported() ) {
        Yedekalma_Auto_Update::set_enabled( ! empty( $_POST['yedekalma_auto_update'] ) );
    }

    echo '<div class="notice notice-success is-dismissible"><p><strong>' . esc_html__( 'Ayarlar kaydedildi.', 'yedekalma' ) . '</strong></p></div>';
    
    // Force refresh the textdomain
    unload_textdomain( 'yedekalma' );
    load_plugin_textdomain( 'yedekalma', false, dirname( plugin_basename( YEDEKALMA_PLUGIN_FILE ) ) . '/languages' );
}

$current_lang = get_option( 'yedekalma_language', '' );
$ya_opt = get_option( YEDEKALMA_OPTION_KEY, [] );
$ya_delete_backups = ! empty( $ya_opt['delete_backups_on_uninstall'] );
$ya_au_on   = class_exists( 'Yedekalma_Auto_Update' ) && Yedekalma_Auto_Update::is_enabled();
$ya_au_can  = class_exists( 'Yedekalma_Auto_Update' ) && Yedekalma_Auto_Update::is_supported() && current_user_can( 'update_plugins' );
$ya_au_pend = class_exists( 'Yedekalma_Auto_Update' ) ? Yedekalma_Auto_Update::pending_version() : '';
?>
<div class="wrap yedekalma-wrap">
    <p style="margin: 0 0 15px;">
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=yedekalma' ) ); ?>" style="text-decoration: none; color: #3b82f6; font-size: 13px; font-weight: 500; display: inline-flex; align-items: center; gap: 4px;">
            <span class="dashicons dashicons-arrow-left-alt" style="font-size: 16px; width: 16px; height: 16px; display: inline-block;"></span>
            <?php esc_html_e( 'Panele dön', 'yedekalma' ); ?>
        </a>
    </p>

    <div style="background: #ffffff; border-radius: 16px; box-shadow: 0 4px 20px rgba(0, 0, 0, 0.05); border: 1px solid #e2e8f0; padding: 30px; margin-bottom: 30px;">
        <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 25px;">
            <div style="background: #eff6ff; padding: 10px; border-radius: 12px; display: flex; align-items: center; justify-content: center; border: 1px solid #bfdbfe;">
                <img src="<?php echo esc_url( plugins_url( 'admin/images/logo.svg', YEDEKALMA_PLUGIN_FILE ) ); ?>" alt="Yedekalma" style="width: 40px; height: 40px;" />
            </div>
            <div>
                <h1 style="font-size: 24px; font-weight: 700; color: #1e293b; margin: 0; line-height: 1.2;"><?php esc_html_e( 'Eklenti Ayarları', 'yedekalma' ); ?></h1>
                <p style="margin: 4px 0 0; color: #64748b; font-size: 14px;"><?php esc_html_e( 'Yedekalma eklentisi dil ve görünüm tercihleri.', 'yedekalma' ); ?></p>
            </div>
        </div>

        <form method="post" action="">
            <?php wp_nonce_field( 'yedekalma_settings_nonce' ); ?>
            
            <div style="margin-bottom: 30px;">
                <label for="yedekalma_language" style="display: block; font-size: 16px; font-weight: 600; color: #334155; margin-bottom: 8px;">
                    <?php esc_html_e( 'Görünüm Dili (Language)', 'yedekalma' ); ?>
                </label>
                <p style="margin: 0 0 15px; color: #64748b; font-size: 13px;">
                    <?php esc_html_e( 'Yedekalma panelinin ve arayüzünün dilini seçin.', 'yedekalma' ); ?>
                </p>
                <div style="position: relative; max-width: 400px;">
                    <select name="yedekalma_language" id="yedekalma_language" style="width: 100%; height: 46px; padding: 0 15px; border-radius: 8px; border: 1px solid #cbd5e1; background-color: #fff; font-size: 14px; color: #334155; outline: none; transition: border-color 0.2s; box-shadow: 0 1px 2px rgba(0,0,0,0.05);">
                        <option value="" <?php selected( $current_lang, '' ); ?>><?php esc_html_e( 'Varsayılan (WordPress Dili)', 'yedekalma' ); ?></option>
                        <option value="tr_TR" <?php selected( $current_lang, 'tr_TR' ); ?>>Türkçe (Turkish)</option>
                        <option value="en_US" <?php selected( $current_lang, 'en_US' ); ?>>English (English)</option>
                        <option value="de_DE" <?php selected( $current_lang, 'de_DE' ); ?>>Deutsch (German)</option>
                        <option value="ru_RU" <?php selected( $current_lang, 'ru_RU' ); ?>>Русский (Russian)</option>
                        <option value="ar" <?php selected( $current_lang, 'ar' ); ?>>العربية (Arabic)</option>
                    </select>
                </div>
            </div>

            <hr style="border: 0; border-top: 1px solid #e2e8f0; margin: 30px 0;" />

            <div style="margin-bottom: 30px;">
                <label style="display: block; font-size: 16px; font-weight: 600; color: #334155; margin-bottom: 8px;">
                    <?php esc_html_e( 'Otomatik Güncelleme', 'yedekalma' ); ?>
                </label>
                <p style="margin: 0 0 15px; color: #64748b; font-size: 13px;">
                    <?php esc_html_e( 'Yedekleme eklentisinin güncel kalması önemlidir: hata düzeltmeleri ve yeni yedekleme yetenekleri siteye ancak güncellemeyle gelir. Açık olduğunda WordPress yeni sürümü kendisi kurar.', 'yedekalma' ); ?>
                </p>
                <?php if ( $ya_au_can ) : ?>
                <label style="display: flex; align-items: flex-start; gap: 10px; cursor: pointer; padding: 14px 16px; border: 1px solid <?php echo $ya_au_on ? '#bbf7d0' : '#e2e8f0'; ?>; border-radius: 8px; background: <?php echo $ya_au_on ? '#f0fdf4' : '#fff'; ?>;">
                    <input type="checkbox" name="yedekalma_auto_update" value="1" <?php checked( $ya_au_on ); ?> style="margin-top: 3px;" />
                    <span style="font-size: 13px; color: #475569; line-height: 1.5;">
                        <strong style="color: #334155;"><?php esc_html_e( 'Yedekalma eklentisi kendini otomatik güncellesin.', 'yedekalma' ); ?></strong><br>
                        <?php esc_html_e( 'Bu, WordPress\'in Eklentiler ekranındaki "Otomatik güncellemeler" tercihinin ta kendisidir — iki yerden de değiştirebilirsiniz.', 'yedekalma' ); ?>
                    </span>
                </label>
                <?php else : ?>
                <p style="margin: 0; padding: 12px 14px; border: 1px solid #fde68a; background: #fffbeb; border-radius: 8px; font-size: 13px; color: #92400e;">
                    <?php esc_html_e( 'Bu sitede eklenti otomatik güncellemesi kullanılamıyor (WordPress sürümü 5.5 altında, otomatik güncelleyici kapatılmış ya da dosya değişikliği yasaklanmış olabilir). Güncellemeleri elle yapmanız gerekir.', 'yedekalma' ); ?>
                </p>
                <?php endif; ?>
                <?php if ( $ya_au_pend !== '' ) : ?>
                <p style="margin: 12px 0 0; font-size: 13px;">
                    <?php
                    echo esc_html( sprintf(
                        /* translators: %s: new version */
                        __( 'Şu anda bekleyen bir güncelleme var: v%s.', 'yedekalma' ),
                        $ya_au_pend
                    ) );
                    ?>
                    <a href="<?php echo esc_url( Yedekalma_Auto_Update::upgrade_url() ); ?>" style="font-weight: 600; color: #2563eb; text-decoration: none;">
                        <?php esc_html_e( 'Şimdi güncelle →', 'yedekalma' ); ?>
                    </a>
                </p>
                <?php endif; ?>
            </div>

            <hr style="border: 0; border-top: 1px solid #e2e8f0; margin: 30px 0;" />

            <div style="margin-bottom: 30px;">
                <label style="display: block; font-size: 16px; font-weight: 600; color: #334155; margin-bottom: 8px;">
                    <?php esc_html_e( 'Eklenti Silinirken Veri Temizliği', 'yedekalma' ); ?>
                </label>
                <label style="display: flex; align-items: flex-start; gap: 10px; cursor: pointer; padding: 14px 16px; border: 1px solid #e2e8f0; border-radius: 8px; background: #fff;">
                    <input type="checkbox" name="yedekalma_delete_backups_on_uninstall" value="1" <?php checked( $ya_delete_backups ); ?> style="margin-top: 3px;" />
                    <span style="font-size: 13px; color: #475569; line-height: 1.5;">
                        <strong style="color: #334155;"><?php esc_html_e( 'Eklenti tamamen silindiğinde yerel yedek dosyalarını da sil.', 'yedekalma' ); ?></strong><br>
                        <?php esc_html_e( 'Varsayılan olarak KAPALIDIR; yedekleriniz eklentiyi silseniz bile korunur. İşaretlerseniz, eklenti silindiğinde /uploads/yedekalma-backups/ klasöründeki tüm yerel yedekler de kalıcı olarak silinir. Bu işlem geri alınamaz.', 'yedekalma' ); ?>
                    </span>
                </label>
            </div>

            <hr style="border: 0; border-top: 1px solid #e2e8f0; margin: 30px 0;" />

            <div style="display: flex; gap: 10px;">
                <input type="submit" name="yedekalma_settings_save" class="button button-primary button-large" value="<?php esc_attr_e( 'Ayarları Kaydet', 'yedekalma' ); ?>" style="background: #2563eb; border-color: #2563eb; height: 46px; padding: 0 24px; font-weight: 600; border-radius: 8px; box-shadow: 0 2px 4px rgba(37,99,235,0.2);" />
            </div>
        </form>
    </div>

    <div style="background: #f8fafc; border-radius: 12px; border: 1px solid #e2e8f0; padding: 20px;">
        <h2 style="font-size: 16px; font-weight: 600; color: #334155; margin: 0 0 12px;"><?php esc_html_e( 'Sistem Bilgileri', 'yedekalma' ); ?></h2>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; font-size: 13px; color: #475569;">
            <div>
                <strong><?php esc_html_e( 'Eklenti Sürümü:', 'yedekalma' ); ?></strong> <code><?php echo esc_html( YEDEKALMA_VERSION ); ?></code>
            </div>
            <div>
                <strong><?php esc_html_e( 'PHP Sürümü:', 'yedekalma' ); ?></strong> <code><?php echo esc_html( phpversion() ); ?></code>
            </div>
            <div>
                <strong><?php esc_html_e( 'WordPress:', 'yedekalma' ); ?></strong> <code><?php echo esc_html( get_bloginfo( 'version' ) ); ?></code>
            </div>
            <div>
                <strong><?php esc_html_e( 'Mevcut Dil:', 'yedekalma' ); ?></strong> <code><?php echo esc_html( get_locale() ); ?></code>
            </div>
        </div>
    </div>
</div>
