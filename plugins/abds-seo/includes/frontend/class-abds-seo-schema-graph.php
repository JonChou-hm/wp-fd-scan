<?php
/**
 * Builds the page's structured data as ONE linked JSON-LD graph.
 *
 * Before 0.14.0 the plugin printed a separate <script> per node (an Article
 * everywhere, a LocalBusiness on the front page) and the nodes knew nothing
 * about each other: no @id, no WebSite or Organization entity, no breadcrumb.
 * This class turns the same facts into a single `@graph` in which every node has
 * a stable @id and the nodes reference each other by @id, the shape Google's
 * documentation and the established SEO plugins use.
 *
 * Pure PHP, no WordPress calls: the WordPress-aware gathering lives in
 * ABDS_SEO_Schema_Context, the printing in ABDS_SEO_Frontend_Output.
 *
 * @id rules: page-level ids hang off the CANONICAL address the policy engine
 * reports (never the request URL, or a UTM-tagged or paginated request would mint
 * a second entity for the same document); site-level ids hang off the home URL.
 *
 *   {home}#website  {home}#organization (or #person)  {home}#logo
 *   {canonical}#webpage  {canonical}#article  {canonical}#breadcrumb
 *   {canonical}#primaryimage  {home}#/schema/person/{author}
 *
 * Which nodes a request gets:
 *  - search results, 404 and any noindex page: WebSite + Organization/Person only.
 *    Google asks that pages carrying structured data are not blocked with
 *    noindex (https://developers.google.com/search/docs/appearance/structured-data/sd-policies),
 *    so a noindex page cannot earn rich results from page-level markup, and an
 *    @id on the canonical address of a document the owner told engines to drop
 *    would still assert that document as an entity. The site-level entities stay
 *    because they describe the site, not the excluded document.
 *  - paginated archives and every non-singular view (posts index, archives): a
 *    CollectionPage, never an Article.
 *  - a singular page: WebPage plus, for article types, an Article that points back
 *    at it. Non-article types (WebPage and subtypes) carry no headline, author or
 *    datePublished: they mean nothing there and trigger Google warnings.
 *
 * @package ABDS_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pure graph assembly from an already-gathered context.
 */
class ABDS_SEO_Schema_Graph {

	/**
	 * Article-family page types (they get an Article node and article fields).
	 */
	const ARTICLE_TYPES = array( 'Article', 'NewsArticle', 'BlogPosting' );

	/**
	 * Assembles the graph.
	 *
	 * Input keys (all optional unless marked):
	 *  - home_url (required)   Site root with a trailing slash.
	 *  - site_name, language   Plain strings ('' omits the property).
	 *  - search_enabled        bool, print the WebSite SearchAction.
	 *  - entity                { kind: organization|person, name, logo: {url,width,height}|null, same_as: string[] }
	 *  - local_node            The full LocalBusiness node (ABDS_SEO_Meta_Builder), already licence-gated; null = none.
	 *                          Front page only: it brings the local fields (address, phone, hours...) and the extra @type.
	 *  - local_identity        The same licensed node on EVERY view (null = unlicensed or no profile). Only its
	 *                          organization-level fields (name, sameAs, logo fallback) are used, so the one
	 *                          single organization id has the same name on every page.
	 *  - request               { is_search, is_404, is_paged, is_singular, is_front_page, index: bool,
	 *                            canonical, schema_type (already validated), title, description,
	 *                            published, modified, author: {name,id}|null,
	 *                            image: {url,width,height}|null, breadcrumbs: list<{name,url}> }
	 *
	 * @param array $in Context, see above.
	 * @return array{'@context':string,'@graph':list<array>}
	 */
	public static function build( array $in ): array {
		$home     = self::home( (string) ( $in['home_url'] ?? '' ) );
		$site     = (string) ( $in['site_name'] ?? '' );
		$language = (string) ( $in['language'] ?? '' );
		$entity   = (array) ( $in['entity'] ?? array() );
		$request  = (array) ( $in['request'] ?? array() );

		$is_person = 'person' === ( $entity['kind'] ?? '' );
		$entity_id = $home . ( $is_person ? '#person' : '#organization' );

		$nodes   = array();
		$nodes[] = self::website_node( $home, $site, $language, $entity_id, ! empty( $in['search_enabled'] ) );

		$local    = is_array( $in['local_node'] ?? null ) ? $in['local_node'] : null;
		$identity = is_array( $in['local_identity'] ?? null ) ? $in['local_identity'] : null;
		if ( ! $is_person && ( null !== $local || null !== $identity ) ) {
			$nodes[] = self::merge_local( self::entity_node( $home, $entity, $site, false ), $local ?? $identity, $home, null !== $local );
			$local   = null;
		} else {
			$nodes[] = self::entity_node( $home, $entity, $site, $is_person );
		}

		if ( self::wants_page_nodes( $request ) ) {
			$nodes = array_merge(
				$nodes,
				! empty( $request['is_singular'] ) && empty( $request['is_paged'] )
					? self::singular_nodes( $request, $home, $language, $entity_id )
					: self::collection_nodes( $request, $home, $language, $site )
			);
		}

		if ( null !== $local ) {
			// A person-represented site with a licensed local profile: the
			// business stays its own node (an Organization merge would invent
			// an organization the owner did not declare).
			$local['@id'] = $home . '#localbusiness';
			$local['url'] = $home;
			unset( $local['@context'] );
			$nodes[] = $local;
		}

		return array(
			'@context' => 'https://schema.org',
			'@graph'   => self::unique_by_id( array_map( array( self::class, 'clean' ), $nodes ) ),
		);
	}

