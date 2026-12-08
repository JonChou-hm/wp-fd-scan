<?php
/**
 * Validates the structured-data (JSON-LD) types Google renders as rich
 * results — Article, Product, FAQPage, BreadcrumbList — against the fields
 * each type actually needs to qualify.
 *
 * Pure logic: HTML in, findings out, no WordPress calls, so the per-type
 * requirements are unit-tested without a page render. JSON-LD extraction is
 * reused from ABDS_SEO_LocalBusiness_Validator rather than duplicating the
 * <script> parsing — one extraction implementation, several validators over
 * it.
 *
 * "Missing a required field" is an error (the type won't qualify for its
 * rich result); "missing a recommended field" is a warning (it qualifies
 * but weaker). A page with no schema of a given type is neither — absence
 * is not invalidity.
 *
 * @package ABDS_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rich-result schema validation.
 */
class ABDS_SEO_Schema_Validator {

	/**
	 * Required and recommended fields per validated type. Required fields
	 * are what Google's rich-result docs list as mandatory for the type to
	 * be eligible; recommended fields strengthen it. Kept as data so the
	 * rules read at a glance and a new type is a new entry, not new code.
	 */
	const TYPE_RULES = array(
		'Article'        => array(
			'required'    => array( 'headline' ),
			'recommended' => array( 'image', 'datePublished', 'author' ),
		),
		'Product'        => array(
			'required'    => array( 'name' ),
			'recommended' => array( 'image' ),
		),
		'FAQPage'        => array(
			'required'    => array( 'mainEntity' ),
			'recommended' => array(),
		),
		'BreadcrumbList' => array(
			'required'    => array( 'itemListElement' ),
			'recommended' => array(),
		),
		// The page types the graph can print (see PAGE_TYPES). Google asks for no
		// specific field on a plain page, so nothing is required; a name is
		// recommended. NewsArticle and BlogPosting are not listed on purpose: they
		// validate as Article (matched_type() maps them), which keeps the stored
		// schema_invalid_article issue key stable.
		'WebPage'        => array(
			'required'    => array(),
			'recommended' => array( 'name' ),
		),
		'AboutPage'      => array(
			'required'    => array(),
			'recommended' => array( 'name' ),
		),
		'ContactPage'    => array(
			'required'    => array(),
			'recommended' => array( 'name' ),
		),
		'CollectionPage' => array(
			'required'    => array(),
			'recommended' => array( 'name' ),
		),
		'ItemPage'       => array(
			'required'    => array(),
			'recommended' => array( 'name' ),
		),
	);

	/**
	 * The schema_type values a post type may be set to: the ONE list the
	 * Search Appearance screen offers, the policy engine accepts and the graph
	 * prints. Anything else stored is rejected with a fallback to Article and an
	 * audit finding (see resolve_page_type()).
	 */
	const PAGE_TYPES = array( 'Article', 'NewsArticle', 'BlogPosting', 'WebPage', 'AboutPage', 'ContactPage', 'CollectionPage', 'ItemPage' );

	/**
	 * Node types of which a page should carry exactly one, grouped. Two of a
	 * group (a theme printing its own Organization next to ours, two Article
	 * nodes from two plugins) make Google pick one.
	 */
	const SINGLE_INSTANCE_GROUPS = array(
		'WebSite'        => array( 'WebSite' ),
		'Organization'   => array( 'Organization' ),
		'WebPage'        => array( 'WebPage', 'AboutPage', 'ContactPage', 'CollectionPage', 'ItemPage' ),
		'Article'        => array( 'Article', 'NewsArticle', 'BlogPosting' ),
		'BreadcrumbList' => array( 'BreadcrumbList' ),
	);

