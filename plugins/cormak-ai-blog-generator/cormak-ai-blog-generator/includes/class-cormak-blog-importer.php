<?php
/**
 * Turns finished Cormak articles into WordPress posts: content (as blocks),
 * excerpt, slug, category, tags, cover image, SEO meta and the schedule.
 *
 * @package CormakBlog
 */

defined( 'ABSPATH' ) || exit;

/**
 * Article → post. Idempotent per Cormak article id.
 */
class Cormak_Blog_Importer {

	const META_ARTICLE     = '_cormak_blog_article';
	const META_JOB         = '_cormak_blog_job';
	const META_FAQ         = '_cormak_blog_faq';
	const META_DESCRIPTION = '_cormak_blog_meta_description';
	const META_SEO_TITLE   = '_cormak_blog_seo_title';
	const OPTION_LAST_SLOT = 'cormak_blog_last_slot';
	const EXPORT_CHUNK     = 10;

	/** Post already created from this article (any status, including trash), or 0. */
	public static function post_for_article( $article_id ) {
		$found = get_posts(
			array(
				'post_type'        => 'any',
				'post_status'      => array( 'any', 'trash', 'auto-draft' ),
				'posts_per_page'   => 1,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => true, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- Idempotency must also find posts hidden by language filters.
				'meta_key'         => self::META_ARTICLE, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One bounded lookup by the plugin's own meta key for idempotency.
				'meta_value'       => (string) $article_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Exact article-id match, at most one post returned.
			)
		);
		return $found ? (int) $found[0] : 0;
	}

