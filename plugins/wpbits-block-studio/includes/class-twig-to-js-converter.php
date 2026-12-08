<?php
/**
 * Twig to JavaScript Converter
 *
 * Converts Twig templates to JavaScript code for static block rendering.
 *
 * @package WPBitsBlockStudio
 * @since 1.0.0
 */

namespace WPBitsBlockStudio;

use WPBitsBlockStudio\Traits\Singleton;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Twig to JavaScript Converter class
 *
 * Converts Twig templates to JavaScript save functions for static blocks.
 *
 * @since 1.0.0
 */
class Twig_To_JS_Converter {
	use Singleton;

	/**
	 * Twig Template Parser instance.
	 *
	 * @var Twig_Template_Parser
	 */
	private $parser;

	/**
	 * JavaScript Code Generator instance.
	 *
	 * @var JavaScript_Code_Generator
	 */
	private $js_generator;

	/**
	 * Debug mode flag.
	 *
	 * @var bool
	 */
	private $debug_mode = false;

	/**
	 * Error context for detailed reporting.
	 *
	 * @var array
	 */
	private $error_context = array();

	/**
	 * Initialize the class.
	 */
	protected function init() {
		$this->parser     = Twig_Template_Parser::instance();
		$this->debug_mode = defined( 'WP_DEBUG' ) && WP_DEBUG;
	}

	/**
	 * Get JavaScript Code Generator instance (lazy loading).
	 *
	 * @return JavaScript_Code_Generator|null
	 */
	private function get_js_generator() {
		if ( null === $this->js_generator ) {
			// Check if JavaScript_Code_Generator class exists before instantiating
			if ( class_exists( 'WPBitsBlockStudio\JavaScript_Code_Generator' ) ) {
				$this->js_generator = JavaScript_Code_Generator::instance();
			} else {
				Debug_Logger::log( '[Twig-to-JS Converter] JavaScript_Code_Generator class not found' );
				return null;
			}
		}

		return $this->js_generator;
	}