	/**
	 * Maps a stored schema_type value to the one the graph will print.
	 * Empty means "never set" and is the normal default, not a problem.
	 *
	 * @param string $stored    Stored value (may be empty or unknown).
	 * @param string $post_type Post type slug; picks the default (see default_page_type()).
	 * @return array{type:string, valid:bool} type is always one of PAGE_TYPES.
	 */
	public static function resolve_page_type( string $stored, string $post_type = '' ): array {
		$stored  = trim( $stored );
		$default = self::default_page_type( $post_type );

		if ( '' === $stored ) {
			return array(
				'type'  => $default,
				'valid' => true,
			);
		}

		if ( in_array( $stored, self::PAGE_TYPES, true ) ) {
			return array(
				'type'  => $stored,
				'valid' => true,
			);
		}

		return array(
			'type'  => $default,
			'valid' => false,
		);
	}

	/**
	 * The type printed for a content type nobody configured: WebPage for
	 * static pages (an Article on a static page is a wrong signal), Article
	 * for everything else. Mirrored in src/search-appearance.js.
	 *
	 * @param string $post_type Post type slug ('' when unknown).
	 * @return string One of PAGE_TYPES.
	 */
	public static function default_page_type( string $post_type ): string {
		return 'page' === $post_type ? 'WebPage' : 'Article';
	}

	/**
	 * Whole-page structured-data findings, independent of any rich-result rule:
	 * how many nodes the page carries, references that lead nowhere, ids
	 * defined twice, and node types that should be unique but are not.
	 *
	 * A "reference" is an object whose only key is @id; it must be defined (as an
	 * object with more than @id) somewhere in the SAME JSON-LD block, since
	 * separate <script> blocks are separate documents. Duplicate ids and
	 * duplicate single-instance types are counted across the whole page.
	 *
	 * @param string $html Rendered page HTML.
	 * @return array{node_count:int, dangling:list<string>, duplicate_ids:list<string>, duplicate_types:array<string,int>}
	 */
	public static function analyze_html( string $html ): array {
		$blocks = ABDS_SEO_LocalBusiness_Validator::extract_jsonld_blocks( $html );

		$node_count   = 0;
		$dangling     = array();
		$id_counts    = array();
		$group_counts = array();

		foreach ( $blocks as $block ) {
			$nodes       = array_values( self::candidate_nodes( $block ) );
			$node_count += count( $nodes );

			$defined = array();
			$refs    = array();
			self::collect_ids( $nodes, $defined, $refs );

			foreach ( array_unique( array_diff( $refs, $defined ) ) as $missing ) {
				$dangling[] = $missing;
			}

			foreach ( $nodes as $node ) {
				$id = (string) ( $node['@id'] ?? '' );
				if ( '' !== $id ) {
					$id_counts[ $id ] = ( $id_counts[ $id ] ?? 0 ) + 1;
				}

				$types = self::node_types( $node );
				foreach ( self::SINGLE_INSTANCE_GROUPS as $group => $members ) {
					if ( array() !== array_intersect( $types, $members ) || ( 'Organization' === $group && self::is_local_business_type( $types ) ) ) {
						$group_counts[ $group ] = ( $group_counts[ $group ] ?? 0 ) + 1;
					}
				}
			}
		}

		return array(
			'node_count'      => $node_count,
			'dangling'        => array_values( array_unique( $dangling ) ),
			'duplicate_ids'   => array_keys( array_filter( $id_counts, static fn( $n ) => $n > 1 ) ),
			'duplicate_types' => array_filter( $group_counts, static fn( $n ) => $n > 1 ),
		);
	}

	/**
	 * Walks nodes recursively, splitting @id values into definitions (an object
	 * with more keys than @id) and bare references (an object with only @id).
	 *
	 * @param mixed $value   Node, list or scalar.
	 * @param array $defined Collected defined ids (by reference).
	 * @param array $refs    Collected referenced ids (by reference).
	 */
	protected static function collect_ids( $value, array &$defined, array &$refs ): void {
		if ( ! is_array( $value ) ) {
			return;
		}

		if ( isset( $value['@id'] ) && is_string( $value['@id'] ) && '' !== $value['@id'] ) {
			if ( 1 === count( $value ) ) {
				$refs[] = $value['@id'];
			} else {
				$defined[] = $value['@id'];
			}
		}

		foreach ( $value as $child ) {
			self::collect_ids( $child, $defined, $refs );
		}
	}

