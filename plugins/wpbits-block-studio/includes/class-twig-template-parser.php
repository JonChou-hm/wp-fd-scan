<?php
/**
 * Twig Template Parser
 *
 * Parses Twig templates into Abstract Syntax Trees and validates syntax.
 *
 * @package WPBitsBlockStudio
 * @since 1.0.0
 */

namespace WPBitsBlockStudio;

use WPBitsBlockStudio\Traits\Singleton;
use WPBitsBlockStudio\Vendor\Twig\Environment;
use WPBitsBlockStudio\Vendor\Twig\Loader\ArrayLoader;
use WPBitsBlockStudio\Vendor\Twig\Error\SyntaxError;
use WPBitsBlockStudio\Vendor\Twig\Error\Error as TwigError;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Twig Template Parser class
 *
 * Parses Twig templates using the existing Twig lexer/parser and provides
 * security validation capabilities.
 *
 * @since 1.0.0
 */
class Twig_Template_Parser {
	use Singleton;

	/**
	 * Twig environment for parsing.
	 *
	 * @var Environment
	 */
	private $twig_env;

	/**
	 * Security manager instance.
	 *
	 * @var Twig_Render_Engine
	 */
	private $security_manager;

	/**
	 * Debug mode flag.
	 *
	 * @var bool
	 */
	private $debug_mode = false;

	/**
	 * Initialize the class.
	 */
	protected function init() {
		// Create a minimal Twig environment for parsing
		$loader           = new ArrayLoader();
		$this->twig_env   = new Environment( $loader );
		$this->debug_mode = defined( 'WP_DEBUG' ) && WP_DEBUG;

		// Add WordPress filters to the Twig environment
		$this->add_wordpress_filters();

		// Initialize security manager if available
		if ( class_exists( 'WPBitsBlockStudio\Twig_Render_Engine' ) ) {
			$this->security_manager = Twig_Render_Engine::instance();
		}
	}

	/**
	 * Add WordPress filters to the Twig environment.
	 */
	private function add_wordpress_filters() {
		// WordPress escaping filters
		$this->twig_env->addFilter(
			new \WPBitsBlockStudio\Vendor\Twig\TwigFilter(
				'esc_html',
				function ( $value ) {
					return esc_html( $value );
				}
			)
		);

		$this->twig_env->addFilter(
			new \WPBitsBlockStudio\Vendor\Twig\TwigFilter(
				'esc_attr',
				function ( $value ) {
					return esc_attr( $value );
				}
			)
		);

		$this->twig_env->addFilter(
			new \WPBitsBlockStudio\Vendor\Twig\TwigFilter(
				'esc_url',
				function ( $value ) {
					return esc_url( $value );
				}
			)
		);

		$this->twig_env->addFilter(
			new \WPBitsBlockStudio\Vendor\Twig\TwigFilter(
				'esc_js',
				function ( $value ) {
					return esc_js( $value );
				}
			)
		);

		$this->twig_env->addFilter(
			new \WPBitsBlockStudio\Vendor\Twig\TwigFilter(
				'wp_kses_post',
				function ( $value ) {
					return wp_kses_post( $value );
				}
			)
		);

		// WordPress utility filters
		$this->twig_env->addFilter(
			new \WPBitsBlockStudio\Vendor\Twig\TwigFilter(
				'wp_trim_words',
				function ( $text, $num_words = 55, $more = null ) {
					return wp_trim_words( $text, $num_words, $more );
				}
			)
		);

		$this->twig_env->addFilter(
			new \WPBitsBlockStudio\Vendor\Twig\TwigFilter(
				'sanitize_title',
				function ( $title ) {
					return sanitize_title( $title );
				}
			)
		);

		$this->twig_env->addFilter(
			new \WPBitsBlockStudio\Vendor\Twig\TwigFilter(
				'sanitize_key',
				function ( $key ) {
					return sanitize_key( $key );
				}
			)
		);

		// Date formatting filters
		$this->twig_env->addFilter(
			new \WPBitsBlockStudio\Vendor\Twig\TwigFilter(
				'date',
				function ( $date, $format = 'Y-m-d' ) {
					if ( empty( $date ) ) {
						return '';
					}
					$timestamp = is_numeric( $date ) ? $date : strtotime( $date );
					return gmdate( $format, $timestamp );
				}
			)
		);

		// String manipulation filters
		$this->twig_env->addFilter(
			new \WPBitsBlockStudio\Vendor\Twig\TwigFilter(
				'nl2br',
				function ( $value ) {
					return nl2br( $value );
				}
			)
		);

	}

