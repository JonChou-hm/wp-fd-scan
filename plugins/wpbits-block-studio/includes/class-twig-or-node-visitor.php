<?php
/**
 * Twig Or Node Visitor
 *
 * Transforms OrBinary nodes inside PrintNode (output context) into
 * wpbs_first_truthy() function calls so that `{{ a or b }}` returns
 * the first truthy operand value instead of a boolean.
 *
 * @package WPBitsBlockStudio
 * @since 1.0.0
 */

namespace WPBitsBlockStudio;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WPBitsBlockStudio\Vendor\Twig\Environment;
use WPBitsBlockStudio\Vendor\Twig\Node\Node;
use WPBitsBlockStudio\Vendor\Twig\Node\Nodes;
use WPBitsBlockStudio\Vendor\Twig\Node\PrintNode;
use WPBitsBlockStudio\Vendor\Twig\Node\Expression\Binary\OrBinary;
use WPBitsBlockStudio\Vendor\Twig\Node\Expression\FunctionExpression;
use WPBitsBlockStudio\Vendor\Twig\NodeVisitor\NodeVisitorInterface;

/**
 * Node Visitor that replaces OrBinary nodes with wpbs_first_truthy() calls
 * when they appear inside a PrintNode (output/expression context).
 *
 * This fixes the bug where Twig's `or` operator returns a boolean (1/0)
 * instead of the first truthy operand value in output context.
 *
 * The visitor does NOT transform OrBinary nodes in conditional context
 * (e.g., {% if a or b %}) where boolean evaluation is correct.
 */
class Twig_Or_Node_Visitor implements NodeVisitorInterface {

	/**
	 * Depth counter tracking how deep we are inside PrintNode contexts.
	 *
	 * @var int
	 */
	private $print_depth = 0;

	/**
	 * Called before child nodes are visited.
	 *
	 * Increments the print depth counter when entering a PrintNode.
	 *
	 * @param Node        $node The current node.
	 * @param Environment $env  The Twig environment.
	 * @return Node The unmodified node.
	 */
	public function enterNode( Node $node, Environment $env ): Node {
		if ( $node instanceof PrintNode ) {
			++$this->print_depth;
		}

		return $node;
	}

	/**
	 * Called after child nodes are visited.
	 *
	 * When leaving a PrintNode, decrements the depth counter.
	 * When leaving an OrBinary node inside a PrintNode context,
	 * replaces it with a wpbs_first_truthy(left, right) function call.
	 *
	 * @param Node        $node The current node.
	 * @param Environment $env  The Twig environment.
	 * @return Node|null The modified node or null to remove it.
	 */
	public function leaveNode( Node $node, Environment $env ): ?Node {
		if ( $node instanceof PrintNode ) {
			--$this->print_depth;
			return $node;
		}

		// Only transform OrBinary nodes that are inside a PrintNode context.
		if ( $node instanceof OrBinary && $this->print_depth > 0 ) {
			return $this->transform_or_binary( $node );
		}

		return $node;
	}

	/**
	 * Returns the priority for this visitor.
	 *
	 * @return int The priority level.
	 */
	public function getPriority(): int {
		return 0;
	}

	/**
	 * Transform an OrBinary node into a wpbs_first_truthy() function call.
	 *
	 * @param OrBinary $node The OrBinary node to transform.
	 * @return FunctionExpression The replacement function expression node.
	 */
	private function transform_or_binary( OrBinary $node ): FunctionExpression {
		$left  = $node->getNode( 'left' );
		$right = $node->getNode( 'right' );
		$line  = $node->getTemplateLine();

		// Build the arguments as a Nodes instance with integer keys (positional arguments).
		// This matches how the Twig parser creates positional function arguments.
		$arguments = new Nodes( array( $left, $right ) );

		// Create a FunctionExpression for wpbs_first_truthy(left, right).
		// Passing the function name as a string; the compile step will resolve
		// the TwigFunction from the environment.
		return new FunctionExpression( 'wpbs_first_truthy', $arguments, $line );
	}
}
