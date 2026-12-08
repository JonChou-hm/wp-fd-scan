<?php
/**
 * 卸载清理。
 *
 * 处理三件事：
 *   1. 插件选项
 *   2. 附件上的插件 meta（不动 WordPress 自己的 _wp_attachment_image_alt，
 *      那是用户的正文数据，卸载插件不应该把已确认的 alt 一起抹掉）
 *   3. 审计日志表
 *
 * 第 3 条要谨慎：审计日志是"持续投入"的合规证据，静默删掉不合适。
 * 所以设置页给了开关，**默认删除**（符合卸载插件的常规预期），
 * 需要留证据的用户可以关掉。
 *
 * 多站点：网络启用时要遍历所有站点。
 *
 * @package Altmend
 */

// 直接访问或不是卸载流程，直接退出
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * 清理单个站点的数据。
 */
function altmend_uninstall_site() {
	global $wpdb;

	$settings = get_option( 'altmend_settings', array() );
	$settings = is_array( $settings ) ? $settings : array();

	// 键缺失要按**默认值**处理（默认删除），不能按"不删"处理。
	// 从旧版本升上来的站点不会有这个键，按 false 处理会导致卸载后残留一堆数据。
	$purge = ! array_key_exists( 'purge_on_uninstall', $settings )
		|| ! empty( $settings['purge_on_uninstall'] );

	if ( ! $purge ) {
		// 用户选择保留审计日志。只删设置，其余原样留着。
		delete_option( 'altmend_settings' );
		delete_option( 'altmend_version' );
		return;
	}

	// 1. 选项
	delete_option( 'altmend_settings' );
	delete_option( 'altmend_version' );

	// 2. 附件上的插件 meta。
	//    注意：不删 _wp_attachment_image_alt —— 那是用户的正文数据。
	$meta_keys = array(
		'_altmend_suggestion',
		'_altmend_status',
		'_altmend_flags',
		'_altmend_is_decorative',
		'_altmend_engine',
		'_altmend_generated_at',
		'_altmend_source_hash',
		'_altmend_flag_acknowledged',
	);

	foreach ( $meta_keys as $key ) {
		$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => $key ) );
	}

	// 3. 审计日志表
	// 表名用 %i（标识符占位符，WordPress 6.2+）传入，避免直接拼接。
	$wpdb->query(
		$wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'altmend_audit' )
	);
}

if ( is_multisite() ) {
	$sites = get_sites( array( 'fields' => 'ids', 'number' => 0 ) );
	foreach ( (array) $sites as $site_id ) {
		switch_to_blog( $site_id );
		altmend_uninstall_site();
		restore_current_blog();
	}
} else {
	altmend_uninstall_site();
}