	/**
	 * Parse Twig template into Abstract Syntax Tree.
	 *
	 * @param string $template Twig template content.
	 * @return array Array with 'success', 'ast', and optional 'error' keys.
	 */
	public function parse( $template ) {
		try {
			$this->log_debug(
				'Starting template parsing',
				array(
					'template_length'  => strlen( $template ),
					'template_preview' => substr( $template, 0, 100 ) . '...',
				)
			);

			// First validate syntax
			$validation_result = $this->validate_syntax( $template );
			if ( ! $validation_result['valid'] ) {
				return array(
					'success' => false,
					'error'   => $this->enhance_error_message( $validation_result['error'], $template ),
				);
			}

			// Parse template to get token stream
			$source = new \WPBitsBlockStudio\Vendor\Twig\Source( $template, 'template' );
			$tokens = $this->twig_env->tokenize( $source );

			$this->log_debug( 'Template tokenized successfully' );

			// Parse tokens to AST
			$ast = $this->twig_env->parse( $tokens );

			$this->log_debug( 'Template parsed to Twig AST successfully' );

			// Convert Twig AST to our simplified AST format
			$simplified_ast = $this->convert_twig_ast_to_simple_ast( $ast );

			$this->log_debug(
				'AST converted to simplified format',
				array(
					'nodes_count' => count( $simplified_ast['nodes'] ?? array() ),
				)
			);

			return array(
				'success' => true,
				'ast'     => $simplified_ast,
			);

		} catch ( SyntaxError $e ) {
			$error_message = $this->create_syntax_error_message( $e, $template );
			$this->log_error(
				'Twig syntax error',
				$error_message,
				array(
					'line'          => $e->getTemplateLine(),
					'template_name' => $e->getTemplateName(),
				)
			);

			return array(
				'success' => false,
				'error'   => $error_message,
			);
		} catch ( TwigError $e ) {
			$error_message = $this->create_twig_error_message( $e, $template );
			$this->log_error( 'Twig parsing error', $error_message );

			return array(
				'success' => false,
				'error'   => $error_message,
			);
		} catch ( \Exception $e ) {
			$error_message = $this->create_general_error_message( $e, $template );
			$this->log_error(
				'Template parsing exception',
				$error_message,
				array(
					'exception_type' => get_class( $e ),
					'file'           => $e->getFile(),
					'line'           => $e->getLine(),
				)
			);

			return array(
				'success' => false,
				'error'   => $error_message,
			);
		}
	}

	/**
	 * Validate Twig template syntax.
	 *
	 * @param string $template Twig template content.
	 * @return array Array with 'valid' boolean and optional 'error' message.
	 */
	public function validate_syntax( $template ) {
		try {
			$this->log_debug(
				'Starting syntax validation',
				array(
					'template_length' => strlen( $template ),
				)
			);

			// Create source object
			$source = new \WPBitsBlockStudio\Vendor\Twig\Source( $template, 'template' );

			// Tokenize to check for syntax errors
			$tokens = $this->twig_env->tokenize( $source );

			$this->log_debug( 'Template tokenized successfully during validation' );

			// Parse tokens to check for parsing errors
			$this->twig_env->parse( $tokens );

			$this->log_debug( 'Template parsed successfully during validation' );

			// Check security violations if security manager is available
			if ( $this->security_manager ) {
				$security_result = $this->security_manager->validate_template_security( $template );
				if ( ! $security_result['valid'] ) {
					$this->log_error( 'Security validation failed', $security_result['error'] );
					return array(
						'valid' => false,
						'error' => $this->enhance_security_error_message( $security_result['error'], $template ),
					);
				}
				$this->log_debug( 'Security validation passed' );
			}

			return array( 'valid' => true );

		} catch ( SyntaxError $e ) {
			$error_message = $this->create_syntax_error_message( $e, $template );
			$this->log_error(
				'Syntax validation failed',
				$error_message,
				array(
					'line' => $e->getTemplateLine(),
				)
			);

			return array(
				'valid' => false,
				'error' => $error_message,
			);
		} catch ( TwigError $e ) {
			$error_message = $this->create_twig_error_message( $e, $template );
			$this->log_error( 'Twig validation failed', $error_message );

			return array(
				'valid' => false,
				'error' => $error_message,
			);
		} catch ( \Exception $e ) {
			$error_message = $this->create_general_error_message( $e, $template );
			$this->log_error( 'Validation exception', $error_message );

			return array(
				'valid' => false,
				'error' => $error_message,
			);
		}
	}

