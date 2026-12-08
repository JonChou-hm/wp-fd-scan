<?php
/**
 * Transport context object for dependency injection.
 *
 * @package McpAdapter
 */

declare( strict_types=1 );

namespace Cognitcxt\MCP\Transport\Infrastructure;

use Cognitcxt\MCP\Core\McpServer;
use Cognitcxt\MCP\Handlers\Initialize\InitializeHandler;
use Cognitcxt\MCP\Handlers\Prompts\PromptsHandler;
use Cognitcxt\MCP\Handlers\Resources\ResourcesHandler;
use Cognitcxt\MCP\Handlers\System\SystemHandler;
use Cognitcxt\MCP\Handlers\Tools\ToolsHandler;
use Cognitcxt\MCP\Infrastructure\ErrorHandling\Contracts\McpErrorHandlerInterface;
use Cognitcxt\MCP\Infrastructure\Observability\Contracts\McpObservabilityHandlerInterface;

/**
 * Transport context object for dependency injection.
 *
 * Contains all dependencies needed by transport implementations,
 * promoting loose coupling and easier testing.
 *
 * Note: The request_router parameter is optional. If not provided,
 * a RequestRouter instance will be automatically created with this
 * context as its dependency.
 */
class McpTransportContext {

	/**
	 * Initialize the transport context.
	 *
	 * @param \Cognitcxt\MCP\Core\McpServer             $mcp_server The MCP server instance.
	 * @param \Cognitcxt\MCP\Handlers\Initialize\InitializeHandler     $initialize_handler The initialize handler.
	 * @param \Cognitcxt\MCP\Handlers\Tools\ToolsHandler          $tools_handler The tools handler.
	 * @param \Cognitcxt\MCP\Handlers\Resources\ResourcesHandler      $resources_handler The resources handler.
	 * @param \Cognitcxt\MCP\Handlers\Prompts\PromptsHandler        $prompts_handler The prompts handler.
	 * @param \Cognitcxt\MCP\Handlers\System\SystemHandler         $system_handler The system handler.
	 * @param string                $observability_handler The observability handler class name.
	 * @param \Cognitcxt\MCP\Transport\Infrastructure\RequestRouter|null $request_router The request router service.
	 * @param callable|null         $transport_permission_callback Optional custom permission callback for transport-level authentication.
	 */
	/**
	 * The MCP server instance.
	 *
	 * @var \Cognitcxt\MCP\Core\McpServer
	 */
	public McpServer $mcp_server;

	/**
	 * The initialize handler.
	 *
	 * @var \Cognitcxt\MCP\Handlers\Initialize\InitializeHandler
	 */
	public InitializeHandler $initialize_handler;

	/**
	 * The tools handler.
	 *
	 * @var \Cognitcxt\MCP\Handlers\Tools\ToolsHandler
	 */
	public ToolsHandler $tools_handler;

	/**
	 * The resources handler.
	 *
	 * @var \Cognitcxt\MCP\Handlers\Resources\ResourcesHandler
	 */
	public ResourcesHandler $resources_handler;

	/**
	 * The prompts handler.
	 *
	 * @var \Cognitcxt\MCP\Handlers\Prompts\PromptsHandler
	 */
	public PromptsHandler $prompts_handler;

	/**
	 * The system handler.
	 *
	 * @var \Cognitcxt\MCP\Handlers\System\SystemHandler
	 */
	public SystemHandler $system_handler;

	/**
	 * The observability handler instance.
	 *
	 * @var \Cognitcxt\MCP\Infrastructure\Observability\Contracts\McpObservabilityHandlerInterface
	 */
	public McpObservabilityHandlerInterface $observability_handler;

	/**
	 * The error handler instance.
	 *
	 * @var \Cognitcxt\MCP\Infrastructure\ErrorHandling\Contracts\McpErrorHandlerInterface
	 */
	public McpErrorHandlerInterface $error_handler;

	/**
	 * The request router service.
	 */
	public RequestRouter $request_router;

	/**
	 * Optional custom permission callback for transport-level authentication.
	 *
	 * @var callable|callable-string|null
	 */
	public $transport_permission_callback;

	/**
	 * Initialize the transport context.
	 *
	 * @param array{
	 *   mcp_server: \Cognitcxt\MCP\Core\McpServer,
	 *   initialize_handler: \Cognitcxt\MCP\Handlers\Initialize\InitializeHandler,
	 *   tools_handler: \Cognitcxt\MCP\Handlers\Tools\ToolsHandler,
	 *   resources_handler: \Cognitcxt\MCP\Handlers\Resources\ResourcesHandler,
	 *   prompts_handler: \Cognitcxt\MCP\Handlers\Prompts\PromptsHandler,
	 *   system_handler: \Cognitcxt\MCP\Handlers\System\SystemHandler,
	 *   observability_handler: \Cognitcxt\MCP\Infrastructure\Observability\Contracts\McpObservabilityHandlerInterface,
	 *   request_router?: \Cognitcxt\MCP\Transport\Infrastructure\RequestRouter,
	 *   transport_permission_callback?: callable|null,
	 *   error_handler?: \Cognitcxt\MCP\Infrastructure\ErrorHandling\Contracts\McpErrorHandlerInterface
	 * } $properties Properties to set on the context.
	 * Note: request_router is optional and will be auto-created if not provided.
	 */
	public function __construct( array $properties ) {
		foreach ( $properties as $name => $value ) {
			$this->$name = $value;
		}

		// If request_router is provided, we're done
		if ( isset( $properties['request_router'] ) ) {
			return;
		}

		// Create request_router if not provided
		$this->request_router = new RequestRouter( $this );
	}
}