	/**
	 * The graph as the JSON placed inside the <script> element. < > and & are
	 * escaped (JSON_HEX_*), so a title containing a closing script tag cannot end
	 * the element early, slashes and non-ASCII text stay readable, and a byte
	 * sequence that is not valid UTF-8 is substituted instead of failing the
	 * whole encode. Returns '' if encoding fails anyway (nothing is better than
	 * broken JSON).
	 *
	 * @param array $graph Result of build().
	 * @return string
	 */
	public static function to_json( array $graph ): string {
		$json = json_encode( $graph, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- wp_json_encode cannot combine these flags with UTF-8 substitution; this string only ever goes into a JSON-LD script element.

		return is_string( $json ) ? $json : '';
	}

	/**
	 * Whether the request gets page-level nodes at all (see class docblock).
	 *
	 * @param array $request Request facts.
	 * @return bool
	 */
	public static function wants_page_nodes( array $request ): bool {
		if ( ! empty( $request['is_search'] ) || ! empty( $request['is_404'] ) ) {
			return false;
		}

		return array_key_exists( 'index', $request ) ? (bool) $request['index'] : true;
	}

	/**
	 * Home URL normalised to end in exactly one slash, fragment and query stripped.
	 *
	 * @param string $url Home URL.
	 * @return string
	 */
	protected static function home( string $url ): string {
		return rtrim( (string) preg_replace( '/[?#].*$/', '', $url ), '/' ) . '/';
	}

	/**
	 * A page-level base: the canonical address without query or fragment.
	 *
	 * @param string $canonical Canonical URL.
	 * @param string $fallback  Used when no canonical is known.
	 * @return string
	 */
	protected static function base( string $canonical, string $fallback ): string {
		$canonical = trim( $canonical );

		return '' === $canonical ? $fallback : (string) preg_replace( '/[?#].*$/', '', $canonical );
	}

	/**
	 * The WebSite node.
	 *
	 * @param string $home      Home URL.
	 * @param string $name      Site name.
	 * @param string $language  Site language tag.
	 * @param string $entity_id Publisher @id.
	 * @param bool   $search    Whether to describe the site search.
	 * @return array
	 */
	protected static function website_node( string $home, string $name, string $language, string $entity_id, bool $search ): array {
		$node = array(
			'@type'      => 'WebSite',
			'@id'        => $home . '#website',
			'url'        => $home,
			'name'       => $name,
			'inLanguage' => $language,
			'publisher'  => array( '@id' => $entity_id ),
		);

		if ( $search ) {
			$node['potentialAction'] = array(
				array(
					'@type'       => 'SearchAction',
					'target'      => array(
						'@type'       => 'EntryPoint',
						'urlTemplate' => $home . '?s={search_term_string}',
					),
					'query-input' => 'required name=search_term_string',
				),
			);
		}

		return $node;
	}

	/**
	 * The Organization or Person node (one entity per site).
	 *
	 * @param string $home      Home URL.
	 * @param array  $entity    Entity settings.
	 * @param string $site_name Fallback name.
	 * @param bool   $is_person Person instead of Organization.
	 * @return array
	 */
	protected static function entity_node( string $home, array $entity, string $site_name, bool $is_person ): array {
		$name = trim( (string) ( $entity['name'] ?? '' ) );

		$node = array(
			'@type'  => $is_person ? 'Person' : 'Organization',
			'@id'    => $home . ( $is_person ? '#person' : '#organization' ),
			'name'   => '' !== $name ? $name : $site_name,
			'url'    => $home,
			'sameAs' => self::urls( (array) ( $entity['same_as'] ?? array() ) ),
		);

		$logo = self::image_node( (array) ( $entity['logo'] ?? array() ), $home . '#logo' );
		if ( null !== $logo ) {
			$node[ $is_person ? 'image' : 'logo' ] = $logo;
		}

		return $node;
	}

	/**
	 * Folds a licensed LocalBusiness node into the organization: ONE node, one
	 * identifier. Two competing organizations in one graph would make Google
	 * pick one.
	 *
	 * With $full the local fields (address, phone, hours...) and the extra type
	 * come along (front page); without it only the organization-level fields
	 * do (name, profile links, logo fallback), so the name is the same on every
	 * page.
	 *
	 * @param array  $org   Organization node.
	 * @param array  $local LocalBusiness node (ABDS_SEO_Meta_Builder).
	 * @param string $home  Home URL.
	 * @param bool   $full  Whether to merge the local fields too.
	 * @return array
	 */
	protected static function merge_local( array $org, array $local, string $home, bool $full = true ): array {
		if ( $full ) {
			$local_type = (string) ( $local['@type'] ?? 'LocalBusiness' );

			$org['@type'] = 'Organization' === $local_type ? 'Organization' : array( 'Organization', $local_type );
		}

		if ( '' !== trim( (string) ( $local['name'] ?? '' ) ) ) {
			$org['name'] = $local['name'];
		}

		if ( $full ) {
			foreach ( array( 'telephone', 'address', 'priceRange', 'geo', 'openingHoursSpecification', 'areaServed', 'image' ) as $key ) {
				if ( isset( $local[ $key ] ) ) {
					$org[ $key ] = $local[ $key ];
				}
			}
		}

		$org['sameAs'] = self::urls( array_merge( (array) ( $org['sameAs'] ?? array() ), (array) ( $local['sameAs'] ?? array() ) ) );

		if ( empty( $org['logo'] ) && is_string( $local['logo'] ?? null ) && '' !== $local['logo'] ) {
			$org['logo'] = self::image_node( array( 'url' => $local['logo'] ), $home . '#logo' );
		}

		return $org;
	}

	/**
	 * Nodes of a single (non-paginated) page.
	 *
	 * @param array  $r         Request facts.
	 * @param string $home      Home URL.
	 * @param string $language  Site language tag.
	 * @param string $entity_id Publisher @id.
	 * @return array<int,array>
	 */
	protected static function singular_nodes( array $r, string $home, string $language, string $entity_id ): array {
		$base       = self::base( (string) ( $r['canonical'] ?? '' ), $home );
		$type       = (string) ( $r['schema_type'] ?? 'Article' );
		$is_article = in_array( $type, self::ARTICLE_TYPES, true );
		$web_id     = $base . '#webpage';
		$title      = (string) ( $r['title'] ?? '' );
		$desc       = (string) ( $r['description'] ?? '' );
		$nodes      = array();

		$image = self::image_node( (array) ( $r['image'] ?? array() ), $base . '#primaryimage' );

		$crumbs = self::breadcrumb_node( (array) ( $r['breadcrumbs'] ?? array() ), $base, ! empty( $r['is_front_page'] ) );

		$page = array(
			'@type'       => $is_article ? 'WebPage' : $type,
			'@id'         => $web_id,
			'url'         => $base,
			'name'        => $title,
			'description' => $desc,
			'isPartOf'    => array( '@id' => $home . '#website' ),
			'inLanguage'  => $language,
		);
		if ( null !== $image ) {
			$page['primaryImageOfPage'] = array( '@id' => $image['@id'] );
		}
		if ( null !== $crumbs ) {
			$page['breadcrumb'] = array( '@id' => $crumbs['@id'] );
		}
		if ( $is_article ) {
			$page['datePublished'] = (string) ( $r['published'] ?? '' );
			$page['dateModified']  = (string) ( $r['modified'] ?? '' );
		}
		$nodes[] = $page;

		if ( $is_article ) {
			$article = array(
				'@type'            => $type,
				'@id'              => $base . '#article',
				'isPartOf'         => array( '@id' => $web_id ),
				'mainEntityOfPage' => array( '@id' => $web_id ),
				'headline'         => self::headline( (string) ( $r['headline'] ?? '' ), $title ),
				'description'      => $desc,
				'datePublished'    => (string) ( $r['published'] ?? '' ),
				'dateModified'     => (string) ( $r['modified'] ?? '' ),
				'publisher'        => array( '@id' => $entity_id ),
				'inLanguage'       => $language,
			);
			if ( null !== $image ) {
				$article['image'] = array( '@id' => $image['@id'] );
			}

			$author = (array) ( $r['author'] ?? array() );
			if ( '' !== trim( (string) ( $author['name'] ?? '' ) ) && '' !== trim( (string) ( $author['id'] ?? '' ) ) ) {
				$author_id         = $home . '#/schema/person/' . $author['id'];
				$article['author'] = array( '@id' => $author_id );
				$nodes[]           = array(
					'@type' => 'Person',
					'@id'   => $author_id,
					'name'  => (string) $author['name'],
				);
			}

			array_splice( $nodes, 1, 0, array( $article ) );
		}

		if ( null !== $image ) {
			$nodes[] = $image;
		}
		if ( null !== $crumbs ) {
			$nodes[] = $crumbs;
		}

		return $nodes;
	}

	/**
	 * Nodes of a collection view: the posts index, an archive or any paginated page.
	 *
	 * @param array  $r        Request facts.
	 * @param string $home     Home URL.
	 * @param string $language Site language tag.
	 * @param string $site     Site name (fallback title).
	 * @return array<int,array>
	 */
	protected static function collection_nodes( array $r, string $home, string $language, string $site ): array {
		$base   = self::base( (string) ( $r['canonical'] ?? '' ), $home );
		$title  = trim( (string) ( $r['title'] ?? '' ) );
		$crumbs = self::breadcrumb_node( (array) ( $r['breadcrumbs'] ?? array() ), $base, ! empty( $r['is_front_page'] ) && empty( $r['is_paged'] ) );

		$page = array(
			'@type'       => 'CollectionPage',
			'@id'         => $base . '#webpage',
			'url'         => $base,
			'name'        => '' !== $title ? $title : $site,
			'description' => (string) ( $r['description'] ?? '' ),
			'isPartOf'    => array( '@id' => $home . '#website' ),
			'inLanguage'  => $language,
		);
		if ( null !== $crumbs ) {
			$page['breadcrumb'] = array( '@id' => $crumbs['@id'] );
		}

		return null === $crumbs ? array( $page ) : array( $page, $crumbs );
	}

	/**
	 * The BreadcrumbList node, or null: a trail of fewer than two items (the
	 * front page is just "Home") says nothing. The last item carries no `item`,
	 * as Google recommends for the current page.
	 *
	 * @param array  $items          List of { name, url }.
	 * @param string $base           Page base for the @id.
	 * @param bool   $is_front_page  The front page never gets one.
	 * @return array|null
	 */
	protected static function breadcrumb_node( array $items, string $base, bool $is_front_page ): ?array {
		if ( $is_front_page ) {
			return null;
		}

		$clean = array();
		foreach ( $items as $item ) {
			$name = trim( (string) ( $item['name'] ?? '' ) );
			if ( '' !== $name ) {
				$clean[] = array(
					'name' => $name,
					'url'  => trim( (string) ( $item['url'] ?? '' ) ),
				);
			}
		}

		if ( count( $clean ) < 2 ) {
			return null;
		}

		$last     = count( $clean ) - 1;
		$elements = array();
		foreach ( $clean as $i => $item ) {
			$element = array(
				'@type'    => 'ListItem',
				'position' => $i + 1,
				'name'     => $item['name'],
			);
			if ( $i < $last && '' !== $item['url'] ) {
				$element['item'] = $item['url'];
			}
			$elements[] = $element;
		}

		return array(
			'@type'           => 'BreadcrumbList',
			'@id'             => $base . '#breadcrumb',
			'itemListElement' => $elements,
		);
	}

	/**
	 * Article headline: the post title (not the full SEO title with the site
	 * name appended), cut to Google's 110-character guideline.
	 *
	 * @param string $headline Post title.
	 * @param string $fallback Page title when there is no separate headline.
	 * @return string
	 */
	protected static function headline( string $headline, string $fallback ): string {
		$headline = '' !== trim( $headline ) ? trim( $headline ) : trim( $fallback );

		return function_exists( 'mb_substr' ) ? mb_substr( $headline, 0, 110 ) : substr( $headline, 0, 110 );
	}

	/**
	 * An ImageObject node, or null without a usable http(s) URL. Width and
	 * height are printed only when both are positive integers.
	 *
	 * @param array  $image { url, width, height }.
	 * @param string $id    The node's @id.
	 * @return array|null
	 */
	protected static function image_node( array $image, string $id ): ?array {
		$url = trim( (string) ( $image['url'] ?? '' ) );
		if ( ! preg_match( '#^https?://#i', $url ) ) {
			return null;
		}

		$node = array(
			'@type'      => 'ImageObject',
			'@id'        => $id,
			'url'        => $url,
			'contentUrl' => $url,
		);

		$width  = (int) ( $image['width'] ?? 0 );
		$height = (int) ( $image['height'] ?? 0 );
		if ( $width > 0 && $height > 0 ) {
			$node['width']  = $width;
			$node['height'] = $height;
		}

		return $node;
	}

	/**
	 * Keeps http(s) URLs only: trimmed, de-duplicated by normalized address
	 * (see url_key()), order kept, the first spelling wins. The same profile
	 * typed in Global and in the local-business profile must not print twice.
	 *
	 * @param array $urls Candidate URLs.
	 * @return array<int,string>
	 */
	protected static function urls( array $urls ): array {
		$out = array();
		foreach ( $urls as $url ) {
			$url = trim( (string) $url );
			if ( ! preg_match( '#^https?://#i', $url ) ) {
				continue;
			}
			$key = self::url_key( $url );
			if ( ! isset( $out[ $key ] ) ) {
				$out[ $key ] = $url;
			}
		}

		return array_values( $out );
	}

	/**
	 * Comparison key of an address: host lower-cased, a leading "www." and the
	 * default port dropped, http and https treated as the same, a trailing
	 * slash and the fragment ignored. Path and query keep their case (they are
	 * case-sensitive on many servers).
	 *
	 * @param string $url Address already known to start with http(s)://.
	 * @return string
	 */
	protected static function url_key( string $url ): string {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return $url;
		}

		$host = preg_replace( '/^www\./', '', strtolower( (string) $parts['host'] ) );
		$port = isset( $parts['port'] ) && ! in_array( (int) $parts['port'], array( 80, 443 ), true ) ? ':' . (int) $parts['port'] : '';
		$path = rtrim( (string) ( $parts['path'] ?? '' ), '/' );
		$qs   = isset( $parts['query'] ) && '' !== $parts['query'] ? '?' . $parts['query'] : '';

		return $host . $port . $path . $qs;
	}