	/**
	 * Extract variables used in the template.
	 *
	 * @param string $template Twig template content.
	 * @return array Array of variable names found in the template.
	 */
	public function extract_variables( $template ) {
		$variables = array();

		try {
			// Parse template to AST
			$parse_result = $this->parse( $template );
			if ( ! $parse_result['success'] ) {
				return $variables;
			}

			// Extract variables from AST
			$variables = $this->extract_variables_from_ast( $parse_result['ast'] );

		} catch ( \Exception $e ) {
			Debug_Logger::log( 'Twig variable extraction failed: ' . $e->getMessage() );
		}

		return array_unique( $variables );
	}

	/**
	 * Get security violations in the template.
	 *
	 * @param string $template Twig template content.
	 * @return array Array of security violations found.
	 */
	public function get_security_violations( $template ) {
		if ( ! $this->security_manager ) {
			return array();
		}

		$validation_result = $this->security_manager->validate_template_security( $template );

		if ( $validation_result['valid'] ) {
			return array();
		}

		return array(
			array(
				'type'    => 'security_violation',
				'message' => $validation_result['error'],
			),
		);
	}

	/**
	 * Convert Twig AST to simplified AST format.
	 *
	 * @param \WPBitsBlockStudio\Vendor\Twig\Node\Node $twig_ast Twig AST node.
	 * @return array Simplified AST structure.
	 */
	private function convert_twig_ast_to_simple_ast( $twig_ast ) {
		$ast = array(
			'type'  => 'template',
			'nodes' => array(),
		);

		// Convert Twig AST nodes to our simplified format
		$ast['nodes'] = $this->convert_node_to_simple_format( $twig_ast );

		return $ast;
	}

	/**
	 * Convert a Twig AST node to simplified format.
	 *
	 * @param \WPBitsBlockStudio\Vendor\Twig\Node\Node $node Twig AST node.
	 * @return array Simplified node structure.
	 */
	private function convert_node_to_simple_format( $node ) {
		$nodes = array();

		// Handle different node types
		if ( $node instanceof \WPBitsBlockStudio\Vendor\Twig\Node\ModuleNode ) {
			// Module node - get the body
			$body = $node->getNode( 'body' );
			return $this->convert_node_to_simple_format( $body );
		}

		// Handle specific node types directly (not as children)
		if ( $node instanceof \WPBitsBlockStudio\Vendor\Twig\Node\TextNode ) {
			// Single text node
			return array(
				array(
					'type'    => 'html',
					'content' => $node->getAttribute( 'data' ),
				),
			);
		}

		if ( $node instanceof \WPBitsBlockStudio\Vendor\Twig\Node\PrintNode ) {
			// Single print node (variable output)
			$expr = $node->getNode( 'expr' );
			return array( $this->convert_expression_to_simple_format( $expr ) );
		}

		if ( $node instanceof \WPBitsBlockStudio\Vendor\Twig\Node\IfNode ) {
			// Single conditional node
			return array( $this->convert_if_node_to_simple_format( $node ) );
		}

		if ( $node instanceof \WPBitsBlockStudio\Vendor\Twig\Node\ForNode ) {
			// Single loop node
			return array( $this->convert_for_node_to_simple_format( $node ) );
		}

		if ( $node instanceof \WPBitsBlockStudio\Vendor\Twig\Node\Node ) {
			// Iterate through child nodes
			foreach ( $node as $child ) {
				if ( $child instanceof \WPBitsBlockStudio\Vendor\Twig\Node\TextNode ) {
					// Text node
					$nodes[] = array(
						'type'    => 'html',
						'content' => $child->getAttribute( 'data' ),
					);
				} elseif ( $child instanceof \WPBitsBlockStudio\Vendor\Twig\Node\PrintNode ) {
					// Variable output node
					$expr    = $child->getNode( 'expr' );
					$nodes[] = $this->convert_expression_to_simple_format( $expr );
				} elseif ( $child instanceof \WPBitsBlockStudio\Vendor\Twig\Node\IfNode ) {
					// Conditional node
					$nodes[] = $this->convert_if_node_to_simple_format( $child );
				} elseif ( $child instanceof \WPBitsBlockStudio\Vendor\Twig\Node\ForNode ) {
					// Loop node
					$nodes[] = $this->convert_for_node_to_simple_format( $child );
				} else {
					// Recursively process other nodes
					$child_nodes = $this->convert_node_to_simple_format( $child );
					if ( is_array( $child_nodes ) ) {
						$nodes = array_merge( $nodes, $child_nodes );
					} else {
						$nodes[] = $child_nodes;
					}
				}
			}
		}

		return $nodes;
	}

