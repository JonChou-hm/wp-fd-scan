<?php
/**
 * Finds widgets defined as files (widget.json + template.html).
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Widgets;

use Hosturia\Builder\Contracts\LoggerInterface;
use Hosturia\Builder\Document\ValidationException;
use Hosturia\Builder\Core\UploadsDirectory;

defined( 'ABSPATH' ) || exit;

/**
 * Looks in uploads/hosturia-builder/widgets/{name}/ and {theme}/hosturia-widgets/{name}/.
 * A folder holds widget.json and, unless the JSON has a "template" key, template.html.
 * Files are read only when the widget registry is built (editor, saves, builder pages).
 */
final class JsonWidgetLoader {

	public const FOLDER = 'hosturia-widgets';

	private const MAX_FILE_BYTES = 65536;

	/**
	 * Constructor.
	 *
	 * @param DefinitionValidator $validator Definition validator.
	 * @param LoggerInterface     $logger    Logger.
	 */
	public function __construct(
		private readonly DefinitionValidator $validator,
		private readonly LoggerInterface $logger
	) {}

	/**
	 * Folders searched for widgets.
	 *
	 * @return string[]
	 */
	public function directories(): array {
		$dirs = array_unique(
			array(
				// The site's own file widgets (made with "wp hosturia-builder make-widget").
				( new UploadsDirectory() )->path( UploadsDirectory::WIDGETS ),
				// Widgets shipped by the active theme (read only).
				get_stylesheet_directory() . '/' . self::FOLDER,
				get_template_directory() . '/' . self::FOLDER,
			)
		);

		/**
		 * Filter the folders searched for file-based widgets.
		 *
		 * @param string[] $dirs Absolute paths.
		 */
		return array_values( (array) apply_filters( 'hosturia_builder/widget_dirs', $dirs ) );
	}

	/**
	 * Load all valid file widgets. Invalid ones are logged and skipped.
	 *
	 * @return DefinitionWidget[]
	 */
	public function load(): array {
		$widgets = array();
		$uploads = ( new UploadsDirectory() )->path( UploadsDirectory::WIDGETS );

		foreach ( $this->directories() as $dir ) {
			// Files in uploads are data, so their templates go through kses; theme folders are code.
			$trusted = wp_normalize_path( $dir ) !== wp_normalize_path( $uploads );
			$files = is_dir( $dir ) ? glob( $dir . '/*/widget.json' ) : array();

			foreach ( false === $files ? array() : $files as $file ) {
				$widget = $this->load_file( $file, $trusted );
				if ( null !== $widget ) {
					$widgets[] = $widget;
				}
			}
		}

		return $widgets;
	}

	/**
	 * Load one widget.json.
	 *
	 * @param string $file    Path to widget.json.
	 * @param bool   $trusted Whether the template is code (theme folder) rather than data (uploads).
	 */
	private function load_file( string $file, bool $trusted ): ?DefinitionWidget {
		$label = basename( dirname( $file ) ) . '/widget.json';

		try {
			$definition = json_decode( $this->read( $file ), true, 32, JSON_THROW_ON_ERROR );

			if ( is_array( $definition ) && ! isset( $definition['template'] ) ) {
				$definition['template'] = $this->read( dirname( $file ) . '/template.html' );
			}

			$widget = new DefinitionWidget( $this->validator->validate( $definition, true, ! $trusted ), DefinitionWidget::SOURCE_FILE );
			// Build the controls now, so a broken definition is skipped here.
			$widget->get_controls();

			return $widget;
		} catch ( \JsonException | ValidationException | \InvalidArgumentException $e ) {
			$this->logger->error( 'Widget file skipped: ' . $label . ': ' . $e->getMessage() );
			return null;
		}
	}

	/**
	 * Read a small local file.
	 *
	 * @param string $path File path.
	 * @throws ValidationException When the file is missing or too large.
	 */
	private function read( string $path ): string {
		if ( ! is_readable( $path ) || filesize( $path ) > self::MAX_FILE_BYTES ) {
			throw new ValidationException( 'missing or too large: ' . esc_html( basename( $path ) ) );
		}

		// Local plugin/theme files; WP_Filesystem would add no safety here.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		return (string) file_get_contents( $path );
	}
}