	/**
	 * Drops empty values recursively (a missing logo or an empty description
	 * must never become "" in the JSON). Numbers, including 0, are kept.
	 *
	 * @param mixed $value Node or value.
	 * @return mixed
	 */
	protected static function clean( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}

		$is_list = array() !== $value && array_keys( $value ) === range( 0, count( $value ) - 1 );

		$out = array();
		foreach ( $value as $key => $item ) {
			$item = self::clean( $item );
			if ( null === $item || '' === $item || array() === $item ) {
				continue;
			}
			$out[ $key ] = $item;
		}

		return $is_list ? array_values( $out ) : $out;
	}

	/**
	 * Keeps the first node of every @id (a defensive pass: by construction the
	 * ids are unique, but a filter or a theme-supplied breadcrumb must not be
	 * able to produce a duplicate).
	 *
	 * @param array $nodes Graph nodes.
	 * @return array<int,array>
	 */
	protected static function unique_by_id( array $nodes ): array {
		$seen = array();
		$out  = array();
		foreach ( $nodes as $node ) {
			$id = (string) ( $node['@id'] ?? '' );
			if ( '' !== $id ) {
				if ( isset( $seen[ $id ] ) ) {
					continue;
				}
				$seen[ $id ] = true;
			}
			$out[] = $node;
		}

		return $out;
	}
}