	/**
	 * Convert Twig expression to simplified format.
	 *
	 * @param \WPBitsBlockStudio\Vendor\Twig\Node\Expression\AbstractExpression $expr Twig expression node.
	 * @return array Simplified expression structure.
	 */
	private function convert_expression_to_simple_format( $expr ) {
		if ( $expr instanceof \WPBitsBlockStudio\Vendor\Twig\Node\Expression\NameExpression ) {
			// Variable reference
			return array(
				'type' => 'variable',
				'name' => $expr->getAttribute( 'name' ),
			);
		}

		if ( $expr instanceof \WPBitsBlockStudio\Vendor\Twig\Node\Expression\ConstantExpression ) {
			// Literal value (string, number, boolean)
			return array(
				'type'  => 'literal',
				'value' => $expr->getAttribute( 'value' ),
			);
		}

		if ( $expr instanceof \WPBitsBlockStudio\Vendor\Twig\Node\Expression\GetAttrExpression ) {
			// Nested attribute access (e.g., post.title, user.profile.name)
			$node      = $expr->getNode( 'node' );
			$attribute = $expr->getNode( 'attribute' );

			// Build the full attribute path
			$base_name = $this->extract_variable_name_from_expression( $node );
			$attr_name = $this->extract_variable_name_from_expression( $attribute );

			return array(
				'type' => 'variable',
				'name' => $base_name . '.' . $attr_name,
			);
		}

		if ( $expr instanceof \WPBitsBlockStudio\Vendor\Twig\Node\Expression\Ternary\ConditionalTernary ) {
			// Ternary operator (test ? left : right)
			return array(
				'type'  => 'conditional_expr',
				'expr1' => $this->convert_expression_to_simple_format( $expr->getNode( 'test' ) ),
				'expr2' => $this->convert_expression_to_simple_format( $expr->getNode( 'left' ) ),
				'expr3' => $this->convert_expression_to_simple_format( $expr->getNode( 'right' ) ),
			);
		}

		if ( $expr instanceof \WPBitsBlockStudio\Vendor\Twig\Node\Expression\Binary\AbstractBinary ) {
			// Binary operator (left op right)
			$operator   = '';
			$class_name = get_class( $expr );

			// Map binary node class basenames to JS operators.
			// Using basenames (last part after backslash) because vendored Twig classes
			// are under WPBitsBlockStudio\Vendor\Twig\... which won't match 'Twig\...' keys.
			$operator_map = array(
				'AndBinary'          => 'and',
				'OrBinary'           => 'or',
				'EqualBinary'        => '==',
				'NotEqualBinary'     => '!=',
				'GreaterBinary'      => '>',
				'GreaterEqualBinary' => '>=',
				'LessBinary'         => '<',
				'LessEqualBinary'    => '<=',
				'AddBinary'          => '+',
				'SubBinary'          => '-',
				'MulBinary'          => '*',
				'DivBinary'          => '/',
				'ModBinary'          => '%',
				'ConcatBinary'       => '+', // Twig ~ concat → JS string concat (+)
			);

			// Extract just the class basename for robust matching.
			$class_parts = explode( '\\', $class_name );
			$class_base  = end( $class_parts );

			if ( isset( $operator_map[ $class_base ] ) ) {
				$operator = $operator_map[ $class_base ];
			} else {
				// Fallback to checking attributes if any
				try {
					$operator = $expr->getAttribute( 'operator' );
				} catch ( \Exception $e ) {
					// Last resort: strip 'Binary' suffix and lowercase.
					$operator = strtolower( str_replace( 'Binary', '', $class_base ) );
				}
			}

			return array(
				'type'     => 'binary_expr',
				'operator' => $operator,
				'left'     => $this->convert_expression_to_simple_format( $expr->getNode( 'left' ) ),
				'right'    => $this->convert_expression_to_simple_format( $expr->getNode( 'right' ) ),
			);
		}

		if ( $expr instanceof \WPBitsBlockStudio\Vendor\Twig\Node\Expression\FilterExpression ) {
			// Filtered expression
			$node   = $expr->getNode( 'node' );
			$filter = $expr->getNode( 'filter' );

			// Recursively convert the base expression
			$base_expr = $this->convert_expression_to_simple_format( $node );

			// Add the filter to the expression
			if ( ! isset( $base_expr['filters'] ) ) {
				$base_expr['filters'] = array();
			}
			
			// Extract filter name and arguments
			$filter_name = $filter->getAttribute( 'value' );
			$filter_data = array( 'name' => $filter_name );
			
			// Check if filter has arguments
			if ( $expr->hasNode( 'arguments' ) ) {
				$arguments_node = $expr->getNode( 'arguments' );
				$filter_data['arguments'] = array();
				
				// Extract argument values
				foreach ( $arguments_node as $arg ) {
					if ( $arg instanceof \WPBitsBlockStudio\Vendor\Twig\Node\Expression\ConstantExpression ) {
						$filter_data['arguments'][] = $arg->getAttribute( 'value' );
					}
				}
			}
			
			$base_expr['filters'][] = $filter_data;

			return $base_expr;
		}

		// Default fallback
		return array(
			'type' => 'variable',
			'name' => $this->extract_variable_name_from_expression( $expr ) ?: 'unknown',
		);
	}

