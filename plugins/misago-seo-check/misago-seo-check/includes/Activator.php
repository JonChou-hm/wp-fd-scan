<?php
namespace CIH\AiBlogAgent;

defined( 'ABSPATH' ) || exit;

/**
 * 無料版の有効化：無料版の表（InnoDB 必須）・AI用の役割・初期設定。
 *
 * 表の名前・設定の名前は、0.7.x（一体版）と同じ aiag_ のまま。0.7.x から引き継ぐときは、
 * 今ある表をそのまま使う（作り直さない）。直販版の表は直販版が作る。
 */
final class Activator {

	const ROLE = 'aiag_agent_role';

	/** 無料版が受け持つ表。 */
	const TABLES = array( 'requests', 'keywords', 'keyword_research', 'logs', 'rank_history', 'counters', 'gsc_daily', 'gsc_days', 'gsc_pages', 'improvements', 'proposals' );

	public static function activate() {
		global $wpdb;

		$version = $wpdb->get_var( 'SELECT VERSION()' );
		if ( stripos( (string) $version, 'mariadb' ) === false && version_compare( (string) $version, '5.7.5', '<' ) ) {
			self::fail( 'MySQL 5.7.5 以上が必要です（現在：' . esc_html( $version ) . '）。' );
		}

		$bad = self::create_tables();
		if ( $bad ) {
			self::fail( '次のテーブルが InnoDB ではないため有効化を止めました：' . esc_html( implode( '、', $bad ) ) . '。サーバー管理者に InnoDB の利用を確認してください。' );
		}

		self::roles();

		add_option( 'aiag_settings', Settings::defaults(), '', false );
		if ( ! get_option( Control::OPTION ) ) {
			add_option( Control::OPTION, array( 'kill' => false, 'auth_epoch' => 1, 'version' => 1, 'changed_at' => Db::now(), 'killed_at' => '' ), '', false );
		}
		update_option( 'aiag_db_version', AIAG_DB_VERSION, false );
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( 'aiag_cron_bing' );
		wp_clear_scheduled_hook( 'aiag_cron_cleanup' );
		// 無料版の定期処理は、Bing の取り込みと古い記録の片付けだけ（Search Console の取り込みは管理者が押したときだけ）。
		// 直販版は WordPress が一緒に止める（Requires Plugins）。
	}

