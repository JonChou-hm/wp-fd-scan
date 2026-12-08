<?php
/**
 * 审计日志。这张表就是合规证据。
 *
 * 法律上真正有价值的是"持续投入的证据"，而不是某一次扫描的结果。
 * Pro 版把它导出成报告，那份报告是可以给律师和客户看的，这也是 Pro 的价值基础。
 *
 * @package Altmend
 */

namespace Altmend;

defined( 'ABSPATH' ) || defined( 'ALTMEND_TESTING' ) || exit;

class Audit_Log {

	const TABLE = 'altmend_audit';

	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . self::TABLE;
	}

	/**
	 * 建表。激活钩子调用；测试环境里由垫片直接建。
	 */
	public static function install() {
		global $wpdb;
		$table   = self::table_name();
		$collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE $table (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			attachment_id BIGINT UNSIGNED NOT NULL,
			action VARCHAR(32) NOT NULL,
			old_alt TEXT NULL,
			new_alt TEXT NULL,
			flags TEXT NULL,
			engine VARCHAR(96) NULL,
			user_id BIGINT UNSIGNED NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY (id),
			KEY attachment_id (attachment_id),
			KEY created_at (created_at)
		) $collate;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/**
	 * 记一条。
	 *
	 * @param int         $attachment_id 附件 ID。
	 * @param string      $action        generated / approved / edited / skipped / flagged / decorative_confirmed。
	 * @param string|null $old_alt       修改前。
	 * @param string|null $new_alt       修改后。
	 * @param array       $flags         当时的护栏标记。
	 * @param string|null $engine        服务商:模型:提示词版本。
	 */
	public static function add( $attachment_id, $action, $old_alt = null, $new_alt = null, array $flags = array(), $engine = null ) {
		global $wpdb;

		$wpdb->insert(
			self::table_name(),
			array(
				'attachment_id' => (int) $attachment_id,
				'action'        => $action,
				'old_alt'       => $old_alt,
				'new_alt'       => $new_alt,
				'flags'         => $flags ? wp_json_encode( $flags ) : null,
				'engine'        => $engine,
				'user_id'       => function_exists( 'get_current_user_id' ) ? get_current_user_id() : 0,
				'created_at'    => current_time( 'mysql' ),
			)
		);
		return $wpdb->insert_id;
	}

	/**
	 * 某个附件的历史。
	 */
	public static function for_attachment( $attachment_id, $limit = 50 ) {
		global $wpdb;
		return $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE attachment_id = %d ORDER BY id DESC LIMIT %d',
				self::table_name(),
				$attachment_id,
				$limit
			),
			ARRAY_A
		);
	}

	/**
	 * 汇总，用于报告导出。
	 */
	public static function summary( $since = null ) {
		global $wpdb;
		if ( $since ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT action, COUNT(*) AS n FROM %i WHERE created_at >= %s GROUP BY action',
					self::table_name(),
					$since
				),
				ARRAY_A
			);
		} else {
			$rows = $wpdb->get_results(
				$wpdb->prepare( 'SELECT action, COUNT(*) AS n FROM %i GROUP BY action', self::table_name() ),
				ARRAY_A
			);
		}
		$out = array();
		foreach ( (array) $rows as $row ) {
			$out[ $row['action'] ] = (int) $row['n'];
		}
		return $out;
	}
}