	/**
	 * Extract variable name from any expression type.
	 *
	 * @param \WPBitsBlockStudio\Vendor\Twig\Node\Expression\AbstractExpression $expr Twig expression node.
	 * @return string Variable name.
	 */
	private function extract_variable_name_from_expression( $expr ) {
		if ( ! is_object( $expr ) ) {
			return 'unknown';
		}

		// 1. Handle GetAttrExpression (nested access)
		if ( method_exists( $expr, 'hasNode' ) && $expr->hasNode( 'node' ) && $expr->hasNode( 'attribute' ) ) {
			$node      = $expr->getNode( 'node' );
			$attribute = $expr->getNode( 'attribute' );

			$base_name = $this->extract_variable_name_from_expression( $node );
			$attr_name = $this->extract_variable_name_from_expression( $attribute );

			return ( $base_name !== 'unknown' && $attr_name !== 'unknown' ) ? $base_name . '.' . $attr_name : 'unknown';
		}

		// 2. Handle Binary expressions (and, or, etc) - take the left side as primary variable
		if ( method_exists( $expr, 'hasNode' ) && $expr->hasNode( 'left' ) ) {
			return $this->extract_variable_name_from_expression( $expr->getNode( 'left' ) );
		}

		// 3. Handle Unary expressions and Test expressions (is iterable, not, etc)
		// We want the node being tested, not the test name (which might be in an attribute 'name')
		if ( method_exists( $expr, 'hasNode' ) && $expr->hasNode( 'node' ) ) {
			return $this->extract_variable_name_from_expression( $expr->getNode( 'node' ) );
		}

		// 4. Handle simple variable nodes (NameExpression)
		if ( method_exists( $expr, 'hasAttribute' ) && $expr->hasAttribute( 'name' ) ) {
			return $expr->getAttribute( 'name' );
		}

		// 5. Handle constant nodes (ConstantExpression)
		if ( method_exists( $expr, 'hasAttribute' ) && $expr->hasAttribute( 'value' ) ) {
			return (string) $expr->getAttribute( 'value' );
		}

		// Fallback for some common internal Twig node classes if they don't support attributes
		$class_name = get_class( $expr );
		if ( strpos( $class_name, 'NameExpression' ) !== false || strpos( $class_name, 'Name' ) !== false ) {
			try {
				return $expr->getAttribute( 'name' ); } catch ( \Exception $e ) {
				}
		}

		return 'unknown';
	}

