<?php
/**
 * Paylaşılan İKİNCİL bileşen: "Yedekleme bildirimleri için e-posta" — ince/opsiyonel bar.
 * Öncelik HER ZAMAN yedek alma/geri yükledir; bu bar yalnızca ikincil bir teşvik olarak
 * sayfanın ALTINDA gösterilir. Üyeliksiz kullanıcıdan izinli e-posta toplar (double opt-in).
 *
 * Birden çok view include etse bile yalnızca BİR KEZ render edilir.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( defined( 'YEDEKALMA_NOTIFY_CARD_RENDERED' ) ) { return; }
define( 'YEDEKALMA_NOTIFY_CARD_RENDERED', 1 );

$ya_opt          = get_option( YEDEKALMA_OPTION_KEY, [] );
$ya_notify_email = ! empty( $ya_opt['notify_email'] ) ? $ya_opt['notify_email'] : get_option( 'admin_email' );
$ya_register_url = 'https://yedekalma.com/login?view=register&email=' . rawurlencode( (string) $ya_notify_email );
?>
<div class="ya-notify-bar" style="max-width:980px;margin:10px auto 0;padding:11px 16px;background:#f8fafc;border:1px solid #e8eef5;border-radius:10px;display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
    <span style="font-size:13px;color:#475569;display:flex;align-items:center;gap:6px;flex:1;min-width:210px;">
        <span class="dashicons dashicons-email-alt" style="color:#94a3b8;font-size:17px;width:17px;height:17px;"></span>
        <span><strong style="font-weight:600;color:#334155;"><?php esc_html_e( 'Yedek bildirimleri', 'yedekalma' ); ?></strong>
        <?php esc_html_e( 'için e-posta', 'yedekalma' ); ?> <span style="color:#94a3b8;">(<?php esc_html_e( 'opsiyonel', 'yedekalma' ); ?>)</span></span>
    </span>
    <input type="email" id="ya-notify-email" value="<?php echo esc_attr( $ya_notify_email ); ?>"
           placeholder="ornek@site.com" style="flex:1;min-width:170px;max-width:280px;padding:7px 10px;border:1px solid #cbd5e1;border-radius:8px;font-size:13px;">
    <label style="font-size:11px;color:#94a3b8;display:flex;align-items:center;gap:4px;white-space:nowrap;">
        <input type="checkbox" id="ya-notify-marketing" <?php checked( ! empty( $ya_opt['marketing_consent'] ) ); ?>> <?php esc_html_e( 'ipuçları', 'yedekalma' ); ?>
    </label>
    <button type="button" id="ya-notify-save" class="button" style="font-size:12px;"><?php esc_html_e( 'Kaydet', 'yedekalma' ); ?></button>
    <span id="ya-notify-msg" style="font-size:12px;width:100%;<?php echo esc_attr( ! empty( $ya_opt['notify_email'] ) ? '' : 'display:none;' ); ?>color:#64748b;">
        <?php if ( ! empty( $ya_opt['notify_email'] ) ) { esc_html_e( 'Doğrulama e-postası gönderildi — gelen kutunuzu kontrol edin.', 'yedekalma' ); } ?>
    </span>
</div>
<div style="max-width:980px;margin:5px auto 0;text-align:right;font-size:11px;color:#94a3b8;">
    <a href="<?php echo esc_url( $ya_register_url ); ?>" target="_blank" rel="noopener" style="color:#94a3b8;text-decoration:none;">
        <?php esc_html_e( 'Zamanlama, çoklu bulut ve raporlar için ücretsiz hesap oluşturun →', 'yedekalma' ); ?>
    </a>
</div>
