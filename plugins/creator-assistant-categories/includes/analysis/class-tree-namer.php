<?php
/**
 * Names the categories.
 *
 * @package CreatorAssistantCategories
 */

declare( strict_types=1 );

namespace CreatorAssistantCategories\Analysis;

use CreatorAssistantCategories\Config;
use CreatorAssistantHub\Clients\OpenAi_Client;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gives every node of the tree a category name with a single LLM request.
 * Design decision (agreed with the user): one request sees the whole tree,
 * each node with the titles of the posts closest to its centroid, so every
 * name accounts for its parent, its children and the other branches (no
 * duplicates, a parent name that covers its children).
 */
final class Tree_Namer {

	public const SCHEMA_NAME  = 'category_names';
	public const MAX_LENGTH   = 60;
	public const MAX_TITLES   = 10;
	public const MAX_ATTEMPTS = 2;

	// Failure codes in the WP_Error data of name().
	public const REQUEST_FAILED = 'request_failed';
	public const INVALID_NAMES  = 'invalid_names';

	private const SCHEMA = array(
		'type'                 => 'object',
		'properties'           => array(
			'categories' => array(
				'type'  => 'array',
				'items' => array(
					'type'                 => 'object',
					'properties'           => array(
						'id'          => array( 'type' => 'string' ),
						'name'        => array( 'type' => 'string' ),
						'existing_id' => array( 'type' => 'string' ),
					),
					// Strict mode needs every property required: "" stands
					// for no existing category.
					'required'             => array( 'id', 'name', 'existing_id' ),
					'additionalProperties' => false,
				),
			),
		),
		'required'             => array( 'categories' ),
		'additionalProperties' => false,
	);

	private const INSTRUCTIONS = <<<'TEXT'
You name the categories of a blog. The input is a tree of groups of articles:
each group has an id, its number of articles, the titles of its most
representative articles and its subgroups. Give every group, at every level,
a category name.

Rules:
- Write the names in the language of the input's "language", a WordPress
  locale such as it_IT or en_US.
- Use the usual capitalization of category names in that language (in
  Italian, only the first letter is a capital).
- 1 to 3 words, plain words a non-technical reader understands.
- Name the topic, not the form: never "Guides", "Articles", "Tips" and the like.
- No generic names such as "Other", "General", "Miscellaneous" or their
  translations: every group has a topic, find it.
- A parent's name covers all of its subgroups; a subgroup's name is more
  specific and does not repeat its parent's name.
- Groups with more articles are the main topics of the blog: give them the
  clearest names.
- No two groups share a name.
- The ids are opaque codes: never use them in a name.
- Return every id of the input exactly once.

The input may also have "current_categories": the categories the blog has
now, each with an id, its name, the titles of some of its articles and its
subcategories. Replacing a category costs the blog its address, its
description and its place in the menus, so:
- You may organize the groups differently from the current categories.
- When a group has the same meaning and context as a current category, set
  "existing_id" to that category's id and give the group that category's
  current name, even if you would name it differently.
- When no current category means the same as the group, set "existing_id" to
  "" and give the group a new name.
- Use each current category id at most once. Group ids and category ids are
  different lists: "existing_id" only takes an id of "current_categories" or of
  "manual_categories".
- Without "current_categories" and "manual_categories", "existing_id" is
  always "".

The input may also have "manual_categories": categories the owner made by
hand, in the same shape as "current_categories". They are suggestions about
how to classify the articles. A group with the same meaning as one of them may
take it exactly like a current category: set "existing_id" to its id and give
the group its name. A manual category no group takes will be deleted, so do not
bend a group to fit one.

The input may also have "protected_categories": service categories of the
blog, with their names and structure but no ids. They are never used to
classify articles: never create a group for one, never name a group after one
of their names, and never set "existing_id" to one of them.

If the input has "fix", a previous answer was wrong: the ids in "missing" had
no name; the ids in "duplicates" shared a name with a sibling (give one of
them a new name and "existing_id" "") or set "existing_id" to a category
another group already kept (give that group a new name and "existing_id"
""); the ids in "reserved" were named like a protected category (give them a
different name and "existing_id" ""). Return the whole list again with those
mistakes corrected.
TEXT;

	/**
	 * Fn( string $instructions, string $input, string $schema_name, array $schema ): ?array.
	 *
	 * @var callable
	 */
	private $generator;

