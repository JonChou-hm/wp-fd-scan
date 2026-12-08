<?php
declare(strict_types=1);
namespace Remotera\Agent\Admin;

/**
 * Ürün sayfası ve hukuki belgeler — **tek kaynak** (2026-11-14).
 *
 * Eklenti WordPress.org'da yayınlanırken kullanıcının "bu eklenti neye bağlanıyor,
 * koşullar nerede?" sorusunun cevabı **ürünün kendi sayfasında** durur: tanıtım,
 * dokümantasyon ve sözleşmeler (Kullanım Koşulları, Gizlilik Politikası, Veri İşleme
 * Sözleşmesi) aynı adresin altındadır.
 *
 * Adresler **burada** tutulur; ayar ekranının altı ve eklenti satırı aynı yerden beslenir.
 * Böylece bir adres değiştiğinde iki yerde güncelleme unutulmaz.
 *
 * Yalnız **açık adresler** yazılır: gizli değer yok, dış istek yok.
 */
final class Links
{
    /** Tanıtım + dokümantasyon sayfası (landing). */
    const PRODUCT_URL = 'https://remotera.uk/solutions/remotera-wp/';

    const TERMS_URL = self::PRODUCT_URL.'legal/terms-of-use.html';

    const PRIVACY_URL = self::PRODUCT_URL.'legal/privacy-policy.html';

    const DPA_URL = self::PRODUCT_URL.'legal/data-processing-agreement.html';

    /**
     * Ayar ekranının altındaki belge bağlantıları.
     *
     * HTML **burada** kurulur ve parçaları `esc_url`/`esc_html` ile kaçırılır; çağıran
     * taraf ham değer basmaz.
     *
     * @return string
     */
    public static function footer()
    {
        $links = array(
            self::link(self::PRODUCT_URL, __('Product page and documentation', 'remotera')),
            self::link(self::TERMS_URL, __('Terms of Use', 'remotera')),
            self::link(self::PRIVACY_URL, __('Privacy Policy', 'remotera')),
            self::link(self::DPA_URL, __('Data Processing Agreement', 'remotera')),
        );

        return '<p class="description remotera-wp-links">'.implode(' &middot; ', $links).'</p>';
    }

    /**
     * Eklenti satırındaki bağlantılar: **Ayarlar** + **Dokümanlar ve sözleşmeler**.
     *
     * @param mixed $links WordPress'in verdiği bağlantı dizisi.
     * @return mixed
     */
    public static function actionLinks($links)
    {
        if (! is_array($links)) {
            return $links;
        }

        $settings = '<a href="'.esc_url(admin_url('options-general.php?page='.SettingsPage::SLUG)).'">'
            .esc_html__('Settings', 'remotera').'</a>';

        array_unshift($links, $settings);

        $links[] = self::link(self::PRODUCT_URL, __('Docs and terms', 'remotera'));

        return $links;
    }

    /**
     * Dış bağlantı — yeni sekmede, `noopener` ile.
     *
     * @param string $url
     * @param string $label
     * @return string
     */
    private static function link($url, $label)
    {
        return '<a href="'.esc_url($url).'" target="_blank" rel="noopener noreferrer">'
            .esc_html($label).'</a>';
    }
}
