<?php
/**
 * LLMS.txt Generator.
 *
 * Generates /llms.txt following the llmstxt.org standard so that
 * ChatGPT, Gemini, Perplexity, Copilot, and Claude crawlers can
 * quickly understand the site's purpose and key content.
 *
 * @package Amplest_Autopilot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * LLMS.txt handler.
 */
class Amplest_LLMS_Txt {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'add_rewrite_rule' ) );
		add_filter( 'query_vars', array( $this, 'add_query_var' ) );
		add_action( 'template_redirect', array( $this, 'maybe_output' ), 1 );
	}

	/**
	 * Register the /llms.txt rewrite rule.
	 *
	 * Must also be called explicitly from the activation hook so
	 * flush_rewrite_rules() picks it up on first activation.
	 */
	public function add_rewrite_rule() {
		add_rewrite_rule( '^llms\.txt$', 'index.php?amplest_llms_txt=1', 'top' );
	}

	/**
	 * Register query var.
	 *
	 * @param array $vars Registered query vars.
	 * @return array
	 */
	public function add_query_var( $vars ) {
		$vars[] = 'amplest_llms_txt';
		return $vars;
	}

	/**
	 * Output llms.txt if the request matches.
	 */
	public function maybe_output() {
		if ( ! get_query_var( 'amplest_llms_txt' ) ) {
			return;
		}

		header( 'Content-Type: text/plain; charset=UTF-8' );
		header( 'Cache-Control: public, max-age=3600' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $this->generate();
		exit;
	}

	/**
	 * Build the llms.txt content.
	 *
	 * Format follows https://llmstxt.org/:
	 *   # Title
	 *   > Tagline
	 *   Description paragraph
	 *   ## Section
	 *   - [Link](URL): description
	 *
	 * @return string Plain-text content.
	 */
	private function generate() {
		$lines = array();

		// ── Header ──────────────────────────────────────────────────────────
		$lines[] = '# ' . get_bloginfo( 'name' );
		$lines[] = '';

		$tagline = get_bloginfo( 'description' );
		if ( $tagline ) {
			$lines[] = '> ' . $tagline;
			$lines[] = '';
		}

		// ── About (Organisation description) ────────────────────────────────
		$org_desc = get_option( 'amplest_org_description', '' );
		if ( $org_desc ) {
			$lines[] = $org_desc;
			$lines[] = '';
		}

		// ── Key Pages ────────────────────────────────────────────────────────
		// 固定ページに加えて、公開カスタム投稿タイプのアーカイブも載せる。
		// wp-sitemap.xml も投稿タイプアーカイブを収録しないため、ここに出さないと
		// 「販売物件一覧」「お客さまの声」のような主要ページがどこにも現れない。
		$limit        = 30;
		$excluded_ids = self::excluded_ids( 'page' );
		$total_pages  = max( 0, (int) wp_count_posts( 'page' )->publish - count( $excluded_ids ) );
		$pages        = get_pages( array(
			'post_status'  => 'publish',
			'hierarchical' => 0,
			'number'       => $limit,
			'sort_column'  => 'menu_order',
			'sort_order'   => 'ASC',
			'exclude'      => $excluded_ids,
		) );

		$entries = array();
		foreach ( (array) $pages as $page ) {
			$desc = $page->post_excerpt
				? wp_strip_all_tags( $page->post_excerpt )
				: wp_trim_words( wp_strip_all_tags( $page->post_content ), 20, '' );
			$entries[] = array(
				'title' => $page->post_title,
				'link'  => get_permalink( $page ),
				'desc'  => $desc,
			);
		}

		foreach ( self::archive_entries() as $archive ) {
			$entries[] = $archive;
		}

		if ( ! empty( $entries ) ) {
			$heading  = '## Key Pages';
			$heading .= $total_pages > $limit ? ' (' . $limit . ' of ' . $total_pages . ')' : '';
			$lines[]  = $heading;
			$lines[]  = '';
			foreach ( $entries as $entry ) {
				$line = '- [' . $entry['title'] . '](' . $entry['link'] . ')';
				if ( $entry['desc'] ) {
					$line .= ': ' . $entry['desc'];
				}
				$lines[] = $line;
			}
			$lines[] = '';
		}

		// ── Recent Articles ──────────────────────────────────────────────────
		// 「成約御礼」「年末年始休業のお知らせ」のような定型投稿が大半を占めると
		// サイトの要点が埋もれるため、件数とカテゴリで絞り込めるようにする。
		$recent_limit    = self::recent_limit();
		$excluded_posts  = self::excluded_ids( 'post' );
		$excluded_cats   = self::excluded_category_ids();
		$total_posts     = max( 0, (int) wp_count_posts( 'post' )->publish - count( $excluded_posts ) );

		$post_args = array(
			'post_status'    => 'publish',
			'posts_per_page' => $recent_limit,
			'orderby'        => 'date',
			'order'          => 'DESC',
		);
		if ( ! empty( $excluded_posts ) ) {
			$post_args['post__not_in'] = $excluded_posts;
		}
		if ( ! empty( $excluded_cats ) ) {
			$post_args['category__not_in'] = $excluded_cats;
		}
		$posts = get_posts( $post_args );

		if ( ! empty( $posts ) ) {
			$heading  = '## Recent Articles';
			$heading .= $total_posts > $recent_limit ? ' (' . $recent_limit . ' of ' . $total_posts . ')' : '';
			$lines[]  = $heading;
			$lines[]  = '';
			foreach ( $posts as $post ) {
				$desc = $post->post_excerpt
					? wp_strip_all_tags( $post->post_excerpt )
					: wp_trim_words( wp_strip_all_tags( $post->post_content ), 20, '' );
				$line = '- [' . $post->post_title . '](' . get_permalink( $post ) . ')';
				if ( $desc ) {
					$line .= ': ' . $desc;
				}
				$lines[] = $line;
			}
			$lines[] = '';
		}

		return implode( "\n", $lines );
	}

	/** llms.txt から除外する投稿を示す postmeta キー */
	const EXCLUDE_META = '_amplest_llms_exclude';

	/**
	 * llms.txt から除外指定されている投稿IDを返す。
	 *
	 * get_pages() / get_posts() の meta_compare '!=' は、メタ自体が無い投稿も
	 * 落としてしまうため、除外IDを引いてから exclude に渡す形にしている。
	 *
	 * @param string $post_type 対象の投稿タイプ。
	 * @return int[]
	 */
	private static function excluded_ids( $post_type ) {
		$ids = get_posts( array(
			'post_type'        => $post_type,
			'post_status'      => 'publish',
			'fields'           => 'ids',
			'numberposts'      => -1,
			'suppress_filters' => false,
			'meta_key'         => self::EXCLUDE_META,
			'meta_value'       => '1',
		) );
		return is_array( $ids ) ? array_map( 'intval', $ids ) : array();
	}

	/** Recent Articles の件数（1〜100に丸める） */
	private static function recent_limit() {
		$limit = (int) get_option( 'amplest_llms_recent_limit', 30 );
		if ( $limit < 1 ) {
			$limit = 30;
		}
		return min( $limit, 100 );
	}

	/**
	 * 除外カテゴリ設定（カンマ区切りのスラッグまたはID）を term_id の配列にする。
	 *
	 * @return int[]
	 */
	private static function excluded_category_ids() {
		$raw = (string) get_option( 'amplest_llms_recent_exclude_cats', '' );
		if ( '' === trim( $raw ) ) {
			return array();
		}
		$ids = array();
		foreach ( array_filter( array_map( 'trim', explode( ',', $raw ) ) ) as $token ) {
			if ( ctype_digit( $token ) ) {
				$ids[] = (int) $token;
				continue;
			}
			$term = get_term_by( 'slug', $token, 'category' );
			if ( $term && ! is_wp_error( $term ) ) {
				$ids[] = (int) $term->term_id;
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * 公開カスタム投稿タイプのアーカイブを Key Pages 用のエントリにして返す。
	 *
	 * 説明文は投稿タイプ登録時の description をそのまま使う。
	 *
	 * @return array<int, array{title:string, link:string, desc:string}>
	 */
	private static function archive_entries() {
		if ( ! get_option( 'amplest_llms_include_cpt_archives', true ) ) {
			return array();
		}

		$entries = array();
		$types   = get_post_types(
			array(
				'public'      => true,
				'has_archive' => true,
			),
			'objects'
		);

		foreach ( $types as $type ) {
			$link = get_post_type_archive_link( $type->name );
			if ( ! $link ) {
				continue;
			}
			$entries[] = array(
				'title' => $type->labels->name,
				'link'  => $link,
				'desc'  => $type->description ? wp_strip_all_tags( $type->description ) : '',
			);
		}

		return $entries;
	}
}