	/**
	 * Convert Twig if node to simplified format.
	 *
	 * @param \WPBitsBlockStudio\Vendor\Twig\Node\IfNode $node Twig if node.
	 * @return array Simplified conditional structure.
	 */
	private function convert_if_node_to_simple_format( $node ) {
		$tests = $node->getNode( 'tests' );

		// In Twig, tests are structured as pairs: [condition, body, condition, body, ...]
		// For if-else: [if_condition, if_body, else_condition, else_body]
		// For simple if: [if_condition, if_body]

		$condition = null;
		$then_body = null;

		// Get the first condition (index 0)
		if ( $tests->count() > 0 ) {
			$first_test = $tests->getNode( 0 );

			if ( $first_test instanceof \WPBitsBlockStudio\Vendor\Twig\Node\Expression\Test\TrueTest ) {
				// For TrueTest nodes, get the node being tested
				$condition = $first_test->getNode( 'node' );
			} elseif ( $first_test instanceof \WPBitsBlockStudio\Vendor\Twig\Node\Expression\AbstractExpression ) {
				// Standard expression
				$condition = $first_test;
			}
		}

		// Get the first body (index 1)
		if ( $tests->count() > 1 ) {
			$then_body = $tests->getNode( 1 );
		}

		// Extract condition variable name
		$condition_name = 'unknown';
		if ( $condition ) {
			$condition_name = $this->extract_variable_name_from_expression( $condition );
		}

		$then_nodes = $then_body ? $this->convert_node_to_simple_format( $then_body ) : array();

		$conditional = array(
			'type'      => 'conditional',
			'condition' => $condition ? $this->convert_expression_to_simple_format( $condition ) : array(
				'type'  => 'literal',
				'value' => true,
			),
			'then'      => $then_nodes,
		);

		// Check for else clause - in Twig, this would be at index 2 (else condition) and 3 (else body)
		// But for simple if-else, the else condition is usually a constant true, so we look for index 2
		if ( $tests->count() > 2 ) {
			$else_body = null;

			// Check if index 2 is a condition or directly a body
			$potential_else_condition = $tests->getNode( 2 );

			if ( $potential_else_condition instanceof \WPBitsBlockStudio\Vendor\Twig\Node\Expression\ConstantExpression &&
				$potential_else_condition->getAttribute( 'value' ) === true ) {
				// This is an else clause (condition is constant true)
				if ( $tests->count() > 3 ) {
					$else_body = $tests->getNode( 3 );
				}
			} else {
				// This might be the else body directly
				$else_body = $potential_else_condition;
			}

			if ( $else_body ) {
				$conditional['else'] = $this->convert_node_to_simple_format( $else_body );
			}
		}

		// Also check the main IfNode for else clause (alternative structure)
		if ( empty( $conditional['else'] ) && $node->hasNode( 'else' ) ) {
			$else_body = $node->getNode( 'else' );

			// Handle TextNode directly (single text content)
			if ( $else_body instanceof \WPBitsBlockStudio\Vendor\Twig\Node\TextNode ) {
				$conditional['else'] = array(
					array(
						'type'    => 'html',
						'content' => $else_body->getAttribute( 'data' ),
					),
				);
			} else {
				// Handle other node types
				$conditional['else'] = $this->convert_node_to_simple_format( $else_body );
			}
		}

		return $conditional;
	}

	/**
	 * Convert Twig for node to simplified format.
	 *
	 * @param \WPBitsBlockStudio\Vendor\Twig\Node\ForNode $node Twig for node.
	 * @return array Simplified loop structure.
	 */
	private function convert_for_node_to_simple_format( $node ) {
		$seq          = $node->getNode( 'seq' );
		$value_target = $node->getNode( 'value_target' );
		$body         = $node->getNode( 'body' );

		// Extract array variable name
		$array_name = $this->extract_variable_name_from_expression( $seq );

		return array(
			'type'  => 'loop',
			'array' => array(
				'type' => 'variable',
				'name' => $array_name,
			),
			'item'  => $value_target->getAttribute( 'name' ),
			'body'  => $this->convert_node_to_simple_format( $body ),
		);
	}

	/**
	 * Extract variables from simplified AST.
	 *
	 * @param array $ast Simplified AST structure.
	 * @return array Array of variable names.
	 */
	private function extract_variables_from_ast( $ast ) {
		$variables = array();

		if ( isset( $ast['nodes'] ) && is_array( $ast['nodes'] ) ) {
			foreach ( $ast['nodes'] as $node ) {
				$variables = array_merge( $variables, $this->extract_variables_from_node( $node ) );
			}
		}

		return $variables;
	}

