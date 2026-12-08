<?php
/**
 * 媒体库的 "Alt 状态" 列。
 *
 * 这是免费版的核心钩子：**完全不需要调用模型，装完立刻有结果**。
 * 大多数站点的 alt 早就有，只是很糟 —— 文件名、"image"、关键词堆砌。
 * 这一层只用护栏的正则就能把它们全标出来，零 API 成本。
 *
 * 无障碍要求：状态用**文字**表达，不能只靠颜色。缩略图列也一样。
 *
 * @package Altmend
 */

namespace Altmend;

defined( 'ABSPATH' ) || defined( 'ALTMEND_TESTING' ) || exit;

class Media_Column {

	const COLUMN = 'altmend_alt_status';

	public static function init() {
		add_filter( 'manage_media_columns', array( __CLASS__, 'add_column' ) );
		add_action( 'manage_media_custom_column', array( __CLASS__, 'render_column' ), 10, 2 );
		add_filter( 'media_row_actions', array( __CLASS__, 'row_action' ), 10, 2 );
	}

	public static function add_column( $columns ) {
		// 插在缩略图右边，让状态紧挨着图
		$new = array();
		foreach ( $columns as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'title' === $key ) {
				$new[ self::COLUMN ] = __( 'Alt status', 'altmend' );
			}
		}
		return $new;
	}

	/**
	 * 算出一个附件的状态文案。纯文字，不带颜色语义。
	 */
	public static function status_text( $attachment_id ) {
		$alt   = Alt_Store::get_alt( $attachment_id );
		$flags = Guardrails::audit( $alt );
		$state = Alt_Store::get( $attachment_id, Alt_Store::META_STATUS, 'none' );

		if ( 'approved' === $state || 'edited' === $state ) {
			if ( '1' === (string) Alt_Store::get( $attachment_id, Alt_Store::META_DECORATIVE ) ) {
				return array( __( 'Confirmed: decorative image, alt left empty', 'altmend' ), 'confirmed' );
			}
			return array( __( 'Confirmed', 'altmend' ), 'confirmed' );
		}
		if ( 'pending' === $state ) {
			return array( __( 'Suggestion ready, waiting for review', 'altmend' ), 'pending' );
		}
		if ( in_array( 'missing', $flags, true ) ) {
			return array( __( 'Missing alt text', 'altmend' ), 'missing' );
		}
		if ( $flags ) {
			$labels = array_map( array( Guardrails::class, 'flag_label' ), $flags );
			return array(
				__( 'Existing alt text has issues:', 'altmend' ) . ' ' . implode( ' ', $labels ),
				'problem',
			);
		}
		return array( __( 'OK', 'altmend' ), 'ok' );
	}

	public static function render_column( $column, $attachment_id ) {
		if ( self::COLUMN !== $column ) {
			return;
		}
		list( $text, $kind ) = self::status_text( $attachment_id );

		// 文字 + 一个描述性的 class；不靠颜色单独传达状态
		printf(
			'<span class="altmend-status altmend-status--%s">%s</span>',
			esc_attr( $kind ),
			esc_html( $text )
		);

		if ( 'ok' !== $kind && 'confirmed' !== $kind ) {
			$alt   = Alt_Store::get_alt( $attachment_id );
			echo '<br><code style="font-size:11px;word-break:break-all;">'
				. esc_html( '' === $alt ? __( '(empty)', 'altmend' ) : mb_substr( $alt, 0, 60 ) ) . '</code>';
		}
	}

	/**
	 * 行操作里加一个"扫描"入口，指向设置页，方便从媒体库发现后直接处理。
	 */
	public static function row_action( $actions, $post ) {
		if ( ! current_user_can( 'upload_files' ) ) {
			return $actions;
		}
		list( $text ) = self::status_text( $post->ID );
		$actions['altmend_status'] = '<span style="color:#50575e;">' . esc_html( $text ) . '</span>';
		return $actions;
	}
}
