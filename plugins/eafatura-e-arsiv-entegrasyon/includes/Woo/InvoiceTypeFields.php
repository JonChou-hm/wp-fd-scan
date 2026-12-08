<?php

namespace EAEE\Woo;

use EAEE\Repository\Options;
use EAEE\Services\TaxIdSeal;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Ödeme sayfasında "Kurumsal fatura istiyorum" kutusu ve Fatura Tipi: Şahıs Firması / Şirket (2.1.8.2). Ayar: blok sayfada Açık /
 * Kapalı, klasik sayfada Fatura bilgilerinde / Ayrı bölümde / Kapalı (varsayılan Kapalı).
 *
 * Kurallar (kullanıcı 2026-11-12). Varsayılan görünüm yalnız kutu (fatura bilgisi istemeyen alıcının kafası karışmasın); işaretlenmezse
 * hiçbir alan görünmez, fatura nihai tüketiciye (11111111111, WooCommerce'in ad soyadı) kesilir. İşaretlenince alanlar açılır; hepsi
 * isteğe bağlıdır, zorunluluk yalnız girilen değerden doğar:
 * - Şahıs Firması (değer `bireysel`; şahıs firmasının vergi numarası sahibinin TC'si): TC Kimlik No ve Vergi Dairesi isteğe bağlı.
 *   TC "11111111111" girilirse vergi dairesi girilmez (alan gizlenir, faturaya yazılmaz). Gerçek bir TC girilirse vergi dairesi
 *   zorunlu. TC boşsa faturada 11111111111 kullanılır, vergi dairesi yazılmaz.
 * - Şirket (değer `kurumsal`): Firma Ünvanı, Vergi Dairesi, VKN isteğe bağlı. VKN 10 hanedir; girilirse ünvan ve vergi dairesi zorunlu.
 * - Ad soyad WooCommerce'in kendi fatura alanlarıdır, tekrar sorulmaz. Tip seçilmediyse Şahıs Firması sayılır.
 * Numaralar Eafatura'nın `TaxIdentity` algoritmasıyla doğrulanır: geçersiz numara ödeme sayfasında yakalanır, fatura kesilirken durmaz.
 *
 * Yerleşim (kullanıcı 2026-11-12: alanlar TEK yerde ve her müşterinin gördüğü bir bölümde olmalı):
 * - Blok sayfa: yalnız ayrı bölüm. "Sipariş ek bilgileri" bölümü ayar kaydedilince kargo ve ödeme seçeneklerinin üstüne taşınır ve
 *   başlığı "Fatura Bilgileri" olur (`moveOrderSectionUp`). Adres formları KULLANILMAZ: WooCommerce adres alanını kargo VE fatura formuna
 *   birlikte koyar (iki kopya; müşteri ikisine farklı değer girebilir), fatura formu "fatura adresim kargo adresiyle aynı" işareti
 *   kaldırılmadan görünmez (müşterilerin çoğu kaldırmaz), kargo formu sanal üründe hiç yoktur.
 * - Klasik sayfa: fatura bilgilerinde (her zaman görünen ana form; klasikte kargo bölümü yalnız "farklı adrese gönder" ile açılır) ya da
 *   sipariş notlarının bulunduğu "Ek bilgiler" bölümünde (zaten kargo ve ödeme seçeneklerinin üstünde).
 * "Fatura bilgilerinde" kayıtlıyken ödeme sayfası blok olursa alanlar ayrı bölümde görünür (`effectivePlacement`).
 *
 * Görünüm temanın: alanlar iki sayfada da WooCommerce'in kendi alan bileşenleriyle çizilir, eklenti stil eklemez. Klasik sayfada göster/gizle
 * betiği assets/frontend/js/invoice-type.js ("*" / "(isteğe bağlı)" işaretini temanın kendi işaretinden kopyalar); blok sayfada WooCommerce'in
 * JSON Schema kuralları (tarayıcıda anlık, sunucuda aynı kural; WooCommerce 9.9+, daha eskide blok sayfaya alan eklenmez).
 *
 * Kayıt: değerler iki sayfa türünde de WooCommerce'in ek alan yerinde (`_wc_other/eafatura/*`; sipariş ekranında düzenlenebilir) ve
 * Eafatura'nın faturada BUGÜN okuduğu yerlerde: `_billing_tax_number`, `_billing_tax_office`, fatura adresinin şirket
 * adı (Eafatura: Helpers/woocommerce_helper.php `metaFields`, InvoiceCore WooAdapter). Şirket dışındaki siparişte fatura şirket adı
 * boşaltılır (dolu şirket adı faturayı kurumsal yapar). Kutu işaretli değilse girilmiş değerler de yok sayılır (`valuesOf`).
 *
 * TC/VKN şifreli saklanır (kullanıcı 2026-11-12: "açık anahtarla"): `_billing_tax_number` Eafatura'nın açık anahtarıyla mühürlü
 * (`EAEE\Services\TaxIdSeal`; yalnız Eafatura sunucusu açar: app/Services/TaxIdSeal), ek alan yerinde yalnız maskeli hâli
 * (`12*******90`). Düz numara yalnız ödeme isteği sırasında bellekte (doğrulama) durur; müşteri hesabına ve oturuma YAZILMAZ
 * (`scrubCustomer`, `sessionKeys`). Yönetici sipariş ekranında maskeye dokunmazsa numara değişmez, yeni numara yazarsa mühürlenir.
 */
class InvoiceTypeFields
{
    public const OPTION_PLACEMENT = 'eaee_invoice_type_placement';
    /** Klasik sayfada fatura bilgilerinde (blok sayfada ayrı bölüm). */
    public const PLACE_BILLING    = 'billing';
    public const PLACE_ORDER      = 'order';
    public const PLACE_OFF        = 'off';
    public const PLACES           = [self::PLACE_BILLING, self::PLACE_ORDER];

    public const PERSON   = 'bireysel';
    public const COMPANY  = 'kurumsal';
    public const CONSUMER = '11111111111';

    /** Ek alan kimlikleri (blok). Sıra = ekrandaki sıra. `corporate` = "Kurumsal fatura istiyorum" kutusu ('1' / '0'), ötekiler değer. */
    public const FIELDS = [
        'corporate'  => 'eafatura/corporate',
        'type'       => 'eafatura/invoice-type',
        'tc'         => 'eafatura/tc',
        'company'    => 'eafatura/company',
        'tax_office' => 'eafatura/tax-office',
        'tax_number' => 'eafatura/tax-number',
    ];
    /** WooCommerce'in ayrı bölüm ek alanlarını sakladığı yer (`CheckoutFields::OTHER_FIELDS_PREFIX`); klasik sayfa da buraya yazar. */
    public const PREFIX = '_wc_other/';

    /** Klasik ödeme sayfasındaki alan adları (şirket adı WooCommerce'in kendi alanı). */
    private const CLASSIC = [
        'corporate'  => 'billing_eaee_corporate',
        'type'       => 'billing_eaee_invoice_type',
        'tc'         => 'billing_eaee_tc',
        'company'    => 'billing_company',
        'tax_office' => 'billing_eaee_tax_office',
        'tax_number' => 'billing_eaee_tax_number',
    ];

    /** Eafatura'nın faturada okuduğu sipariş meta'ları. */
    public const META_TAX_NUMBER = '_billing_tax_number';
    public const META_TAX_OFFICE = '_billing_tax_office';

    /** Koşullu göster/gizle kuralları blok ödeme sayfasında bu sürümden beri var. */
    public const BLOCK_MIN_WC = '9.9.0';

    /** Mağazada TC/VKN'yi başka bir eklentinin yazdığını gösteren sipariş meta'ları (Eafatura'nın da okuduğu adlar). */
    private const OTHER_PLUGIN_KEYS = [
        '_billing_hez_TC_number',
        '_billing_hez_tax_number',
        '_billing_hez_tax_office',
        'billing_tax_number',
        'billing_tc',
        '_billing_vergi_no',
        'billing_tax',
        '_billing_tax',
        '_billing_vergi_tc_no',
        '_billing_tc',
        'billing_tax_office',
        'billing_vergi_dairesi',
        '_billing_vergi_dairesi',
    ];

    public static function placement(): string
    {
        $value = (string) Options::get(self::OPTION_PLACEMENT, self::PLACE_OFF);

        return in_array($value, self::PLACES, true) ? $value : self::PLACE_OFF;
    }

    public static function isEnabled(): bool
    {
        return self::placement() !== self::PLACE_OFF;
    }

    /** Ödeme sayfası türüne göre alanların gerçekte durduğu yer: blok sayfada açıksa hep ayrı bölüm. */
    public static function effectivePlacement(bool $block, ?string $placement = null): string
    {
        $placement = $placement ?? self::placement();

        return $block && $placement !== self::PLACE_OFF ? self::PLACE_ORDER : $placement;
    }

    public static function init(): void
    {
        if (!self::isEnabled()) {
            return;
        }

        // Her kanca `guarded` içinden: beklenmedik bir hata siparişi DURDURMAZ (kullanıcı 2026-11-12: "herhangi bir hatadan kaynaklı
        // sipariş oluşturmayı durdurmaz dimi"). Bilerek durduran tek yer doğrulama iletisidir (kutu işaretliyken geçersiz TC/VKN, VKN girilip
        // ünvan/vergi dairesi boş): müşteri görür ve düzeltir.

        // Klasik ödeme sayfası (alan düzenleyici eklentileri fatura alanlarını kendi listeleriyle baştan kurabiliyor: onlardan sonra)
        add_filter('woocommerce_checkout_fields', self::guarded('classicFields'), 9999);
        add_action('woocommerce_after_checkout_validation', self::guarded('classicValidate'), 10, 2);
        add_action('woocommerce_checkout_create_order', self::guarded('classicSave'), 20, 2);
        add_action('wp_enqueue_scripts', self::guarded('classicScript'));
        add_filter('woocommerce_form_field', self::guarded('classicCheckboxHtml'), 10, 2);

        // Blok ödeme sayfası
        add_action('woocommerce_init', self::guarded('registerBlockFields'));
        add_action('woocommerce_store_api_checkout_update_order_from_request', self::guarded('blockSave'), 20, 1);

        // TC/VKN müşteri hesabına ve oturuma yazılmaz (WooCommerce ek alanları ve klasik billing_* alanlarını müşteriye kaydeder).
        add_action('woocommerce_before_customer_object_save', self::guarded('scrubCustomer'), 10, 1);
        add_filter('woocommerce_customer_allowed_session_meta_keys', self::guarded('sessionKeys'), 20, 1);

        // Yönetim: ek alanlar sipariş ekranında düzenlenirse faturaya gidecek değerler yeniden yazılır; özet kutusu.
        add_action('woocommerce_process_shop_order_meta', self::guarded('afterAdminSave'), 60, 1);
        add_action('woocommerce_admin_order_data_after_billing_address', self::guarded('adminSummary'), 20, 1);
    }

    /**
     * Kancayı hata korumasıyla sarar: istisna/hata yakalanır, WooCommerce günlüğüne (kaynak `eafatura`) yazılır; süzgeç ilk değeri
     * değiştirmeden döndürür (eklenti yokmuş gibi), eylem hiçbir şey yapmamış olur. Sipariş kaydında yarıda kaldıysa siparişte düz
     * (mühürsüz) TC/VKN bırakılmaz (`dropPlainNumbers`); fatura o siparişte nihai tüketiciye düşebilir, sipariş yine oluşur.
     */
    public static function guarded(string $method): \Closure
    {
        return static function (...$args) use ($method) {
            try {
                return self::$method(...$args);
            } catch (\Throwable $e) {
                try {
                    if (($args[0] ?? null) instanceof \WC_Order) {
                        self::dropPlainNumbers($args[0]);
                    }
                    if (function_exists('wc_get_logger')) {
                        wc_get_logger()->error('Eafatura fatura alanları (' . $method . '): ' . $e->getMessage(), ['source' => 'eafatura']);
                    }
                } catch (\Throwable $ignored) {
                }

                return $args[0] ?? null;
            }
        };
    }

    /** Ek alan yerinde maskelenmemiş (düz) TC/VKN kaldıysa siler. */
    public static function dropPlainNumbers(\WC_Order $order): void
    {
        foreach (['tc', 'tax_number'] as $key) {
            $value = $order->get_meta(self::PREFIX . self::FIELDS[$key]);
            if (is_scalar($value) && self::digits($value) !== '' && !TaxIdSeal::isMasked((string) $value) && self::digits($value) !== self::CONSUMER) {
                $order->delete_meta_data(self::PREFIX . self::FIELDS[$key]);
            }
        }
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Kurallar ve doğrulama (Eafatura TaxIdentity ile aynı algoritma)
    // ---------------------------------------------------------------------------------------------------------------

    public static function digits($value): string
    {
        return is_scalar($value) ? (string) preg_replace('/\D+/', '', (string) $value) : '';
    }

    /** "Kurumsal fatura istiyorum" işaretli mi (blok: true / '1', klasik gönderim: 1). */
    public static function isOn($value): bool
    {
        return in_array($value, [true, 1, '1', 'yes', 'on', 'true'], true);
    }

    public static function isValidTckn(string $tckn): bool
    {
        if (!preg_match('/^[1-9]\d{10}$/', $tckn) || preg_match('/^(\d)\1{10}$/', $tckn)) {
            return false;
        }
        $d     = array_map('intval', str_split(substr($tckn, 0, 9)));
        $odd   = $d[0] + $d[2] + $d[4] + $d[6] + $d[8];
        $even  = $d[1] + $d[3] + $d[5] + $d[7];
        $tenth = ((($odd * 7) - $even) % 10 + 10) % 10;

        return substr($tckn, 9) === $tenth . ((array_sum($d) + $tenth) % 10);
    }

    public static function isValidVkn(string $vkn): bool
    {
        if (!preg_match('/^\d{10}$/', $vkn) || preg_match('/^(\d)\1{9}$/', $vkn)) {
            return false;
        }
        $sum = 0;
        for ($i = 0; $i < 9; $i++) {
            $v1 = ((int) $vkn[$i] + (9 - $i)) % 10;
            $v2 = ($v1 * (2 ** (9 - $i))) % 9;
            if ($v1 !== 0 && $v2 === 0) {
                $v2 = 9;
            }
            $sum += $v2;
        }

        return (10 - ($sum % 10)) % 10 === (int) $vkn[9];
    }

    /** Gerçek bir TC mi (11111111111 değil): girilmişse vergi dairesi zorunlu, faturaya TC ve vergi dairesi yazılır. */
    public static function isRealTc(string $tc): bool
    {
        return $tc !== self::CONSUMER && (bool) preg_match('/^[1-9]\d{10}$/', $tc);
    }

    /** TC alanı: boş, 11111111111 ya da geçerli TCKN. */
    public static function tcError(string $tc): ?string
    {
        if ($tc === '' || $tc === self::CONSUMER || self::isValidTckn($tc)) {
            return null;
        }

        return __('TC Kimlik No geçersiz. 11 haneli numaranızı kontrol edin.', 'eafatura-e-arsiv-entegrasyon');
    }

    /** Vergi no: boş ya da geçerli 10 haneli VKN. */
    public static function taxNumberError(string $vkn): ?string
    {
        if ($vkn === '' || self::isValidVkn($vkn)) {
            return null;
        }

        return __('Vergi Kimlik No (VKN) geçersiz. 10 haneli numarayı kontrol edin.', 'eafatura-e-arsiv-entegrasyon');
    }

    /**
     * Seçilen tipe ve girilen değerlere göre hangi alan zorunlu (iki ödeme sayfasında da aynı kural).
     *
     * @param array{corporate:bool,type:string,tc:string,tax_number:string} $v rakama indirgenmiş tc / tax_number
     * @return array{company:bool,tax_office:bool}
     */
    public static function requiredFor(array $v): array
    {
        if (empty($v['corporate'])) {
            return ['company' => false, 'tax_office' => false];
        }
        if ($v['type'] === self::COMPANY) {
            $vkn = $v['tax_number'] !== '';

            return ['company' => $vkn, 'tax_office' => $vkn];
        }

        return ['company' => false, 'tax_office' => self::isRealTc($v['tc'])];
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Klasik ödeme sayfası
    // ---------------------------------------------------------------------------------------------------------------

    /**
     * Adres bölümünde: fatura bilgilerinde, ad soyaddan hemen sonra. Ayrı bölümde: sipariş notlarının bulunduğu bölümde, notlardan önce
     * (şirket adı alanı da oraya taşınır). Sayfa çizilirken hepsi isteğe bağlı (betik girilen değere göre işareti düzeltir); sipariş
     * gönderilirken zorunluluk gönderilen değerlere göre verilir, WooCommerce kendi "zorunlu alan" iletisini gösterir.
     *
     * @param mixed $fields
     * @return mixed
     */
    public static function classicFields($fields)
    {
        if (!is_array($fields) || !isset($fields['billing']) || !is_array($fields['billing'])) {
            return $fields;
        }

        $required  = self::requiredFor(self::postedClassicValues());
        $separate  = self::placement() === self::PLACE_ORDER;
        $set       = $separate ? 'order' : 'billing';
        $base      = $separate ? 1 : 24; // ayrı bölümde notlardan önce, adreste ad soyaddan (10, 20) sonra
        $company   = is_array($fields['billing'][self::CLASSIC['company']] ?? null) ? $fields['billing'][self::CLASSIC['company']] : [];
        if ($separate) {
            unset($fields['billing'][self::CLASSIC['company']]);
        }
        if (!isset($fields[$set]) || !is_array($fields[$set])) {
            $fields[$set] = [];
        }

        // Kutu işaretli değilken öteki alanlar gizli (betik); "(isteğe bağlı)" eki kutudan kaldırılır (`classicCheckboxHtml`).
        $fields[$set][self::CLASSIC['corporate']] = [
            'type'     => 'checkbox',
            'label'    => __('Kurumsal fatura istiyorum', 'eafatura-e-arsiv-entegrasyon'),
            'required' => false,
            'class'    => ['form-row-wide', 'eaee-invoice-corporate'],
            'priority' => $base,
        ];
        $fields[$set][self::CLASSIC['type']] = [
            'type'     => 'select',
            'label'    => __('Fatura Tipi', 'eafatura-e-arsiv-entegrasyon'),
            'options'  => [
                self::PERSON  => __('Şahıs Firması', 'eafatura-e-arsiv-entegrasyon'),
                self::COMPANY => __('Şirket', 'eafatura-e-arsiv-entegrasyon'),
            ],
            'default'  => self::PERSON,
            'required' => false,
            'class'    => ['form-row-wide', 'eaee-invoice-type'],
            'priority' => $base + 1,
        ];
        $fields[$set][self::CLASSIC['tc']] = [
            'type'              => 'text',
            'label'             => __('TC Kimlik No', 'eafatura-e-arsiv-entegrasyon'),
            'required'          => false,
            'maxlength'         => 11,
            'class'             => ['form-row-wide', 'eaee-invoice-person'],
            'custom_attributes' => ['inputmode' => 'numeric', 'autocomplete' => 'off'],
            'priority'          => $base + 2,
        ];
        // WooCommerce'in kendi şirket alanı "Firma Ünvanı" olur (mağaza gizlediyse eklenir).
        $fields[$set][self::CLASSIC['company']] = array_merge($company, [
            'type'     => 'text',
            'label'    => __('Firma Ünvanı', 'eafatura-e-arsiv-entegrasyon'),
            'required' => $required['company'],
            'class'    => ['form-row-wide', 'eaee-invoice-company'],
            'priority' => $base + 3,
        ]);
        $fields[$set][self::CLASSIC['tax_office']] = [
            'type'     => 'text',
            'label'    => __('Vergi Dairesi', 'eafatura-e-arsiv-entegrasyon'),
            'required' => $required['tax_office'],
            'class'    => ['form-row-wide', 'eaee-invoice-tax-office'],
            'priority' => $base + 4,
        ];
        $fields[$set][self::CLASSIC['tax_number']] = [
            'type'              => 'text',
            'label'             => __('Vergi Kimlik No (VKN)', 'eafatura-e-arsiv-entegrasyon'),
            'required'          => false,
            'maxlength'         => 10,
            'class'             => ['form-row-wide', 'eaee-invoice-company'],
            'custom_attributes' => ['inputmode' => 'numeric', 'autocomplete' => 'off'],
            'priority'          => $base + 5,
        ];

        return $fields;
    }

    /** @param mixed $errors */
    public static function classicValidate(array $data, $errors): void
    {
        if (!($errors instanceof \WP_Error) || !self::isOn($data[self::CLASSIC['corporate']] ?? null)) {
            return; // kutu işaretli değil: gizli alanlardaki değer denetlenmez, faturaya gitmez
        }
        $message = ($data[self::CLASSIC['type']] ?? '') === self::COMPANY
            ? self::taxNumberError(self::digits($data[self::CLASSIC['tax_number']] ?? ''))
            : self::tcError(self::digits($data[self::CLASSIC['tc']] ?? ''));
        if ($message !== null) {
            $errors->add('eaee_invoice_tax_number', $message);
        }
    }

    /** @param mixed $order */
    public static function classicSave($order, array $data): void
    {
        if (!($order instanceof \WC_Order)) {
            return;
        }
        foreach (self::CLASSIC as $key => $field) {
            $value = is_scalar($data[$field] ?? null) ? (string) $data[$field] : '';
            if ($key === 'corporate') {
                $value = self::isOn($data[$field] ?? null) ? '1' : '0'; // açıkça '0': işaretsiz kutunun değerleri yok sayılır
            } elseif ($key === 'tc' || $key === 'tax_number') {
                $value = self::digits($value);
            } else {
                $value = trim($value);
            }
            $order->update_meta_data(self::PREFIX . self::FIELDS[$key], $value);
            if ($field !== 'billing_company') {
                // WooCommerce bilinmeyen fatura alanlarını `_billing_*` meta olarak da kaydeder; değer ek alan yerinde tutulur.
                $order->delete_meta_data('_' . $field);
            }
        }
        self::applyToOrder($order, true);
    }

    public static function classicScript(): void
    {
        if (!function_exists('is_checkout') || !is_checkout() || (function_exists('is_order_received_page') && is_order_received_page())) {
            return;
        }
        $path = 'assets/frontend/js/invoice-type.js';
        wp_enqueue_script('eaee-invoice-type', EAEE_URL . $path, ['jquery'], file_exists(EAEE_PATH . $path) ? (string) filemtime(EAEE_PATH . $path) : EAEE_VER, true);
        wp_localize_script('eaee-invoice-type', 'EAEE_INVOICE_TYPE', [
            'optional' => __('(isteğe bağlı)', 'eafatura-e-arsiv-entegrasyon'),
        ]);
    }

    /**
     * Klasik sayfada "Kurumsal fatura istiyorum" kutusunun etiketinden WooCommerce'in "(isteğe bağlı)" eki kaldırılır (kutu için anlamsız).
     *
     * @param mixed $field alanın HTML'i
     * @param mixed $key
     * @return mixed
     */
    public static function classicCheckboxHtml($field, $key)
    {
        if ($key !== self::CLASSIC['corporate'] || !is_string($field)) {
            return $field;
        }

        $clean = preg_replace('#(?:&nbsp;|\s)*<span class="optional">.*?</span>#u', '', $field, 1);

        return is_string($clean) ? $clean : $field; // düzenli ifade hata verirse alan olduğu gibi kalır (kaybolmaz)
    }

    /** @return array{corporate:bool,type:string,tc:string,tax_number:string} sayfa çizilirken (gönderim yok) işaretsiz ve boş */
    private static function postedClassicValues(): array
    {
        // WooCommerce ödeme isteğinin kendi nonce'u var (woocommerce-process-checkout); burada yalnız zorunluluk için okunur.
        $read = static function (string $key): string {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing
            return isset($_POST[$key]) && is_string($_POST[$key]) ? sanitize_text_field(wp_unslash($_POST[$key])) : '';
        };

        return [
            'corporate'  => self::isOn($read(self::CLASSIC['corporate'])),
            'type'       => $read(self::CLASSIC['type']) === self::COMPANY ? self::COMPANY : self::PERSON,
            'tc'         => self::digits($read(self::CLASSIC['tc'])),
            'tax_number' => self::digits($read(self::CLASSIC['tax_number'])),
        ];
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Blok ödeme sayfası
    // ---------------------------------------------------------------------------------------------------------------

    public static function blockSupported(): bool
    {
        return function_exists('woocommerce_register_additional_checkout_field')
            && defined('WC_VERSION') && version_compare(WC_VERSION, self::BLOCK_MIN_WC, '>=');
    }

    /**
     * Alanlar WooCommerce'in "order" yerinde (ayrı bölüm); kurallar JSON Schema Draft-07, değerler `checkout.additional_fields` altında.
     * Kutu işaretli değilken kutudan başka her alan gizli (WooCommerce gizli alanın gönderilen değerini de siler). Tip seçilmediyse Şahıs
     * Firması sayılır: o koşul "şirket değil" diye yazılır.
     *
     * @return array<string, array<string, mixed>> alan kimliği → kayıt seçenekleri
     */
    public static function blockFieldOptions(): array
    {
        $location = 'order';
        $on = static function (array $fields, array $required = []): array {
            return [
                'type'       => 'object',
                'properties' => ['checkout' => ['properties' => ['additional_fields' => array_filter(['properties' => $fields, 'required' => $required])]]],
            ];
        };
        $corp    = self::FIELDS['corporate'];
        $type    = self::FIELDS['type'];
        $tc      = self::FIELDS['tc'];
        $vkn     = self::FIELDS['tax_number'];
        $checked = ['const' => true];
        $company = ['const' => self::COMPANY];
        $person  = ['not' => ['const' => self::COMPANY]];
        $filled  = ['type' => 'string', 'minLength' => 1];
        $realTc  = ['type' => 'string', 'pattern' => '^[1-9][0-9]{10}$', 'not' => ['const' => self::CONSUMER]];

        $closed = ['not' => $on([$corp => $checked], [$corp])];
        $hidden = static fn(array $rule): array => ['anyOf' => [$closed, $rule]];
        $companyWithVkn = $on([$corp => $checked, $type => $company, $vkn => $filled], [$corp, $type, $vkn]);
        $number = static fn(callable $check): array => [
            'sanitize_callback' => static fn($value) => self::digits($value),
            'validate_callback' => static function ($value) use ($check) {
                $message = $check(self::digits($value));

                return $message === null ? true : new \WP_Error('eaee_invalid_tax_number', $message);
            },
        ];

        // Sipariş sonrası sayfa, Hesabım sipariş görünümü ve e-postalarda gösterilmez (`show_in_order_confirmation`): WooCommerce orada
        // sabit "Additional information" başlığı ve yalnız blok temada stillenen bir liste basıyor, klasik temada biçimsiz görünüyordu
        // (kullanıcı 2026-11-12). Yönetici sipariş ekranında görünür (WooCommerce alanları + `adminSummary`).
        $hiddenAfterOrder = ['show_in_order_confirmation' => false];
        $corporateLabel   = __('Kurumsal fatura istiyorum', 'eafatura-e-arsiv-entegrasyon');

        return array_map(static fn(array $field): array => $field + $hiddenAfterOrder, [
            $corp => [
                'id'            => $corp,
                'label'         => $corporateLabel,
                // Kutunun yanına WooCommerce'in "(optional)" eki yazılmasın.
                'optionalLabel' => $corporateLabel,
                'location'      => $location,
                'type'          => 'checkbox',
                'required'      => false,
            ],
            $type => [
                'id'          => $type,
                'label'       => __('Fatura Tipi', 'eafatura-e-arsiv-entegrasyon'),
                'location'    => $location,
                'type'        => 'select',
                'hidden'      => $closed,
                'required'    => false,
                // WooCommerce isteğe bağlı listenin başına her zaman boş bir seçenek koyar ve onu yer tutucuyla yazar. Şahıs Firması = o
                // boş seçenek (varsayılan); listede ayrıca olursa iki kez görünür (kullanıcı 2026-11-12). Değer: '' ya da kurumsal.
                'placeholder' => __('Şahıs Firması', 'eafatura-e-arsiv-entegrasyon'),
                'options'     => [
                    ['value' => self::COMPANY, 'label' => __('Şirket', 'eafatura-e-arsiv-entegrasyon')],
                ],
            ],
            $tc => [
                'id'         => $tc,
                'label'      => __('TC Kimlik No', 'eafatura-e-arsiv-entegrasyon'),
                'location'   => $location,
                'type'       => 'text',
                'hidden'     => $hidden($on([$type => $company], [$type])),
                'required'   => false,
                'attributes' => ['maxLength' => 11, 'autocomplete' => 'off'],
            ] + $number([__CLASS__, 'tcError']),
            self::FIELDS['company'] => [
                'id'         => self::FIELDS['company'],
                'label'      => __('Firma Ünvanı', 'eafatura-e-arsiv-entegrasyon'),
                'location'   => $location,
                'type'       => 'text',
                'hidden'     => $hidden($on([$type => $person])),
                'required'   => $companyWithVkn,
                'attributes' => ['maxLength' => 200],
            ],
            self::FIELDS['tax_office'] => [
                'id'         => self::FIELDS['tax_office'],
                'label'      => __('Vergi Dairesi', 'eafatura-e-arsiv-entegrasyon'),
                'location'   => $location,
                'type'       => 'text',
                // Şahıs Firması + TC 11111111111: vergi dairesi girilmez.
                'hidden'     => $hidden($on([$type => $person, $tc => ['const' => self::CONSUMER]], [$tc])),
                // Şahıs Firması + gerçek TC, ya da Şirket + VKN girilmiş.
                'required'   => ['anyOf' => [$on([$corp => $checked, $type => $person, $tc => $realTc], [$corp, $tc]), $companyWithVkn]],
                'attributes' => ['maxLength' => 100],
            ],
            $vkn => [
                'id'         => $vkn,
                'label'      => __('Vergi Kimlik No (VKN)', 'eafatura-e-arsiv-entegrasyon'),
                'location'   => $location,
                'type'       => 'text',
                'hidden'     => $hidden($on([$type => $person])),
                'required'   => false,
                'attributes' => ['maxLength' => 10, 'autocomplete' => 'off'],
            ] + $number([__CLASS__, 'taxNumberError']),
        ]);
    }

    public static function registerBlockFields(): void
    {
        if (!self::blockSupported() || !self::isEnabled()) {
            return;
        }
        try {
            foreach (self::blockFieldOptions() as $options) {
                woocommerce_register_additional_checkout_field($options);
            }
        } catch (\Throwable $e) {
            // Yardımcı özellik: WooCommerce kaydı reddederse ödeme sayfası eskisi gibi açılır.
            if (function_exists('wc_get_logger')) {
                wc_get_logger()->warning('Eafatura Fatura Tipi alanları kaydedilemedi: ' . $e->getMessage(), ['source' => 'eafatura']);
            }
        }
    }

    /**
     * WooCommerce ek alanları siparişe yazdıktan sonra, sipariş kaydedilmeden önce (Store API).
     *
     * @param mixed $order
     */
    public static function blockSave($order): void
    {
        if ($order instanceof \WC_Order && self::hasValues($order)) {
            self::applyToOrder($order, true);
        }
    }

    /**
     * Blok sayfada alanların yeri: ödeme sayfası bloğunda "Sipariş ek bilgileri" bölümünü kargo seçeneklerinin (yoksa ödeme seçeneklerinin) hemen
     * üstüne taşır ve başlığı boşsa (WooCommerce varsayılanı "Additional order information") "Fatura Bilgileri" yapar; satıcının kendi
     * başlığına dokunmaz. Başlık bloğun `title` özniteliğidir; WooCommerce sayfayı çizerken blok özniteliklerini `data-*` olarak HTML'e
     * taşır (BlockTypesController::add_data_attributes), ödeme sayfası oradan okur. Saf: ayrıştırılmış blok dizisi → yeni dizi ve
     * değişti mi. İç blokların yalnız sırası değişir (`innerContent`'teki yer tutucular sırayla eşlenir, sayıları aynı kalır).
     *
     * @param array<int, array<string, mixed>> $blocks `parse_blocks` çıktısı
     * @return array{0: array<int, array<string, mixed>>, 1: bool|null} true = değişti, false = zaten hazır, null = ilgili bloklar yok
     */
    public static function reorderCheckoutBlocks(array $blocks, ?string $title = null): array
    {
        $title  = $title ?? __('Fatura Bilgileri', 'eafatura-e-arsiv-entegrasyon');
        $result = null;
        $walk = static function (array $list) use (&$walk, &$result, $title): array {
            foreach ($list as $i => $block) {
                if (($block['blockName'] ?? '') === 'woocommerce/checkout-fields-block' && is_array($block['innerBlocks'] ?? null)) {
                    $names  = array_column($block['innerBlocks'], 'blockName');
                    $info   = array_search('woocommerce/checkout-additional-information-block', $names, true);
                    $target = array_search('woocommerce/checkout-shipping-methods-block', $names, true);
                    if ($target === false) {
                        $target = array_search('woocommerce/checkout-payment-block', $names, true);
                    }
                    if ($info === false || $target === false) {
                        continue;
                    }
                    $inner   = $block['innerBlocks'];
                    $changed = false;
                    if ($info > $target) {
                        $section = $inner[$info];
                        array_splice($inner, $info, 1);
                        array_splice($inner, $target, 0, [$section]);
                        $info    = $target;
                        $changed = true;
                    }
                    $attrs = is_array($inner[$info]['attrs'] ?? null) ? $inner[$info]['attrs'] : [];
                    if (!is_string($attrs['title'] ?? null) || trim($attrs['title']) === '') {
                        $attrs['title']         = $title;
                        $inner[$info]['attrs']  = $attrs;
                        $changed                = true;
                    }
                    if ($changed) {
                        $list[$i]['innerBlocks'] = $inner;
                        $result = true;
                    } else {
                        $result = $result ?? false;
                    }
                    continue;
                }
                if (!empty($block['innerBlocks']) && is_array($block['innerBlocks'])) {
                    $list[$i]['innerBlocks'] = $walk($block['innerBlocks']);
                }
            }

            return $list;
        };
        $out = $walk($blocks);

        return [$out, $result];
    }

    /**
     * Ayar açık kaydedilince çağrılır (taşıma + "Fatura Bilgileri" başlığı). true = yapıldı ya da zaten hazırdı, false =
     * yapılamadı (blok bulunamadı, kayıt doğrulanmadı), null = ödeme sayfası blok değil. Sayfa yalnız sıra değiştiyse ve yeniden ayrıştırınca aynı bloklar yeni sırada
     * çıkıyorsa güncellenir (WordPress revizyon tutar).
     */
    public static function moveOrderSectionUp(): ?bool
    {
        if (!self::checkoutIsBlock() || !function_exists('parse_blocks') || !function_exists('serialize_blocks')) {
            return null;
        }
        $page = get_post(wc_get_page_id('checkout'));
        if (!($page instanceof \WP_Post)) {
            return null;
        }
        $blocks = parse_blocks($page->post_content);
        [$reordered, $changed] = self::reorderCheckoutBlocks($blocks);
        if ($changed === null) {
            return false;
        }
        if ($changed === false) {
            return true;
        }
        $content = serialize_blocks($reordered);
        [, $after] = self::reorderCheckoutBlocks(parse_blocks($content));
        if ($after !== false || self::blockNames(parse_blocks($content)) !== self::blockNames($blocks)) {
            return false; // yeniden ayrıştırınca beklenen sıra çıkmadı: sayfaya dokunma
        }
        $saved = wp_update_post(['ID' => $page->ID, 'post_content' => wp_slash($content)], true);

        return !is_wp_error($saved) && (int) $saved > 0;
    }

    /** Ayrı bölüm kargo/ödeme seçeneklerinin üstünde ve başlıklı mı; blok sayfa değilse ya da bölüm yoksa null. */
    public static function orderSectionIsUp(): ?bool
    {
        if (!self::checkoutIsBlock() || !function_exists('parse_blocks')) {
            return null;
        }
        $page = get_post(wc_get_page_id('checkout'));
        if (!($page instanceof \WP_Post)) {
            return null;
        }
        [, $changed] = self::reorderCheckoutBlocks(parse_blocks($page->post_content));

        return $changed === null ? null : $changed === false;
    }

    /**
     * Blok adlarının çok kümesi (sıra hariç) — taşıma sonrası hiçbir blok kaybolmadı/çoğalmadı denetimi.
     *
     * @param array<int, array<string, mixed>> $blocks
     * @return array<string, int>
     */
    private static function blockNames(array $blocks): array
    {
        $names = [];
        $walk = static function (array $list) use (&$walk, &$names): void {
            foreach ($list as $block) {
                $name = (string) ($block['blockName'] ?? '');
                if ($name !== '') {
                    $names[$name] = ($names[$name] ?? 0) + 1;
                }
                if (!empty($block['innerBlocks']) && is_array($block['innerBlocks'])) {
                    $walk($block['innerBlocks']);
                }
            }
        };
        $walk($blocks);
        ksort($names);

        return $names;
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Ortak: faturaya gidecek değerler
    // ---------------------------------------------------------------------------------------------------------------

    /** Siparişte girilmiş bir fatura bilgisi var mı (kutu sayılmaz: yalnız işaretlenmiş kutu faturayı değiştirmez). */
    public static function hasValues(\WC_Order $order): bool
    {
        foreach (self::FIELDS as $key => $id) {
            if ($key === 'corporate') {
                continue;
            }
            $value = $order->get_meta(self::PREFIX . $id);
            if (is_scalar($value) && trim((string) $value) !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * Kutu işaretli değilse ('0') bütün değerler boş sayılır: fatura nihai tüketiciye. Kutu hiç kaydedilmemişse (kutudan önceki deneme
     * siparişleri) değer varsa işaretli sayılır.
     *
     * @return array{corporate:bool,type:string,tc:string,company:string,tax_office:string,tax_number:string,tc_masked:bool,tax_number_masked:bool}
     */
    public static function valuesOf(\WC_Order $order): array
    {
        $values = [];
        foreach (self::FIELDS as $key => $id) {
            $value = $order->get_meta(self::PREFIX . $id);
            $values[$key] = is_scalar($value) ? trim((string) $value) : '';
        }
        $values['corporate'] = $values['corporate'] === '' ? self::hasValues($order) : self::isOn($values['corporate']);
        if (!$values['corporate']) {
            $values = ['corporate' => false, 'type' => '', 'tc' => '', 'company' => '', 'tax_office' => '', 'tax_number' => ''];
        }
        $values['type']              = $values['type'] === self::COMPANY ? self::COMPANY : self::PERSON;
        // Maskeli değer (`12*******90`): numara daha önce mühürlendi; mühürlü `_billing_tax_number` olduğu gibi kalır.
        $values['tc_masked']         = TaxIdSeal::isMasked($values['tc']);
        $values['tax_number_masked'] = TaxIdSeal::isMasked($values['tax_number']);
        $values['tc']                = self::digits($values['tc']);
        $values['tax_number']        = self::digits($values['tax_number']);

        return $values;
    }

    /**
     * Seçilen tipe göre Eafatura'nın okuduğu yerler yazılır; öteki tipin ve kurala göre girilmemesi gereken değerler silinir (gizli
     * alanda kalan eski yazı faturaya ya da sipariş ekranına karışmasın). Sipariş kaydını çağıran yapar.
     */
    public static function applyToOrder(\WC_Order $order, bool $fromCheckout = true): void
    {
        $v = self::valuesOf($order);
        $store = static function (string $key, string $value) use ($order): void {
            if ($value === '') {
                $order->delete_meta_data(self::PREFIX . self::FIELDS[$key]);
            } else {
                $order->update_meta_data(self::PREFIX . self::FIELDS[$key], $value);
            }
        };
        $store('corporate', $v['corporate'] ? '1' : '');
        // Şahıs Firması saklanmaz (blok listede değeri boş seçenek; listede olmayan bir değer WooCommerce'te "geçersiz seçim" olur).
        $store('type', $v['type'] === self::COMPANY ? self::COMPANY : '');
        $existing = (string) $order->get_meta(self::META_TAX_NUMBER);

        // $number: null = maskeli (dokunma), '' = numara yok, aksi düz numara (aşağıda mühürlenir).
        if ($v['type'] === self::COMPANY) {
            $field  = 'tax_number';
            $number = $v['tax_number_masked'] ? null : $v['tax_number'];
            $office = $v['tax_office'];
            $store('tc', '');
            if ($number !== null) {
                $store('tax_number', $number);
            }
            if ($v['company'] !== '') {
                $order->set_billing_company($v['company']);
            }
        } else {
            // TC boş ya da 11111111111: faturada nihai tüketici, vergi dairesi girilmez.
            $field  = 'tc';
            $real   = $v['tc_masked'] ? $existing !== '' : self::isRealTc($v['tc']);
            $number = $v['tc_masked'] ? null : ($real ? $v['tc'] : '');
            $office = $real ? $v['tax_office'] : '';
            if (!$v['tc_masked']) {
                $store('tc', $v['tc']);
            }
            $store('tax_office', $office);
            $store('company', '');
            $store('tax_number', '');
            // Dolu şirket adı Eafatura'da faturayı kurumsal yapar. Yönetici sipariş ekranında şirket adını kendisi yazdıysa dokunulmaz.
            if ($fromCheckout) {
                $order->set_billing_company('');
            }
        }

        if ($number === '') {
            $order->delete_meta_data(self::META_TAX_NUMBER);
        } elseif ($number !== null) {
            $sealed = TaxIdSeal::seal($number);
            if ($sealed !== null) {
                $order->update_meta_data(self::META_TAX_NUMBER, $sealed);
                $store($field, TaxIdSeal::mask($number));
            } else {
                // Anahtar yok ya da sodium çalışmıyor: fatura yine kesilsin diye düz (ayar ekranı uyarır).
                $order->update_meta_data(self::META_TAX_NUMBER, $number);
            }
        }
        if ($office !== '') {
            $order->update_meta_data(self::META_TAX_OFFICE, $office);
        } else {
            $order->delete_meta_data(self::META_TAX_OFFICE);
        }
    }

    /**
     * Müşteri kaydedilmeden hemen önce: TC/VKN müşteri hesabından silinir. WooCommerce blok sayfada ayrı bölüm alanlarını da sipariş
     * verilmeden, form doldurulurken müşteriye yazar (10.8+: `persist_additional_fields_for_customer`; sipariş POST'taki değerlerden
     * yazılır), klasik sayfada `billing_*` alanlarını; sonraki siparişte doldurur. Tip ve vergi dairesi kalır.
     *
     * @param mixed $customer
     */
    public static function scrubCustomer($customer): void
    {
        if (!($customer instanceof \WC_Customer)) {
            return;
        }
        foreach (self::sensitiveKeys() as $key) {
            $customer->delete_meta_data($key);
        }
        // Deneme sürümünden kalan "bireysel" değeri artık listede yok: sonraki siparişte "geçersiz seçim" vermesin.
        $type = self::PREFIX . self::FIELDS['type'];
        if ((string) $customer->get_meta($type) !== self::COMPANY) {
            $customer->delete_meta_data($type);
        }
    }

    /**
     * @param mixed $keys WooCommerce'in oturumda tuttuğu müşteri meta adları
     * @return mixed
     */
    public static function sessionKeys($keys)
    {
        return is_array($keys) ? array_values(array_diff($keys, self::sensitiveKeys())) : $keys;
    }

    /** @return list<string> TC/VKN'nin müşteri tarafında durabileceği meta adları */
    private static function sensitiveKeys(): array
    {
        return [self::CLASSIC['tc'], self::CLASSIC['tax_number'], self::PREFIX . self::FIELDS['tc'], self::PREFIX . self::FIELDS['tax_number']];
    }

    /** Yönetici ek alanları sipariş ekranında değiştirdiyse (WooCommerce kendi kaydını 40'ta yapar). @param mixed $order_id */
    public static function afterAdminSave($order_id): void
    {
        $order = wc_get_order((int) $order_id);
        if (!($order instanceof \WC_Order) || !self::hasValues($order)) {
            return;
        }
        self::applyToOrder($order, false);
        $order->save();
    }

    /** @param mixed $order */
    public static function adminSummary($order): void
    {
        if (!($order instanceof \WC_Order) || !self::hasValues($order)) {
            return;
        }
        $v = self::valuesOf($order);
        if (!$v['corporate']) {
            return;
        }
        $number = (string) $order->get_meta(self::META_TAX_NUMBER);
        if (TaxIdSeal::isSealed($number)) {
            $mask   = (string) $order->get_meta(self::PREFIX . self::FIELDS[$v['type'] === self::COMPANY ? 'tax_number' : 'tc']);
            $number = ($mask !== '' ? $mask . ' ' : '') . __('(Şifreli Veri)', 'eafatura-e-arsiv-entegrasyon');
        }
        $rows = [
            __('Fatura Tipi', 'eafatura-e-arsiv-entegrasyon') => $v['type'] === self::COMPANY ? __('Şirket', 'eafatura-e-arsiv-entegrasyon') : __('Şahıs Firması', 'eafatura-e-arsiv-entegrasyon'),
        ];
        if ($v['type'] === self::COMPANY) {
            $rows[__('Firma Ünvanı', 'eafatura-e-arsiv-entegrasyon')] = $order->get_billing_company();
            $rows[__('VKN', 'eafatura-e-arsiv-entegrasyon')]          = $number;
        } else {
            $rows[__('TC Kimlik No', 'eafatura-e-arsiv-entegrasyon')] = $number !== '' ? $number : self::CONSUMER;
        }
        $rows[__('Vergi Dairesi', 'eafatura-e-arsiv-entegrasyon')] = (string) $order->get_meta(self::META_TAX_OFFICE);

        echo '<div class="eaee-invoice-summary"><h3>' . esc_html__('Fatura Detayı:', 'eafatura-e-arsiv-entegrasyon') . '</h3><p>';
        foreach ($rows as $label => $value) {
            if ($value === '') {
                continue;
            }
            echo '<strong>' . esc_html($label) . ':</strong> ' . esc_html($value) . '<br>';
        }
        echo '</p></div>';
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Ayar ekranı için durum
    // ---------------------------------------------------------------------------------------------------------------

    public static function checkoutIsBlock(): bool
    {
        if (!function_exists('wc_get_page_id') || !function_exists('has_block')) {
            return false;
        }
        $page = get_post(wc_get_page_id('checkout'));

        return $page instanceof \WP_Post && has_block('woocommerce/checkout', $page);
    }

    /**
     * Ayar ekranındaki seçenekler, mağazanın ödeme sayfası türüne göre (kullanıcı 2026-11-12: "hangi ödeme sayfasını kullandığını biliyor
     * mu, ona göre en iyi seçenekleri sunsa"). Blok: yalnız Açık / Kapalı (alanların tek yeri ayrı bölüm; neden: sınıf açıklaması
     * "Yerleşim"). Klasik: fatura bilgilerinde / ayrı bölümde / kapalı. Seçili olan `effectivePlacement`.
     *
     * @return array<string, string> değer → etiket
     */
    public static function placementChoices(bool $block): array
    {
        $choices = $block
            ? [self::PLACE_ORDER => __('Açık', 'eafatura-e-arsiv-entegrasyon')]
            : [
                self::PLACE_BILLING => __('Fatura bilgilerinde', 'eafatura-e-arsiv-entegrasyon'),
                self::PLACE_ORDER   => __('Ayrı bölümde', 'eafatura-e-arsiv-entegrasyon'),
            ];
        $choices[self::PLACE_OFF] = __('Kapalı', 'eafatura-e-arsiv-entegrasyon');

        return $choices;
    }

    /**
     * Ayar ekranında satıcıya tek cümle: alanlar ödeme sayfasında nerede görünür (gerekçe sınıf açıklamasında, satıcıya anlatılmaz).
     * Kapalı klasik sayfada boş.
     *
     * @param bool|null $sectionUp blok sayfada ayrı bölüm kargo/ödeme seçeneklerinin üstünde mi (`orderSectionIsUp`)
     */
    public static function placementHint(string $placement, bool $block, ?bool $sectionUp = null): string
    {
        $placement = self::effectivePlacement($block, $placement);
        if ($block) {
            return $sectionUp === false
                ? __('Fatura Bilgileri bölümü henüz kargo ve ödeme seçeneklerinin üstünde değil.', 'eafatura-e-arsiv-entegrasyon')
                : __('Alanlar ödeme sayfasında, kargo ve ödeme seçeneklerinin üstündeki "Fatura Bilgileri" bölümünde görünür.', 'eafatura-e-arsiv-entegrasyon');
        }
        if ($placement === self::PLACE_BILLING) {
            return __('Alanlar ödeme sayfasında fatura bilgilerinde görünür.', 'eafatura-e-arsiv-entegrasyon');
        }

        return $placement === self::PLACE_ORDER
            ? __('Alanlar ödeme sayfasında, sipariş notlarının bulunduğu bölümde görünür.', 'eafatura-e-arsiv-entegrasyon')
            : '';
    }

    /** Son siparişlerde başka bir eklentinin TC/VKN alanı görülüyorsa onun meta adı (alanlar ödeme sayfasında iki kez görünebilir). */
    public static function otherTaxFieldPlugin(): ?string
    {
        if (!function_exists('wc_get_orders')) {
            return null;
        }
        try {
            $orders = wc_get_orders(['limit' => 20, 'orderby' => 'date', 'order' => 'DESC', 'type' => 'shop_order']);
        } catch (\Throwable $e) {
            return null;
        }
        foreach ((array) $orders as $order) {
            if (!($order instanceof \WC_Order) || self::hasValues($order)) {
                continue;
            }
            foreach (self::OTHER_PLUGIN_KEYS as $key) {
                if ((string) $order->get_meta($key) !== '') {
                    return $key;
                }
            }
        }

        return null;
    }
}
