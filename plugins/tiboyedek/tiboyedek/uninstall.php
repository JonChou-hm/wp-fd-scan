<?php
/**
 * Kaldırma: ayarlar ve zamanlanmış görevler silinir. Yedek dosyaları kullanıcı verisi olduğu için
 * korumalı klasörde kalır (klasör adı da korunur; eklenti yeniden kurulursa yedekler listede görünür).
 *
 * @package TiboYedek
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
delete_option( 'tiboyedek_settings' );
delete_option( 'tiboyedek_last_auto' );
delete_transient( 'tiboyedek_welcome' );
wp_clear_scheduled_hook( 'tiboyedek_scheduled' );
wp_clear_scheduled_hook( 'tiboyedek_cron_continue' );
