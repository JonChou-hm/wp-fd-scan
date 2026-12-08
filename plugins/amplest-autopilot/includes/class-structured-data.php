<?php
/**
 * Structured Data class.
 *
 * Generates and outputs JSON-LD structured data for various schema types
 * to improve AI search engine visibility.
 *
 * @package Amplest_Autopilot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Structured Data handler.
 */
class Amplest_Structured_Data {

	/**
	 * License manager instance.
	 *
	 * @var Amplest_License_Manager
	 */
	private $license;

	/**
	 * Collected schemas for output.
	 *
	 * @var array
	 */
	private $schemas = array();

	/**
	 * テーマ付属の説明文出力を止めたか。止めたページでは、SEO プラグインの説明文が空のときに
	 * テーマの説明文を代わりに渡す（説明文が1つも無くなるのを防ぐ）。
	 *
	 * @var bool
	 */
	private $theme_description_suppressed = false;

	/**
	 * Constructor.
	 *
	 * @param Amplest_License_Manager $license License manager instance.
	 */
	public function __construct( Amplest_License_Manager $license ) {
		// $license is available for plan detection but all local features —
		// JSON-LD injection, FAQ detection, AEO summary, meta tags — are
		// unconditionally enabled regardless of plan or license status.
		$this->license = $license;

		if ( ! is_admin() ) {
			add_action( 'wp_head', array( $this, 'output_jsonld' ), 1 );
			add_action( 'wp_head', array( $this, 'output_meta_tags' ), 2 );
			// v1.7: description / OGP / canonical の標準形式出力（既定OFF）
			add_action( 'wp_head', array( $this, 'output_seo_meta' ), 3 );

			// v1.4: SEO プラグインが入っている場合はその filter 経由で description/title を上書き。
			// 入っていない場合は output_meta_tags() で標準 <meta name="description"> を出力。
			// detect_seo_plugin() は他プラグインの定数を見るため、すべてのプラグインがロード
			// されたあと (plugins_loaded 完了後) に判定して filter を登録する必要がある。
			add_action( 'init', array( $this, 'register_seo_plugin_filters' ), 1 );

			// v1.7.5: テーマ付属の説明文出力が、SEOプラグインや Amplest の説明文と二重に出るのを止める。
			add_action( 'template_redirect', array( $this, 'suppress_duplicate_descriptions' ) );
		}
	}

	/**
	 * テーマ付属プラグインが出す <meta name="description"> を、他に出す主体があるときだけ止める。
	 *
	 * SEO プラグインがいても、ページによっては説明文が空で、タグを出さない（Yoast）か空のまま出す
	 * （All in One SEO）。その場合に VK を止めるだけだと説明文が無くなるため、止めたページでは
	 * filter_seo_description() が VK の説明文を SEO プラグインに渡す。タグは1つのまま中身は残る。
	 *
	 * VK All in One Expansion Unit（Lightning テーマ付属）は、SEO プラグインの有無に関係なく
	 * 本文の先頭を切り取った説明文を wp_head（優先度5）に出す。SEO プラグインや Amplest も
	 * 説明文を出すため、ページに description が2つ並ぶ。検索エンジンや AI がどちらを使うかは
	 * 決まらず、Amplest が直した説明文が効かない（2026-11-17、dennoworks.com の全ページで確認）。
	 *
	 * 他に説明文を出す主体が無いページでは、VK の説明文が唯一の説明文なので残す。
	 */
	public function suppress_duplicate_descriptions() {
		if ( ! function_exists( 'vkExUnit_render_HeadDescription' ) ) {
			return;
		}
		if ( ! self::should_suppress_theme_description(
			self::detect_seo_plugin(),
			$this->get_amplest_description()
		) ) {
			return;
		}
		remove_action( 'wp_head', 'vkExUnit_render_HeadDescription', 5 );
		$this->theme_description_suppressed = true;
	}

	/**
	 * テーマ付属の説明文を止めるべきか。SEO プラグインがいるか、Amplest の説明文があるとき。
	 *
	 * @param string $seo_plugin        detect_seo_plugin() の結果（'' は無し）。
	 * @param string $amplest_description このページに Amplest が適用した説明文。
	 * @return bool
	 */
	public static function should_suppress_theme_description( $seo_plugin, $amplest_description ) {
		return '' !== (string) $seo_plugin || '' !== trim( (string) $amplest_description );
	}

	/**
	 * Detect installed SEO plugin.
	 *
	 * @return string One of 'yoast', 'rank_math', 'aioseo', 'seo_framework', or '' (none).
	 */
	public static function detect_seo_plugin() {
		if ( defined( 'WPSEO_VERSION' ) || class_exists( 'WPSEO_Frontend', false ) ) {
			return 'yoast';
		}
		if ( class_exists( 'RankMath', false ) || defined( 'RANK_MATH_VERSION' ) ) {
			return 'rank_math';
		}
		if ( defined( 'AIOSEO_VERSION' ) || function_exists( 'aioseo' ) ) {
			return 'aioseo';
		}
		if ( defined( 'THE_SEO_FRAMEWORK_VERSION' ) ) {
			return 'seo_framework';
		}
		return '';
	}