	/**
	 * Convert Twig template to JavaScript save function code.
	 *
	 * @param string $twig_template The Twig template content.
	 * @param array  $attributes_schema Block attributes schema.
	 * @param bool   $is_edit Whether this is for the edit function.
	 * @param array  $block_config Optional block configuration.
	 * @return array Array with 'success', 'javascript', and optional 'error' keys.
	 */
	public function convert_template( $twig_template, $attributes_schema, $is_edit = false, $block_config = array() ) {
		// Initialize error context
		$this->error_context = array(
			'template_length'  => strlen( $twig_template ),
			'attributes_count' => count( $attributes_schema ),
			'timestamp'        => current_time( 'mysql' ),
		);

		try {
			$this->log_debug(
				'Starting Twig template conversion',
				array(
					'template_preview' => substr( $twig_template, 0, 100 ) . '...',
					'attributes'       => array_keys( $attributes_schema ),
				)
			);

			// Validate template syntax first
			$validation_result = $this->parser->validate_syntax( $twig_template );
			if ( ! $validation_result['valid'] ) {
				// Try fallback rendering for syntax errors
				$fallback_result = $this->attempt_fallback_rendering( $twig_template, $attributes_schema, 'syntax_validation', $is_edit );
				if ( $fallback_result['success'] ) {
					return $fallback_result;
				}

				$error = $this->create_detailed_error(
					'Template validation failed',
					$validation_result['error'],
					array(
						'step'               => 'syntax_validation',
						'template_preview'   => $this->get_template_preview_with_line_numbers( $twig_template ),
						'fallback_attempted' => true,
						'fallback_error'     => $fallback_result['error'] ?? 'Unknown fallback error',
					)
				);
				return array(
					'success' => false,
					'error'   => $error,
				);
			}

			// Parse Twig template to AST
			$ast_result = $this->parser->parse( $twig_template );
			if ( ! $ast_result['success'] ) {
				// Try fallback rendering for parsing errors
				$fallback_result = $this->attempt_fallback_rendering( $twig_template, $attributes_schema, 'ast_parsing', $is_edit );
				if ( $fallback_result['success'] ) {
					return $fallback_result;
				}

				$error = $this->create_detailed_error(
					'Template parsing failed',
					$ast_result['error'],
					array(
						'step'               => 'ast_parsing',
						'template_preview'   => $this->get_template_preview_with_line_numbers( $twig_template ),
						'fallback_attempted' => true,
						'fallback_error'     => $fallback_result['error'] ?? 'Unknown fallback error',
					)
				);
				return array(
					'success' => false,
					'error'   => $error,
				);
			}

			$this->log_debug(
				'Template parsed successfully',
				array(
					'ast_nodes_count' => count( $ast_result['ast']['nodes'] ?? array() ),
				)
			);

			// Generate JavaScript code from AST
			$js_generator = $this->get_js_generator();
			if ( ! $js_generator ) {
				$error = $this->create_detailed_error(
					'JavaScript generator not available',
					'JavaScript_Code_Generator class could not be loaded',
					array(
						'step'        => 'js_generation_unavailable',
						'ast_preview' => $this->get_ast_preview( $ast_result['ast'] ),
					)
				);
				return array(
					'success' => false,
					'error'   => $error,
				);
			}

			$js_result = $js_generator->generate_save_function( $ast_result['ast'], $attributes_schema, $block_config, $is_edit );
			if ( ! $js_result['success'] ) {
				// Try fallback rendering for JavaScript generation errors
				$fallback_result = $this->attempt_fallback_rendering( $twig_template, $attributes_schema, 'js_generation', $is_edit );
				if ( $fallback_result['success'] ) {
					return $fallback_result;
				}

				$error = $this->create_detailed_error(
					'JavaScript generation failed',
					$js_result['error'],
					array(
						'step'               => 'js_generation',
						'ast_preview'        => $this->get_ast_preview( $ast_result['ast'] ),
						'fallback_attempted' => true,
						'fallback_error'     => $fallback_result['error'] ?? 'Unknown fallback error',
					)
				);
				return array(
					'success' => false,
					'error'   => $error,
				);
			}

			// Validate generated JavaScript
			$js_validation = $this->validate_generated_javascript( $js_result['code'] );
			if ( ! $js_validation['valid'] ) {
				// Try fallback rendering for JavaScript validation errors
				$fallback_result = $this->attempt_fallback_rendering( $twig_template, $attributes_schema, 'js_validation', $is_edit );
				if ( $fallback_result['success'] ) {
					return $fallback_result;
				}

				$error = $this->create_detailed_error(
					'Generated JavaScript validation failed',
					$js_validation['error'],
					array(
						'step'                   => 'js_validation',
						'generated_code_preview' => substr( $js_result['code'], 0, 200 ) . '...',
						'fallback_attempted'     => true,
						'fallback_error'         => $fallback_result['error'] ?? 'Unknown fallback error',
					)
				);
				return array(
					'success' => false,
					'error'   => $error,
				);
			}

			$this->log_debug(
				'Template conversion completed successfully',
				array(
					'generated_code_length' => strlen( $js_result['code'] ),
				)
			);

			return array(
				'success'    => true,
				'javascript' => $js_result['code'],
			);

		} catch ( \Exception $e ) {
			// Try fallback rendering for exceptions
			$fallback_result = $this->attempt_fallback_rendering( $twig_template, $attributes_schema, 'exception_handling', $is_edit );
			if ( $fallback_result['success'] ) {
				$this->log_debug(
					'Exception occurred but fallback rendering succeeded',
					array(
						'exception' => $e->getMessage(),
					)
				);
				return $fallback_result;
			}

			$error = $this->create_detailed_error(
				'Template conversion failed with exception',
				$e->getMessage(),
				array(
					'step'               => 'exception_handling',
					'exception_type'     => get_class( $e ),
					'file'               => $e->getFile(),
					'line'               => $e->getLine(),
					'trace'              => $this->debug_mode ? $e->getTraceAsString() : 'Enable WP_DEBUG for full trace',
					'fallback_attempted' => true,
					'fallback_error'     => $fallback_result['error'] ?? 'Unknown fallback error',
				)
			);
			return array(
				'success' => false,
				'error'   => $error,
			);
		}
	}