	/**
	 * Whether any of the types is a LocalBusiness-family type (an organization
	 * for the purpose of the "one organization per page" rule).
	 *
	 * @param array $types Node types.
	 * @return bool
	 */
	protected static function is_local_business_type( array $types ): bool {
		return array() !== array_intersect( $types, ABDS_SEO_LocalBusiness_Validator::LOCAL_BUSINESS_TYPES );
	}

	/**
	 * Validates every recognized schema type found in a page's HTML.
	 *
	 * @param string $html Rendered page HTML.
	 * @return array<int,array{type:string, valid:bool, errors:string[], warnings:string[]}>
	 *               One entry per recognized node found. Empty when the page
	 *               has no Article/Product/FAQ/Breadcrumb schema at all.
	 */
	public static function validate_html( string $html ): array {
		$blocks  = ABDS_SEO_LocalBusiness_Validator::extract_jsonld_blocks( $html );
		$results = array();

		foreach ( $blocks as $block ) {
			foreach ( self::candidate_nodes( $block ) as $node ) {
				$type = self::matched_type( $node );

				if ( null === $type ) {
					continue;
				}

				$results[] = array_merge(
					array( 'type' => $type ),
					self::validate_node( $type, $node )
				);
			}
		}

		return $results;
	}

	/**
	 * Validates one node against its type's rules.
	 *
	 * @param string $type Schema type.
	 * @param array  $node Decoded node.
	 * @return array{valid:bool, errors:string[], warnings:string[]}
	 */
	public static function validate_node( string $type, array $node ): array {
		$rules    = self::TYPE_RULES[ $type ] ?? array(
			'required'    => array(),
			'recommended' => array(),
		);
		$errors   = array();
		$warnings = array();

		foreach ( $rules['required'] as $field ) {
			if ( self::is_empty( $node[ $field ] ?? null ) ) {
				$errors[] = 'missing_' . self::snake( $field );
			}
		}

		foreach ( $rules['recommended'] as $field ) {
			if ( self::is_empty( $node[ $field ] ?? null ) ) {
				$warnings[] = 'missing_' . self::snake( $field );
			}
		}

		// Types whose value is a nested collection need their members
		// checked too, not just the container's presence — an empty
		// mainEntity or a Question with no answer is a broken rich result
		// that a shallow "field present" test would pass.
		if ( 'FAQPage' === $type && ! self::is_empty( $node['mainEntity'] ?? null ) ) {
			$errors = array_merge( $errors, self::faq_member_errors( $node['mainEntity'] ) );
		}

		if ( 'BreadcrumbList' === $type && ! self::is_empty( $node['itemListElement'] ?? null ) ) {
			$errors = array_merge( $errors, self::breadcrumb_member_errors( $node['itemListElement'] ) );
		}

		return array(
			'valid'    => array() === $errors,
			'errors'   => array_values( array_unique( $errors ) ),
			'warnings' => array_values( array_unique( $warnings ) ),
		);
	}

	/**
	 * Checks FAQ questions: each needs a name and an acceptedAnswer with
	 * text.
	 *
	 * @param mixed $main_entity The mainEntity value.
	 * @return string[] Errors.
	 */
	protected static function faq_member_errors( $main_entity ): array {
		$questions = self::as_list( $main_entity );

		if ( array() === $questions ) {
			return array( 'faq_no_questions' );
		}

		foreach ( $questions as $question ) {
			if ( ! is_array( $question ) ) {
				return array( 'faq_question_malformed' );
			}

			if ( self::is_empty( $question['name'] ?? null ) ) {
				return array( 'faq_question_missing_name' );
			}

			$answer = $question['acceptedAnswer'] ?? null;

			if ( ! is_array( $answer ) || self::is_empty( $answer['text'] ?? null ) ) {
				return array( 'faq_missing_answer' );
			}
		}

		return array();
	}