	/**
	 * Register filter hooks to override SEO plugin output with Amplest-applied values.
	 *
	 * Behavior matrix:
	 *   - Yoast SEO         → wpseo_metadesc / wpseo_title
	 *   - Rank Math         → rank_math/frontend/description / rank_math/frontend/title
	 *   - All in One SEO    → aioseo_description / aioseo_title
	 *   - SEO Framework     → the_seo_framework_description / the_seo_framework_title_from_generation
	 *   - None              → output_meta_tags() emits standard <meta name="description"> + filters document_title
	 *
	 * In all cases, an Amplest-applied value (if present and non-empty) takes precedence.
	 */
	public function register_seo_plugin_filters() {
		$plugin = self::detect_seo_plugin();

		// accepted_args=2 because Yoast and Rank Math pass a presentation object as the 2nd arg.
		switch ( $plugin ) {
			case 'yoast':
				add_filter( 'wpseo_metadesc', array( $this, 'filter_seo_description' ), 99, 2 );
				add_filter( 'wpseo_title', array( $this, 'filter_seo_title' ), 99, 2 );
				break;
			case 'rank_math':
				add_filter( 'rank_math/frontend/description', array( $this, 'filter_seo_description' ), 99, 2 );
				add_filter( 'rank_math/frontend/title', array( $this, 'filter_seo_title' ), 99, 2 );
				break;
			case 'aioseo':
				add_filter( 'aioseo_description', array( $this, 'filter_seo_description' ), 99, 2 );
				add_filter( 'aioseo_title', array( $this, 'filter_seo_title' ), 99, 2 );
				break;
			case 'seo_framework':
				add_filter( 'the_seo_framework_description', array( $this, 'filter_seo_description' ), 99, 2 );
				add_filter( 'the_seo_framework_title_from_generation', array( $this, 'filter_seo_title' ), 99, 2 );
				break;
			default:
				// No SEO plugin: also override core document title.
				add_filter( 'pre_get_document_title', array( $this, 'filter_document_title' ), 99 );
				break;
		}
	}

	/**
	 * Resolve the current post ID across the various contexts the SEO plugin
	 * filters fire in.
	 *
	 * Yoast 14+ generates its Indexable Presentations outside the main WP_Query
	 * in some code paths, so `is_singular()` / global `$post` are not reliable.
	 * We accept an optional presentation object (Yoast passes one as the second
	 * filter arg) and fall back through the various globals.
	 *
	 * @param mixed $presentation Optional presentation object passed by Yoast/Rank Math.
	 * @return int Post ID, or 0 if unable to resolve.
	 */
	private function resolve_post_id( $presentation = null ) {
		if ( is_object( $presentation ) ) {
			// Yoast: $presentation->source is the WP_Post for singular pages.
			if ( isset( $presentation->source ) && is_object( $presentation->source ) && isset( $presentation->source->ID ) ) {
				return (int) $presentation->source->ID;
			}
			if ( isset( $presentation->model ) && isset( $presentation->model->object_id ) && ( ! isset( $presentation->model->object_type ) || $presentation->model->object_type === 'post' ) ) {
				return (int) $presentation->model->object_id;
			}
		}
		if ( function_exists( 'is_singular' ) && is_singular() ) {
			global $post;
			if ( $post && ! empty( $post->ID ) ) {
				return (int) $post->ID;
			}
		}
		// アーカイブでは queried object がタームやユーザーで、その ID は投稿 ID ではない。
		// そのまま get_post_meta() に渡すと、同じ番号の別の投稿の値を読んでしまう。
		$obj = function_exists( 'get_queried_object' ) ? get_queried_object() : null;
		return ( $obj instanceof WP_Post ) ? (int) $obj->ID : 0;
	}

	/**
	 * Get Amplest-applied meta description for the resolved post (or empty string).
	 *
	 * @param mixed $presentation Optional presentation object (Yoast / Rank Math pass this).
	 * @return string
	 */
	private function get_amplest_description( $presentation = null ) {
		return $this->get_applied_value( '_amplest_meta_description', $presentation );
	}

	/**
	 * 適用済みの値を、投稿メタ → 投稿ではないページの保存先の順に引く。
	 *
	 * トップ（ブログ一覧）やアーカイブに適用した値は投稿メタに入らない
	 * （Amplest_Page_Overrides を参照）。
	 *
	 * @param string $field
	 * @param mixed  $presentation
	 * @return string
	 */
	private function get_applied_value( $field, $presentation = null ) {
		$post_id = $this->resolve_post_id( $presentation );
		if ( $post_id > 0 ) {
			$value = get_post_meta( $post_id, $field, true );
			if ( is_string( $value ) && '' !== $value ) {
				return $value;
			}
		}
		if ( ! is_singular() && class_exists( 'Amplest_Page_Overrides' ) ) {
			$value = Amplest_Page_Overrides::current( $field );
			return is_string( $value ) ? $value : '';
		}
		return '';
	}

	/**
	 * Get Amplest-applied meta title for the resolved post (or empty string).
	 *
	 * @param mixed $presentation Optional presentation object.
	 * @return string
	 */
	private function get_amplest_title( $presentation = null ) {
		return $this->get_applied_value( '_amplest_meta_title', $presentation );
	}

	/**
	 * Filter callback for SEO plugin description hooks.
	 *
	 * @param string $description  The original description.
	 * @param mixed  $presentation Optional presentation object (Yoast / Rank Math).
	 * @return string Amplest-applied description if set, otherwise the original.
	 */
	public function filter_seo_description( $description, $presentation = null ) {
		$theme = '';
		if ( $this->theme_description_suppressed && function_exists( 'veu_get_page_description' ) ) {
			$theme = (string) veu_get_page_description();
		}
		return self::resolve_seo_description(
			$this->get_amplest_description( $presentation ),
			$description,
			$theme
		);
	}

