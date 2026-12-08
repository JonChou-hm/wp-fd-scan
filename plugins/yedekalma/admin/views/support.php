<?php
/**
 * Destek sayfası — wp-admin'den doğrudan destek talebi.
 *
 * TASARIM KARARI: Bu ekran yedekalma.com HESABI İSTEMEZ. Eklentinin yerel yedek, geri
 * yükleme ve virüs tarama özellikleri hesapsız çalıştığı için, sorun yaşayan kullanıcının
 * elinde çoğu zaman bir token yoktur. "Önce üye olun" demek, destek ekranını tam da ona
 * ihtiyacı olan kullanıcıya kapatmak olurdu. Talep kimliksiz public uca gider, yanıt
 * e-posta ile döner.
 *
 * @package Yedekalma
 */
if ( ! defined( 'ABSPATH' ) ) exit;

$ya_admin_obj = $this; // render_support() içinden include edildiği için $this = Yedekalma_Admin

$ya_site_url = site_url();
$ya_user     = wp_get_current_user();
$ya_form     = [ 'name' => '', 'email' => '', 'subject' => '', 'message' => '', 'category' => 'technical' ];
// Tanılama kutucuğunun durumu. Varsayılan işaretli, AMA gönderim hata alıp form yeniden
// çizilirse kullanıcının kaldırdığı işaret geri gelmemeli: gelirse kullanıcı ikinci
// denemede farkında olmadan ortam bilgisini göndermiş olurdu.
$ya_diag_checked = true;

// Ekrandaki önizleme kullanıcının dilinde gösterilir; SUNUCUYA GİDEN sürüm kanonik
// Türkçe kalır (bkz. ya_support_diagnostics_display() gerekçesi). Kullanıcı, anlamadığı
// bir listeyi onaylamak zorunda kalmaz; destek kutusu da tek sözlükle okunur.
$ya_diag = $ya_admin_obj->ya_support_diagnostics_display(
    $ya_admin_obj->ya_support_diagnostics()
);

// GÖNDERİM BURADA İŞLENMEZ. Form Yedekalma_Admin::handle_support_submit() tarafından
// çıktıdan ÖNCE işlenir ve sonuç bu geçici kayıtla taşınıp buraya yönlendirilir
// (POST-Redirect-GET). Böylece: (1) gönderdikten sonra ekranda form değil "alındı"
// ekranı durur, (2) F5 talebi TEKRAR göndermez.
$ya_flash = get_transient( Yedekalma_Admin::SUPPORT_FLASH . get_current_user_id() );
if ( is_array( $ya_flash ) ) {
    delete_transient( Yedekalma_Admin::SUPPORT_FLASH . get_current_user_id() );
} else {
    $ya_flash = null;
}
$ya_ok  = ( $ya_flash && ! empty( $ya_flash['ok'] ) );
$ya_err = ( $ya_flash && empty( $ya_flash['ok'] ) ) ? (string) $ya_flash['message'] : '';

// Hata sonrası: yazılanlar geri yüklenir (uzun mesajı yeniden yazdırmak kullanıcıyı kaçırır).
if ( $ya_err !== '' && ! empty( $ya_flash['form'] ) && is_array( $ya_flash['form'] ) ) {
    $ya_form = array_merge( $ya_form, $ya_flash['form'] );
    $ya_diag_checked = ! empty( $ya_flash['diag_checked'] );
}

// Formu ilk açılışta WordPress kullanıcısından doldur — kullanıcı yine değiştirebilir.
if ( '' === $ya_form['name'] && $ya_user instanceof WP_User ) {
    $ya_form['name'] = $ya_user->display_name;
}
if ( '' === $ya_form['email'] && $ya_user instanceof WP_User ) {
    $ya_form['email'] = $ya_user->user_email;
}

