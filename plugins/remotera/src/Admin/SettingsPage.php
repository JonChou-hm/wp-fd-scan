<?php
declare(strict_types=1);
namespace Remotera\Agent\Admin;

use Remotera\Agent\Agent\Credentials;
use Remotera\Agent\Agent\AgentConfig;
use Remotera\Agent\Support\Features;
use Remotera\Agent\Update\UpdateRecovery;
use Remotera\Agent\Agent\Heartbeat;
use Remotera\Agent\Agent\HeartbeatState;
use Remotera\Agent\Agent\InitialSnapshot;
use Remotera\Agent\Agent\Outbox;
use Remotera\Agent\Agent\Support\Environment;

/**
 * Ayar ekranı ([`03`](../../../docs/architecture/03-agent-protocol.md) §9.3; [`04`] §5).
 *
 * Üç kapı:
 *   1. **Yetenek** — `manage_options` olmayan kullanıcı ne ekranı görür ne işlem yapar.
 *      Bu bir "gizleme" değil **yetki** denetimidir; POST yolu da aynı kapıdan geçer.
 *   2. **Nonce** — `check_admin_referer` çağrılmadan **hiçbir** seçenek yazılmaz (CSRF).
 *   3. **Kaçış** — bütün çıktı `esc_html`/`esc_attr`'dan geçer; bütün metinler `__()` ile
 *      çevrilir (gömülü metin yok, [`05`] §7.3).
 *
 * **Ekran mantığı saf metotlardadır** (`handlePost`, `status`): böylece davranış, HTML
 * üretmeden ölçülebilir. `render()` yalnız bu durumu basar.
 */
final class SettingsPage
{
    const SLUG = 'remotera';

    const ACTION = 'remotera_wp_settings';

    const CAPABILITY = 'manage_options';

    /** @var Credentials */
    private $credentials;

    /** @var Connect */
    private $connect;

    /** @var Outbox */
    private $outbox;

    /** @var Environment */
    private $environment;

    /** @var Heartbeat */
    private $heartbeat;

    /**
     * Kalp atışı **durumunun** deposu.
     *
     * `collect` eylemi vakti gelmemişse istek atmaz ve **dönen durumu yazar**; yazılmazsa
     * her manuel toplama `last_collected`ı boş bırakır ve **tüm** bloklar yeniden toplanır
     * (ölçülen etki: "Collect now" her basışta tam tarama).
     *
     * @var HeartbeatState
     */
    private $heartbeatState;

    /** @var InitialSnapshot */
    private $initialSnapshot;

    /**
     * Son işlemin sonucu — **F8**. `Plugin::handleAdminPost()` dönüş değerini bıraktığı
     * için başarı ve hata ekranda **ayırt edilemiyordu**; sonuç buraya yazılır ve
     * `render()` onu basar.
     *
     * @var array<string, mixed>|null
     */
    private $lastResult;

    /**
     * Başarısız bir bağlanma denemesinde kullanıcının yazdığı panel adresi.
     *
     * Adres kaydedilmediği için alan boşalıyordu: kullanıcı hatayı **yeniden
     * üretemiyordu**. Token **asla** geri basılmaz.
     *
     * @var string
     */
    private $lastPanelUrl = '';

    /** @var UpdateRecovery */
    private $recovery;

    /** @var AgentConfig */
    private $config;

    /**
     * @param Credentials      $credentials
     * @param Connect          $connect
     * @param Outbox           $outbox
     * @param Environment      $environment
     * @param Heartbeat        $heartbeat
     * @param HeartbeatState|null   $heartbeatState
     * @param InitialSnapshot|null  $initialSnapshot
     * @param UpdateRecovery|null   $recovery
     * @param AgentConfig|null      $config
     */
    public function __construct(
        Credentials $credentials,
        Connect $connect,
        Outbox $outbox,
        Environment $environment,
        Heartbeat $heartbeat,
        HeartbeatState $heartbeatState = null,
        InitialSnapshot $initialSnapshot = null,
        $recovery = null,
        AgentConfig $config = null
    ) {
        $this->credentials = $credentials;
        $this->connect = $connect;
        $this->outbox = $outbox;
        $this->environment = $environment;
        $this->heartbeat = $heartbeat;
        $this->heartbeatState = $heartbeatState === null ? new HeartbeatState() : $heartbeatState;
        $this->initialSnapshot = $initialSnapshot === null ? new InitialSnapshot() : $initialSnapshot;
        /*
         * **Güncelleme durumu isteğe bağlıdır (2026-11-20):** izleme sürümünde güncelleme
         * motoru pakette yoktur; o pakette `$this->recovery` null kalır ve "Updates"
         * bölümü hiç çizilmez. Tam ajanda davranış değişmez.
         */
        $this->recovery = $recovery;

        if ($this->recovery === null && Features::hasUpdates()) {
            $this->recovery = new UpdateRecovery();
        }
        $this->config = $config === null ? new AgentConfig() : $config;
    }

