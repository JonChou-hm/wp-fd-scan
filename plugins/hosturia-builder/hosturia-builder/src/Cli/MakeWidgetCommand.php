<?php
/**
 * WP-CLI: scaffold a widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Cli;

use Hosturia\Builder\Core\UploadsDirectory;
use Hosturia\Builder\Widgets\DefinitionValidator;
use Hosturia\Builder\Widgets\JsonWidgetLoader;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Developer tools for Hosturia Builder.
 */
final class MakeWidgetCommand {

	/**
	 * Create a new widget, ready to edit.
	 *
	 * A file widget (widget.json + template.html) is created in the site's
	 * uploads folder (uploads/hosturia-builder/widgets/<name>/) and appears in
	 * the editor right away. With --php, the code of a small plugin with a PHP
	 * widget class is printed for you to save and install yourself: nothing
	 * is written outside the uploads folder.
	 *
	 * ## OPTIONS
	 *
	 * <name>
	 * : Widget name: lowercase letters, digits and dashes, for example "price-card".
	 *
	 * [--title=<title>]
	 * : Title shown in the widget panel. Default: made from the name.
	 *
	 * [--php]
	 * : Print a small plugin with a PHP widget class instead of creating widget.json.
	 *
	 * ## EXAMPLES
	 *
	 *     wp hosturia-builder make-widget price-card
	 *     wp hosturia-builder make-widget price-card --php > price-card-widget.php
	 *
	 * @subcommand make-widget
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function make_widget( array $args, array $assoc_args ): void {
		$name  = (string) ( $args[0] ?? '' );
		$title = sanitize_text_field( (string) ( $assoc_args['title'] ?? ucwords( str_replace( '-', ' ', $name ) ) ) );
		if ( 1 !== preg_match( '/^[a-z][a-z0-9-]{1,63}$/', $name ) || str_starts_with( $name, DefinitionValidator::RESERVED_PREFIX ) ) {
			WP_CLI::error( 'Use lowercase letters, digits and dashes. Names starting with "custom-" are reserved.' );
		}

		// PHP widget: print the plugin code; the developer saves and installs it.
		if ( isset( $assoc_args['php'] ) ) {
			WP_CLI::line( $this->php_code( $name, $title ) );
			return;
		}

		$uploads = new UploadsDirectory();
		if ( ! $uploads->ensure( UploadsDirectory::WIDGETS ) ) {
			WP_CLI::error( 'The uploads folder is not writable.' );
		}
		$filesystem = $uploads->filesystem();
		if ( null === $filesystem ) {
			WP_CLI::error( 'The filesystem is not writable directly.' );
		}

		$dir = $uploads->path( UploadsDirectory::WIDGETS ) . '/' . $name;
		if ( $filesystem->exists( $dir ) ) {
			WP_CLI::error( "Already exists: {$dir}" );
		}
		wp_mkdir_p( $dir );

		foreach ( $this->json_files( $name, $title ) as $file => $contents ) {
			if ( ! $filesystem->put_contents( $dir . '/' . $file, $contents, FS_CHMOD_FILE ) ) {
				WP_CLI::error( "Could not write {$file}." );
			}
		}

		WP_CLI::success( "Widget created in {$dir}. It appears in the editor right away. To ship it with a theme, copy the folder into the theme's " . JsonWidgetLoader::FOLDER . '/ folder.' );
	}

	/**
	 * Files of a widget.json widget.
	 *
	 * @param string $name  Widget name.
	 * @param string $title Title.
	 * @return array<string, string> File name => contents.
	 */
	private function json_files( string $name, string $title ): array {
		$definition = array(
			'name'        => $name,
			'title'       => $title,
			'icon'        => 'square',
			'category'    => 'custom',
			'keywords'    => array(),
			'baseClasses' => array( 'tw:rounded-2xl', 'tw:bg-surface', 'tw:p-8' ),
			'sections'    => array(
				array(
					'id'    => 'content',
					'tab'   => 'content',
					'label' => 'Content',
				),
				array(
					'id'    => 'style',
					'tab'   => 'style',
					'label' => 'Style',
				),
			),
			'controls'    => array(
				array(
					'id'      => 'title',
					'type'    => 'text',
					'label'   => 'Title',
					'section' => 'content',
					'default' => $title,
				),
				array(
					'id'      => 'text',
					'type'    => 'textarea',
					'label'   => 'Text',
					'section' => 'content',
					'default' => 'Describe it here.',
				),
				array(
					'id'      => 'title_color',
					'type'    => 'color',
					'label'   => 'Title color',
					'section' => 'style',
					'default' => 'primary',
					'classes' => 'text-{value}',
					'target'  => 'title',
				),
			),
		);

		return array(
			'widget.json'   => (string) wp_json_encode( $definition, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n",
			'template.html' => "<div {{@attrs}}>\n\t<h3 class=\"tw:text-2xl tw:font-bold {{@class:title}}\">{{ title }}</h3>\n\t<p class=\"tw:mt-2 tw:text-muted\">{{ text }}</p>\n</div>\n",
		);
	}

	/**
	 * Code of a small plugin with a PHP widget class (printed, never written).
	 *
	 * @param string $name  Widget name.
	 * @param string $title Title.
	 */
	private function php_code( string $name, string $title ): string {
		$class = str_replace( ' ', '_', ucwords( str_replace( '-', ' ', $name ) ) ) . '_Widget';
		// The scaffold is a template file with placeholders (no PHP heredoc).
		return strtr(
			(string) file_get_contents( HOSTURIA_BUILDER_PATH . 'src/Cli/stubs/widget-plugin.php.stub' ), // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file shipped with the plugin.
			array(
				// Comments: no comment terminator; PHP strings: quotes escaped.
				'__TITLE_PHP__' => addcslashes( $title, "'\\" ),
				'__TITLE__'     => str_replace( '*/', '', $title ),
				'__CLASS__'     => $class,
				'__NAME__'      => $name,
			)
		);
	}
}
