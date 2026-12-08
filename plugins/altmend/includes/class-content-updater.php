<?php
/**
 * 把 alt 写回文章内容。
 *
 * 为什么必须有这个类 —— 这是真站点集成测试发现的缺陷：
 *
 *   只写 `_wp_attachment_image_alt` 是不够的。图片区块（core/image 等）是**静态区块**，
 *   它把 alt 存在自己的区块属性里，前台直接输出 post_content 里存下来的那一段 HTML。
 *   实测结果：附件 meta 已经写对，前台渲染出来仍然是 `alt=""`。
 *   用户点了"采纳"、看到"已写入 alt"，但页面上的无障碍问题根本没修。
 *
 * 所以要同时改三处：
 *   1. 区块注释里的 attrs.alt（编辑器读这个）
 *   2. 区块内 HTML 里的 <img alt="...">（前台读这个）
 *   3. 附件 meta（媒体库和以后新插入的图读这个）
 *
 * @package Altmend
 */

namespace Altmend;

defined( 'ABSPATH' ) || defined( 'ALTMEND_TESTING' ) || exit;

class Content_Updater {

	/**
	 * 找出内容里引用了这个附件的文章。
	 *
	 * 用 wp-image-{id} 这个 class 作为线索：WordPress 给每个插入正文的图片都加了这个 class。
	 */
	public static function find_posts_with_attachment( $attachment_id, $limit = 200 ) {
		global $wpdb;
		$needle = '%wp-image-' . (int) $attachment_id . '%';

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts}
				 WHERE post_status IN ('publish','draft','pending','future','private')
				   AND post_type NOT IN ('attachment','revision','nav_menu_item')
				   AND post_content LIKE %s
				 LIMIT %d",
				$needle,
				$limit
			)
		);
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * 把某篇文章里引用该附件的图片 alt 改成新值。
	 *
	 * @return int 改动的图片数量。
	 */
	public static function update_post( $post_id, $attachment_id, $alt ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return 0;
		}
		$original = $post->post_content;
		$count    = 0;

		if ( function_exists( 'parse_blocks' ) && has_blocks( $original ) ) {
			$blocks  = parse_blocks( $original );
			$changed = self::walk_blocks( $blocks, $attachment_id, $alt, $count );
			$content = serialize_blocks( $changed );
		} else {
			// 经典编辑器内容：直接替换带 wp-image-{id} 的 <img>
			$content = self::replace_in_html( $original, $attachment_id, $alt, $count );
		}

		if ( $content !== $original ) {
			wp_update_post(
				array(
					'ID'           => $post_id,
					'post_content' => $content,
				)
			);
		}
		return $count;
	}

	/**
	 * 遍历区块树，改掉引用该附件的图片。
	 */
	private static function walk_blocks( array $blocks, $attachment_id, $alt, &$count ) {
		foreach ( $blocks as $i => $block ) {
			$name  = $block['blockName'] ?? '';
			$attrs = $block['attrs'] ?? array();

			if ( 'core/image' === $name && (int) ( $attrs['id'] ?? 0 ) === (int) $attachment_id ) {
				$blocks[ $i ]['attrs']['alt'] = $alt;
				if ( isset( $block['innerHTML'] ) ) {
					$blocks[ $i ]['innerHTML'] = self::replace_in_html( $block['innerHTML'], $attachment_id, $alt, $ignored );
				}
				foreach ( (array) ( $block['innerContent'] ?? array() ) as $k => $chunk ) {
					if ( is_string( $chunk ) ) {
						$blocks[ $i ]['innerContent'][ $k ] = self::replace_in_html( $chunk, $attachment_id, $alt, $ignored );
					}
				}
				$count++;
			}

			if ( 'core/gallery' === $name && ! empty( $attrs['ids'] ) ) {
				$ids = array_map( 'intval', (array) $attrs['ids'] );
				$pos = array_search( (int) $attachment_id, $ids, true );
				if ( false !== $pos ) {
					if ( isset( $blocks[ $i ]['attrs']['images'][ $pos ] ) ) {
						$blocks[ $i ]['attrs']['images'][ $pos ]['alt'] = $alt;
					}
					foreach ( (array) ( $block['innerContent'] ?? array() ) as $k => $chunk ) {
						if ( is_string( $chunk ) ) {
							$blocks[ $i ]['innerContent'][ $k ] = self::replace_in_html( $chunk, $attachment_id, $alt, $ignored );
						}
					}
					$count++;
				}
			}

			if ( ! empty( $block['innerBlocks'] ) ) {
				$blocks[ $i ]['innerBlocks'] = self::walk_blocks( $block['innerBlocks'], $attachment_id, $alt, $count );
			}
		}
		return $blocks;
	}

	/**
	 * 在 HTML 片段里替换 alt 属性。
	 *
	 * 只动带 wp-image-{id} 的那个 <img>，避免误改别的图。
	 */
	public static function replace_in_html( $html, $attachment_id, $alt, &$count = 0 ) {
		$needle = 'wp-image-' . (int) $attachment_id;

		return preg_replace_callback(
			'/<img\b[^>]*>/i',
			static function ( $m ) use ( $needle, $alt, &$count ) {
				$tag = $m[0];
				if ( false === strpos( $tag, $needle ) ) {
					return $tag;   // 不是这一张图
				}
				$esc = esc_attr( $alt );
				if ( preg_match( '/\balt\s*=\s*"[^"]*"/i', $tag ) ) {
					$new = preg_replace( '/\balt\s*=\s*"[^"]*"/i', 'alt="' . $esc . '"', $tag, 1 );
				} elseif ( preg_match( "/\balt\s*=\s*'[^']*'/i", $tag ) ) {
					$new = preg_replace( "/\balt\s*=\s*'[^']*'/i", 'alt="' . $esc . '"', $tag, 1 );
				} else {
					$new = preg_replace( '/<img\b/i', '<img alt="' . $esc . '"', $tag, 1 );
				}
				if ( $new !== $tag ) {
					$count++;
				}
				return $new;
			},
			$html
		);
	}

	/**
	 * 一键把某个附件的 alt 同步到所有引用它的文章。
	 *
	 * 权限：逐篇检查当前用户能不能编辑该文章。审核指出原来的实现
	 * 只检查了 upload_files，那意味着能上传文件的人可以借由"采纳 alt"
	 * 改掉任意引用该图的文章正文——包括别人的文章。
	 *
	 * @param bool $check_caps 是否逐篇做 current_user_can( 'edit_post' ) 检查。测试环境可关。
	 * @return array{posts:int,images:int,skipped:int}
	 */
	public static function sync_attachment( $attachment_id, $alt, $check_caps = true ) {
		$posts   = self::find_posts_with_attachment( $attachment_id );
		$images  = 0;
		$skipped = 0;
		foreach ( $posts as $pid ) {
			if ( $check_caps && ! current_user_can( 'edit_post', $pid ) ) {
				$skipped++;
				continue;
			}
			$images += self::update_post( $pid, $attachment_id, $alt );
		}
		return array(
			'posts'  => count( $posts ) - $skipped,
			'images' => $images,
			'skipped' => $skipped,
		);
	}
}
