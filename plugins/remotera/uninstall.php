<?php
declare(strict_types=1);
/**
 * Kaldırma davranışı ([`04`](../../docs/architecture/04-panel-spec.md) §5; [`03`] §2).
 *
 * **Varsayılan: token KORUNUR.** Kullanıcı eklentiyi bir hata sonrası kaldırıp yeniden
 * kurarsa, token'ı yeniden üretmek panelde **yeni bir site kaydı** açardı; eski kaydın
 * geçmişi (metrik serisi, komut geçmişi, denetim kaydı) öksüz kalırdı. Silme davranışı
 * **Ayarlar → Remotera WP → Data** altındaki onay kutusuyla açılır; WordPress.org
 * incelemesinde veri bırakan eklentiler için aranan kullanıcı kontrolü budur.
 *
 * Onay kutusu işaretliyse ajanın **kendi** seçenekleri silinir: kimlik bilgileri, outbox,
 * yürütme kaydı, zorlanan bloklar, son toplama durumu ve **1.1.x döneminden kalan
 * `remotera_agent_*` anahtarları**. Başka eklentilerin ya da çekirdeğin verisine
 * **dokunulmaz**.
 */

defined('WP_UNINSTALL_PLUGIN') || exit;

$remotera_wp_delete = get_option('remotera_wp_delete_data', false);

if (! $remotera_wp_delete) {
    return;
}

$remotera_wp_suffixes = array(
    'config',
    'credentials',
    'outbox',
    'execution_log',
    'forced_blocks',
    'last_collected',
    'last_sent_at',
    'initial_snapshot_pending',
    'delete_data',
    'legacy_migrated',
    'legacy_notice',
    // 2026-11-20: rastgele çalışma dizini adı ve sertleştirme işaretleri.
    'work_dir',
    'fix_xmlrpc',
);

foreach ($remotera_wp_suffixes as $remotera_wp_suffix) {
    delete_option('remotera_wp_'.$remotera_wp_suffix);
    // 1.2.0 göçü eski anahtarları **silmez** (geri dönüş güvenliği); kaldırmada silinir.
    delete_option('remotera_agent_'.$remotera_wp_suffix);
}

/*
 * **Çalışma dizini de silinir (2026-11-20).** İçinde yedek parçaları ve düz metin
 * veritabanı dökümleri olabilir; "tüm veriyi sil" işaretliyken geride bırakmak, kullanıcının
 * istemediği bir kopyayı diskte bırakırdı. Ad **desenle** doğrulanır: seçenek bozulmuşsa
 * `..` içeren bir yol silinmeye çalışılmaz.
 */
$remotera_wp_work = (string) get_option('remotera_wp_work_dir', '');

if (preg_match('/^remotera-w-[a-f0-9]{16}$/', $remotera_wp_work) === 1) {
    $remotera_wp_uploads = wp_upload_dir(null, false);
    $remotera_wp_base = is_array($remotera_wp_uploads) && ! empty($remotera_wp_uploads['basedir'])
        ? (string) $remotera_wp_uploads['basedir']
        : '';

    if ($remotera_wp_base !== '') {
        $remotera_wp_work_path = rtrim($remotera_wp_base, '/').'/'.$remotera_wp_work;

        if (is_dir($remotera_wp_work_path)) {
            $remotera_wp_iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($remotera_wp_work_path, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );

            foreach ($remotera_wp_iterator as $remotera_wp_item) {
                if ($remotera_wp_item->isDir()) {
                    @rmdir($remotera_wp_item->getPathname());
                } else {
                    @unlink($remotera_wp_item->getPathname());
                }
            }

            @rmdir($remotera_wp_work_path);
        }
    }
}