	/**
	 * Extract variables from a single AST node.
	 *
	 * @param array $node AST node.
	 * @return array Array of variable names.
	 */
	private function extract_variables_from_node( $node ) {
		$variables = array();

		if ( ! is_array( $node ) ) {
			return $variables;
		}

		switch ( $node['type'] ?? '' ) {
			case 'variable':
				if ( isset( $node['name'] ) ) {
					$variables[] = $node['name'];
				}
				break;

			case 'conditional':
				if ( isset( $node['condition'] ) ) {
					$variables = array_merge( $variables, $this->extract_variables_from_node( $node['condition'] ) );
				}
				if ( isset( $node['then'] ) && is_array( $node['then'] ) ) {
					foreach ( $node['then'] as $then_node ) {
						$variables = array_merge( $variables, $this->extract_variables_from_node( $then_node ) );
					}
				}
				if ( isset( $node['else'] ) && is_array( $node['else'] ) ) {
					foreach ( $node['else'] as $else_node ) {
						$variables = array_merge( $variables, $this->extract_variables_from_node( $else_node ) );
					}
				}
				break;

			case 'loop':
				if ( isset( $node['array'] ) ) {
					$variables = array_merge( $variables, $this->extract_variables_from_node( $node['array'] ) );
				}
				if ( isset( $node['body'] ) && is_array( $node['body'] ) ) {
					foreach ( $node['body'] as $body_node ) {
						$variables = array_merge( $variables, $this->extract_variables_from_node( $body_node ) );
					}
				}
				break;
		}

		return $variables;
	}

	/**
	 * Create detailed syntax error message with line context.
	 *
	 * @param SyntaxError $e Twig syntax error.
	 * @param string      $template Template content.
	 * @return string Enhanced error message.
	 */
	private function create_syntax_error_message( SyntaxError $e, $template ) {
		$line_number   = $e->getTemplateLine();
		$error_message = sprintf(
			/* translators: "Twig" is a template engine name and should not be translated. %1$s: error message, %2$d: line number */
			__( 'Twig syntax error: %1$s (line %2$d)', 'wpbits-block-studio' ),
			$e->getMessage(),
			$line_number
		);

		if ( $this->debug_mode ) {
			$context        = $this->get_line_context( $template, $line_number );
			/* translators: %1$s: template context with line numbers */
			$error_message .= "\n\n" . sprintf( __( 'Template context: %1$s', 'wpbits-block-studio' ), "\n" . $context );
		}

		return $error_message;
	}

	/**
	 * Create detailed Twig error message.
	 *
	 * @param TwigError $e Twig error.
	 * @param string    $template Template content.
	 * @return string Enhanced error message.
	 */
	private function create_twig_error_message( TwigError $e, $template ) {
		$error_message = sprintf(
			/* translators: "Twig" is a template engine name and should not be translated. %1$s: error message */
			__( 'Twig parsing error: %1$s', 'wpbits-block-studio' ),
			$e->getMessage()
		);

		if ( $this->debug_mode && method_exists( $e, 'getTemplateLine' ) ) {
			$line_number = $e->getTemplateLine();
			if ( $line_number > 0 ) {
				$context        = $this->get_line_context( $template, $line_number );
				/* translators: %1$s: template context with line numbers */
				$error_message .= "\n\n" . sprintf( __( 'Template context: %1$s', 'wpbits-block-studio' ), "\n" . $context );
			}
		}

		return $error_message;
	}

	/**
	 * Create general error message with debug information.
	 *
	 * @param \Exception $e Exception.
	 * @param string     $template Template content.
	 * @return string Enhanced error message.
	 */
	private function create_general_error_message( \Exception $e, $template ) {
		$error_message = sprintf(
			/* translators: %1$s: error message */
			__( 'Template parsing failed: %1$s', 'wpbits-block-studio' ),
			$e->getMessage()
		);

		if ( $this->debug_mode ) {
			$error_message .= "\n\n" . __( 'Debug information:', 'wpbits-block-studio' ) . "\n";
			$error_message .= sprintf( "Exception type: %s\n", get_class( $e ) );
			$error_message .= sprintf( "File: %s\n", $e->getFile() );
			$error_message .= sprintf( "Line: %d\n", $e->getLine() );
			$error_message .= sprintf( "Template length: %d characters\n", strlen( $template ) );
		}

		return $error_message;
	}