    /**
     * WordPress kancaları — yalnız WP tarafı (iş mantığı yukarıda).
     *
     * @return void
     */
    public function register()
    {
        if (! function_exists('add_options_page')) {
            return;
        }

        add_options_page(
            __('Remotera', 'remotera'),
            __('Remotera', 'remotera'),
            self::CAPABILITY,
            self::SLUG,
            array($this, 'render')
        );
    }

    /**
     * POST'u işler.
     *
     * Dönen sonuç **çağıranın** (Plugin) `recordResult()`ine verilir; burada saklanmaz.
     * Böylece "sonuç üretildi ama kimse okumadı" hatası (**F8**) tek bir yerde — çağrı
     * zincirinde — görünür kalır ve `Plugin` seviyesinde testle ölçülür.
     *
     * @param array<string, mixed> $post
     * @return array<string, mixed> `ok`, `code`, `message` (+ `save` için `status`,
     *                              `initial_snapshot_required`)
     */
    public function handlePost(array $post)
    {
        if (! $this->currentUserCanManage()) {
            // Yetkisiz kullanıcı POST ederse **hiçbir** şey yazılmaz; mesaj da bilgi sızdırmaz.
            return array('ok' => false, 'code' => 'capability', 'message' => 'Bu islem icin yetkiniz yok.');
        }

        try {
            // Nonce **zorunlu** ([`04`] §5): başarısızsa WordPress `wp_die` eder ve aşağıdaki
            // satırlar çalışmaz.
            check_admin_referer(self::ACTION);
        } catch (\Throwable $exception) {
            return array('ok' => false, 'code' => 'nonce', 'message' => 'Guvenlik dogrulamasi basarisiz.');
        }

        $action = isset($post['remotera_action']) ? (string) $post['remotera_action'] : '';

        if ($action === 'save') {
            // Başarısız denemede alanı yeniden doldurmak için **hemen** saklanır: hata
            // mesajı görünürken kullanıcı adresi yeniden yazmak zorunda kalmamalı.
            $this->lastPanelUrl = isset($post['panel_url']) ? trim((string) $post['panel_url']) : '';

            $result = $this->connect->attempt(
                isset($post['panel_url']) ? (string) $post['panel_url'] : '',
                isset($post['token']) ? (string) $post['token'] : ''
            );

            if (! empty($result['ok']) && ! empty($result['initial_snapshot_required'])) {
                // Panel `collect.snapshot` komutunu **bilerek kuyruğa almaz** ([`03`] §3.1):
                // ilk tarama ajanın kendi isteğidir. Gönderim burada **yapılmaz** (pahalı
                // tarama admin isteğini bekletirdi); istek kalıcı yazılır ve sonraki
                // zamanlanmış turda yollanır (**F9**).
                $this->initialSnapshot->request();
            }

            return array(
                'ok' => (bool) $result['ok'],
                'code' => (string) $result['code'],
                'message' => (string) $result['message'],
                // **Ekranın gördüğü iki alan korunur:** HTTP durum kodu (F8'in mesajı) ve
                // `initial_snapshot_required` (F9'un tetikleyicisi). Kırpılsalardı hata
                // "HTTP ?" olarak görünür ve ilk tarama hiç istenmezdi.
                'status' => isset($result['status']) ? $result['status'] : null,
                'initial_snapshot_required' => ! empty($result['initial_snapshot_required']),
            );
        }

        if ($action === 'disconnect') {
            $this->connect->disconnect();

            return array('ok' => true, 'code' => 'disconnected', 'message' => 'Baglanti kesildi.');
        }

        if ($action === 'preferences') {
            /*
             * Kaldırma tercihi **bağlantıdan bağımsızdır**: kullanıcı token'ı yeniden
             * yazmak zorunda kalmadan veri politikasını değiştirebilmelidir. Varsayılan
             * `0`dır — eklentiyi silip yeniden kuran kullanıcının bağlantısı korunur.
             */
            if (function_exists('update_option')) {
                update_option('remotera_wp_delete_data', empty($post['delete_data']) ? '0' : '1', false);
            }

            return array('ok' => true, 'code' => 'preferences_saved', 'message' => 'Tercihler kaydedildi.');
        }

        if ($action === 'collect') {
            // **Durum depodan okunur ve geri yazılır:** `last_sent_at = null` ile tick etmek
            // vade kapısını her basışta açardı; `last_collected` yazılmazsa blok aralıkları
            // (300/900/86400 sn) anlamsızlaşır ve her manuel toplama **tüm** blokları
            // yeniden toplardı.
            $state = $this->heartbeatState->load();
            $result = $this->heartbeat->tick($state);
            $this->heartbeatState->save($result['state']);

            return array(
                'ok' => true,
                'code' => $result['skipped'] ? 'collect_skipped' : 'collect_sent',
                'message' => $result['skipped'] ? 'Toplama atlandi.' : 'Toplama gonderildi.',
            );
        }

        return array('ok' => false, 'code' => 'unknown_action', 'message' => 'Bilinmeyen islem.');
    }