	/**
	 * Parse Twig template to Abstract Syntax Tree.
	 *
	 * @param string $template Twig template content.
	 * @return array AST representation.
	 */
	private function parse_twig_to_ast( $template ) {
		return $this->parser->parse( $template );
	}

	/**
	 * Convert AST to JavaScript code.
	 *
	 * @param array $ast Abstract Syntax Tree.
	 * @param array $context Conversion context.
	 * @return string JavaScript code.
	 */
	private function convert_ast_to_js( $ast, $context ) {
		$js_generator = $this->get_js_generator();
		return $js_generator ? $js_generator->generate_from_ast( $ast, $context ) : null;
	}

	/**
	 * Convert Twig variables to JavaScript attribute access.
	 *
	 * @param array $node AST node representing a variable.
	 * @return string JavaScript code for variable access.
	 */
	private function convert_variables( $node ) {
		$js_generator = $this->get_js_generator();
		return $js_generator ? $js_generator->generate_attribute_access( $node ) : null;
	}

	/**
	 * Convert Twig filters to JavaScript function calls.
	 *
	 * @param array $node AST node representing a filter.
	 * @return string JavaScript code for filter application.
	 */
	private function convert_filters( $node ) {
		$js_generator = $this->get_js_generator();
		return $js_generator ? $js_generator->generate_filter_application( $node ) : null;
	}

	/**
	 * Convert Twig conditionals to JavaScript conditional statements.
	 *
	 * @param array $node AST node representing a conditional.
	 * @return string JavaScript code for conditional logic.
	 */
	private function convert_conditionals( $node ) {
		$js_generator = $this->get_js_generator();
		return $js_generator ? $js_generator->generate_conditional_logic( $node ) : null;
	}

	/**
	 * Convert Twig loops to JavaScript array iteration.
	 *
	 * @param array $node AST node representing a loop.
	 * @return string JavaScript code for loop iteration.
	 */
	private function convert_loops( $node ) {
		$js_generator = $this->get_js_generator();
		return $js_generator ? $js_generator->generate_loop_iteration( $node ) : null;
	}

	/**
	 * Optimize generated JavaScript code.
	 *
	 * @param string $js_code Raw JavaScript code.
	 * @return string Optimized JavaScript code.
	 */
	private function optimize_javascript( $js_code ) {
		$js_generator = $this->get_js_generator();
		return $js_generator ? $js_generator->optimize_code( $js_code ) : $js_code;
	}

	/**
	 * Create detailed error message with context.
	 *
	 * @param string $message Main error message.
	 * @param string $details Detailed error information.
	 * @param array  $context Additional context information.
	 * @return string Formatted error message.
	 */
	private function create_detailed_error( $message, $details, $context = array() ) {
		$error_data = array_merge( $this->error_context, $context );

		$error_message = sprintf(
			/* translators: %1$s: main error message, %2$s: detailed error */
			__( '%1$s: %2$s', 'wpbits-block-studio' ),
			$message,
			$details
		);

		if ( $this->debug_mode ) {
			$error_message .= "\n\n" . __( 'Debug Information:', 'wpbits-block-studio' ) . "\n";
			foreach ( $error_data as $key => $value ) {
				if ( is_array( $value ) || is_object( $value ) ) {
					$value = wp_json_encode( $value, JSON_PRETTY_PRINT );
				}
				$error_message .= sprintf( "- %s: %s\n", ucfirst( str_replace( '_', ' ', $key ) ), $value );
			}
		}

		// Log error for debugging
		$this->log_error( $message, $details, $error_data );

		return $error_message;
	}

	/**
	 * Get template preview with line numbers for error reporting.
	 *
	 * @param string $template Template content.
	 * @param int    $context_lines Number of context lines around errors.
	 * @return string Template preview with line numbers.
	 */
	private function get_template_preview_with_line_numbers( $template, $context_lines = 5 ) {
		$lines       = explode( "\n", $template );
		$total_lines = count( $lines );

		$preview = array();
		for ( $i = 0; $i < min( $total_lines, $context_lines * 2 ); $i++ ) {
			$line_number = $i + 1;
			$preview[]   = sprintf( '%3d: %s', $line_number, $lines[ $i ] );
		}

		if ( $total_lines > $context_lines * 2 ) {
			$preview[] = '... (' . ( $total_lines - $context_lines * 2 ) . ' more lines)';
		}

		return implode( "\n", $preview );
	}