	/** Local posts for many articles: article id → post summary. */
	public static function local_posts( array $article_ids ) {
		$out = array();
		$ids = array_values( array_filter( array_map( 'strval', $article_ids ) ) );
		if ( ! $ids ) {
			return $out;
		}
		$posts = get_posts(
			array(
				'post_type'        => 'any',
				'post_status'      => array( 'any', 'trash' ),
				'posts_per_page'   => count( $ids ),
				'no_found_rows'    => true,
				'suppress_filters' => true, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- Match this batch across all site languages to prevent duplicate imports.
				'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded by the article ids of one batch (≤ 50).
					array(
						'key'     => self::META_ARTICLE,
						'value'   => $ids,
						'compare' => 'IN',
					),
				),
			)
		);
		foreach ( $posts as $post ) {
			$article = (string) get_post_meta( $post->ID, self::META_ARTICLE, true );
			$out[ $article ] = self::summary( $post );
		}
		return $out;
	}

	public static function summary( WP_Post $post ) {
		return array(
			'post_id'   => $post->ID,
			'status'    => $post->post_status,
			'date'      => 'future' === $post->post_status ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $post->post_date_gmt . ' UTC' ) ) : '',
			'edit_url'  => current_user_can( 'edit_post', $post->ID ) ? get_edit_post_link( $post->ID, 'raw' ) : '',
			'view_url'  => 'trash' === $post->post_status ? '' : get_permalink( $post ),
			'title'     => get_the_title( $post ),
			'thumbnail' => (bool) get_post_thumbnail_id( $post ),
		);
	}

	/**
	 * Import finished articles. Already imported ones are reported, not repeated.
	 *
	 * @param string[] $article_ids Cormak article ids.
	 * @param array    $options     Cormak_Blog_Settings::import_options() result.
	 * @param int      $user_id     Author when the options name none.
	 * @return array article id → result.
	 */
	public static function import_many( array $article_ids, array $options, $user_id ) {
		$results = array();
		if ( ! Cormak_Blog_Settings::can_import( $options, $user_id ) ) {
			foreach ( $article_ids as $id ) {
				$results[ $id ] = array( 'result' => 'failed', 'error' => 'forbidden' );
			}
			return $results;
		}
		$pending = array();
		foreach ( array_unique( $article_ids ) as $id ) {
			$post_id = self::post_for_article( $id );
			if ( $post_id ) {
				$results[ $id ] = array(
					'result' => 'exists',
					'post'   => self::summary( get_post( $post_id ) ),
				);
			} else {
				$pending[] = $id;
			}
		}
		$imported = array();
		foreach ( array_chunk( $pending, self::EXPORT_CHUNK ) as $chunk ) {
			$response = Cormak_Blog_Client::call(
				array(
					'action'      => 'export',
					'article_ids' => $chunk,
				),
				60
			);
			if ( is_wp_error( $response ) || 200 !== $response['status'] ) {
				$code = is_wp_error( $response ) ? $response->get_error_message() : (string) ( $response['body']['error'] ?? 'export_failed' );
				foreach ( $chunk as $id ) {
					$results[ $id ] = array(
						'result' => 'failed',
						'error'  => sanitize_key( $code ),
					);
				}
				continue;
			}
			$by_id = array();
			foreach ( (array) ( $response['body']['articles'] ?? array() ) as $article ) {
				if ( is_array( $article ) && ! empty( $article['id'] ) ) {
					$by_id[ (string) $article['id'] ] = $article;
				}
			}
			foreach ( $chunk as $id ) {
				if ( empty( $by_id[ $id ]['content'] ) ) {
					$results[ $id ] = array(
						'result' => 'failed',
						'error'  => 'article_not_ready',
					);
					continue;
				}
				$done = self::import_one( $by_id[ $id ], $options, $user_id );
				if ( is_wp_error( $done ) ) {
					$results[ $id ] = array(
						'result' => 'failed',
						'error'  => sanitize_key( $done->get_error_message() ),
					);
					continue;
				}
				$results[ $id ] = array(
					'result'      => 'imported',
					'post'        => self::summary( get_post( $done['post_id'] ) ),
					'image_error' => $done['image_error'],
				);
				$imported[] = array(
					'article_id' => $id,
					'item_id'    => (string) $done['post_id'],
				);
			}
		}
		if ( $imported ) {
			// History on the Cormak side; failure here never undoes the import.
			Cormak_Blog_Client::call(
				array(
					'action'        => 'mark_imported',
					'site'          => self::site_label(),
					'collection_id' => 'wordpress:' . $options['post_type'],
					'items'         => $imported,
				),
				15
			);
		}
		return $results;
	}

	public static function site_label() {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		return substr( $host ? $host : (string) get_bloginfo( 'name' ), 0, 120 );
	}

	// ─── One article ───────────────────────────────────────────────────────

	/** Single-flight lock per article: two tabs or cron + tab never create two posts. */
	private static function lock( $article_id ) {
		$name = 'cormak_blog_lock_' . md5( $article_id );
		if ( add_option( $name, time() + 300, '', 'no' ) ) {
			return $name;
		}
		$held = (int) get_option( $name );
		if ( $held && $held < time() ) {
			delete_option( $name );
			return add_option( $name, time() + 300, '', 'no' ) ? $name : '';
		}
		return '';
	}

	/**
	 * @return array{post_id:int,image_error:string}|WP_Error
	 */
	private static function import_one( array $article, array $options, $user_id ) {
		$id   = (string) $article['id'];
		$lock = self::lock( $id );
		if ( ! $lock ) {
			return new WP_Error( 'cormak_busy', 'import_in_progress' );
		}
		try {
			$existing = self::post_for_article( $id );
			if ( $existing ) {
				return array(
					'post_id'     => $existing,
					'image_error' => '',
				);
			}
			$c     = (array) $article['content'];
			$type  = $options['post_type'];
			$title = sanitize_text_field( (string) ( $c['title'] ?? $article['title'] ?? '' ) );
			if ( '' === $title ) {
				return new WP_Error( 'cormak_import', 'title_missing' );
			}
			$html = wp_kses_post( (string) ( $c['content_html'] ?? '' ) );
			if ( $options['internal_links'] && ! empty( $c['internal_links'] ) ) {
				$html = self::add_links( $html, (array) $c['internal_links'] );
			}
			$blocks = $options['blocks'] && function_exists( 'use_block_editor_for_post_type' ) && use_block_editor_for_post_type( $type );
			$author = $options['author'] ? $options['author'] : (int) $user_id;
			$post   = array(
				'post_type'    => $type,
				'post_title'   => $title,
				'post_content' => $blocks ? self::to_blocks( $html ) : $html,
				'post_excerpt' => sanitize_textarea_field( (string) ( $c['excerpt'] ?? '' ) ),
				'post_name'    => wp_unique_post_slug( sanitize_title( (string) ( $c['slug'] ?? $title ) ), 0, 'publish', $type, 0 ),
				'post_author'  => $author,
				'post_status'  => 'draft',
			);
			if ( 'publish' === $options['status'] || 'pending' === $options['status'] ) {
				$post['post_status'] = $options['status'];
			} elseif ( 'schedule' === $options['status'] ) {
				$slot                  = self::next_slot( $options );
				if ( is_wp_error( $slot ) ) {
					return $slot;
				}
				$post['post_status']   = 'future';
				$post['post_date']     = wp_date( 'Y-m-d H:i:s', $slot );
				$post['post_date_gmt'] = gmdate( 'Y-m-d H:i:s', $slot );
			}
			// Publishing needs the author's own right to publish; otherwise it stays a draft.
			if ( in_array( $post['post_status'], array( 'publish', 'future' ), true ) && ( ! user_can( $user_id, get_post_type_object( $type )->cap->publish_posts ) || ! user_can( $author, get_post_type_object( $type )->cap->publish_posts ) ) ) {
				$post['post_status'] = 'pending';
				unset( $post['post_date'], $post['post_date_gmt'] );
			}
			// Publish only after taxonomy, SEO and the cover are saved, so feeds see the complete post.
			$final_status        = $post['post_status'];
			$post['post_status'] = 'draft';
			$post_id = wp_insert_post( wp_slash( $post ), true );
			if ( is_wp_error( $post_id ) ) {
				return new WP_Error( 'cormak_import', 'post_insert_failed' );
			}
			update_post_meta( $post_id, self::META_ARTICLE, $id );
			update_post_meta( $post_id, self::META_JOB, sanitize_text_field( (string) ( $article['job_id'] ?? '' ) ) );
			self::taxonomies( $post_id, $type, $c, $options, $user_id );
			self::seo_meta( $post_id, $c, $options );

			$image_error = '';
			if ( ! empty( $article['image']['url'] ) ) {
				$image_id = self::attach_cover( $post_id, (array) $article['image'], $c, $title );
				if ( is_wp_error( $image_id ) ) {
					$image_error = sanitize_key( $image_id->get_error_message() );
				} elseif ( $options['cover_in_content'] ) {
					$current = get_post_field( 'post_content', $post_id, 'raw' );
					wp_update_post(
						wp_slash(
							array(
								'ID'           => $post_id,
								'post_content' => self::cover_markup( $image_id, $blocks ) . $current,
							)
						)
					);
				}
			} elseif ( ! empty( $article['with_image'] ) ) {
				$image_error = sanitize_key( (string) ( $article['image_error'] ?? 'image_missing' ) );
			}
			if ( 'draft' !== $final_status ) {
				$published = wp_update_post( array( 'ID' => $post_id, 'post_status' => $final_status ), true );
				if ( is_wp_error( $published ) ) {
					return new WP_Error( 'cormak_import', 'post_insert_failed' );
				}
			}
			return array(
				'post_id'     => (int) $post_id,
				'image_error' => $image_error,
			);
		} finally {
			delete_option( $lock );
		}
	}

	private static function taxonomies( $post_id, $type, array $c, array $options, $user_id ) {
		// can_import() already required these capabilities; rechecked here before every write.
		$category = get_taxonomy( 'category' );
		if ( $category && is_object_in_taxonomy( $type, 'category' ) && user_can( $user_id, $category->cap->assign_terms ) ) {
			$term = $options['create_categories'] ? self::term_id( sanitize_text_field( (string) ( $c['category'] ?? '' ) ), $category, $user_id ) : 0;
			if ( ! $term && $options['category'] && term_exists( (int) $options['category'], 'category' ) ) {
				$term = (int) $options['category'];
			}
			if ( $term ) {
				wp_set_post_terms( $post_id, array( $term ), 'category' );
			}
		}
		$tag = get_taxonomy( 'post_tag' );
		if ( $tag && $options['add_tags'] && is_object_in_taxonomy( $type, 'post_tag' ) && user_can( $user_id, $tag->cap->assign_terms ) && ! empty( $c['tags'] ) ) {
			$names = array_slice( array_filter( array_map( 'sanitize_text_field', (array) $c['tags'] ) ), 0, 8 );
			$ids   = array();
			foreach ( $names as $name ) {
				$id = self::term_id( $name, $tag, $user_id );
				if ( $id ) {
					$ids[] = $id;
				}
			}
			if ( $ids ) {
				wp_set_post_terms( $post_id, $ids, 'post_tag' );
			}
		}
	}

	/** Resolve a suggestion after checking assignment. Only term editors can create a missing term. */
	private static function term_id( $name, WP_Taxonomy $taxonomy, $user_id ) {
		if ( '' === $name ) {
			return 0;
		}
		$found = term_exists( $name, $taxonomy->name );
		if ( $found ) {
			return (int) $found['term_id'];
		}
		if ( ! user_can( $user_id, $taxonomy->cap->edit_terms ) ) {
			return 0;
		}
		$created = wp_insert_term( $name, $taxonomy->name );
		if ( is_wp_error( $created ) ) {
			return (int) $created->get_error_data( 'term_exists' );
		}
		return (int) $created['term_id'];
	}

	private static function seo_meta( $post_id, array $c, array $options ) {
		$seo_title   = sanitize_text_field( (string) ( $c['seo_title'] ?? '' ) );
		$description = sanitize_text_field( (string) ( $c['meta_description'] ?? '' ) );
		$keyword     = sanitize_text_field( (string) ( $c['focus_keyword'] ?? '' ) );
		update_post_meta( $post_id, self::META_DESCRIPTION, $description );
		update_post_meta( $post_id, self::META_SEO_TITLE, $seo_title );
		$faq = array();
		foreach ( array_slice( (array) ( $c['faq'] ?? array() ), 0, 8 ) as $item ) {
			if ( is_array( $item ) && ! empty( $item['question'] ) && ! empty( $item['answer'] ) ) {
				$faq[] = array(
					'question' => sanitize_text_field( (string) $item['question'] ),
					'answer'   => sanitize_textarea_field( (string) $item['answer'] ),
				);
			}
		}
		if ( $faq ) {
			update_post_meta( $post_id, self::META_FAQ, $faq );
		}
		if ( ! $options['seo_meta'] ) {
			return;
		}
		$keys = array(
			'yoast'    => array( '_yoast_wpseo_title', '_yoast_wpseo_metadesc', '_yoast_wpseo_focuskw' ),
			'rankmath' => array( 'rank_math_title', 'rank_math_description', 'rank_math_focus_keyword' ),
			'seopress' => array( '_seopress_titles_title', '_seopress_titles_desc', '_seopress_analysis_target_kw' ),
			'tsf'      => array( '_genesis_title', '_genesis_description', '' ),
		);
		$plugin = Cormak_Blog_Settings::seo_plugin();
		if ( ! isset( $keys[ $plugin ] ) ) {
			return;
		}
		list( $title_key, $description_key, $keyword_key ) = $keys[ $plugin ];
		if ( $seo_title ) {
			update_post_meta( $post_id, $title_key, $seo_title );
		}
		if ( $description ) {
			update_post_meta( $post_id, $description_key, $description );
		}
		if ( $keyword && $keyword_key ) {
			update_post_meta( $post_id, $keyword_key, $keyword );
		}
	}

	/** Next free publication time: one post per interval, first one at the chosen time of day. */
	private static function next_slot( array $options ) {
		$lock = self::lock( '__publication_schedule__' );
		if ( ! $lock ) {
			return new WP_Error( 'cormak_busy', 'import_in_progress' );
		}
		try {
			return self::reserve_slot( $options );
		} finally {
			delete_option( $lock );
		}
	}

	private static function reserve_slot( array $options ) {
		$interval = (int) $options['interval_hours'] * HOUR_IN_SECONDS;
		$now      = time();
		$last     = (int) get_option( self::OPTION_LAST_SLOT, 0 );
		if ( $last && $last + $interval > $now + 5 * MINUTE_IN_SECONDS ) {
			$slot = $last + $interval;
		} else {
			list( $hour, $minute ) = array_map( 'intval', explode( ':', $options['publish_time'] ) );
			$day = new DateTime( 'now', wp_timezone() );
			$day->setTime( $hour, $minute, 0 );
			if ( $day->getTimestamp() <= $now + 5 * MINUTE_IN_SECONDS ) {
				$day->modify( '+1 day' );
			}
			$slot = $day->getTimestamp();
		}
		update_option( self::OPTION_LAST_SLOT, $slot, false );
		return $slot;
	}

	// ─── Cover image ───────────────────────────────────────────────────────

	/** Signed image URLs come from Cormak; plain HTTP only from a local development API. */
	private static function image_url_allowed( $url ) {
		$scheme = wp_parse_url( $url, PHP_URL_SCHEME );
		if ( 'https' === $scheme ) {
			return true;
		}
		$api = wp_parse_url( Cormak_Blog_Client::base() );
		return 'http' === $scheme && isset( $api['host'] ) && wp_parse_url( $url, PHP_URL_HOST ) === $api['host'] && in_array( $api['host'], array( 'localhost', '127.0.0.1' ), true );
	}

	private static function attach_cover( $post_id, array $image, array $c, $title ) {
		$url = (string) $image['url'];
		if ( ! self::image_url_allowed( $url ) ) {
			return new WP_Error( 'cormak_image', 'image_url_rejected' );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$tmp = download_url( $url, 60 );
		if ( is_wp_error( $tmp ) ) {
			return new WP_Error( 'cormak_image', 'image_download_failed' );
		}
		$extensions = array(
			'image/jpeg' => 'jpg',
			'image/png'  => 'png',
			'image/webp' => 'webp',
		);
		$mime = function_exists( 'wp_get_image_mime' ) ? wp_get_image_mime( $tmp ) : (string) ( $image['mime_type'] ?? '' );
		if ( ! isset( $extensions[ $mime ] ) ) {
			wp_delete_file( $tmp );
			return new WP_Error( 'cormak_image', 'image_invalid' );
		}
		$base = sanitize_title( (string) ( $c['slug'] ?? $title ) );
		$file = array(
			'name'     => sanitize_file_name( ( $base ? substr( $base, 0, 70 ) : 'cover' ) . '.' . $extensions[ $mime ] ),
			'tmp_name' => $tmp,
		);
		$attachment_id = media_handle_sideload( $file, $post_id, $title );
		if ( is_wp_error( $attachment_id ) ) {
			wp_delete_file( $tmp );
			return new WP_Error( 'cormak_image', 'image_save_failed' );
		}
		$alt = sanitize_text_field( (string) ( $c['image_alt'] ?? $title ) );
		update_post_meta( $attachment_id, '_wp_attachment_image_alt', $alt ? $alt : $title );
		set_post_thumbnail( $post_id, $attachment_id );
		return (int) $attachment_id;
	}

	private static function cover_markup( $image_id, $blocks ) {
		$src = wp_get_attachment_image_url( $image_id, 'large' );
		$alt = (string) get_post_meta( $image_id, '_wp_attachment_image_alt', true );
		if ( ! $src ) {
			return '';
		}
		$img = '<img src="' . esc_url( $src ) . '" alt="' . esc_attr( $alt ) . '" class="wp-image-' . (int) $image_id . '"/>';
		if ( ! $blocks ) {
			return '<p>' . $img . '</p>';
		}
		return '<!-- wp:image ' . wp_json_encode(
			array(
				'id'              => (int) $image_id,
				'sizeSlug'        => 'large',
				'linkDestination' => 'none',
			)
		) . " -->\n<figure class=\"wp-block-image size-large\">" . $img . "</figure>\n<!-- /wp:image -->\n\n";
	}

	// ─── Content ───────────────────────────────────────────────────────────

	/** Site-relative link from Cormak → absolute URL on this site, or '' when it is not ours. */
	private static function local_url( $url ) {
		$url = (string) $url;
		if ( preg_match( '/[\\\\\x00-\x20]/', $url ) ) {
			return '';
		}
		if ( 0 === strpos( $url, '/' ) && 0 !== strpos( $url, '//' ) ) {
			$home   = wp_parse_url( home_url() );
			$origin = ( $home['scheme'] ?? 'https' ) . '://' . ( $home['host'] ?? '' ) . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );
			return esc_url_raw( $origin . $url );
		}
		$host = wp_parse_url( $url, PHP_URL_HOST );
		return $host && in_array( wp_parse_url( $url, PHP_URL_SCHEME ), array( 'http', 'https' ), true ) && wp_parse_url( home_url(), PHP_URL_HOST ) === $host ? esc_url_raw( $url ) : '';
	}

	/**
	 * Link the suggested anchors to existing posts: first match in a paragraph
	 * or list item that has no link yet, one link per paragraph, up to five.
	 */
	public static function add_links( $html, array $links ) {
		$placed = 0;
		foreach ( array_slice( $links, 0, 5 ) as $link ) {
			$anchor = is_array( $link ) ? trim( (string) ( $link['anchor'] ?? '' ) ) : '';
			$url    = is_array( $link ) ? self::local_url( $link['url'] ?? '' ) : '';
			if ( ! $url || mb_strlen( $anchor ) < 3 ) {
				continue;
			}
			$needle  = '/(?<![\p{L}\p{N}])' . preg_quote( esc_html( $anchor ), '/' ) . '(?![\p{L}\p{N}])/iu';
			$done    = false;
			$updated = preg_replace_callback(
				'/<(p|li)>(.*?)<\/\1>/su',
				static function ( $match ) use ( $needle, $url, &$done ) {
					if ( $done || false !== stripos( $match[2], '<a ' ) ) {
						return $match[0];
					}
					// Match text nodes only: an anchor must never rewrite an HTML attribute.
					$count = 0;
					$parts = wp_html_split( $match[2] );
					foreach ( $parts as $index => $part ) {
						if ( $count || '' === $part || '<' === $part[0] ) {
							continue;
						}
						$parts[ $index ] = preg_replace_callback( $needle, static function ( $hit ) use ( $url ) {
							return '<a href="' . esc_url( $url ) . '">' . $hit[0] . '</a>';
						}, $part, 1, $count );
					}
					$inner = implode( '', $parts );
					if ( ! $count ) {
						return $match[0];
					}
					$done = true;
					return '<' . $match[1] . '>' . $inner . '</' . $match[1] . '>';
				},
				$html
			);
			if ( null !== $updated && $done ) {
				$html = $updated;
				++$placed;
			}
		}
		return $html;
	}

	/**
	 * Cormak article HTML (p, h2–h4, ul/ol/li, blockquote, strong/em, a) → block
	 * markup, so the post opens as normal blocks instead of one Classic block.
	 */
	public static function to_blocks( $html ) {
		if ( '' === trim( $html ) || ! class_exists( 'DOMDocument' ) ) {
			return $html;
		}
		$doc      = new DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$loaded   = $doc->loadHTML( '<?xml encoding="utf-8"?><div>' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		$root = null;
		foreach ( $doc->childNodes as $node ) {
			if ( XML_ELEMENT_NODE === $node->nodeType ) {
				$root = $node;
				break;
			}
		}
		if ( ! $loaded || ! $root ) {
			return $html;
		}
		$out = array();
		foreach ( $root->childNodes as $node ) {
			$block = self::block( $doc, $node );
			if ( '' !== $block ) {
				$out[] = $block;
			}
		}
		return $out ? implode( "\n\n", $out ) : $html;
	}

	private static function inner( DOMDocument $doc, DOMNode $node ) {
		$html = '';
		foreach ( $node->childNodes as $child ) {
			$html .= $doc->saveHTML( $child );
		}
		return trim( $html );
	}

	private static function block( DOMDocument $doc, DOMNode $node ) {
		if ( XML_TEXT_NODE === $node->nodeType ) {
			$text = trim( $node->textContent );
			return '' === $text ? '' : "<!-- wp:paragraph -->\n<p>" . esc_html( $text ) . "</p>\n<!-- /wp:paragraph -->";
		}
		if ( XML_ELEMENT_NODE !== $node->nodeType ) {
			return '';
		}
		$name = strtolower( $node->nodeName );
		switch ( $name ) {
			case 'p':
				$inner = self::inner( $doc, $node );
				return '' === $inner ? '' : "<!-- wp:paragraph -->\n<p>" . $inner . "</p>\n<!-- /wp:paragraph -->";
			case 'h2':
			case 'h3':
			case 'h4':
				$level = (int) substr( $name, 1 );
				$attrs = 2 === $level ? '' : ' {"level":' . $level . '}';
				return '<!-- wp:heading' . $attrs . " -->\n<" . $name . ' class="wp-block-heading">' . self::inner( $doc, $node ) . '</' . $name . ">\n<!-- /wp:heading -->";
			case 'ul':
			case 'ol':
				$items = array();
				foreach ( $node->childNodes as $child ) {
					if ( XML_ELEMENT_NODE === $child->nodeType && 'li' === strtolower( $child->nodeName ) ) {
						$items[] = "<!-- wp:list-item -->\n<li>" . self::inner( $doc, $child ) . "</li>\n<!-- /wp:list-item -->";
					}
				}
				if ( ! $items ) {
					return '';
				}
				$attrs = 'ol' === $name ? ' {"ordered":true}' : '';
				return '<!-- wp:list' . $attrs . " -->\n<" . $name . ' class="wp-block-list">' . implode( '', $items ) . '</' . $name . ">\n<!-- /wp:list -->";
			case 'blockquote':
				$parts = array();
				foreach ( $node->childNodes as $child ) {
					$part = self::block( $doc, $child );
					if ( '' !== $part ) {
						$parts[] = $part;
					}
				}
				return "<!-- wp:quote -->\n<blockquote class=\"wp-block-quote\">" . implode( "\n\n", $parts ) . "</blockquote>\n<!-- /wp:quote -->";
			default:
				return "<!-- wp:html -->\n" . $doc->saveHTML( $node ) . "\n<!-- /wp:html -->";
		}
	}
}