	/**
	 * SEO プラグインに渡す説明文を決める。
	 * Amplest の値 → SEO プラグインの値 → 止めたテーマの説明文 の順に、空でない最初のもの。
	 *
	 * @param string $amplest     Amplest が適用した説明文。
	 * @param mixed  $seo_value   SEO プラグインが出そうとしている説明文。
	 * @param string $theme_value 出力を止めたテーマの説明文（止めていなければ空）。
	 * @return mixed
	 */
	public static function resolve_seo_description( $amplest, $seo_value, $theme_value ) {
		if ( '' !== trim( (string) $amplest ) ) {
			return $amplest;
		}
		if ( '' !== trim( (string) $seo_value ) ) {
			return $seo_value;
		}
		if ( '' !== trim( (string) $theme_value ) ) {
			return $theme_value;
		}
		return $seo_value;
	}

	/**
	 * Filter callback for SEO plugin title hooks.
	 *
	 * @param string $title        The original title.
	 * @param mixed  $presentation Optional presentation object.
	 * @return string Amplest-applied title if set, otherwise the original.
	 */
	public function filter_seo_title( $title, $presentation = null ) {
		$amplest = $this->get_amplest_title( $presentation );
		return $amplest !== '' ? $amplest : $title;
	}

	/**
	 * Filter callback for core pre_get_document_title (only used when no SEO plugin is present).
	 *
	 * @param string $title The current document title.
	 * @return string
	 */
	public function filter_document_title( $title ) {
		$amplest = $this->get_amplest_title();
		return $amplest !== '' ? $amplest : $title;
	}

	/**
	 * Detect whether an active SEO plugin already emits BreadcrumbList JSON-LD.
	 *
	 * Conservatively returns true when:
	 *   - Yoast SEO is active AND its breadcrumb feature is enabled, OR
	 *   - Rank Math is active AND its breadcrumb module is loaded, OR
	 *   - All-in-One SEO is active (it always emits breadcrumb JSON-LD).
	 *
	 * Used by add_breadcrumb() to avoid duplicate JSON-LD output.
	 *
	 * @return bool
	 */
	/**
	 * クラウドが実測した「他の出力元が既に出している実体」を返す。
	 *
	 * 定数による判定は知っているSEOプラグイン3種しか見えず、手書きのJSON-LDや
	 * テーマ拡張（VK All in One Expansion Unit など）を取りこぼす。
	 * クラウドは診断でページ全文を取得しているので、そちらの実測を足して判断する。
	 * 値は class-rest-api.php の pull 応答（schema_suppression）で更新される。
	 *
	 * @param string $key organization / website / article / breadcrumb / faq
	 * @return bool
	 */
	public static function cloud_says_suppress( $key ) {
		$map = get_option( 'amplest_schema_suppression', array() );
		return is_array( $map ) && ! empty( $map[ $key ] );
	}

