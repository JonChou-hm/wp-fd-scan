<?php
/**
 * Pro sayfası "Yedekleme durumu" PARÇASI — AJAX (yedekalma_pro_status) ile
 * yüklenir. render_pro sayfayı bloklamasın diye buraya ayrıldı (yedekalma.com'a giden
 * get_status çağrısı burada, sayfa yüklendikten SONRA yapılır → spinner UX).
 * Beklenen: $pro_status (array|null), $pro_panel_url (string).
 *
 * @package Yedekalma
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
// KART TEK KAYNAKTA: _status-card.php (iki sütun: Yedekleme | Üyelik).
if ( isset( $pro_status ) && is_array( $pro_status ) ) {
	include YEDEKALMA_PLUGIN_DIR . 'admin/views/_status-card.php';
}
?>

<?php
// SON YEDEK LİSTESİ BURADA GÖSTERİLMEZ (2026-08-01): aynı liste "Yedekler" sayfasında
// zaten tam hâliyle (tür, hedef, kaynak, checksum, geri yükleme/indirme) var. Pro sayfasında
// kırpılmış bir kopyasını tutmak iki yerde bakım demekti ve kullanıcıyı yanıltıyordu
// (buradaki 5 satır tümü sanılıyordu).
//
// BUTON KUTUSU DA BURADA DEĞİL: pro.php onu SAYFANIN KENDİSİNDE basar. Bu parça oraya AJAX
// ile eklendiği için ikisi birden basınca aynı iki buton EKRANDA İKİ KEZ çıkıyordu. Kutu
// pro.php'de durmalı — panel ulaşılamayıp bu AJAX hiç dönmese bile buton görünsün.
// Bu dosya artık YALNIZCA durum kartını (yukarıdaki _status-card.php) taşır.
?>