	/**
	 * Enhance security error message with context.
	 *
	 * @param string $error Security error message.
	 * @param string $template Template content.
	 * @return string Enhanced error message.
	 */
	private function enhance_security_error_message( $error, $template ) {
		$error_message = sprintf(
			/* translators: %1$s: security error message */
			__( 'Security validation failed: %1$s', 'wpbits-block-studio' ),
			$error
		);

		if ( $this->debug_mode ) {
			// Try to find the problematic pattern in the template
			$security_patterns = array(
				'include' => '/\{\%\s*include\s+/',
				'extends' => '/\{\%\s*extends\s+/',
				'embed'   => '/\{\%\s*embed\s+/',
				'macro'   => '/\{\%\s*macro\s+/',
				'import'  => '/\{\%\s*import\s+/',
			);

			foreach ( $security_patterns as $pattern_name => $pattern ) {
				if ( preg_match( $pattern, $template, $matches, PREG_OFFSET_CAPTURE ) ) {
					$offset         = $matches[0][1];
					$line_number    = substr_count( substr( $template, 0, $offset ), "\n" ) + 1;
					$error_message .= "\n\n" . sprintf(
						/* translators: %1$s: pattern name, %2$d: line number */
						__( 'Potential security issue found: %1$s pattern at line %2$d', 'wpbits-block-studio' ),
						$pattern_name,
						$line_number
					);
					$context        = $this->get_line_context( $template, $line_number );
					$error_message .= "\n" . $context;
					break;
				}
			}
		}

		return $error_message;
	}

	/**
	 * Enhance error message with additional context.
	 *
	 * @param string $error Original error message.
	 * @param string $template Template content.
	 * @return string Enhanced error message.
	 */
	private function enhance_error_message( $error, $template ) {
		if ( ! $this->debug_mode ) {
			return $error;
		}

		// Extract line number from error message if present
		if ( preg_match( '/line (\d+)/', $error, $matches ) ) {
			$line_number = (int) $matches[1];
			$context     = $this->get_line_context( $template, $line_number );
			/* translators: %1$s: template context with line numbers */
			return $error . "\n\n" . sprintf( __( 'Template context: %1$s', 'wpbits-block-studio' ), "\n" . $context );
		}

		return $error;
	}

	/**
	 * Get line context around a specific line number.
	 *
	 * @param string $template Template content.
	 * @param int    $line_number Target line number.
	 * @param int    $context_lines Number of context lines before and after.
	 * @return string Line context with line numbers.
	 */
	private function get_line_context( $template, $line_number, $context_lines = 3 ) {
		$lines       = explode( "\n", $template );
		$total_lines = count( $lines );

		$start = max( 0, $line_number - $context_lines - 1 );
		$end   = min( $total_lines - 1, $line_number + $context_lines - 1 );

		$context = array();
		for ( $i = $start; $i <= $end; $i++ ) {
			$current_line = $i + 1;
			$marker       = ( $current_line === $line_number ) ? '>>> ' : '    ';
			$context[]    = sprintf( '%s%3d: %s', $marker, $current_line, $lines[ $i ] );
		}

		return implode( "\n", $context );
	}

	/**
	 * Log debug information.
	 *
	 * @param string $message Debug message.
	 * @param array  $context Debug context.
	 */
	private function log_debug( $message, $context = array() ) {
		if ( ! $this->debug_mode ) {
			return;
		}

		$log_message = '[Twig Template Parser] ' . $message;
		if ( ! empty( $context ) ) {
			$log_message .= ' | Context: ' . wp_json_encode( $context );
		}

		Debug_Logger::log( $log_message );
	}

	/**
	 * Log error information.
	 *
	 * @param string $message Error message.
	 * @param string $details Error details.
	 * @param array  $context Error context.
	 */
	private function log_error( $message, $details, $context = array() ) {
		$log_message = '[Twig Template Parser ERROR] ' . $message . ': ' . $details;
		if ( ! empty( $context ) ) {
			$log_message .= ' | Context: ' . wp_json_encode( $context );
		}

		Debug_Logger::log( $log_message );
	}
}