	/**
	 * Checks breadcrumb items: each needs a name and a position.
	 *
	 * @param mixed $item_list The itemListElement value.
	 * @return string[] Errors.
	 */
	protected static function breadcrumb_member_errors( $item_list ): array {
		$items = self::as_list( $item_list );

		if ( array() === $items ) {
			return array( 'breadcrumb_no_items' );
		}

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				return array( 'breadcrumb_item_malformed' );
			}

			if ( self::is_empty( $item['name'] ?? null ) && self::is_empty( $item['item']['name'] ?? null ) ) {
				return array( 'breadcrumb_item_missing_name' );
			}

			if ( self::is_empty( $item['position'] ?? null ) ) {
				return array( 'breadcrumb_item_missing_position' );
			}
		}

		return array();
	}

	/**
	 * The recognized schema type of a node, or null when it isn't one this
	 * validator handles. A node's @type may be a string or a list of types
	 * (a node can be both an Article and a NewsArticle); the first match
	 * wins.
	 *
	 * @param array $node Decoded node.
	 * @return ?string
	 */
	protected static function matched_type( array $node ): ?string {
		$types = self::node_types( $node );

		foreach ( self::TYPE_RULES as $known => $rules ) {
			if ( in_array( $known, $types, true ) ) {
				return $known;
			}
		}

		// Article subtypes Google treats as Article for rich results.
		foreach ( array( 'NewsArticle', 'BlogPosting' ) as $subtype ) {
			if ( in_array( $subtype, $types, true ) ) {
				return 'Article';
			}
		}

		return null;
	}

	/**
	 * Normalizes a node's @type into a list of short type names, tolerating
	 * both "Article" and "https://schema.org/Article".
	 *
	 * @param array $node Decoded node.
	 * @return string[]
	 */
	protected static function node_types( array $node ): array {
		$raw = $node['@type'] ?? ( $node['type'] ?? null );

		if ( null === $raw ) {
			return array();
		}

		$types = array();

		foreach ( (array) $raw as $value ) {
			$value = (string) $value;

			// Strip a schema.org URL prefix if present.
			$pos     = strrpos( $value, '/' );
			$types[] = false === $pos ? $value : substr( $value, $pos + 1 );
		}

		return $types;
	}

	/**
	 * Expands one decoded block into candidate nodes — same @graph/list
	 * handling as the LocalBusiness validator, kept local so this class
	 * stays self-contained for its own recursion.
	 *
	 * @param array $block Decoded block.
	 * @return array<int,array>
	 */
	protected static function candidate_nodes( array $block ): array {
		if ( isset( $block['@graph'] ) && is_array( $block['@graph'] ) ) {
			return array_filter( $block['@graph'], 'is_array' );
		}

		if ( array() !== $block && array_keys( $block ) === range( 0, count( $block ) - 1 ) ) {
			return array_filter( $block, 'is_array' );
		}

		return array( $block );
	}

	/**
	 * Coerces a JSON-LD value that may be a single node or a list of nodes
	 * into a list.
	 *
	 * @param mixed $value Value.
	 * @return array<int,mixed>
	 */
	protected static function as_list( $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		// A single associative node vs a list of nodes.
		if ( array() !== $value && array_keys( $value ) !== range( 0, count( $value ) - 1 ) ) {
			return array( $value );
		}

		return $value;
	}

	/**
	 * Whether a JSON-LD field counts as absent: null, empty string, or empty
	 * array. A literal 0 or "0" is present (a breadcrumb position of 0 is
	 * unusual but real).
	 *
	 * @param mixed $value Field value.
	 * @return bool
	 */
	protected static function is_empty( $value ): bool {
		if ( null === $value ) {
			return true;
		}

		if ( is_string( $value ) ) {
			return '' === trim( $value );
		}

		if ( is_array( $value ) ) {
			return array() === $value;
		}

		return false;
	}

	/**
	 * Converts a camelCase JSON-LD field name to snake_case for a stable issue code.
	 *
	 * @param string $field Field name.
	 * @return string
	 */
	protected static function snake( string $field ): string {
		return strtolower( (string) preg_replace( '/([a-z])([A-Z])/', '$1_$2', $field ) );
	}
}
