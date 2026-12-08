<?php
/**
 * Active child and parent theme references.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner\Scan;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Theme Scanner service. */
final class Theme_Scanner implements Source_Scanner {
	/**
	 * Shared attachment resolver.
	 *
	 * @var Url_Resolver
	 */
	private $resolver;
	/**
	 * Target generation for durable coverage.
	 *
	 * @var int
	 */
	private $generation;
	/**
	 * Sorted theme file inventory.
	 *
	 * @var array|null
	 */
	private $files;
	/**
	 * Work units processed by the last batch.
	 *
	 * @var int
	 */
	public $processed = 0;
	/**
	 * Configure the generation and source scope.
	 *
	 * @param int $generation Generation.
	 */
	public function __construct( int $generation ) {
		$this->generation = $generation;
		$this->resolver   = new Url_Resolver( $generation );
	}
	/**
	 * Return the scanner phase identifier.
	 *
	 * @return string Result.
	 */
	public function id(): string {
		return 'theme_files';
	}
	/**
	 * Return the translated coverage label.
	 *
	 * @return string Result.
	 */
	public function label(): string {
		return __( 'Active theme and parent theme files', 'rapid-media-reclaim' );
	}
	/**
	 * Report whether this scanner can run.
	 *
	 * @return bool Result.
	 */
	public function is_available(): bool {
		return true;
	}
	/**
	 * Enumerate readable active theme files in deterministic order.
	 *
	 * @return array Result.
	 */
	private function files(): array {
		if ( null !== $this->files ) {
			return $this->files;
		}
		$this->files = array();
		foreach ( array_unique( array( get_stylesheet_directory(), get_template_directory() ) ) as $root ) {
			if ( ! is_dir( $root ) ) {
				continue;
			}
			$iterator = new \RecursiveIteratorIterator(
				new \RecursiveCallbackFilterIterator(
					new \RecursiveDirectoryIterator( $root, \FilesystemIterator::SKIP_DOTS ),
					function ( $file ) {
						return ! $file->isLink() && ( ! $file->isDir() || ! in_array( $file->getFilename(), array( 'vendor', 'node_modules', '.git' ), true ) );
					}
				)
			);
			foreach ( $iterator as $file ) {
				if ( $file->isFile() && $file->getSize() <= 1048576 && preg_match( '/\.(php|css|js|json|html|twig)$/i', $file->getFilename() ) ) {
					$this->files[ $file->getPathname() ] = basename( $root ) . '/' . substr( $file->getPathname(), strlen( $root ) + 1 );
				}
			}
		}
		ksort( $this->files );
		return $this->files;
	}
	/**
	 * Count source work units for progress reporting.
	 *
	 * @return int Result.
	 */
	public function total(): int {
		return count( $this->files() );
	}
	/**
	 * Process sources after the supplied cursor.
	 *
	 * @param mixed         $cursor Cursor.
	 * @param int           $limit Limit.
	 * @param Ref_Collector $refs Refs.
	 * @throws \RuntimeException When the operation cannot safely complete.
	 */
	public function scan( $cursor, int $limit, Ref_Collector $refs ) {
		$files           = array_slice( $this->files(), (int) $cursor, $limit, true );
		$this->processed = count( $files );
		foreach ( $files as $file => $key ) {
			$content = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read a bounded local theme source file, not a remote URL.
			if ( false === $content ) {
				throw new \RuntimeException( 'Could not read theme file: ' . $key ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Error data is escaped by the REST JSON or admin rendering boundary.
			}
			$result = Extractor::extract_result( $content );
			if ( ! $result['complete'] ) {
				$this->gap( $key, (string) array_key_first( $result['issues'] ) );
			}
			$items    = $result['refs'];
			$resolved = $this->resolver->resolve_many( $items );
			foreach ( $items as $i => $ref ) {
				if ( 'id' === $ref['match_type'] ) {
					continue;
				} foreach ( $resolved[ $i ] as $id ) {
					$refs->add( $id, $ref['strength'], 'theme_file', 0, $key, 'Theme file · ' . $key, $ref['match_type'] );
				}
			}
		}
		$next = (int) $cursor + count( $files );
		return $next >= $this->total() ? null : $next;
	}

	/**
	 * Keep a partly read theme file visible and pause cleanup, like an unread database value.
	 *
	 * @param string $key Theme-relative file path; contents are never retained.
	 * @param string $reason Machine reason constant.
	 * @throws \RuntimeException The durable cleanup restriction could not be saved.
	 */
	private function gap( string $key, string $reason ): void {
		$sample = array(
			'phase' => 'theme_files',
			'id'    => 0,
			'key'   => substr( $key, 0, 191 ),
		);
		$option = 'safe_media_cleaner_adapter_gap_' . $this->generation . '_database';
		add_option( $option, $sample, '', false );
		if ( ! get_option( $option, false ) ) {
			throw new \RuntimeException( __( 'Could not save the cleanup restriction for unread content. The scan was stopped.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Error data is encoded by REST/CLI and escaped at the admin boundary.
		}
		Adapter_Coverage::merge(
			$this->generation,
			array(
				'database' => array(
					'sources'  => 1,
					'issues'   => array( $reason => 1 ),
					'examples' => array( $sample ),
				),
			)
		);
	}
}
