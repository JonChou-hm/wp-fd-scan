<?php
/**
 * 附件 alt 的读写入口。所有对 alt 和插件状态的操作都必须走这里。
 *
 * 关键约束：**只有用户确认之后才写 _wp_attachment_image_alt**。
 * 默认永远不自动写入 —— 实测 B 类漏内容（占画面 25–30% 的建筑被丢掉）
 * 在护栏上没有任何标记，自动写入会把它静默发布出去。
 *
 * @package Altmend
 */

namespace Altmend;

defined( 'ABSPATH' ) || defined( 'ALTMEND_TESTING' ) || exit;

class Alt_Store {

	const META_SUGGESTION  = '_altmend_suggestion';
	const META_STATUS      = '_altmend_status';
	const META_FLAGS       = '_altmend_flags';
	const META_DECORATIVE  = '_altmend_is_decorative';
	const META_ENGINE      = '_altmend_engine';
	const META_GENERATED   = '_altmend_generated_at';
	const META_SOURCE_HASH = '_altmend_source_hash';
	const META_ACK         = '_altmend_flag_acknowledged';

	/**
	 * 读取当前 alt。WordPress 把它存在 _wp_attachment_image_alt。
	 */
	public static function get_alt( $attachment_id ) {
		return (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );
	}

	public static function get( $attachment_id, $key, $default = '' ) {
		$value = get_post_meta( $attachment_id, $key, true );
		return ( '' === $value || null === $value ) ? $default : $value;
	}

	public static function set( $attachment_id, $key, $value ) {
		return update_post_meta( $attachment_id, $key, $value );
	}

	/**
	 * 存下模型建议。这一步**不动**真实 alt。
	 */
	public static function save_suggestion( $attachment_id, array $result, $source_hash ) {
		self::set( $attachment_id, self::META_SUGGESTION, $result['alt'] );
		self::set( $attachment_id, self::META_STATUS, 'pending' );
		self::set( $attachment_id, self::META_FLAGS, $result['flags'] );
		self::set( $attachment_id, self::META_DECORATIVE, ( 'DECORATIVE' === $result['type'] ) ? 1 : 0 );
		self::set( $attachment_id, self::META_ENGINE, $result['engine'] );
		self::set( $attachment_id, self::META_GENERATED, time() );
		self::set( $attachment_id, self::META_SOURCE_HASH, $source_hash );
	}

	/**
	 * 用户确认后写入真实 alt。
	 *
	 * @param int    $attachment_id 附件 ID。
	 * @param string $alt           用户最终认可的文本；装饰性图为空字符串。
	 * @param bool   $edited        用户是否改过建议原文。
	 * @return array{old:string,new:string}
	 */
	public static function approve( $attachment_id, $alt, $edited = false ) {
		$old = self::get_alt( $attachment_id );
		update_post_meta( $attachment_id, '_wp_attachment_image_alt', $alt );
		self::set( $attachment_id, self::META_STATUS, $edited ? 'edited' : 'approved' );

		// 一致性：写入了非空 alt 就说明它不是装饰性图片，清掉旧标记。
		// 否则媒体库会显示"已确认：装饰性图片"却带着一段文字 alt。
		if ( '' !== trim( (string) $alt ) ) {
			self::set( $attachment_id, self::META_DECORATIVE, 0 );
		}

		return array(
			'old' => $old,
			'new' => $alt,
		);
	}

	public static function skip( $attachment_id ) {
		self::set( $attachment_id, self::META_STATUS, 'skipped' );
	}

	/** 装饰性判定的人工确认（勾选或取消都要记录）。 */
	public static function confirm_decorative( $attachment_id, $is_decorative ) {
		self::set( $attachment_id, self::META_DECORATIVE, $is_decorative ? 1 : 0 );
	}

	/** 图片文件的内容 hash。没变过就不重复调用模型，省掉一次花钱。 */
	public static function source_hash( $path ) {
		return is_readable( $path ) ? substr( hash_file( 'sha256', $path ), 0, 16 ) : '';
	}

	/**
	 * 这张图现在需不需要处理？
	 *
	 * 这是成本控制的第一道闸。判断依据是**图片文件本身有没有变过**，
	 * 而不是状态 —— 这一点是集成测试发现的：一开始按状态判断（approved/edited/skipped 才跳过），
	 * 结果 pending 状态的图每次点生成都会重新调用模型，用户每点一次就多花一次钱。
	 *
	 * 现在只要文件没变且已经有过建议，就直接跳过。要强制重新生成得显式传 force。
	 */
	public static function needs_work( $attachment_id, $path ) {
		$stored = self::get( $attachment_id, self::META_SOURCE_HASH );
		if ( ! $stored || $stored !== self::source_hash( $path ) ) {
			return true;   // 图片变过，或从来没处理过
		}
		$has_suggestion = '' !== (string) self::get( $attachment_id, self::META_SUGGESTION );
		$is_decorative  = '1' === (string) self::get( $attachment_id, self::META_DECORATIVE );
		return ! ( $has_suggestion || $is_decorative );
	}
}