	/**
	 * Get AST preview for error reporting.
	 *
	 * @param array $ast Abstract Syntax Tree.
	 * @return string AST preview.
	 */
	private function get_ast_preview( $ast ) {
		if ( ! is_array( $ast ) ) {
			return 'Invalid AST structure';
		}

		$preview = array(
			'type'        => $ast['type'] ?? 'unknown',
			'nodes_count' => count( $ast['nodes'] ?? array() ),
		);

		if ( isset( $ast['nodes'] ) && is_array( $ast['nodes'] ) ) {
			$node_types = array();
			foreach ( array_slice( $ast['nodes'], 0, 5 ) as $node ) {
				$node_types[] = $node['type'] ?? 'unknown';
			}
			$preview['first_node_types'] = $node_types;
		}

		return wp_json_encode( $preview, JSON_PRETTY_PRINT );
	}

	/**
	 * Validate generated JavaScript code.
	 *
	 * @param string $js_code Generated JavaScript code.
	 * @return array Validation result with 'valid' boolean and optional 'error'.
	 */
	private function validate_generated_javascript( $js_code ) {
		// Basic JavaScript syntax validation
		$validation_errors = array();

		// Check for balanced parentheses
		$paren_count = substr_count( $js_code, '(' ) - substr_count( $js_code, ')' );
		if ( $paren_count !== 0 ) {
			$validation_errors[] = sprintf(
				/* translators: %1$d: parentheses imbalance count */
				__( 'Unbalanced parentheses (difference: %1$d)', 'wpbits-block-studio' ),
				$paren_count
			);
		}

		// Check for balanced brackets
		$bracket_count = substr_count( $js_code, '[' ) - substr_count( $js_code, ']' );
		if ( $bracket_count !== 0 ) {
			$validation_errors[] = sprintf(
				/* translators: %1$d: brackets imbalance count */
				__( 'Unbalanced brackets (difference: %1$d)', 'wpbits-block-studio' ),
				$bracket_count
			);
		}

		// Check for balanced braces
		$brace_count = substr_count( $js_code, '{' ) - substr_count( $js_code, '}' );
		if ( $brace_count !== 0 ) {
			$validation_errors[] = sprintf(
				/* translators: %1$d: braces imbalance count */
				__( 'Unbalanced braces (difference: %1$d)', 'wpbits-block-studio' ),
				$brace_count
			);
		}

		// Check for common JavaScript syntax issues
		if ( preg_match( '/\bundefined\s*\(/', $js_code ) ) {
			$validation_errors[] = __( 'Potential undefined function call detected', 'wpbits-block-studio' );
		}

		if ( preg_match( '/\.\s*\.\s*\./', $js_code ) ) {
			// Dots inside string literals (e.g., "Enter text...") are valid JavaScript.
			// Only flag if dots appear outside of string literals.
			$code_without_strings = preg_replace( '/"(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\'/', '""', $js_code );
			if ( preg_match( '/\.\s*\.\s*\./', $code_without_strings ) ) {
				$validation_errors[] = __( 'Invalid property access pattern detected', 'wpbits-block-studio' );
			}
		}

		// Check for required function structure
		if ( ! preg_match( '/function\s*\(\s*attributes\s*\)/', $js_code ) ) {
			$validation_errors[] = __( 'Generated code does not contain required save function structure', 'wpbits-block-studio' );
		}

		if ( empty( $validation_errors ) ) {
			return array( 'valid' => true );
		}

		return array(
			'valid' => false,
			'error' => implode( '; ', $validation_errors ),
		);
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

		$log_message = '[Twig-to-JS Converter] ' . $message;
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
		$log_message = '[Twig-to-JS Converter ERROR] ' . $message . ': ' . $details;
		if ( ! empty( $context ) ) {
			$log_message .= ' | Context: ' . wp_json_encode( $context );
		}

		Debug_Logger::log( $log_message );
	}