$ya_input_css = 'width:100%; max-width:560px; height:44px; padding:0 14px; border-radius:8px; border:1px solid #cbd5e1; background:#fff; font-size:14px; color:#334155; outline:none; box-shadow:0 1px 2px rgba(0,0,0,0.05);';
$ya_label_css = 'display:block; font-size:14px; font-weight:600; color:#334155; margin-bottom:6px;';
?>
<div class="wrap yedekalma-wrap">
    <p style="margin: 0 0 15px;">
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=yedekalma' ) ); ?>" style="text-decoration: none; color: #3b82f6; font-size: 13px; font-weight: 500; display: inline-flex; align-items: center; gap: 4px;">
            <span class="dashicons dashicons-arrow-left-alt" style="font-size: 16px; width: 16px; height: 16px; display: inline-block;"></span>
            <?php esc_html_e( 'Panele dön', 'yedekalma' ); ?>
        </a>
    </p>

    <?php if ( $ya_ok ) : ?>
        <?php
        // "ALINDI" EKRANI — form BİLEREK çizilmez. Gönderdikten sonra ekranda yine boş bir
        // form durursa kullanıcı talebin gidip gitmediğini anlayamıyor ve çoğu zaman ikinci
        // kez gönderiyor. Buradan forma dönmek AÇIK bir tıklama gerektirir.
        $ya_ticket = isset( $ya_flash['ticket_id'] ) ? (int) $ya_flash['ticket_id'] : 0;
        $ya_to     = isset( $ya_flash['email'] ) ? (string) $ya_flash['email'] : '';
        ?>
        <div style="background:#fff; border-radius:16px; box-shadow:0 4px 20px rgba(0,0,0,0.05); border:1px solid #bbf7d0; padding:38px 30px; margin-bottom:24px; max-width:840px; text-align:center;">
            <div style="width:64px; height:64px; margin:0 auto 18px; border-radius:50%; background:#dcfce7; display:flex; align-items:center; justify-content:center;">
                <span class="dashicons dashicons-yes" style="font-size:40px; width:40px; height:40px; color:#16a34a;"></span>
            </div>
            <h1 style="font-size:23px; font-weight:700; color:#14532d; margin:0 0 10px;">
                <?php esc_html_e( 'Destek talebiniz gönderildi', 'yedekalma' ); ?>
            </h1>
            <p style="margin:0 auto 6px; font-size:15px; color:#475569; line-height:1.65; max-width:560px;">
                <?php
                if ( '' !== $ya_to ) {
                    /* translators: %s: kullanıcının yanıt için girdiği e-posta adresi */
                    echo esc_html( sprintf( __( 'Yanıtı %s adresine göndereceğiz.', 'yedekalma' ), $ya_to ) );
                } else {
                    esc_html_e( 'Yanıtı belirttiğiniz e-posta adresine göndereceğiz.', 'yedekalma' );
                }
                ?>
            </p>
            <?php if ( $ya_ticket > 0 ) : ?>
                <p style="margin:0 0 20px; font-size:14px; color:#64748b;">
                    <?php esc_html_e( 'Talep numaranız:', 'yedekalma' ); ?>
                    <strong style="color:#0f172a; font-family:monospace;">#<?php echo (int) $ya_ticket; ?></strong>
                </p>
            <?php else : ?>
                <div style="height:14px;"></div>
            <?php endif; ?>

            <div style="text-align:<?php echo is_rtl() ? 'right' : 'left'; ?>; max-width:560px; margin:0 auto 24px; background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:16px 18px;">
                <p style="margin:0 0 8px; font-size:13px; font-weight:600; color:#334155;">
                    <?php esc_html_e( 'Bundan sonra ne olacak?', 'yedekalma' ); ?>
                </p>
                <ul style="margin:0; padding-<?php echo is_rtl() ? 'right' : 'left'; ?>:18px; font-size:13px; color:#475569; line-height:1.9; list-style:disc;">
                    <li><?php esc_html_e( 'Talebi aldığımıza dair bir onay e-postası gönderdik — gelmezse spam klasörüne bakın.', 'yedekalma' ); ?></li>
                    <li><?php esc_html_e( 'Yanıtımız aynı e-posta adresine gelir; doğrudan yanıtlayarak talebinize ekleme yapabilirsiniz.', 'yedekalma' ); ?></li>
                    <li><?php esc_html_e( 'Bu sayfayı kapatabilirsiniz; talebiniz bize ulaştı, tekrar göndermeniz gerekmez.', 'yedekalma' ); ?></li>
                </ul>
            </div>

            <div style="display:flex; gap:10px; justify-content:center; flex-wrap:wrap;">
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=yedekalma' ) ); ?>" class="button button-primary button-large"
                   style="background:#2563eb; border-color:#2563eb; height:44px; padding:0 22px; font-weight:600; border-radius:8px;">
                    <?php esc_html_e( 'Panele dön', 'yedekalma' ); ?>
                </a>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=yedekalma-support' ) ); ?>" class="button button-large"
                   style="height:44px; padding:0 22px; border-radius:8px;">
                    <?php esc_html_e( 'Yeni talep gönder', 'yedekalma' ); ?>
                </a>
            </div>
        </div>
    <?php else : ?>
    <?php if ( '' !== $ya_err ) : ?>
        <div class="notice notice-error" style="border-radius:10px; padding:14px 16px;">
            <p style="margin:0 0 6px; font-size:14px;">
                <strong><?php esc_html_e( 'Talep gönderilemedi.', 'yedekalma' ); ?></strong>
                <?php echo esc_html( $ya_err ); ?>
            </p>
            <p style="margin:0; font-size:13px; color:#7f1d1d;">
                <?php esc_html_e( 'Sunucunuz dışarıya bağlantı kuramıyor olabilir. Bu durumda mesajınızı doğrudan e-posta ile gönderebilirsiniz:', 'yedekalma' ); ?>
                <a href="mailto:destek@yedekalma.com"><strong>destek@yedekalma.com</strong></a>
            </p>
        </div>
    <?php endif; ?>

    <div style="background:#fff; border-radius:16px; box-shadow:0 4px 20px rgba(0,0,0,0.05); border:1px solid #e2e8f0; padding:30px; margin-bottom:24px;">
        <div style="display:flex; align-items:center; gap:12px; margin-bottom:8px;">
            <div style="background:#eff6ff; padding:10px; border-radius:12px; display:flex; align-items:center; justify-content:center; border:1px solid #bfdbfe;">
                <span class="dashicons dashicons-sos" style="font-size:28px; width:28px; height:28px; color:#2563eb;"></span>
            </div>
            <div>
                <h1 style="font-size:24px; font-weight:700; color:#1e293b; margin:0; line-height:1.2;"><?php esc_html_e( 'Destek', 'yedekalma' ); ?></h1>
                <p style="margin:4px 0 0; color:#64748b; font-size:14px;">
                    <?php esc_html_e( 'Sorununuzu buradan yazın — Yedekalma hesabınız olması gerekmez.', 'yedekalma' ); ?>
                </p>
            </div>
        </div>

        <p style="margin:16px 0 24px; padding:12px 14px; background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; font-size:13px; color:#475569; line-height:1.6;">
            <?php esc_html_e( 'Talebiniz yedekalma.com destek ekibine iletilir ve yanıt yazdığınız e-posta adresine gönderilir. Üyeliğiniz yoksa da yanıt alırsınız; hesap açmanız istenmez.', 'yedekalma' ); ?>
        </p>

        <form method="post" action="">
            <?php wp_nonce_field( 'yedekalma_support_nonce' ); ?>

            <!-- Honeypot: gerçek kullanıcı görmez, bot doldurur. Sunucu dolu gelirse kaydetmez.
                 ALAN ADI ÖNEMLİ: eski hâli name="website" ve yanında "Web sitesi" etiketi vardı.
                 Tarayıcı ve parola yöneticisi otomatik doldurması tam da bu ad/etiket ikilisini
                 hedef alır (alan ekran dışında olsa da doldurulur, autocomplete="off" Chrome'da
                 çoğu zaman yok sayılır). Dolduğunda sunucu kaydı ATMIYOR ama ekran "alındı"
                 diyordu — yani gerçek kullanıcının destek talebi sessizce kayboluyordu.
                 Anlamsız ad + etiketsiz alan, otomatik doldurmanın tanımadığı hâldir. -->
            <div style="position:absolute; left:-9999px;" aria-hidden="true">
                <input type="text" name="ya_hp" id="ya_hp" value="" tabindex="-1" autocomplete="off" />
            </div>

            <div style="margin-bottom:20px;">
                <label for="ya_site_url" style="<?php echo esc_attr( $ya_label_css ); ?>"><?php esc_html_e( 'Site adresiniz', 'yedekalma' ); ?></label>
                <input type="text" id="ya_site_url" value="<?php echo esc_attr( $ya_site_url ); ?>" readonly
                       style="<?php echo esc_attr( $ya_input_css ); ?> background:#f1f5f9; color:#475569;" />
                <p style="margin:6px 0 0; font-size:12px; color:#94a3b8;">
                    <?php esc_html_e( 'Otomatik dolduruldu — talebinize bu adres eklenir, değiştirilemez.', 'yedekalma' ); ?>
                </p>
            </div>

            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(260px, 1fr)); gap:20px; margin-bottom:20px; max-width:1140px;">
                <div>
                    <label for="ya_name" style="<?php echo esc_attr( $ya_label_css ); ?>"><?php esc_html_e( 'Adınız', 'yedekalma' ); ?></label>
                    <input type="text" name="ya_name" id="ya_name" value="<?php echo esc_attr( $ya_form['name'] ); ?>"
                           style="<?php echo esc_attr( $ya_input_css ); ?>" />
                </div>
                <div>
                    <label for="ya_email" style="<?php echo esc_attr( $ya_label_css ); ?>">
                        <?php esc_html_e( 'Yanıt e-posta adresiniz', 'yedekalma' ); ?> <span style="color:#dc2626;">*</span>
                    </label>
                    <input type="email" name="ya_email" id="ya_email" required value="<?php echo esc_attr( $ya_form['email'] ); ?>"
                           style="<?php echo esc_attr( $ya_input_css ); ?>" />
                    <p style="margin:6px 0 0; font-size:12px; color:#94a3b8;">
                        <?php esc_html_e( 'Yanıt yalnızca bu adrese gider. Erişebildiğiniz bir adres yazın.', 'yedekalma' ); ?>
                    </p>
                </div>
            </div>

            <div style="margin-bottom:20px;">
                <label for="ya_category" style="<?php echo esc_attr( $ya_label_css ); ?>"><?php esc_html_e( 'Konu başlığı', 'yedekalma' ); ?></label>
                <select name="ya_category" id="ya_category" style="<?php echo esc_attr( $ya_input_css ); ?> max-width:340px;">
                    <option value="technical" <?php selected( $ya_form['category'], 'technical' ); ?>><?php esc_html_e( 'Teknik sorun / hata', 'yedekalma' ); ?></option>
                    <option value="backup"    <?php selected( $ya_form['category'], 'backup' ); ?>><?php esc_html_e( 'Yedekleme veya geri yükleme', 'yedekalma' ); ?></option>
                    <option value="billing"   <?php selected( $ya_form['category'], 'billing' ); ?>><?php esc_html_e( 'Üyelik / ödeme', 'yedekalma' ); ?></option>
                    <option value="general"   <?php selected( $ya_form['category'], 'general' ); ?>><?php esc_html_e( 'Genel soru', 'yedekalma' ); ?></option>
                    <option value="other"     <?php selected( $ya_form['category'], 'other' ); ?>><?php esc_html_e( 'Diğer', 'yedekalma' ); ?></option>
                </select>
            </div>

            <div style="margin-bottom:20px;">
                <label for="ya_subject" style="<?php echo esc_attr( $ya_label_css ); ?>">
                    <?php esc_html_e( 'Konu', 'yedekalma' ); ?> <span style="color:#dc2626;">*</span>
                </label>
                <input type="text" name="ya_subject" id="ya_subject" required maxlength="190"
                       value="<?php echo esc_attr( $ya_form['subject'] ); ?>"
                       placeholder="<?php esc_attr_e( 'Örn: Yedek %75\'te duruyor', 'yedekalma' ); ?>"
                       style="<?php echo esc_attr( $ya_input_css ); ?>" />
            </div>

            <div style="margin-bottom:20px;">
                <label for="ya_message" style="<?php echo esc_attr( $ya_label_css ); ?>">
                    <?php esc_html_e( 'Mesajınız', 'yedekalma' ); ?> <span style="color:#dc2626;">*</span>
                </label>
                <textarea name="ya_message" id="ya_message" required rows="8" maxlength="20000"
                          placeholder="<?php esc_attr_e( 'Ne yapmaya çalıştınız, ne oldu, ekranda hangi mesaj çıktı?', 'yedekalma' ); ?>"
                          style="width:100%; max-width:840px; padding:12px 14px; border-radius:8px; border:1px solid #cbd5e1; background:#fff; font-size:14px; color:#334155; outline:none; line-height:1.6;"><?php echo esc_textarea( $ya_form['message'] ); ?></textarea>
            </div>

            <div style="margin-bottom:24px; max-width:840px;">
                <label style="display:flex; align-items:flex-start; gap:10px; cursor:pointer; padding:14px 16px; border:1px solid #e2e8f0; border-radius:8px; background:#fff;">
                    <input type="checkbox" name="ya_send_diag" value="1" <?php checked( $ya_diag_checked ); ?> style="margin-top:3px;" />
                    <span style="font-size:13px; color:#475569; line-height:1.5;">
                        <strong style="color:#334155;"><?php esc_html_e( 'Teknik bilgileri de gönder (önerilir).', 'yedekalma' ); ?></strong><br>
                        <?php esc_html_e( 'PHP/WordPress sürümü, sunucu limitleri ve yedek klasörü durumu gibi bilgiler olmadan sorunun sebebi çoğu zaman bulunamaz. Aşağıda tam listeyi görebilirsiniz — site içeriğiniz, veritabanı verileriniz veya parolalarınız GÖNDERİLMEZ.', 'yedekalma' ); ?>
                    </span>
                </label>

                <details style="margin-top:10px;">
                    <summary style="cursor:pointer; font-size:13px; color:#2563eb; font-weight:600;">
                        <?php esc_html_e( 'Gönderilecek teknik bilgilerin tamamını göster', 'yedekalma' ); ?>
                    </summary>
                    <div style="margin-top:10px; border:1px solid #e2e8f0; border-radius:8px; overflow:hidden;">
                        <table style="width:100%; border-collapse:collapse; font-size:12.5px;">
                            <tbody>
                            <?php foreach ( $ya_diag as $ya_k => $ya_v ) : ?>
                                <tr style="border-bottom:1px solid #f1f5f9;">
                                    <td style="padding:7px 12px; color:#64748b; width:200px;"><?php echo esc_html( $ya_k ); ?></td>
                                    <td style="padding:7px 12px; color:#334155; font-family:monospace;"><?php echo esc_html( $ya_v ); ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </details>
            </div>

            <div style="display:flex; align-items:center; gap:14px; flex-wrap:wrap;">
                <input type="submit" name="yedekalma_support_send" class="button button-primary button-large"
                       value="<?php esc_attr_e( 'Destek Talebi Gönder', 'yedekalma' ); ?>"
                       style="background:#2563eb; border-color:#2563eb; height:46px; padding:0 24px; font-weight:600; border-radius:8px; box-shadow:0 2px 4px rgba(37,99,235,0.2);" />
                <span style="font-size:12px; color:#94a3b8;">
                    <?php esc_html_e( 'Gönderdiğinizde bilgiler yedekalma.com sunucusuna iletilir.', 'yedekalma' ); ?>
                    <a href="https://yedekalma.com/legal#privacy" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Gizlilik politikası', 'yedekalma' ); ?></a>
                </span>
            </div>
        </form>
    </div>
    <?php endif; // $ya_ok — "alındı" ekranı formun YERİNE geçer ?>

    <?php // "Başka kanallar" HER İKİ durumda da görünür: talep gönderildikten sonra da
          // kullanıcının bize ulaşabileceği alternatifleri bilmesi gerekir. ?>
    <div style="background:#f8fafc; border-radius:12px; border:1px solid #e2e8f0; padding:20px; max-width:1140px;">
        <h2 style="font-size:15px; font-weight:600; color:#334155; margin:0 0 10px;"><?php esc_html_e( 'Başka kanallar', 'yedekalma' ); ?></h2>
        <p style="margin:0; font-size:13px; color:#475569; line-height:1.7;">
            <?php esc_html_e( 'E-posta:', 'yedekalma' ); ?> <a href="mailto:destek@yedekalma.com">destek@yedekalma.com</a><br>
            <?php esc_html_e( 'Yardım merkezi:', 'yedekalma' ); ?> <a href="https://yedekalma.com/destek" target="_blank" rel="noopener noreferrer">yedekalma.com/destek</a><br>
            <?php esc_html_e( 'WordPress.org destek forumu:', 'yedekalma' ); ?>
            <a href="https://wordpress.org/support/plugin/yedekalma/" target="_blank" rel="noopener noreferrer">wordpress.org/support/plugin/yedekalma</a>
        </p>
    </div>
</div>