    /**
     * İşlemin sonucunu ekranda gösterilmek üzere kaydeder (**F8**).
     *
     * `Plugin::handleAdminPost()` sonucu buraya verir; `render()` bir sonraki basımda
     * başarı ya da hatayı gösterir.
     *
     * @param array<string, mixed> $result
     * @return void
     */
    public function recordResult(array $result)
    {
        $this->lastResult = $result;
    }

    /**
     * Ekranın gösterdiği durum.
     *
     * @return array<string, mixed>
     */
    public function status()
    {
        $sending = $this->heartbeat->sendingState();

        return array(
            'connected' => $this->credentials->isConnected(),
            'panel_url' => $this->credentials->panelUrl(),
            'decryption_error' => $this->credentials->hasDecryptionError(),
            'outbox_count' => $this->outbox->count(),
            'delete_data' => $this->deleteDataOnUninstall(),
            'sending_disabled' => (bool) $sending['disabled'],
            'sending_reason' => $sending['reason'],
            'environment_type' => $this->environment->environmentType(),
            /*
             * A2 · Adım 20: güncelleme bölümü. Yalnız **görünen** değerler taşınır —
             * yarım kalmış bir güncellemenin işareti, zaman bütçesi ve yerel kopya ömrü.
             * Ayrıntı (dosya yolları, paket URL'leri) ekrana **yazılmaz**: sır taşıyabilir
             * ve kullanıcıya bir şey söylemez ([`04`] §10).
             */
            'update_in_progress' => $this->recovery !== null && $this->recovery->state() !== null,
            'max_update_minutes' => (int) round($this->config->maxUpdateDurationSeconds() / 60),
            'archive_keep_hours' => (int) $this->config->archiveKeepHours(),
        );
    }

    /**
     * @return bool
     */
    /**
     * Kaldırmada veri silinsin mi? (Varsayılan **hayır**: token korunur.)
     *
     * @return bool
     */
    private function deleteDataOnUninstall()
    {
        if (! function_exists('get_option')) {
            return false;
        }

        return (bool) get_option('remotera_wp_delete_data', false);
    }

    public function currentUserCanManage()
    {
        if (! function_exists('current_user_can')) {
            return false;
        }

        return (bool) current_user_can(self::CAPABILITY);
    }