	/**
	 * テーブルを作り（なければ）、すべて InnoDB かを確かめる。
	 *
	 * @return string[] InnoDB でないテーブル
	 */
	public static function create_tables() {
		global $wpdb;
		foreach ( self::schema() as $name => $sql ) {
			$wpdb->query( $wpdb->prepare( $sql, Db::t( $name ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange -- fixed column definitions; the table name is passed with %i.
		}
		$missing = self::add_columns();
		$bad     = array();
		foreach ( self::TABLES as $t ) {
			$engine = $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', Db::t( $t ) ) );
			if ( 'innodb' !== strtolower( (string) $engine ) ) {
				$bad[] = Db::t( $t ) . '（' . ( $engine ? $engine : '作成できません' ) . '）';
			}
		}
		return array_merge( $bad, $missing );
	}

	/**
	 * 有効なまま新しい版に更新されたとき（0.7.x からの引き継ぎも含む）の移行。
	 * 版を上げるのは、すべてのテーブルが InnoDB で作れた後だけ。
	 */
	public static function maybe_upgrade() {
		$cur = (string) get_option( 'aiag_db_version' );
		if ( '' === $cur || version_compare( $cur, AIAG_DB_VERSION, '>=' ) ) {
			return;
		}
		if ( ! Lock::acquire( 'job', 'upgrade', 0 ) ) {
			return;
		}
		try {
			$bad = self::create_tables();
			if ( $bad ) {
				update_option( 'aiag_db_error', implode( '、', $bad ), false );
				return;
			}
			delete_option( 'aiag_db_error' );
			if ( version_compare( $cur, '5', '<' ) ) {
				// 版4で取り込んだ日には、サイト全体の合計とページごとの数字がない。取り込み直してもらう
				global $wpdb;
				$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', Db::t( 'gsc_days' ) ) ); // phpcs:ignore
			}
			if ( version_compare( $cur, '7', '<' ) ) {
				// 版7（0.8.0）：AI の権限を「読む」「提案する」「書く」に分けた。古い aiag_agent を置き換える
				self::roles();
			}
			update_option( 'aiag_db_version', AIAG_DB_VERSION, false );
			Logger::log( 'info', 'system', 'db_upgrade', null, null, 'データベースを版 ' . AIAG_DB_VERSION . ' に更新しました（' . $cur . ' から）' );
		} finally {
			Lock::release( 'job', 'upgrade' );
		}
	}

	/**
	 * 既存の表に足りない列を足す（版3：キーワードの親子と段・版5：日ごとの合計）。何度呼んでも同じ結果。
	 *
	 * @return string[] 足せなかった列
	 */
	private static function add_columns() {
		global $wpdb;
		$missing = array();
		$cols    = array(
			'keywords' => array(
				'parent_id' => 'ADD COLUMN parent_id BIGINT UNSIGNED NULL AFTER kind, ADD KEY parent_id (parent_id)',
				'level'     => 'ADD COLUMN level TINYINT NOT NULL DEFAULT 1 AFTER parent_id',
			),
			'proposals' => array(
				'design' => 'ADD COLUMN design LONGTEXT NULL AFTER note',
			),
			'gsc_days' => array(
				'clicks'      => 'ADD COLUMN clicks INT UNSIGNED NOT NULL DEFAULT 0',
				'impressions' => 'ADD COLUMN impressions INT UNSIGNED NOT NULL DEFAULT 0',
				'position'    => 'ADD COLUMN position DECIMAL(8,2) NULL',
			),
		);
		foreach ( $cols as $table => $defs ) {
			$name = Db::t( $table );
			foreach ( $defs as $col => $ddl ) {
				$has = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = %s', $name, $col ) );
				if ( ! (int) $has ) {
					$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ' . $ddl, $name ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange -- $ddl is a fixed string from the list above.
					$has = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = %s', $name, $col ) );
					if ( ! (int) $has ) {
						$missing[] = $name . '.' . $col . '（列を追加できません）';
					}
				}
			}
		}
		return $missing;
	}

	private static function fail( $msg ) {
		deactivate_plugins( plugin_basename( AIAG_FILE ) );
		wp_die( $msg, 'MISAGO SEO Check', array( 'back_link' => true ) ); // phpcs:ignore
	}

	/**
	 * AI用の役割の権限。
	 * aiag_agent_read（読む）・aiag_agent_propose（提案する）は無料版。aiag_agent_write（書く）は直販版がフィルターで足す。
	 */
	public static function role_caps() {
		return (array) apply_filters(
			'aiag_agent_role_caps',
			array(
				'read'               => true,
				'aiag_agent_read'    => true,
				'aiag_agent_propose' => true,
			)
		);
	}

	public static function roles() {
		remove_role( self::ROLE );
		add_role( self::ROLE, 'MISAGO SEO エージェント', self::role_caps() );
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			$admin->add_cap( 'aiag_manage' );
		}
	}

	private static function schema() {
		global $wpdb;
		$c = $wpdb->get_charset_collate();
		$e = 'ENGINE=InnoDB';
		// 識別キーは大文字・小文字を区別する。文字コードを表全体とそろえる（混在させると wpdb が日本語を含む更新を拒否するため）。
		$bin = ( $wpdb->charset ? $wpdb->charset : 'utf8mb4' ) . '_bin';

		return array(
			'requests' => "CREATE TABLE IF NOT EXISTS %i (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				request_key VARCHAR(64) COLLATE {$bin} NOT NULL,
				actor_id BIGINT UNSIGNED NOT NULL,
				auth_epoch BIGINT UNSIGNED NOT NULL,
				endpoint VARCHAR(191) NOT NULL,
				request_hash CHAR(64) COLLATE {$bin} NOT NULL,
				payload LONGTEXT NULL,
				status VARCHAR(20) NOT NULL,
				post_id BIGINT UNSIGNED NULL,
				reserved TINYINT UNSIGNED NOT NULL DEFAULT 0,
				quota_month CHAR(7) NULL,
				quota_counted TINYINT UNSIGNED NOT NULL DEFAULT 0,
				before_hash CHAR(64) NULL,
				after_hash CHAR(64) NULL,
				response LONGTEXT NULL,
				http_status SMALLINT UNSIGNED NULL,
				created_at DATETIME NOT NULL,
				updated_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY request_key (request_key),
				KEY quota (quota_month, reserved, status),
				KEY status_updated (status, updated_at),
				KEY post_id (post_id)
			) {$e} {$c}",
			'keywords' => "CREATE TABLE IF NOT EXISTS %i (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				search_term VARCHAR(191) NOT NULL,
				term_norm VARCHAR(191) NOT NULL,
				term_hash CHAR(64) COLLATE {$bin} NOT NULL,
				group_key VARCHAR(191) NOT NULL,
				location VARCHAR(64) NOT NULL DEFAULT '',
				device VARCHAR(16) NOT NULL DEFAULT 'all',
				priority TINYINT NULL,
				kind VARCHAR(24) NOT NULL DEFAULT 'other',
				parent_id BIGINT UNSIGNED NULL,
				level TINYINT NOT NULL DEFAULT 1,
				target_post_id BIGINT UNSIGNED NULL,
				tracked TINYINT NOT NULL DEFAULT 0,
				status VARCHAR(16) NOT NULL DEFAULT 'active',
				last_used_at DATETIME NULL,
				source VARCHAR(24) NOT NULL DEFAULT 'admin',
				created_at DATETIME NOT NULL,
				updated_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY term (term_hash, location, device),
				KEY group_key (group_key),
				KEY parent_id (parent_id)
			) {$e} {$c}",
			'keyword_research' => "CREATE TABLE IF NOT EXISTS %i (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				keyword_id BIGINT UNSIGNED NOT NULL,
				candidate VARCHAR(191) NOT NULL,
				kind VARCHAR(16) NOT NULL,
				source VARCHAR(64) NOT NULL,
				found_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				KEY keyword_id (keyword_id),
				KEY found_at (found_at)
			) {$e} {$c}",
			'logs' => "CREATE TABLE IF NOT EXISTS %i (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				level VARCHAR(8) NOT NULL,
				actor VARCHAR(16) NOT NULL,
				actor_id BIGINT UNSIGNED NULL,
				action VARCHAR(64) NOT NULL,
				object_type VARCHAR(24) NULL,
				object_id BIGINT UNSIGNED NULL,
				message TEXT NOT NULL,
				context LONGTEXT NULL,
				created_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				KEY created_at (created_at),
				KEY object (object_type, object_id)
			) {$e} {$c}",
			'rank_history' => "CREATE TABLE IF NOT EXISTS %i (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				keyword_id BIGINT UNSIGNED NOT NULL,
				observed_date DATE NOT NULL,
				engine VARCHAR(16) NOT NULL,
				source VARCHAR(16) NOT NULL,
				location VARCHAR(64) NOT NULL DEFAULT '',
				device VARCHAR(16) NOT NULL DEFAULT 'all',
				position DECIMAL(8,3) NULL,
				target_url TEXT NULL,
				url TEXT NULL,
				impressions BIGINT NULL,
				clicks BIGINT NULL,
				fetch_status VARCHAR(16) NOT NULL,
				fetched_depth SMALLINT NULL,
				aio_shown TINYINT NULL,
				aio_cited TINYINT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY obs (keyword_id, observed_date, engine, source, location, device)
			) {$e} {$c}",
			'counters' => "CREATE TABLE IF NOT EXISTS %i (
				k VARCHAR(100) COLLATE {$bin} NOT NULL,
				n BIGINT UNSIGNED NOT NULL DEFAULT 0,
				expires_at DATETIME NOT NULL,
				PRIMARY KEY (k),
				KEY expires_at (expires_at)
			) {$e} {$c}",
			'gsc_daily' => "CREATE TABLE IF NOT EXISTS %i (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				d DATE NOT NULL,
				query VARCHAR(400) NOT NULL,
				query_hash CHAR(40) COLLATE {$bin} NOT NULL,
				page VARCHAR(1000) NOT NULL,
				page_hash CHAR(40) COLLATE {$bin} NOT NULL,
				post_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
				clicks INT UNSIGNED NOT NULL DEFAULT 0,
				impressions INT UNSIGNED NOT NULL DEFAULT 0,
				position DECIMAL(8,2) NOT NULL DEFAULT 0,
				fetched_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY day_query_page (d, query_hash, page_hash),
				KEY query_day (query_hash, d),
				KEY page_day (page_hash, d)
			) {$e} {$c}",
			'gsc_days' => "CREATE TABLE IF NOT EXISTS %i (
				d DATE NOT NULL,
				status VARCHAR(16) NOT NULL,
				row_count INT UNSIGNED NOT NULL DEFAULT 0,
				fetched_at DATETIME NOT NULL,
				note VARCHAR(191) NOT NULL DEFAULT '',
				clicks INT UNSIGNED NOT NULL DEFAULT 0,
				impressions INT UNSIGNED NOT NULL DEFAULT 0,
				position DECIMAL(8,2) NULL,
				PRIMARY KEY (d)
			) {$e} {$c}",
			'gsc_pages' => "CREATE TABLE IF NOT EXISTS %i (
				d DATE NOT NULL,
				page VARCHAR(1000) NOT NULL,
				page_hash CHAR(40) COLLATE {$bin} NOT NULL,
				post_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
				clicks INT UNSIGNED NOT NULL DEFAULT 0,
				impressions INT UNSIGNED NOT NULL DEFAULT 0,
				position DECIMAL(8,2) NOT NULL DEFAULT 0,
				PRIMARY KEY (d, page_hash),
				KEY page_day (page_hash, d)
			) {$e} {$c}",
			// 改善の提案と記録。before_content などの「反映」の欄に書き込むのは直販版だけ（無料版は［元に戻す］で読むだけ）。
			'improvements' => "CREATE TABLE IF NOT EXISTS %i (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				post_id BIGINT UNSIGNED NOT NULL,
				kind VARCHAR(16) NOT NULL,
				status VARCHAR(16) NOT NULL DEFAULT 'proposed',
				payload LONGTEXT NOT NULL,
				reason TEXT NULL,
				before_content LONGTEXT NULL,
				after_hash CHAR(40) NULL,
				applied_at DATETIME NULL,
				applied_by BIGINT UNSIGNED NULL,
				check_at DATETIME NULL,
				base TEXT NULL,
				result TEXT NULL,
				request_key VARCHAR(64) COLLATE {$bin} NULL,
				actor_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
				decided_by BIGINT UNSIGNED NULL,
				decided_at DATETIME NULL,
				created_at DATETIME NOT NULL,
				updated_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				KEY post_kind (post_id, kind),
				KEY status_check (status, check_at)
			) {$e} {$c}",
			// タイトル案と記事の設計表（0.9.6 で直販版から移した。直販版で作った表はそのまま使い、design の列を足す）
			'proposals' => "CREATE TABLE IF NOT EXISTS %i (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				request_key VARCHAR(64) COLLATE {$bin} NOT NULL,
				title VARCHAR(255) NOT NULL,
				keywords TEXT NOT NULL,
				kind VARCHAR(24) NOT NULL DEFAULT 'attract',
				note TEXT NULL,
				design LONGTEXT NULL,
				status VARCHAR(16) NOT NULL DEFAULT 'proposed',
				actor_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
				post_id BIGINT UNSIGNED NULL,
				used_key VARCHAR(64) COLLATE {$bin} NULL,
				selected_by BIGINT UNSIGNED NULL,
				selected_at DATETIME NULL,
				created_at DATETIME NOT NULL,
				updated_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				KEY status (status),
				KEY request_key (request_key)
			) {$e} {$c}",
		);
	}
}