	/**
	 * Attempt fallback rendering when conversion fails.
	 *
	 * @param string $twig_template Original Twig template.
	 * @param array  $attributes_schema Block attributes schema.
	 * @param string $failure_step Step where the failure occurred.
	 * @return array Fallback result with 'success', 'javascript', and optional 'error' keys.
	 */
	private function attempt_fallback_rendering( $twig_template, $attributes_schema, $failure_step, $is_edit = false ) {
		$this->log_debug(
			'Attempting fallback rendering',
			array(
				'failure_step'    => $failure_step,
				'template_length' => strlen( $twig_template ),
			)
		);

		try {
			// Try different fallback strategies based on the failure step
			switch ( $failure_step ) {
				case 'syntax_validation':
				case 'ast_parsing':
					// Try to create a simplified template by removing complex Twig constructs
					$simplified_template = $this->create_simplified_template( $twig_template );
					if ( $simplified_template !== $twig_template ) {
						$this->log_debug( 'Trying simplified template fallback' );
						return $this->convert_template_without_fallback( $simplified_template, $attributes_schema, $is_edit );
					}
					break;

				case 'js_generation':
				case 'js_validation':
					// Try to generate a basic template with just attribute output
					$basic_template = $this->create_basic_attribute_template( $attributes_schema );
					$this->log_debug( 'Trying basic attribute template fallback' );
					return $this->convert_template_without_fallback( $basic_template, $attributes_schema, $is_edit );

				case 'exception_handling':
					// Try the most basic fallback - empty div with attributes
					$minimal_template = $this->create_minimal_template();
					$this->log_debug( 'Trying minimal template fallback' );
					return $this->convert_template_without_fallback( $minimal_template, $attributes_schema, $is_edit );
			}

			// If no specific fallback worked, try the basic attribute template
			$basic_template = $this->create_basic_attribute_template( $attributes_schema );
			$this->log_debug( 'Trying final basic template fallback' );
			return $this->convert_template_without_fallback( $basic_template, $attributes_schema, $is_edit );

		} catch ( \Exception $e ) {
			$this->log_error(
				'Fallback rendering failed',
				$e->getMessage(),
				array(
					'failure_step' => $failure_step,
				)
			);

			return array(
				'success' => false,
				'error'   => sprintf(
					/* translators: %1$s: error message */
					__( 'Fallback rendering failed: %1$s', 'wpbits-block-studio' ),
					$e->getMessage()
				),
			);
		}
	}

	/**
	 * Convert template without attempting fallback (to prevent infinite recursion).
	 *
	 * @param string $twig_template Twig template content.
	 * @param array  $attributes_schema Block attributes schema.
	 * @return array Conversion result.
	 */
	private function convert_template_without_fallback( $twig_template, $attributes_schema, $is_edit = false ) {
		// Check if js_generator is available
		$js_generator = $this->get_js_generator();
		if ( ! $js_generator ) {
			return array(
				'success' => false,
				'error'   => 'JavaScript generator not available',
			);
		}

		// Validate template syntax
		$validation_result = $this->parser->validate_syntax( $twig_template );
		if ( ! $validation_result['valid'] ) {
			return array(
				'success' => false,
				'error'   => $validation_result['error'],
			);
		}

		// Parse template
		$ast_result = $this->parser->parse( $twig_template );
		if ( ! $ast_result['success'] ) {
			return array(
				'success' => false,
				'error'   => $ast_result['error'],
			);
		}

		// Generate JavaScript
		$js_result = $js_generator->generate_save_function( $ast_result['ast'], $attributes_schema, array(), $is_edit );
		if ( ! $js_result['success'] ) {
			return array(
				'success' => false,
				'error'   => $js_result['error'],
			);
		}

		return array(
			'success'    => true,
			'javascript' => $js_result['code'],
		);
	}