    /**
     * Ekranı basar. Çıktı **tamamen** kaçırılmıştır.
     *
     * @return void
     */
    public function render()
    {
        if (! $this->currentUserCanManage()) {
            // Yetkisiz kullanıcıya ekran **hiç** basılmaz (menü zaten gizler, ama doğrudan
            // çağrı da engellenir).
            return;
        }

        $status = $this->status();

        echo '<div class="wrap">';
        echo '<h1>'.esc_html__('Remotera', 'remotera').'</h1>';

        if ($this->lastResult !== null) {
            // **F8:** başarı ve **her** hata kodu kendi çevrilmiş mesajıyla görünür.
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- noticeMarkup() sınıfı ve mesajı kendi içinde esc_html() ile basar.
            echo $this->noticeMarkup($this->lastResult);
        }

        if ($status['sending_disabled']) {
            // Yerel ortam uyarısı ([`03`] §9.3): sebep kodu çekirdekten gelir, **metin** burada.
            echo '<div class="notice notice-warning"><p>'
                .esc_html__('Local environment detected; sending is disabled.', 'remotera')
                .'</p></div>';
        }

        if ($status['decryption_error']) {
            echo '<div class="notice notice-error"><p>'
                .esc_html__('Stored credentials could not be decrypted. Please connect again.', 'remotera')
                .'</p></div>';
        }

        // Alan **başarısız denemede de** dolu kalır: adres kaydedilmediği için boşalırsa
        // kullanıcı hatayı yeniden üretemez.
        $panelUrl = $status['panel_url'] === null ? $this->lastPanelUrl : (string) $status['panel_url'];

        echo '<form method="post">';
        wp_nonce_field(self::ACTION);
        echo '<table class="form-table"><tbody>';
        echo '<tr><th scope="row">'.esc_html__('Status', 'remotera').'</th><td>'
            .($status['connected']
                ? esc_html__('Connected', 'remotera')
                : esc_html__('Not connected', 'remotera'))
            .'</td></tr>';
        echo '<tr><th scope="row"><label for="remotera-panel-url">'.esc_html__('Panel URL', 'remotera').'</label></th>';
        echo '<td><input type="url" id="remotera-panel-url" name="panel_url" value="'
            .esc_attr($panelUrl).'" class="regular-text" /></td></tr>';
        echo '<tr><th scope="row"><label for="remotera-token">'.esc_html__('Site token', 'remotera').'</label></th>';
        echo '<td><input type="text" id="remotera-token" name="token" value="" class="regular-text" autocomplete="off" /></td></tr>';
        echo '<tr><th scope="row">'.esc_html__('Outbox', 'remotera').'</th><td>'
            .esc_html((string) $status['outbox_count']).'</td></tr>';
        echo '</tbody></table>';
        echo '<input type="hidden" name="remotera_action" value="save" />';
        submit_button(__('Save and connect', 'remotera'));
        echo '</form>';

        echo '<form method="post">';
        wp_nonce_field(self::ACTION);
        echo '<input type="hidden" name="remotera_action" value="disconnect" />';
        submit_button(__('Disconnect', 'remotera'), 'secondary');
        echo '</form>';

        echo '<form method="post">';
        wp_nonce_field(self::ACTION);
        echo '<input type="hidden" name="remotera_action" value="collect" />';
        submit_button(__('Collect now', 'remotera'), 'secondary');
        echo '</form>';

        echo '<h2>'.esc_html__('Data', 'remotera').'</h2>';
        echo '<form method="post">';
        wp_nonce_field(self::ACTION);
        echo '<input type="hidden" name="remotera_action" value="preferences" />';
        echo '<p><label><input type="checkbox" name="delete_data" value="1"'
            .($status['delete_data'] ? ' checked="checked"' : '')
            .' /> '.esc_html__('Delete all plugin data when the plugin is uninstalled.', 'remotera').'</label></p>';
        submit_button(__('Save preferences', 'remotera'), 'secondary');
        echo '</form>';

        if (Features::hasUpdates()) {
            echo '<h2>'.esc_html__('Updates', 'remotera').'</h2>';

            if ($status['update_in_progress']) {
                /*
                 * Yarım kalmış güncelleme **gizlenmez**: bir sonraki turda kendiliğinden geri
                 * alınır (spec §5.8) ve kullanıcı bunu bilmelidir — "sessizce eski sürümde
                 * kalmak" en tehlikeli yanlış güven durumudur.
                 */
                echo '<div class="notice notice-warning"><p>'
                    .esc_html__('An update was interrupted; it will be restored on the next run.', 'remotera')
                    .'</p></div>';
            }

            echo '<table class="form-table"><tbody>';
            echo '<tr><th scope="row">'.esc_html__('Update source', 'remotera').'</th><td>'
                .esc_html__('The panel sends signed update commands.', 'remotera')
                .'</td></tr>';
            echo '<tr><th scope="row">'.esc_html__('Time budget', 'remotera').'</th><td>'
                .esc_html(sprintf(
                    /* translators: %s: number of minutes. */
                    __('%s minutes', 'remotera'),
                    (string) $status['max_update_minutes']
                ))
                .'</td></tr>';
            echo '<tr><th scope="row">'.esc_html__('Staging copies kept', 'remotera').'</th><td>'
                .esc_html(sprintf(
                    /* translators: %s: number of hours. */
                    __('%s hours', 'remotera'),
                    (string) $status['archive_keep_hours']
                ))
                .'</td></tr>';
            echo '</tbody></table>';

            /*
             * **Ajanın kendi güncellemesi (2026-11-20):** bu bölüm yalnız tam ajanda çizilir
             * (izleme sürümünde güncelleme motoru pakette yoktur). Tam ajan WordPress.org'da
             * yayınlanmadığı için kendini panelin imzalı komutuyla günceller.
             */
            echo '<p class="description">'
                .esc_html__('This agent updates through signed commands from your Remotera panel.', 'remotera')
                .'</p>';
        }

        /*
         * Ürün sayfası + sözleşmeler. WordPress.org'dan kuran kullanıcı, koşullara ve
         * veri işleme belgelerine **ekranın içinden** ulaşabilmeli; bağlantılar tek
         * kaynaktan gelir ([`Links`]).
         *
         * `wp_kses_post()` **bilinçli** ikinci kapıdır: `footer()` parçaları zaten
         * `esc_url`/`esc_html` ile kurar, ama WordPress.org Plugin Check özel bir
         * fonksiyonun dönüşünü "kaçırılmamış" sayar (ölçüldü: 1 ERROR). İzinli
         * etiketlerden geçirmek hem sniff'i hem de gerçek savunmayı tatmin eder.
         */
        echo wp_kses_post(Links::footer());

        echo '</div>';
    }