	/**
	 * Constructor.
	 *
	 * @param callable|null $generator Optional. The structured-output request; tests pass a fake. Default OpenAI through Hub.
	 */
	public function __construct( ?callable $generator = null ) {
		$this->generator = $generator ?? static function ( string $instructions, string $input, string $schema_name, array $schema ): ?array {
			return OpenAi_Client::get_structured_response( $instructions, $input, $schema_name, $schema, Config::llm_options() );
		};
	}

	/**
	 * Names every node of a normalized tree.
	 *
	 * @param array    $tree     Tree_Normalizer output.
	 * @param callable $title_of fn( int $post_id ): string.
	 * @param array    $current  Optional. The categories the plugin manages now, Current_Tree::build(). Default none.
	 * @param array    $manual    Optional. The unprotected categories made by hand, Current_Tree::build_manual(): suggestions the model may adopt. Default none.
	 * @param array    $service   Optional. The protected categories, Current_Tree::build_protected(): names the groups must not use. Default none.
	 *
	 * @return array|WP_Error The tree with a 'name' and the 'sample_ids' whose titles the model saw on every node, and an 'existing_id' (term ID) on a node that keeps a current category. The error's data has a 'code' (REQUEST_FAILED or INVALID_NAMES) and an English 'description'.
	 */
	public function name( array $tree, callable $title_of, array $current = array(), array $manual = array(), array $service = array() ) {
		$tree    = self::with_samples( $tree );
		$request = array(
			'language'   => get_locale(),
			'categories' => self::input_nodes( $tree, $title_of ),
		);

		// Left out when there is none, so a first analysis sends what it
		// always sent.
		if ( array() !== $current ) {
			$request['current_categories'] = $current;
		}

		if ( array() !== $manual ) {
			$request['manual_categories'] = $manual;
		}

		if ( array() !== $service ) {
			$request['protected_categories'] = $service;
		}

		// A manual category is kept like a current one: by existing_id.
		$current_names = self::current_names( $current ) + self::current_names( $manual );
		$reserved      = self::reserved_slugs( $service );

		// Kept with the error, so the admin can tell a service that did not
		// answer (worth retrying later) from a model that named badly. Design
		// decision: a code plus an English description, never a sentence for
		// the user: the description goes to the log, the admin page turns the
		// code into translated text (Admin_Page::detail_message()).
		$failure = self::INVALID_NAMES;

		// A usable answer whose only flaw is a node that lost its existing_id.
		// The retry asks for a better name, but if it comes back worse (or
		// fails) this one is still a valid tree: returning it costs less than
		// failing the whole analysis.
		$usable = null;

		for ( $attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++ ) {
			// Unescaped: the titles reach the model as written, and the input
			// stays shorter (a \u00e8 escape costs more tokens than the letter).
			$input  = wp_json_encode( $request, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			$answer = ( $this->generator )( self::INSTRUCTIONS, (string) $input, self::SCHEMA_NAME, self::SCHEMA );

			// Only a malformed or incomplete answer is worth a second request.
			// A failed one (network error, timeout) is not retried: a request
			// that timed out once will likely do it again, and two 120-second
			// requests in one run would make a host's time limit kill it.
			if ( null === $answer ) {
				$failure = self::REQUEST_FAILED;
				break;
			}

			$existing = array();
			$dropped  = array();
			$names    = self::final_names( $tree, self::answers_by_id( $answer ), $current_names, $existing, $dropped );
			$problems = array(
				'missing'    => array(),
				'duplicates' => array(),
				'reserved'   => array(),
			);

			self::find_problems( $tree, $names, $problems, $reserved );

			// A node whose existing_id another node took keeps the model's
			// name, which is likely the current name of that category: worth a
			// second request that asks for a name of its own. Not a failure on
			// the last attempt: the name is valid, and the node gets a category
			// of its own with it.
			if ( array() === $problems['missing'] && array() === $problems['duplicates'] && array() === $problems['reserved'] ) {
				if ( array() === $dropped || self::MAX_ATTEMPTS === $attempt ) {
					return self::apply_names( $tree, $names, $existing );
				}

				$usable = self::apply_names( $tree, $names, $existing );
			}

			// The second request names the mistakes instead of repeating the
			// first one word for word, which would likely get the same answer.
			$request['fix'] = array(
				'missing'    => $problems['missing'],
				'duplicates' => array_values( array_unique( array_merge( $problems['duplicates'], $dropped ) ) ),
				'reserved'   => $problems['reserved'],
			);
		}

		if ( null !== $usable ) {
			return $usable;
		}

		return new WP_Error(
			'naming_failed',
			__( 'The categories could not be named. Try the analysis again.', 'creator-assistant-categories' ),
			array(
				'code'        => $failure,
				'description' => self::REQUEST_FAILED === $failure
					? 'The naming request to OpenAI got no usable answer (network error, timeout or API error).'
					: 'The model left categories without a name, gave two sibling categories the same name or named a group like a protected category, twice.',
			)
		);
	}

	/**
	 * Adds to every node the posts whose titles describe it: the core points
	 * (closest to the centroid) or, when the job sent none, the first members.
	 * Kept on the named node, so the preview shows the titles the model saw.
	 *
	 * @param array $nodes Nodes.
	 *
	 * @return array
	 */
	private static function with_samples( array $nodes ): array {
		foreach ( $nodes as $index => $node ) {
			$source = array() !== $node['core_points'] ? $node['core_points'] : $node['members'];

			$nodes[ $index ]['sample_ids'] = array_slice( $source, 0, self::MAX_TITLES );
			$nodes[ $index ]['children']   = self::with_samples( $node['children'] );
		}

		return $nodes;
	}

	/**
	 * The tree as the model sees it.
	 *
	 * @param array    $nodes    Nodes with sample_ids.
	 * @param callable $title_of fn( int $post_id ): string.
	 *
	 * @return array
	 */
	private static function input_nodes( array $nodes, callable $title_of ): array {
		$input = array();

		foreach ( $nodes as $node ) {
			$input[] = array(
				'id'            => $node['id'],
				// The size tells the model which groups are the blog's main topics.
				'articles'      => count( $node['members'] ),
				'sample_titles' => array_map( $title_of, $node['sample_ids'] ),
				'children'      => self::input_nodes( $node['children'], $title_of ),
			);
		}

		return $input;
	}

	/**
	 * Term ID (as a string) => name of every current category, at any depth.
	 *
	 * @param array $nodes Current_Tree::build() nodes.
	 *
	 * @return array<string, string>
	 */
	private static function current_names( array $nodes ): array {
		$names = array();

		foreach ( $nodes as $node ) {
			if ( ! is_array( $node ) || ! is_scalar( $node['id'] ?? null ) || ! is_scalar( $node['name'] ?? null ) ) {
				continue;
			}

			$names[ (string) $node['id'] ] = (string) $node['name'];
			$names                        += self::current_names( is_array( $node['children'] ?? null ) ? $node['children'] : array() );
		}

		return $names;
	}

	/**
	 * Id => cleaned name and existing_id from the model's answer. A name that
	 * cleans down to nothing becomes "", so it counts as missing unless the
	 * node keeps a current category.
	 *
	 * @param mixed $answer The decoded structured answer.
	 *
	 * @return array<string, array{name: string, existing_id: string}>
	 */
	private static function answers_by_id( $answer ): array {
		$answers = array();

		foreach ( is_array( $answer['categories'] ?? null ) ? $answer['categories'] : array() as $item ) {
			if ( ! is_array( $item ) || ! is_string( $item['id'] ?? null ) || ! is_string( $item['name'] ?? null ) ) {
				continue;
			}

			$answers[ $item['id'] ] = array(
				'name'        => self::clean_name( $item['name'] ),
				'existing_id' => is_string( $item['existing_id'] ?? null ) ? trim( $item['existing_id'] ) : '',
			);
		}

		return $answers;
	}

	/**
	 * A name as a category can take it, or "" when nothing usable is left.
	 *
	 * @param string $name Name from the model.
	 *
	 * @return string
	 */
	private static function clean_name( string $name ): string {
		// Trimmed after the cut, which can end on a space.
		$name = trim( mb_substr( sanitize_text_field( $name ), 0, self::MAX_LENGTH ) );

		// A name made only of symbols has no slug: WordPress could not give
		// the category a usable URL.
		return '' !== $name && '' !== sanitize_title( $name ) ? $name : '';
	}

	/**
	 * The name of every node, top-down: the current name of the category it
	 * keeps, or else the model's name. An existing_id that is not a current
	 * category, or that an earlier node already took, is dropped.
	 *
	 * Design decisions: a kept category keeps its current name, whatever name
	 * the model wrote, so keeping a category never renames it. An id given to
	 * two nodes stays with the first in tree order instead of being dropped
	 * from both: dropping it everywhere would replace a category the model
	 * meant to keep. The later node is listed in $dropped, so the caller can
	 * ask for a name of its own.
	 *
	 * @param array                                                   $nodes         Nodes.
	 * @param array<string, array{name: string, existing_id: string}> $answers       answers_by_id().
	 * @param array<string, string>                                   $current_names Term ID => current name.
	 * @param array<array-key, int>                                   $existing      Node id => kept term ID, updated.
	 * @param array<int, string>                                      $dropped       Ids of the nodes whose existing_id an earlier node took, updated.
	 *
	 * @return array<string, string> Node id => name; a node with no usable name is left out.
	 */
	private static function final_names( array $nodes, array $answers, array $current_names, array &$existing, array &$dropped ): array {
		$names = array();

		foreach ( $nodes as $node ) {
			$id     = $node['id'];
			$answer = $answers[ $id ] ?? null;

			if ( null !== $answer ) {
				$term_id = $answer['existing_id'];

				$taken = '' !== $term_id && isset( $current_names[ $term_id ] ) && in_array( (int) $term_id, $existing, true );

				if ( '' !== $term_id && isset( $current_names[ $term_id ] ) && ! $taken ) {
					$existing[ $id ] = (int) $term_id;
					$names[ $id ]    = $current_names[ $term_id ];
				} elseif ( '' !== $answer['name'] ) {
					$names[ $id ] = $answer['name'];
				}

				if ( $taken ) {
					$dropped[] = (string) $id;
				}
			}

			$names += self::final_names( $node['children'], $answers, $current_names, $existing, $dropped );
		}

		return $names;
	}

	/**
	 * The slugs of the protected categories at the top level.
	 *
	 * Design decision: only the top level can collide. A protected category
	 * sits in a branch made by hand, and a group of the plugin has the same
	 * parent as a protected category only at the top (parent 0); below, the
	 * parent is a category of the tree, never a protected one.
	 *
	 * @param array $service Current_Tree::build_protected() nodes.
	 *
	 * @return array<string, true> Slug => true.
	 */
	private static function reserved_slugs( array $service ): array {
		$slugs = array();

		foreach ( $service as $node ) {
			if ( is_array( $node ) && is_scalar( $node['name'] ?? null ) ) {
				$slugs[ sanitize_title( (string) $node['name'] ) ] = true;
			}
		}

		return $slugs;
	}

	/**
	 * Collects the ids with no name, the siblings that share a name and the
	 * top-level groups named like a protected category.
	 *
	 * @param array                 $nodes    Nodes.
	 * @param array<string, string> $names    Id => name.
	 * @param array<string, array>  $problems Ids under 'missing', 'duplicates' and 'reserved', updated.
	 * @param array<string, true>   $reserved Slugs the nodes of this level cannot take (reserved_slugs()); empty below the top.
	 *
	 * @return void
	 */
	private static function find_problems( array $nodes, array $names, array &$problems, array $reserved = array() ): void {
		$seen = array();

		foreach ( $nodes as $node ) {
			$id = $node['id'];

			if ( ! isset( $names[ $id ] ) ) {
				$problems['missing'][] = $id;
			} else {
				// WordPress refuses two categories with the same name under
				// the same parent, and compares names with the database
				// collation, which ignores case and accents ("Caffè" is
				// "caffe"). The slug is the closest key PHP has to that
				// comparison, and needs no mbstring.
				$key = sanitize_title( $names[ $id ] );

				if ( isset( $seen[ $key ] ) ) {
					$problems['duplicates'][] = $seen[ $key ];
					$problems['duplicates'][] = $id;
				} else {
					$seen[ $key ] = $id;
				}

				if ( isset( $reserved[ $key ] ) ) {
					$problems['reserved'][] = $id;
				}
			}

			self::find_problems( $node['children'], $names, $problems );
		}
	}

	/**
	 * Copies the names, and the categories kept, onto a tree that has a name
	 * for every node.
	 *
	 * @param array                 $nodes    Nodes.
	 * @param array<string, string> $names    Id => name.
	 * @param array<array-key, int> $existing Id => kept term ID.
	 *
	 * @return array
	 */
	private static function apply_names( array $nodes, array $names, array $existing ): array {
		foreach ( $nodes as $index => $node ) {
			$nodes[ $index ]['name'] = $names[ $node['id'] ];

			if ( isset( $existing[ $node['id'] ] ) ) {
				$nodes[ $index ]['existing_id'] = $existing[ $node['id'] ];
			}

			$nodes[ $index ]['children'] = self::apply_names( $node['children'], $names, $existing );
		}

		return $nodes;
	}
}