	public static function seo_plugin_emits_breadcrumb() {
		if ( self::cloud_says_suppress( 'breadcrumb' ) ) {
			return true;
		}
		// Yoast SEO: emits BreadcrumbList when "Enable breadcrumbs" is on in settings.
		if ( defined( 'WPSEO_VERSION' ) ) {
			$opts = get_option( 'wpseo_titles' );
			if ( is_array( $opts ) && ! empty( $opts['breadcrumbs-enable'] ) ) {
				return true;
			}
		}
		// Rank Math: bundles a Breadcrumbs module that emits JSON-LD when enabled.
		if ( class_exists( 'RankMath', false ) && function_exists( 'rank_math' ) ) {
			$rm_opts = get_option( 'rank-math-options-general' );
			if ( is_array( $rm_opts ) && ! empty( $rm_opts['breadcrumbs'] ) && $rm_opts['breadcrumbs'] === 'on' ) {
				return true;
			}
		}
		// All-in-One SEO: emits BreadcrumbList JSON-LD by default in v4+.
		if ( defined( 'AIOSEO_VERSION' ) || function_exists( 'aioseo' ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Detect whether an active SEO plugin already emits Organization / WebSite JSON-LD.
	 *
	 * Yoast / Rank Math / All-in-One SEO all publish a schema @graph that contains
	 * an Organization (or Person) node and a WebSite node, using the same
	 * `#organization` / `#website` fragment ids we use. Emitting ours as well
	 * produces two conflicting definitions of the same entity.
	 *
	 * Observed in the field with All in One SEO 5.x: both it and this plugin
	 * emitted a node with `@id` ending in `/#organization`.
	 *
	 * @return bool
	 */
	public static function seo_plugin_emits_organization() {
		if ( self::cloud_says_suppress( 'organization' ) ) {
			return true;
		}
		if ( defined( 'WPSEO_VERSION' ) ) {
			return true;
		}
		if ( class_exists( 'RankMath', false ) && function_exists( 'rank_math' ) ) {
			return true;
		}
		if ( defined( 'AIOSEO_VERSION' ) || function_exists( 'aioseo' ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Detect whether an active SEO plugin already emits Article / BlogPosting JSON-LD
	 * for the current post.
	 *
	 * Yoast, Rank Math and All in One SEO all describe a post as Article or
	 * BlogPosting inside their own @graph. Emitting ours as well leaves the page
	 * with two nodes describing the same article.
	 *
	 * @return bool
	 */
	public static function seo_plugin_emits_article() {
		if ( self::cloud_says_suppress( 'article' ) ) {
			return true;
		}
		if ( defined( 'WPSEO_VERSION' ) ) {
			return true;
		}
		if ( class_exists( 'RankMath', false ) && function_exists( 'rank_math' ) ) {
			return true;
		}
		if ( defined( 'AIOSEO_VERSION' ) || function_exists( 'aioseo' ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Output meta tags written by the apply-fix REST endpoint.
	 *
	 * Behavior:
	 *   - If a known SEO plugin is active: do nothing here (the filter callbacks
	 *     register_seo_plugin_filters() registered will already substitute the value
	 *     inside that plugin's own <meta> output, avoiding duplicate tags).
	 *   - If no SEO plugin is detected: output a standard <meta name="description"> tag.
	 *
	 * The legacy `amplest:description` / `amplest:title` tags are no longer emitted;
	 * they had no SEO effect and only added noise to <head>.
	 */
	public function output_meta_tags() {
		// When an SEO plugin is active, we override via filters above. Avoid duplicate tags.
		if ( self::detect_seo_plugin() !== '' ) {
			return;
		}

		// トップ（ブログ一覧）・アーカイブ:
		// 標準出力（amplest_enable_meta_output）が ON なら output_seo_meta() が
		// description を出すので任せる。OFF のときは、適用した説明文だけを出す。
		if ( ! is_singular() ) {
			if ( get_option( 'amplest_enable_meta_output', false ) ) {
				return;
			}
			$applied = $this->get_amplest_description();
			if ( '' !== $applied ) {
				echo '<meta name="description" content="' . esc_attr( $applied ) . '" />' . "\n";
			}
			return;
		}

		$description = $this->get_amplest_description();

		// Amplestが適用した値が無いページは、これまで description が出ていなかった。
		// 本文から作った要約でも「無い」よりAI検索の要約品質は上がるため、
		// 明示的にONにした場合だけ補う（既定は従来どおり出さない）。
		if ( '' === $description && get_option( 'amplest_enable_meta_output', false ) ) {
			$description = self::fallback_description();
		}

		if ( $description !== '' ) {
			echo '<meta name="description" content="' . esc_attr( $description ) . '" />' . "\n";
		}
	}

	/**
	 * description / OGP / canonical を標準形式で出力する（既定OFF）。
	 *
	 * SEOプラグインが入っていないサイトでは、これらを出す主体が誰もいない。
	 * テーマに実装させるとクライアントごとに品質がばらつくうえ、OEM運用では
	 * 制作会社が別・改修予算が無い等でテーマに手を入れられない案件が多い。
	 *
	 * 方針は「テーマが出していないものを後から足す」だけに留める。既に出ている
	 * ものを書き換えるには出力バッファでの全文置換が要り、全ページに影響し、
	 * テーマ更新で破綻し、"停止すれば完全復旧" という安全弁を失うため踏み込まない。
	 */
	public function output_seo_meta() {
		if ( ! get_option( 'amplest_enable_meta_output', false ) ) {
			return;
		}

		// SEOプラグインがいるならそちらの担当。二重に出さない。
		if ( self::detect_seo_plugin() !== '' ) {
			return;
		}

		$url = self::resolve_canonical_url();

		// WPコアの rel_canonical は個別ページにしか出ない。
		// 欠けるのはアーカイブ側なので、そこだけ補う。
		if ( '' !== $url && ! is_singular() ) {
			echo '<link rel="canonical" href="' . esc_url( $url ) . '" />' . "\n";
		}

		$title = self::resolve_og_title();
		if ( '' !== $title ) {
			echo '<meta property="og:title" content="' . esc_attr( $title ) . '" />' . "\n";
		}

		$description = $this->get_amplest_description();
		if ( '' === $description ) {
			$description = self::fallback_description();
		}
		if ( '' !== $description ) {
			// output_meta_tags() は個別ページしか見ないので、アーカイブ側はここで出す
			if ( ! is_singular() ) {
				echo '<meta name="description" content="' . esc_attr( $description ) . '" />' . "\n";
			}
			echo '<meta property="og:description" content="' . esc_attr( $description ) . '" />' . "\n";
		}

		if ( '' !== $url ) {
			echo '<meta property="og:url" content="' . esc_url( $url ) . '" />' . "\n";
		}
		echo '<meta property="og:type" content="' . ( is_singular( 'post' ) ? 'article' : 'website' ) . '" />' . "\n";
		echo '<meta property="og:site_name" content="' . esc_attr( get_bloginfo( 'name' ) ) . '" />' . "\n";

		$image = self::resolve_og_image();
		if ( '' !== $image ) {
			echo '<meta property="og:image" content="' . esc_url( $image ) . '" />' . "\n";
			echo '<meta name="twitter:card" content="summary_large_image" />' . "\n";
		} else {
			echo '<meta name="twitter:card" content="summary" />' . "\n";
		}
	}

	/** 現在のURL（ページネーション込み）。判定できなければ空文字 */
	private static function resolve_canonical_url() {
		if ( is_singular() ) {
			$id = get_queried_object_id();
			return $id ? (string) get_permalink( $id ) : '';
		}
		if ( is_front_page() || is_home() ) {
			$paged = (int) get_query_var( 'paged' );
			return $paged > 1 ? (string) get_pagenum_link( $paged ) : (string) home_url( '/' );
		}
		if ( is_post_type_archive() ) {
			$link = get_post_type_archive_link( (string) get_query_var( 'post_type' ) );
			return $link ? self::with_page( $link ) : '';
		}
		if ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term && ! is_wp_error( $term ) && isset( $term->term_id ) ) {
				$link = get_term_link( $term );
				return is_wp_error( $link ) ? '' : self::with_page( (string) $link );
			}
		}
		if ( is_date() || is_author() ) {
			$paged = (int) get_query_var( 'paged' );
			return $paged > 1 ? (string) get_pagenum_link( $paged ) : '';
		}
		return '';
	}

	/** ページ送り中なら2ページ目以降のURLを返す */
	private static function with_page( $base ) {
		$paged = (int) get_query_var( 'paged' );
		return $paged > 1 ? (string) get_pagenum_link( $paged ) : (string) $base;
	}

	/** og:title 用のタイトル。Amplestが適用した値があればそれを使う */
	private static function resolve_og_title() {
		if ( is_singular() ) {
			$id = get_queried_object_id();
			if ( $id ) {
				$applied = get_post_meta( $id, '_amplest_meta_title', true );
				if ( is_string( $applied ) && '' !== $applied ) {
					return $applied;
				}
				return (string) get_the_title( $id );
			}
		}
		if ( is_post_type_archive() ) {
			return (string) post_type_archive_title( '', false );
		}
		if ( is_category() || is_tag() || is_tax() ) {
			return (string) single_term_title( '', false );
		}
		return (string) get_bloginfo( 'name' );
	}

	/** og:image。アイキャッチ → サイトアイコンの順 */
	private static function resolve_og_image() {
		if ( is_singular() ) {
			$id = get_queried_object_id();
			if ( $id && has_post_thumbnail( $id ) ) {
				$src = get_the_post_thumbnail_url( $id, 'full' );
				if ( $src ) {
					return (string) $src;
				}
			}
		}
		$icon = get_site_icon_url( 512 );
		return $icon ? (string) $icon : '';
	}

	/**
	 * description が未設定のときに本文等から作る要約。
	 *
	 * wp_trim_words() は単語数で数えるため、空白の無い日本語だと本文全体が
	 * そのまま返る。文字数で切る。
	 */
	private static function fallback_description() {
		$source = '';

		if ( is_singular() ) {
			$post = get_post();
			if ( $post instanceof WP_Post ) {
				$source = '' !== (string) $post->post_excerpt
					? (string) $post->post_excerpt
					: (string) $post->post_content;
			}
		} elseif ( is_post_type_archive() ) {
			$obj    = get_queried_object();
			$source = ( $obj && isset( $obj->description ) ) ? (string) $obj->description : '';
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$source = (string) term_description();
		} elseif ( is_front_page() || is_home() ) {
			$source = (string) get_option( 'amplest_org_description', '' );
			if ( '' === $source ) {
				$source = (string) get_bloginfo( 'description' );
			}
		}

		return self::summarize( $source );
	}

	/** タグ・ショートコード・余分な空白を落として120文字に丸める */
	private static function summarize( $text ) {
		if ( '' === (string) $text ) {
			return '';
		}
		$plain = wp_strip_all_tags( strip_shortcodes( (string) $text ), true );
		$plain = trim( preg_replace( '/\s+/u', ' ', $plain ) );
		if ( '' === $plain ) {
			return '';
		}
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $plain, 'UTF-8' ) > 120 ) {
			return mb_substr( $plain, 0, 119, 'UTF-8' ) . '…';
		}
		return $plain;
	}

	/**
	 * Output all applicable JSON-LD structured data.
	 */
	public function output_jsonld() {
		if ( ! get_option( 'amplest_enable_jsonld', true ) ) {
			return;
		}

		// Organization / WebSite は他のSEOプラグインも同じ @id で出力する。
		// 両方出すと同一エンティティの定義が2つになるため、検出したら譲る。
		// 明示的に出したい場合は amplest_force_org_schema を有効にする。
		$skip_org = self::seo_plugin_emits_organization()
			&& ! get_option( 'amplest_force_org_schema', false );

		if ( ! $skip_org ) {
			$this->add_organization();
			// WebSite だけ他が出している構成もあるので個別に見る
			if ( ! self::cloud_says_suppress( 'website' ) ) {
				$this->add_website();
			}
		}

		// Article は記事のみ。
		if ( is_singular( 'post' ) ) {
			global $post;
			// Article も他のSEOプラグインが同じ記事について出力する。
			// 両方出すと同一記事のノードが2つ並ぶため、検出したら譲る
			if ( ! self::seo_plugin_emits_article() ) {
				$this->add_article( $post );
			}
		}

		// FAQ は固定ページにも出す。
		// 以前は is_singular( 'post' ) の中にあったため、固定ページに適用した FAQ は
		// _amplest_faq に保存されるのに一度も出力されなかった。診断は毎回
		// 「FAQPageスキーマが未設定」と出し、同じ提案が繰り返し承認される
		// （アンフィスのトップページで 9/04・9/15・9/24 の3回。いずれも無効）。
		// 自動検出は記事のみのまま（add_faq 内で判定）、固定ページは
		// 明示的に適用した FAQ だけを出す。
		if ( is_singular() ) {
			global $post;
			$this->add_faq( $post );
		}

		// トップ（ブログ一覧）・アーカイブに適用した FAQ
		if ( ! is_singular() ) {
			$this->add_page_faq();
		}

		$this->add_breadcrumb();

		// All plans: AEO summary as hidden structured data if available.
		if ( is_singular() ) {
			global $post;
			$this->add_aeo_summary( $post );
		}

		// 適用した構造化データ（add_structured_data）。
		// 以前は @graph が空のページでは出力前に return しており、
		// Organization を他のプラグインに譲った構成では一度も出なかった。
		if ( is_singular() ) {
			global $post;
			$custom_schema = get_post_meta( $post->ID, '_amplest_custom_schema', true );
		} else {
			$custom_schema = class_exists( 'Amplest_Page_Overrides' )
				? Amplest_Page_Overrides::current( '_amplest_custom_schema' )
				: '';
		}

		if ( empty( $this->schemas ) && empty( $custom_schema ) ) {
			return;
		}

		echo "\n<!-- Amplest Autopilot -->\n";

		if ( ! empty( $this->schemas ) ) {
			// Output as a single script tag with @graph.
			$output = array(
				'@context' => 'https://schema.org',
				'@graph'   => $this->schemas,
			);
			echo '<script type="application/ld+json">';
			echo wp_json_encode( $output, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );
			echo '</script>';
		}

		if ( ! empty( $custom_schema ) && is_string( $custom_schema ) ) {
			echo '<script type="application/ld+json">';
			// $custom_schema was stored via wp_json_encode() after json_decode() validation;
			// re-encoding from the decoded form ensures safe, well-formed JSON output.
			echo wp_json_encode( json_decode( $custom_schema, true ), JSON_UNESCAPED_UNICODE );
			echo '</script>';
		}

		echo "\n<!-- /Amplest Autopilot -->\n";

		// Reset for next page load.
		$this->schemas = array();
	}

	/**
	 * Add Organization schema.
	 */
	private function add_organization() {
		$name = get_option( 'amplest_org_name', '' );
		if ( empty( $name ) ) {
			$name = get_bloginfo( 'name' );
		}

		$schema = array(
			'@type' => 'Organization',
			'@id'   => home_url( '/#organization' ),
			'name'  => $name,
			'url'   => home_url( '/' ),
		);

		$logo = get_option( 'amplest_org_logo', '' );
		if ( ! empty( $logo ) ) {
			$schema['logo'] = array(
				'@type' => 'ImageObject',
				'url'   => $logo,
			);
			$schema['image'] = $logo;
		}

		$description = get_option( 'amplest_org_description', '' );
		if ( ! empty( $description ) ) {
			$schema['description'] = $description;
		}

		$founding_date = get_option( 'amplest_org_founding_date', '' );
		if ( ! empty( $founding_date ) ) {
			$schema['foundingDate'] = $founding_date;
		}

		$address = get_option( 'amplest_org_address', '' );
		if ( ! empty( $address ) ) {
			$schema['address'] = array(
				'@type'          => 'PostalAddress',
				'streetAddress'  => $address,
			);
		}

		$this->schemas[] = $schema;
	}

	/**
	 * Add WebSite schema.
	 */
	private function add_website() {
		$schema = array(
			'@type'         => 'WebSite',
			'@id'           => home_url( '/#website' ),
			'url'           => home_url( '/' ),
			'name'          => get_bloginfo( 'name' ),
			'description'   => get_bloginfo( 'description' ),
			'publisher'     => array(
				'@id' => home_url( '/#organization' ),
			),
			'potentialAction' => array(
				'@type'       => 'SearchAction',
				'target'      => array(
					'@type'        => 'EntryPoint',
					'urlTemplate'  => home_url( '/?s={search_term_string}' ),
				),
				'query-input' => 'required name=search_term_string',
			),
		);

		$language = get_bloginfo( 'language' );
		if ( ! empty( $language ) ) {
			$schema['inLanguage'] = $language;
		}

		$this->schemas[] = $schema;
	}

	/**
	 * Add Article schema for a post.
	 *
	 * @param WP_Post $post Post object.
	 */
	private function add_article( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return;
		}

		$author      = get_userdata( $post->post_author );
		$author_name = $author ? $author->display_name : '';
		$author_url  = $author ? get_author_posts_url( $author->ID ) : '';
		$author_bio  = $author ? get_the_author_meta( 'description', $author->ID ) : '';
		$author_job  = $author ? get_user_meta( $author->ID, 'amplest_job_title', true ) : '';

		// _amplest_author_info が保存されていれば優先して使う
		$amplest_author_info = $author
			? get_user_meta( $author->ID, '_amplest_author_info', true )
			: array();
		if ( is_array( $amplest_author_info ) && ! empty( $amplest_author_info ) ) {
			if ( ! empty( $amplest_author_info['author_name'] ) ) {
				$author_name = $amplest_author_info['author_name'];
			}
			if ( ! empty( $amplest_author_info['bio'] ) ) {
				$author_bio = $amplest_author_info['bio'];
			}
			if ( ! empty( $amplest_author_info['job_title'] ) ) {
				$author_job = $amplest_author_info['job_title'];
			}
		}

		// Author スキーマを構築
		$author_schema = array(
			'@type' => 'Person',
			'name'  => $author_name,
		);
		if ( $author_url ) {
			$author_schema['url'] = $author_url;
		}
		if ( $author_bio ) {
			$author_schema['description'] = wp_strip_all_tags( $author_bio );
		}
		if ( $author_job ) {
			$author_schema['jobTitle'] = $author_job;
		}

		$schema = array(
			'@type'            => 'Article',
			'@id'              => get_permalink( $post ) . '#article',
			'headline'         => get_the_title( $post ),
			'url'              => get_permalink( $post ),
			'datePublished'    => get_the_date( 'c', $post ),
			'dateModified'     => get_the_modified_date( 'c', $post ),
			'mainEntityOfPage' => array(
				'@type' => 'WebPage',
				'@id'   => get_permalink( $post ),
			),
			'author'           => $author_schema,
			'publisher'        => array(
				'@id' => home_url( '/#organization' ),
			),
			'isPartOf'         => array(
				'@id' => home_url( '/#website' ),
			),
		);

		// Featured image.
		$thumbnail_id = get_post_thumbnail_id( $post );
		if ( $thumbnail_id ) {
			$image_data = wp_get_attachment_image_src( $thumbnail_id, 'full' );
			if ( $image_data ) {
				$schema['image'] = array(
					'@type'  => 'ImageObject',
					'url'    => $image_data[0],
					'width'  => $image_data[1],
					'height' => $image_data[2],
				);
			}
		}

		// Word count.
		$word_count = str_word_count( wp_strip_all_tags( $post->post_content ) );
		if ( $word_count > 0 ) {
			$schema['wordCount'] = $word_count;
		}

		// Description from excerpt or meta.
		$description = get_the_excerpt( $post );
		if ( ! empty( $description ) ) {
			$schema['description'] = wp_strip_all_tags( $description );
		}

		// Citations: _amplest_citations が保存されていれば Article JSON-LD の citation に追加。
		// フォーマット: [{"text":"...","url":"...","title":"..."}]
		$citations = get_post_meta( $post->ID, '_amplest_citations', true );
		if ( is_array( $citations ) && ! empty( $citations ) ) {
			$citation_schemas = array();
			foreach ( $citations as $c ) {
				if ( empty( $c['url'] ) ) {
					continue;
				}
				$cite_entry = array(
					'@type' => 'CreativeWork',
					'url'   => esc_url( $c['url'] ),
				);
				if ( ! empty( $c['title'] ) ) {
					$cite_entry['name'] = sanitize_text_field( $c['title'] );
				}
				if ( ! empty( $c['text'] ) ) {
					$cite_entry['description'] = sanitize_text_field( $c['text'] );
				}
				$citation_schemas[] = $cite_entry;
			}
			if ( ! empty( $citation_schemas ) ) {
				$schema['citation'] = $citation_schemas;
			}
		}

		$this->schemas[] = $schema;
	}

	/**
	 * Add FAQPage schema by parsing post content.
	 *
	 * Detects H2/H3 headings followed by paragraph content
	 * and treats them as question-answer pairs.
	 *
	 * @param WP_Post $post Post object.
	 */
	private function add_faq( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return;
		}

		$faq_items = array();

		// First check for manually entered FAQ from meta box.
		$manual_faq = get_post_meta( $post->ID, '_amplest_faq', true );
		if ( ! empty( $manual_faq ) && is_array( $manual_faq ) ) {
			foreach ( $manual_faq as $item ) {
				if ( ! empty( $item['question'] ) && ! empty( $item['answer'] ) ) {
					$faq_items[] = array(
						'@type'          => 'Question',
						'name'           => sanitize_text_field( $item['question'] ),
						'acceptedAnswer' => array(
							'@type' => 'Answer',
							'text'  => wp_kses_post( $item['answer'] ),
						),
					);
				}
			}
		}

		// 手入力があるときは自動検出を走らせない。
		// 両方を1つの FAQPage に連結すると、見出しから機械生成したQ&Aが
		// 手で書いたQ&Aに混ざり、何が出ているのか運用側から追えなくなる。
		$has_manual = ! empty( $faq_items );

		// Auto-detect FAQ from content if enabled.
		// 固定ページは対象にしない。固定ページの見出しはページビルダーの装飾で
		// あることが多く、機械的にQ&A化すると身に覚えのない FAQPage が出る。
		if ( ! $has_manual && is_singular( 'post' ) && get_option( 'amplest_enable_faq_detection', true ) ) {
			$content = $post->post_content;

			// Parse H2/H3 + following paragraph patterns.
			$pattern = '/<h[23][^>]*>\s*(.*?)\s*<\/h[23]>\s*(?:<p[^>]*>\s*(.*?)\s*<\/p>)/is';
			if ( preg_match_all( $pattern, $content, $matches, PREG_SET_ORDER ) ) {
				foreach ( $matches as $match ) {
					$question = wp_strip_all_tags( $match[1] );
					$answer   = wp_strip_all_tags( $match[2] );

					// Only include if the heading looks like a question
					// (ends with ? or contains question-like patterns).
					$is_question = (
						false !== mb_strpos( $question, '?' ) ||
						false !== mb_strpos( $question, "\xEF\xBC\x9F" ) || // Full-width question mark.
						preg_match( '/^(what|how|why|when|where|who|which|can|do|does|is|are|was|were)/i', $question ) ||
						preg_match( '/とは|方法|やり方|仕方|理由|原因|違い|比較|おすすめ|メリット|デメリット/u', $question )
					);

					if ( $is_question && ! empty( $answer ) ) {
						$faq_items[] = array(
							'@type'          => 'Question',
							'name'           => $question,
							'acceptedAnswer' => array(
								'@type' => 'Answer',
								'text'  => $answer,
							),
						);
					}
				}
			}
		}

		if ( empty( $faq_items ) ) {
			return;
		}

		// 同一ページに FAQPage が2つある状態は構造化データとして不正で、
		// リッチリザルトのエラーやスパム判定につながる。
		// breadcrumb / Organization と同じく、既に出している相手がいたら譲る。
		if ( self::cloud_says_suppress( 'faq' ) || self::content_has_faq_jsonld( $post ) ) {
			return;
		}

		$this->schemas[] = array(
			'@type'      => 'FAQPage',
			'@id'        => get_permalink( $post ) . '#faq',
			'mainEntity' => $faq_items,
		);
	}

	/**
	 * トップ（ブログ一覧）・アーカイブに適用した FAQ を FAQPage として出す。
	 */
	private function add_page_faq() {
		if ( ! class_exists( 'Amplest_Page_Overrides' ) ) {
			return;
		}
		$items = Amplest_Page_Overrides::current( '_amplest_faq' );
		if ( empty( $items ) || ! is_array( $items ) || self::cloud_says_suppress( 'faq' ) ) {
			return;
		}

		$faq_items = array();
		foreach ( $items as $item ) {
			if ( ! empty( $item['question'] ) && ! empty( $item['answer'] ) ) {
				$faq_items[] = array(
					'@type'          => 'Question',
					'name'           => sanitize_text_field( $item['question'] ),
					'acceptedAnswer' => array(
						'@type' => 'Answer',
						'text'  => wp_kses_post( $item['answer'] ),
					),
				);
			}
		}
		if ( empty( $faq_items ) ) {
			return;
		}

		$this->schemas[] = array(
			'@type'      => 'FAQPage',
			'@id'        => Amplest_Page_Overrides::current_url() . '#faq',
			'mainEntity' => $faq_items,
		);
	}

	/**
	 * 本文に手書きの FAQPage JSON-LD が埋め込まれているかを見る。
	 *
	 * クラウドの実測（cloud_says_suppress）は前回の診断時点の状態なので、
	 * 診断前に貼られたばかりのものはここで拾う。
	 *
	 * @param WP_Post $post Post object.
	 * @return bool
	 */
	private static function content_has_faq_jsonld( $post ) {
		if ( ! $post instanceof WP_Post || '' === (string) $post->post_content ) {
			return false;
		}
		return 1 === preg_match( '/"@type"\s*:\s*"FAQPage"/i', $post->post_content );
	}

	/**
	 * Add BreadcrumbList schema.
	 *
	 * v1.4: Skips output when a known SEO plugin is active and configured to
	 * emit breadcrumb JSON-LD itself (Yoast / Rank Math / AIOSEO), to avoid
	 * duplicate structured data and the resulting search-console warnings.
	 */
	private function add_breadcrumb() {
		// v1.4: detect competing breadcrumb JSON-LD emitters and skip if present.
		if ( self::seo_plugin_emits_breadcrumb() ) {
			return;
		}

		$items = array();
		$position = 1;

		// Home.
		$items[] = array(
			'@type'    => 'ListItem',
			'position' => $position++,
			'name'     => get_bloginfo( 'name' ),
			'item'     => home_url( '/' ),
		);

		if ( is_singular( 'post' ) ) {
			// Categories.
			$categories = get_the_category();
			if ( ! empty( $categories ) ) {
				// Use the primary (first) category.
				$category = $categories[0];
				$items[]  = array(
					'@type'    => 'ListItem',
					'position' => $position++,
					'name'     => $category->name,
					'item'     => get_category_link( $category->term_id ),
				);
			}

			// Current post.
			$items[] = array(
				'@type'    => 'ListItem',
				'position' => $position++,
				'name'     => get_the_title(),
			);
		} elseif ( is_page() ) {
			global $post;
			// Build ancestor chain for nested pages.
			$ancestors = get_post_ancestors( $post );
			$ancestors = array_reverse( $ancestors );
			foreach ( $ancestors as $ancestor_id ) {
				$items[] = array(
					'@type'    => 'ListItem',
					'position' => $position++,
					'name'     => get_the_title( $ancestor_id ),
					'item'     => get_permalink( $ancestor_id ),
				);
			}

			// Current page.
			$items[] = array(
				'@type'    => 'ListItem',
				'position' => $position++,
				'name'     => get_the_title(),
			);
		} elseif ( is_category() ) {
			$items[] = array(
				'@type'    => 'ListItem',
				'position' => $position++,
				'name'     => single_cat_title( '', false ),
			);
		} elseif ( is_tag() ) {
			$items[] = array(
				'@type'    => 'ListItem',
				'position' => $position++,
				'name'     => single_tag_title( '', false ),
			);
		}

		if ( count( $items ) > 1 ) {
			$this->schemas[] = array(
				'@type'           => 'BreadcrumbList',
				'@id'             => get_permalink() . '#breadcrumb',
				'itemListElement' => $items,
			);
		}
	}

	/**
	 * Add AEO summary as structured data.
	 *
	 * @param WP_Post $post Post object.
	 */
	private function add_aeo_summary( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return;
		}

		$ai_summary = get_post_meta( $post->ID, '_amplest_ai_summary', true );
		$keywords   = get_post_meta( $post->ID, '_amplest_keywords', true );

		if ( empty( $ai_summary ) ) {
			return;
		}

		$schema = array(
			'@type'       => 'WebPage',
			'@id'         => get_permalink( $post ) . '#webpage',
			'url'         => get_permalink( $post ),
			'name'        => get_the_title( $post ),
			'description' => sanitize_text_field( $ai_summary ),
			'isPartOf'    => array(
				'@id' => home_url( '/#website' ),
			),
		);

		if ( ! empty( $keywords ) ) {
			$schema['keywords'] = sanitize_text_field( $keywords );
		}

		$this->schemas[] = $schema;
	}
}