	/**
	 * Create simplified template by removing complex Twig constructs.
	 *
	 * @param string $twig_template Original template.
	 * @return string Simplified template.
	 */
	private function create_simplified_template( $twig_template ) {
		$simplified = $twig_template;

		// Remove complex Twig constructs that might cause parsing issues
		$patterns_to_remove = array(
			// Remove complex filters with parameters
			'/\|\s*\w+\([^)]*\)/',
			// Remove nested conditionals (keep simple ones)
			'/\{\%\s*if\s+[^%]*\{\%\s*if\s+.*?\{\%\s*endif\s*\%\}.*?\{\%\s*endif\s*\%\}/s',
			// Remove complex loops with conditions
			'/\{\%\s*for\s+\w+\s+in\s+[^%]*if\s+[^%]*\%\}.*?\{\%\s*endfor\s*\%\}/s',
			// Remove macro definitions
			'/\{\%\s*macro\s+.*?\{\%\s*endmacro\s*\%\}/s',
			// Remove set statements
			'/\{\%\s*set\s+.*?\%\}/',
		);

		foreach ( $patterns_to_remove as $pattern ) {
			$simplified = preg_replace( $pattern, '', $simplified );
		}

		// Clean up extra whitespace
		$simplified = preg_replace( '/\s+/', ' ', $simplified );
		$simplified = trim( $simplified );

		return $simplified;
	}

	/**
	 * Create basic template that outputs all attributes.
	 *
	 * @param array $attributes_schema Block attributes schema.
	 * @return string Basic template.
	 */
	private function create_basic_attribute_template( $attributes_schema ) {
		$template_parts = array( '<div>' );

		foreach ( $attributes_schema as $attr_name => $attr_config ) {
			$attr_type = $attr_config['type'] ?? 'string';

			// Create appropriate output based on attribute type
			switch ( $attr_type ) {
				case 'boolean':
					$template_parts[] = "{% if {$attr_name} %}";
					$template_parts[] = "<p>{{ {$attr_name}|esc_html }}</p>";
					$template_parts[] = '{% endif %}';
					break;

				case 'array':
					$template_parts[] = "{% if {$attr_name} %}";
					$template_parts[] = "{% for item in {$attr_name} %}";
					$template_parts[] = '<p>{{ item|esc_html }}</p>';
					$template_parts[] = '{% endfor %}';
					$template_parts[] = '{% endif %}';
					break;

				default:
					$template_parts[] = "{% if {$attr_name} %}";
					$template_parts[] = "<p>{{ {$attr_name}|esc_html }}</p>";
					$template_parts[] = '{% endif %}';
					break;
			}
		}

		$template_parts[] = '</div>';

		return implode( "\n", $template_parts );
	}

	/**
	 * Create minimal template as last resort fallback.
	 *
	 * @return string Minimal template.
	 */
	private function create_minimal_template() {
		return '<div><!-- Block content --></div>';
	}

	/**
	 * Get user-friendly error message based on user capabilities.
	 *
	 * @param string $technical_error Technical error message.
	 * @param string $context Error context.
	 * @return string User-friendly error message.
	 */
	public function get_user_friendly_error_message( $technical_error, $context = '' ) {
		// Check if current user can manage options (admin-level)
		$is_admin = current_user_can( 'manage_options' );

		// Check if current user can edit posts (editor-level)
		$is_editor = current_user_can( 'edit_posts' );

		if ( $is_admin ) {
			// Admins get full technical details
			$message = $technical_error;
			if ( ! empty( $context ) ) {
				/* translators: %1$s: error context details */
				$message .= "\n\n" . sprintf( __( 'Context: %1$s', 'wpbits-block-studio' ), $context );
			}
			return $message;
		} elseif ( $is_editor ) {
			// Editors get simplified technical information
			if ( strpos( $technical_error, 'syntax error' ) !== false ) {
				return __( 'There is a syntax error in your template. Please check your Twig syntax and try again.', 'wpbits-block-studio' );
			} elseif ( strpos( $technical_error, 'security' ) !== false ) {
				return __( 'Your template contains elements that are not allowed for security reasons. Please review your template.', 'wpbits-block-studio' );
			} elseif ( strpos( $technical_error, 'JavaScript' ) !== false ) {
				return __( 'There was an issue generating the block code. Please simplify your template or contact an administrator.', 'wpbits-block-studio' );
			} else {
				return __( 'There was an issue processing your template. Please review your template syntax or contact an administrator.', 'wpbits-block-studio' );
			}
		} else {
			// Regular users get generic messages
			return __( 'There was an issue with the block template. Please contact an administrator for assistance.', 'wpbits-block-studio' );
		}
	}
}