    /**
     * Sonucun **görünen** biçimi: WordPress bildirimi + çevrilmiş mesaj (**F8**).
     *
     * @param array<string, mixed> $result
     * @return string
     */
    private function noticeMarkup(array $result)
    {
        $notice = $this->noticeFor($result);

        return '<div class="notice '.$notice['class'].'"><p>'.esc_html($notice['message']).'</p></div>';
    }

    /**
     * Sonuç kodunu çevrilmiş mesaja ve bildirim sınıfına eşler.
     *
     * **Her** kod ayrı bir metin alır: "bir şeyler ters gitti" demek, kullanıcıya hangi
     * kapının kapandığını (token biçimi mi, adres mi, panel mi) söylemez.
     *
     * @param array<string, mixed> $result
     * @return array{class: string, message: string}
     */
    private function noticeFor(array $result)
    {
        $code = isset($result['code']) ? (string) $result['code'] : '';

        if ($code === 'connected') {
            if (! empty($result['initial_snapshot_required'])) {
                // Panel `collect.snapshot` kuyruğa **almaz**; ilk taramayı ajan kendisi
                // gönderir ([`03`] §3.1). Kullanıcı bunun **ne zaman** olacağını görür.
                return array(
                    'class' => 'notice-info',
                    'message' => __('Connection successful.', 'remotera')
                        .' '.__('The initial snapshot will be sent on the next scheduled run.', 'remotera'),
                );
            }

            return array('class' => 'notice-success', 'message' => __('Connection successful.', 'remotera'));
        }

        if ($code === 'disconnected') {
            return array('class' => 'notice-success', 'message' => __('Disconnected.', 'remotera'));
        }

        if ($code === 'preferences_saved') {
            return array('class' => 'notice-success', 'message' => __('Preferences saved.', 'remotera'));
        }

        if ($code === 'collect_sent') {
            return array('class' => 'notice-success', 'message' => __('Collection sent.', 'remotera'));
        }

        if ($code === 'collect_skipped') {
            return array(
                'class' => 'notice-warning',
                'message' => __('Collection skipped; the data is not due yet.', 'remotera'),
            );
        }

        return array('class' => 'notice-error', 'message' => $this->errorMessage($code, $result));
    }

    /**
     * @param string               $code
     * @param array<string, mixed> $result
     * @return string
     */
    private function errorMessage($code, array $result)
    {
        if ($code === 'invalid_token_format') {
            return __('The site token format is invalid.', 'remotera');
        }

        if ($code === 'invalid_panel_url') {
            return __('The panel URL is invalid.', 'remotera');
        }

        if ($code === 'connect_failed') {
            // Durum kodu **görünür** olmalı: 401 ile 503 aynı şey değildir ve kullanıcı
            // hangisini bildireceğini ancak kodu görerek bilir.
            $status = isset($result['status']) && is_numeric($result['status']) ? (string) (int) $result['status'] : '?';

            /* translators: %s: HTTP status code returned by the panel. */
            return sprintf(__('Could not reach the panel (HTTP %s).', 'remotera'), $status);
        }

        if ($code === 'capability') {
            return __('You do not have permission to perform this action.', 'remotera');
        }

        if ($code === 'nonce') {
            return __('The security check failed. Please try again.', 'remotera');
        }

        if ($code === 'unknown_action') {
            return __('Unknown action.', 'remotera');
        }

        // Tanınmayan kod **uydurulmaz**: eksik veri sağlıklı sayılmaz ([`04`] §7).
        return __('The operation failed.', 'remotera');
    }
}
