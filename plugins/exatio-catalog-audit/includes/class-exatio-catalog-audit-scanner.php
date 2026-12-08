<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Coordinates scan lifecycle and catalog checks.
 */
class Exatio_Catalog_Audit_Scanner {

	/**
	 * Config service.
	 *
	 * @var Exatio_Catalog_Audit_Config
	 */
	private $config;

	/**
	 * Feature flags.
	 *
	 * @var Exatio_Catalog_Audit_Feature_Flags
	 */
	private $features;

	/**
	 * Run repository.
	 *
	 * @var Exatio_Catalog_Audit_Run_Repository
	 */
	private $runs;

	/**
	 * Issue repository.
	 *
	 * @var Exatio_Catalog_Audit_Issue_Repository
	 */
	private $issues;

	/**
	 * Runtime settings.
	 *
	 * @var Exatio_Catalog_Audit_Settings
	 */
	private $settings;

	/**
	 * In-request cache for attachment URL HTTP status checks.
	 *
	 * @var array<string,int>
	 */
	private $attachment_http_status_cache = array();

	/**
	 * Constructor.
	 *
	 * @param Exatio_Catalog_Audit_Config          $config   Runtime config.
	 * @param Exatio_Catalog_Audit_Feature_Flags   $features Feature flags.
	 * @param Exatio_Catalog_Audit_Run_Repository  $runs     Runs repository.
	 * @param Exatio_Catalog_Audit_Issue_Repository $issues  Issues repository.
	 * @param Exatio_Catalog_Audit_Settings|null   $settings Settings service.
	 */
	public function __construct( Exatio_Catalog_Audit_Config $config, Exatio_Catalog_Audit_Feature_Flags $features, Exatio_Catalog_Audit_Run_Repository $runs, Exatio_Catalog_Audit_Issue_Repository $issues, ?Exatio_Catalog_Audit_Settings $settings = null ) {
		$this->config   = $config;
		$this->features = $features;
		$this->runs     = $runs;
		$this->issues   = $issues;
		$this->settings = $settings ? $settings : new Exatio_Catalog_Audit_Settings();
	}

	/**
	 * Starts a new scan or returns currently active one.
	 *
	 * @return array<string,mixed>|WP_Error
	 */
	public function start_scan( $history_page = 1, $history_per_page = 20 ) {
		$active_run = $this->runs->get_active_run();
		if ( is_array( $active_run ) ) {
			return $this->build_payload( (int) $active_run['id'], $history_page, $history_per_page );
		}

		$total_items = $this->count_scannable_products();
		$summary     = array(
			'cursor'            => 0,
			'logs'              => array(),
			'issue_map'         => array(),
			'duplicate_skus'    => $this->get_duplicate_sku_values(),
			'duplicate_titles'  => $this->get_duplicate_product_title_values(),
			'started_timestamp' => time(),
			'batches_processed' => 0,
		);

		$summary = apply_filters( 'exatio_catalog_audit_scan_summary_seed', $summary, $total_items, $this->config );
		if ( ! is_array( $summary ) ) {
			$summary = array();
		}

		if ( ! isset( $summary['cursor'] ) ) {
			$summary['cursor'] = 0;
		}
		if ( ! isset( $summary['logs'] ) || ! is_array( $summary['logs'] ) ) {
			$summary['logs'] = array();
		}
		if ( ! isset( $summary['issue_map'] ) || ! is_array( $summary['issue_map'] ) ) {
			$summary['issue_map'] = array();
		}
		if ( ! isset( $summary['duplicate_skus'] ) || ! is_array( $summary['duplicate_skus'] ) ) {
			$summary['duplicate_skus'] = array();
		}
		if ( ! isset( $summary['duplicate_titles'] ) || ! is_array( $summary['duplicate_titles'] ) ) {
			$summary['duplicate_titles'] = array();
		}
		if ( ! isset( $summary['started_timestamp'] ) ) {
			$summary['started_timestamp'] = time();
		}
		if ( ! isset( $summary['batches_processed'] ) ) {
			$summary['batches_processed'] = 0;
		}

		$run_id = $this->runs->create_run( $total_items, $summary );
		if ( $run_id <= 0 ) {
			return new WP_Error( 'exatio_catalog_audit_run_create_failed', __( 'Could not create scan run.', 'exatio-catalog-audit' ) );
		}

		$this->runs->mark_running( $run_id );
		$this->runs->append_log( $run_id, __( 'Scan started.', 'exatio-catalog-audit' ) );

		$issue_map = $this->issues->initialize_run_issues( $run_id, $this->config->get_issue_definitions() );
		$this->runs->update_summary( $run_id, array( 'issue_map' => $issue_map ) );

		if ( $total_items <= 0 ) {
			$this->runs->append_log( $run_id, __( 'No products found. Scan completed.', 'exatio-catalog-audit' ) );
			$this->runs->mark_completed( $run_id, 100.0 );
			$this->runs->update_summary( $run_id, array( 'completed_timestamp' => time() ) );

			return $this->build_payload( $run_id, $history_page, $history_per_page );
		}

		$this->process_next_batch( $run_id );

		return $this->build_payload( $run_id, $history_page, $history_per_page );
	}

	/**
	 * Processes one scan batch if run is active, then returns payload.
	 *
	 * @param int $run_id Run ID.
	 *
	 * @return array<string,mixed>|WP_Error
	 */
	public function poll_scan( $run_id, $history_page = 1, $history_per_page = 20 ) {
		$run_id = absint( $run_id );
		if ( $run_id <= 0 ) {
			return new WP_Error( 'exatio_catalog_audit_invalid_run', __( 'Invalid scan run.', 'exatio-catalog-audit' ) );
		}

		$run = $this->runs->get_run( $run_id );
		if ( null === $run ) {
			return new WP_Error( 'exatio_catalog_audit_run_not_found', __( 'Scan run was not found.', 'exatio-catalog-audit' ) );
		}

		if ( in_array( $run['status'], array( 'queued', 'running' ), true ) ) {
			$this->process_next_batch( $run_id );
		}

		return $this->build_payload( $run_id, $history_page, $history_per_page );
	}

	/**
	 * Cancels a running scan.
	 *
	 * @param int $run_id Run ID.
	 *
	 * @return array<string,mixed>|WP_Error
	 */
	public function cancel_scan( $run_id, $history_page = 1, $history_per_page = 20 ) {
		$run_id = absint( $run_id );
		if ( $run_id <= 0 ) {
			return new WP_Error( 'exatio_catalog_audit_invalid_run', __( 'Invalid scan run.', 'exatio-catalog-audit' ) );
		}

		$run = $this->runs->get_run( $run_id );
		if ( null === $run ) {
			return new WP_Error( 'exatio_catalog_audit_run_not_found', __( 'Scan run was not found.', 'exatio-catalog-audit' ) );
		}

		if ( in_array( $run['status'], array( 'completed', 'failed', 'canceled' ), true ) ) {
			return $this->build_payload( $run_id, $history_page, $history_per_page );
		}

		$this->runs->mark_canceled( $run_id );

		return $this->build_payload( $run_id, $history_page, $history_per_page );
	}

	/**
	 * Returns payload for currently active run or latest known run.
	 *
	 * @return array<string,mixed>
	 */
	public function get_initial_payload( $history_page = 1, $history_per_page = 20 ) {
		$run = $this->runs->get_active_run();
		if ( is_array( $run ) ) {
			return $this->build_payload( (int) $run['id'], $history_page, $history_per_page );
		}

		$latest = $this->runs->get_latest_run();
		if ( is_array( $latest ) ) {
			return $this->build_payload( (int) $latest['id'], $history_page, $history_per_page );
		}

		$history_meta = array();
		$history      = $this->build_history_payload( $history_page, $history_per_page, $history_meta );

		return array(
			'run'          => null,
			'issues'       => array(),
			'details'      => array(),
			'features'     => $this->features->get_feature_map(),
			'history'      => $history,
			'history_meta' => $history_meta,
			'regression'   => array(),
		);
	}

	/**
	 * Returns payload for selected run from history.
	 *
	 * @param int $run_id Run ID.
	 *
	 * @return array<string,mixed>|WP_Error
	 */
	public function get_run_payload( $run_id, $history_page = 1, $history_per_page = 20 ) {
		$run_id = absint( $run_id );
		if ( $run_id <= 0 ) {
			return new WP_Error( 'exatio_catalog_audit_invalid_run', __( 'Invalid scan run.', 'exatio-catalog-audit' ) );
		}

		return $this->build_payload( $run_id, $history_page, $history_per_page );
	}

	/**
	 * Returns recent scan history list for UI.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function get_run_history( $page = 1, $per_page = 20 ) {
		$history_meta = array();
		$history      = $this->build_history_payload( $page, $per_page, $history_meta );

		return array(
			'history'      => $history,
			'history_meta' => $history_meta,
		);
	}

	/**
	 * Processes one scan batch.
	 *
	 * @param int $run_id Run ID.
	 *
	 * @return void
	 */
	private function process_next_batch( $run_id ) {
		$run = $this->runs->get_run( $run_id );
		if ( null === $run ) {
			return;
		}

		if ( ! in_array( $run['status'], array( 'queued', 'running' ), true ) ) {
			return;
		}

		$summary = $run['summary'];
		$cursor  = isset( $summary['cursor'] ) ? absint( $summary['cursor'] ) : 0;

		$total_items = (int) $run['total_items'];
		if ( $total_items <= 0 ) {
			$total_items = $this->count_scannable_products();
			$this->runs->update_run( $run_id, array( 'total_items' => $total_items ) );
		}

		if ( $total_items <= 0 ) {
			$this->finalize_run( $run_id );
			return;
		}

		$batch_size = $this->config->get_batch_size();
		$product_ids = $this->get_product_ids_batch( $cursor, $batch_size );

		if ( empty( $product_ids ) ) {
			$this->finalize_run( $run_id );
			return;
		}

		$batch_index = isset( $summary['batches_processed'] ) ? absint( $summary['batches_processed'] ) + 1 : 1;
		$first_item  = $cursor + 1;
		$last_item   = $cursor + count( $product_ids );

		$this->runs->append_log(
			$run_id,
			sprintf(
				/* translators: 1: batch number, 2: first product index, 3: last product index. */
				__( 'Processing batch #%1$d (%2$d-%3$d).', 'exatio-catalog-audit' ),
				$batch_index,
				$first_item,
				$last_item
			)
		);

		$issue_map = isset( $summary['issue_map'] ) && is_array( $summary['issue_map'] ) ? $summary['issue_map'] : $this->issues->get_issue_map( $run_id );

		$scan_context = array(
			'duplicate_skus'              => isset( $summary['duplicate_skus'] ) && is_array( $summary['duplicate_skus'] ) ? $summary['duplicate_skus'] : array(),
			'duplicate_titles'            => isset( $summary['duplicate_titles'] ) && is_array( $summary['duplicate_titles'] ) ? $summary['duplicate_titles'] : array(),
			'duplicate_description_hashes' => isset( $summary['duplicate_description_hashes'] ) && is_array( $summary['duplicate_description_hashes'] ) ? $summary['duplicate_description_hashes'] : array(),
		);

		foreach ( $product_ids as $product_id ) {
			$this->process_product( $run_id, $product_id, $issue_map, $scan_context );
		}

		$processed_items = min( $total_items, $cursor + count( $product_ids ) );
		$summary['cursor']            = $cursor + count( $product_ids );
		$summary['issue_map']         = $issue_map;
		$summary['batches_processed'] = $batch_index;

		$this->runs->update_summary( $run_id, $summary );
		$this->runs->update_progress( $run_id, $processed_items, $total_items, __( 'Analyzing catalog data', 'exatio-catalog-audit' ) );

		if ( $processed_items >= $total_items ) {
			$this->finalize_run( $run_id );
		}
	}

	/**
	 * Executes all checks against one product.
	 *
	 * @param int               $run_id    Run ID.
	 * @param int               $product_id Product ID.
	 * @param array<string,int> $issue_map Issue key => issue ID map.
	 * @param array<string,mixed> $scan_context Scan context values.
	 *
	 * @return void
	 */
	private function process_product( $run_id, $product_id, array $issue_map, array $scan_context ) {
		$product_id = absint( $product_id );
		if ( $product_id <= 0 ) {
			return;
		}

		$product = wc_get_product( $product_id );
		if ( ! $product || ! is_a( $product, 'WC_Product' ) ) {
			return;
		}

		$findings = $this->collect_findings_for_product( $product, $scan_context );

		if ( empty( $findings ) ) {
			return;
		}

		foreach ( $findings as $finding ) {
			$issue_key = isset( $finding['issue_key'] ) ? sanitize_key( (string) $finding['issue_key'] ) : '';
			if ( '' === $issue_key || ! isset( $issue_map[ $issue_key ] ) ) {
				continue;
			}

			$issue_id      = (int) $issue_map[ $issue_key ];
			$variation_id  = isset( $finding['variation_id'] ) ? absint( $finding['variation_id'] ) : null;
			$context       = isset( $finding['context'] ) && is_array( $finding['context'] ) ? $finding['context'] : array();

			$this->issues->insert_issue_item( $issue_id, $product_id, $variation_id, $context );
		}
	}

	/**
	 * Collects issue findings for one product and its variations.
	 *
	 * @param WC_Product          $product      Product object.
	 * @param array<string,mixed> $scan_context Scan context payload.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function collect_findings_for_product( WC_Product $product, array $scan_context ) {
		$findings = array();
		$product_id = $product->get_id();
		$image_id   = (int) $product->get_image_id();
		$sku        = trim( (string) $product->get_sku( 'edit' ) );
		$title      = trim( (string) $product->get_name( 'edit' ) );
		$status     = sanitize_key( (string) $product->get_status( 'edit' ) );

		$category_terms = get_the_terms( $product_id, 'product_cat' );
		$has_category   = is_array( $category_terms ) && ! empty( $category_terms );

		$gallery_ids   = array_filter( array_map( 'absint', (array) $product->get_gallery_image_ids() ) );
		$total_images  = ( $image_id > 0 ? 1 : 0 ) + count( $gallery_ids );
		$short_desc    = trim( (string) $product->get_short_description( 'edit' ) );
		$full_desc     = trim( (string) $product->get_description( 'edit' ) );
		$duplicate_skus = isset( $scan_context['duplicate_skus'] ) && is_array( $scan_context['duplicate_skus'] ) ? $scan_context['duplicate_skus'] : array();
		$duplicate_titles = isset( $scan_context['duplicate_titles'] ) && is_array( $scan_context['duplicate_titles'] ) ? $scan_context['duplicate_titles'] : array();
		$short_desc_min_chars = $this->settings->get_short_description_min_chars();

		if ( $image_id <= 0 ) {
			$this->add_finding( $findings, 'missing_featured_image', $product_id, null, array( 'reason' => 'product_image_empty' ) );
		} else {
			$image_alt = get_post_meta( $image_id, '_wp_attachment_image_alt', true );
			if ( '' === trim( (string) $image_alt ) ) {
				$this->add_finding( $findings, 'missing_image_alt', $product_id, null, array( 'image_id' => $image_id ) );
			}

			$broken_image_reason = $this->detect_broken_attachment_reason( $image_id );
			if ( '' !== $broken_image_reason ) {
				$this->add_finding(
					$findings,
					'broken_image_file_404',
					$product_id,
					null,
					array(
						'image_id' => $image_id,
						'reason'   => $broken_image_reason,
					)
				);
			}
		}

		if ( '' === $short_desc ) {
			$this->add_finding( $findings, 'missing_short_description', $product_id, null, array( 'reason' => 'short_description_empty' ) );
		} else {
			$short_desc_text_length = function_exists( 'mb_strlen' ) ? mb_strlen( wp_strip_all_tags( $short_desc ) ) : strlen( wp_strip_all_tags( $short_desc ) );
			if ( $short_desc_text_length > 0 && $short_desc_text_length < $short_desc_min_chars ) {
				$this->add_finding(
					$findings,
					'short_description_too_brief',
					$product_id,
					null,
					array(
						'length'      => (int) $short_desc_text_length,
						'min_length'  => (int) $short_desc_min_chars,
					)
				);
			}
		}

		if ( '' === $full_desc ) {
			$this->add_finding( $findings, 'missing_description', $product_id, null, array( 'reason' => 'description_empty' ) );
		}

		if ( '' === $sku ) {
			$this->add_finding( $findings, 'missing_sku', $product_id, null, array( 'reason' => 'sku_empty' ) );
		} elseif ( $this->is_duplicate_sku( $sku, $duplicate_skus ) ) {
			$this->add_finding( $findings, 'duplicate_sku', $product_id, null, array( 'sku' => $sku ) );
		}

		$normalized_title = strtolower( trim( wp_strip_all_tags( $title ) ) );
		if ( '' !== $normalized_title && $this->is_duplicate_title( $normalized_title, $duplicate_titles ) ) {
			$this->add_finding(
				$findings,
				'duplicate_product_titles',
				$product_id,
				null,
				array( 'title' => $title )
			);
		}

		if ( ! $has_category ) {
			$this->add_finding( $findings, 'missing_product_category', $product_id, null, array( 'reason' => 'product_category_empty' ) );
		} elseif ( $this->has_uncategorized_only_terms( $category_terms ) ) {
			$this->add_finding(
				$findings,
				'uncategorized_only',
				$product_id,
				null,
				array(
					'default_category_id' => $this->get_uncategorized_category_id(),
				)
			);
		}

		if ( $total_images <= 1 ) {
			$this->add_finding( $findings, 'insufficient_product_gallery', $product_id, null, array( 'total_images' => $total_images ) );
		}

		if ( ! $product->is_virtual() ) {
			$weight = trim( (string) $product->get_weight( 'edit' ) );
			$length = trim( (string) $product->get_length( 'edit' ) );
			$width  = trim( (string) $product->get_width( 'edit' ) );
			$height = trim( (string) $product->get_height( 'edit' ) );

			if ( '' === $weight || '' === $length || '' === $width || '' === $height ) {
				$this->add_finding( $findings, 'missing_weight_dimensions', $product_id, null, array( 'reason' => 'physical_data_missing' ) );
			}

			$tax_status = sanitize_key( (string) $product->get_tax_status( 'edit' ) );
			if ( '' === $tax_status || 'none' === $tax_status ) {
				$this->add_finding( $findings, 'missing_tax_status', $product_id, null, array( 'reason' => '' === $tax_status ? 'tax_status_empty' : 'tax_status_none' ) );
			}
		}

		if ( $product->is_type( 'simple' ) && '' === trim( (string) $product->get_price( 'edit' ) ) ) {
			$this->add_finding( $findings, 'missing_simple_price', $product_id, null, array( 'reason' => 'simple_price_empty' ) );
		}

		$stock_status       = sanitize_key( (string) $product->get_stock_status( 'edit' ) );
		$catalog_visibility = sanitize_key( (string) $product->get_catalog_visibility( 'edit' ) );
		if ( 'publish' === $status && 'outofstock' === $stock_status && 'hidden' !== $catalog_visibility ) {
			$this->add_finding(
				$findings,
				'out_of_stock_but_visible',
				$product_id,
				null,
				array(
					'stock_status'       => $stock_status,
					'catalog_visibility' => $catalog_visibility,
				)
			);
		}

		if ( $product->is_type( 'external' ) ) {
			$external_url = trim( (string) $product->get_product_url( 'edit' ) );
			if ( '' === $external_url ) {
				$this->add_finding(
					$findings,
					'external_product_without_url',
					$product_id,
					null,
					array( 'reason' => 'external_url_empty' )
				);
			}
		}

		$this->add_illogical_price_finding(
			$findings,
			$product_id,
			null,
			$product->get_regular_price( 'edit' ),
			$product->get_sale_price( 'edit' ),
			$product->get_price( 'edit' )
		);

		if ( $product->is_type( 'variable' ) ) {
			$required_attributes = $this->get_required_variation_attribute_keys( $product );
			$variation_ids       = $product->get_children();

			$variable_reasons = array();
			if ( empty( $required_attributes ) ) {
				$variable_reasons[] = 'missing_variation_attributes';
			}
			if ( empty( $variation_ids ) ) {
				$variable_reasons[] = 'missing_variations';
			}
			if ( ! empty( $variable_reasons ) ) {
				$this->add_finding(
					$findings,
					'variable_parent_incomplete_configuration',
					$product_id,
					null,
					array( 'reasons' => $variable_reasons )
				);
			}

			foreach ( $variation_ids as $variation_id ) {
				$variation = wc_get_product( $variation_id );
				if ( ! $variation || ! is_a( $variation, 'WC_Product_Variation' ) ) {
					continue;
				}

				$variation_id  = absint( $variation_id );
				$variation_sku = trim( (string) $variation->get_sku( 'edit' ) );
				$variation_status = sanitize_key( (string) $variation->get_status( 'edit' ) );

				if ( (int) $variation->get_image_id( 'edit' ) <= 0 ) {
					$this->add_finding(
						$findings,
						'missing_variation_image',
						$product_id,
						$variation_id,
						array(
							'reason'          => 'variation_image_empty',
							'parent_image_id' => $image_id,
						)
					);
				}

				if ( '' === trim( (string) $variation->get_price( 'edit' ) ) ) {
					$this->add_finding( $findings, 'missing_variation_price', $product_id, $variation_id, array( 'reason' => 'variation_price_empty' ) );
				}

				if ( $variation->managing_stock() && null === $variation->get_stock_quantity() ) {
					$this->add_finding( $findings, 'missing_variation_stock', $product_id, $variation_id, array( 'reason' => 'stock_quantity_empty' ) );
				}

				if ( $this->has_variation_attribute_inconsistency( $variation, $required_attributes ) ) {
					$this->add_finding( $findings, 'variation_attribute_inconsistency', $product_id, $variation_id, array( 'reason' => 'variation_attributes_incomplete' ) );
				}

				if ( '' !== $variation_sku && $this->is_duplicate_sku( $variation_sku, $duplicate_skus ) ) {
					$this->add_finding( $findings, 'duplicate_sku', $product_id, $variation_id, array( 'sku' => $variation_sku ) );
				}

				if ( $this->has_hidden_variation_purchasable_configuration( $variation ) ) {
					$this->add_finding(
						$findings,
						'hidden_variation_purchasable_misconfigured',
						$product_id,
						$variation_id,
						array(
							'status'       => $variation_status,
							'stock_status' => sanitize_key( (string) $variation->get_stock_status( 'edit' ) ),
						)
					);
				}

				$this->add_illogical_price_finding(
					$findings,
					$product_id,
					$variation_id,
					$variation->get_regular_price( 'edit' ),
					$variation->get_sale_price( 'edit' ),
					$variation->get_price( 'edit' )
				);
			}
		}

		$extension_context = array(
			'image_id'                    => $image_id,
			'has_category'                => $has_category,
			'short_desc'                  => $short_desc,
			'full_desc'                   => $full_desc,
			'duplicate_description_hashes' => isset( $scan_context['duplicate_description_hashes'] ) && is_array( $scan_context['duplicate_description_hashes'] ) ? $scan_context['duplicate_description_hashes'] : array(),
		);

		$extension_findings = apply_filters(
			'exatio_catalog_audit_extend_product_findings',
			array(),
			$product,
			$extension_context
		);

		if ( is_array( $extension_findings ) && ! empty( $extension_findings ) ) {
			$this->merge_extension_findings( $findings, $extension_findings, $product_id );
		}

		return $findings;
	}

	/**
	 * Adds finding row into in-memory findings list.
	 *
	 * @param array<int,array<string,mixed>> $findings     Findings list.
	 * @param string                         $issue_key    Issue key.
	 * @param int                            $product_id   Product ID.
	 * @param int|null                       $variation_id Variation ID.
	 * @param array<string,mixed>            $context      Context payload.
	 *
	 * @return void
	 */
	private function add_finding( array &$findings, $issue_key, $product_id, $variation_id, array $context ) {
		$findings[] = array(
			'issue_key'    => sanitize_key( (string) $issue_key ),
			'product_id'   => absint( $product_id ),
			'variation_id' => $variation_id ? absint( $variation_id ) : null,
			'context'      => $context,
		);
	}

	/**
	 * Merges extension findings into current findings list.
	 *
	 * @param array<int,array<string,mixed>> $findings           Existing findings list.
	 * @param array<int,mixed>               $extension_findings Extension findings.
	 * @param int                            $default_product_id Product ID fallback.
	 *
	 * @return void
	 */
	private function merge_extension_findings( array &$findings, array $extension_findings, $default_product_id ) {
		$default_product_id = absint( $default_product_id );
		if ( $default_product_id <= 0 ) {
			return;
		}

		foreach ( $extension_findings as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}

			$issue_key = isset( $entry['issue_key'] ) ? sanitize_key( (string) $entry['issue_key'] ) : '';
			if ( '' === $issue_key ) {
				continue;
			}

			$product_id = isset( $entry['product_id'] ) ? absint( $entry['product_id'] ) : $default_product_id;
			if ( $product_id <= 0 ) {
				$product_id = $default_product_id;
			}

			$variation_id = null;
			if ( array_key_exists( 'variation_id', $entry ) && null !== $entry['variation_id'] ) {
				$variation_id = absint( $entry['variation_id'] );
				if ( $variation_id <= 0 ) {
					$variation_id = null;
				}
			}

			$context = isset( $entry['context'] ) && is_array( $entry['context'] ) ? $entry['context'] : array();
			$this->add_finding( $findings, $issue_key, $product_id, $variation_id, $context );
		}
	}

	/**
	 * Returns required variation attributes for a variable product.
	 *
	 * @param WC_Product $product Variable product.
	 *
	 * @return array<int,string>
	 */
	private function get_required_variation_attribute_keys( WC_Product $product ) {
		$required = array();
		$attributes = $product->get_attributes( 'edit' );

		if ( ! is_array( $attributes ) ) {
			return $required;
		}

		foreach ( $attributes as $attribute ) {
			if ( ! is_a( $attribute, 'WC_Product_Attribute' ) || ! $attribute->get_variation() ) {
				continue;
			}

			$required[] = $this->normalize_attribute_key( $attribute->get_name() );
		}

		$required = array_values( array_unique( array_filter( $required ) ) );

		return $required;
	}

	/**
	 * Checks whether variation misses required attribute values.
	 *
	 * @param WC_Product_Variation $variation           Variation object.
	 * @param array<int,string>    $required_attributes Required attribute keys.
	 *
	 * @return bool
	 */
	private function has_variation_attribute_inconsistency( WC_Product_Variation $variation, array $required_attributes ) {
		if ( empty( $required_attributes ) ) {
			return false;
		}

		$attributes = $variation->get_attributes( 'edit' );
		if ( ! is_array( $attributes ) ) {
			$attributes = array();
		}

		$normalized = array();
		foreach ( $attributes as $key => $value ) {
			$normalized[ $this->normalize_attribute_key( $key ) ] = trim( (string) $value );
		}

		foreach ( $required_attributes as $required_key ) {
			if ( ! isset( $normalized[ $required_key ] ) || '' === $normalized[ $required_key ] ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Normalizes attribute key for comparisons.
	 *
	 * @param string $key Attribute key.
	 *
	 * @return string
	 */
	private function normalize_attribute_key( $key ) {
		$key = sanitize_key( (string) $key );

		if ( 0 === strpos( $key, 'attribute_' ) ) {
			$key = substr( $key, 10 );
		}

		return $key;
	}

	/**
	 * Returns whether provided SKU is known as duplicate in current scan.
	 *
	 * @param string            $sku            SKU value.
	 * @param array<int,string> $duplicate_skus Duplicate SKU list (lowercase).
	 *
	 * @return bool
	 */
	private function is_duplicate_sku( $sku, array $duplicate_skus ) {
		$sku = strtolower( trim( (string) $sku ) );
		if ( '' === $sku ) {
			return false;
		}

		return in_array( $sku, $duplicate_skus, true );
	}

	/**
	 * Returns whether normalized title value is known as duplicate.
	 *
	 * @param string            $title            Normalized title value.
	 * @param array<int,string> $duplicate_titles Duplicate title list (lowercase).
	 *
	 * @return bool
	 */
	private function is_duplicate_title( $title, array $duplicate_titles ) {
		$title = strtolower( trim( (string) $title ) );
		if ( '' === $title ) {
			return false;
		}

		return in_array( $title, $duplicate_titles, true );
	}

	/**
	 * Adds illogical price finding when price constraints are violated.
	 *
	 * @param array<int,array<string,mixed>> $findings     Findings list.
	 * @param int                            $product_id   Product ID.
	 * @param int|null                       $variation_id Variation ID.
	 * @param mixed                          $regular      Regular price.
	 * @param mixed                          $sale         Sale price.
	 * @param mixed                          $price        Effective price.
	 *
	 * @return void
	 */
	private function add_illogical_price_finding( array &$findings, $product_id, $variation_id, $regular, $sale, $price ) {
		$regular_value = $this->parse_price_value( $regular );
		$sale_value    = $this->parse_price_value( $sale );
		$price_value   = $this->parse_price_value( $price );
		$reasons       = array();

		if ( null !== $regular_value && $regular_value < 0 ) {
			$reasons[] = 'negative_regular_price';
		}

		if ( null !== $sale_value && $sale_value < 0 ) {
			$reasons[] = 'negative_sale_price';
		}

		if ( null !== $price_value && $price_value < 0 ) {
			$reasons[] = 'negative_price';
		}

		if ( null !== $regular_value && null !== $sale_value && $sale_value > $regular_value ) {
			$reasons[] = 'sale_higher_than_regular';
		}

		if ( empty( $reasons ) ) {
			return;
		}

		$this->add_finding(
			$findings,
			'illogical_price',
			$product_id,
			$variation_id,
			array(
				'reasons'       => $reasons,
				'regular_price' => (string) $regular,
				'sale_price'    => (string) $sale,
				'price'         => (string) $price,
			)
		);
	}

	/**
	 * Returns normalized duplicate SKU values in lowercase.
	 *
	 * @return array<int,string>
	 */
	// Repository-style analytics query against core WC tables.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
	private function get_duplicate_sku_values() {
		global $wpdb;

		$postmeta_table = $wpdb->postmeta;
		$posts_table    = $wpdb->posts;

		$rows = $wpdb->get_results(
			"
			SELECT pm.meta_value AS sku
			FROM {$postmeta_table} pm
			INNER JOIN {$posts_table} p ON p.ID = pm.post_id
			WHERE pm.meta_key = '_sku'
				AND pm.meta_value <> ''
				AND p.post_type IN ('product', 'product_variation')
				AND p.post_status NOT IN ('trash', 'auto-draft')
			GROUP BY pm.meta_value
			HAVING COUNT(*) > 1
			",
			ARRAY_A
		);

		if ( ! is_array( $rows ) || empty( $rows ) ) {
			return array();
		}

		$values = array();
		foreach ( $rows as $row ) {
			$sku = isset( $row['sku'] ) ? strtolower( trim( (string) $row['sku'] ) ) : '';
			if ( '' !== $sku ) {
				$values[] = $sku;
			}
		}

		return array_values( array_unique( $values ) );
	}

	/**
	 * Returns normalized duplicate product titles in lowercase.
	 *
	 * @return array<int,string>
	 */
	private function get_duplicate_product_title_values() {
		global $wpdb;

		$posts_table = $wpdb->posts;
		$statuses    = $this->config->get_scan_post_statuses();

		if ( empty( $statuses ) ) {
			return array();
		}

		$placeholders = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );
		$values       = $wpdb->get_col(
			$wpdb->prepare(
				"
				SELECT LOWER(TRIM(post_title)) AS normalized_title
				FROM {$posts_table}
				WHERE post_type = 'product'
					AND post_status IN ({$placeholders})
					AND post_title <> ''
				GROUP BY normalized_title
				HAVING COUNT(*) > 1
				",
				$statuses
			)
		);

		if ( ! is_array( $values ) || empty( $values ) ) {
			return array();
		}

		$normalized = array();
		foreach ( $values as $value ) {
			$value = strtolower( trim( (string) $value ) );
			if ( '' !== $value ) {
				$normalized[] = $value;
			}
		}

		return array_values( array_unique( $normalized ) );
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

	/**
	 * Returns product default category ID used as uncategorized fallback.
	 *
	 * @return int
	 */
	private function get_uncategorized_category_id() {
		return absint( get_option( 'default_product_cat', 0 ) );
	}

	/**
	 * Returns whether product is assigned only to uncategorized category.
	 *
	 * @param mixed $category_terms Product category terms.
	 *
	 * @return bool
	 */
	private function has_uncategorized_only_terms( $category_terms ) {
		if ( ! is_array( $category_terms ) || empty( $category_terms ) ) {
			return false;
		}

		$default_uncategorized_id = $this->get_uncategorized_category_id();
		$terms                    = array_filter(
			$category_terms,
			function ( $term ) {
				return is_a( $term, 'WP_Term' );
			}
		);

		if ( empty( $terms ) ) {
			return false;
		}

		foreach ( $terms as $term ) {
			$term_id = isset( $term->term_id ) ? absint( $term->term_id ) : 0;
			$slug    = isset( $term->slug ) ? sanitize_title( (string) $term->slug ) : '';

			if ( $default_uncategorized_id > 0 ) {
				if ( $term_id !== $default_uncategorized_id ) {
					return false;
				}
			} elseif ( 'uncategorized' !== $slug ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Detects broken attachment reason for product featured image.
	 *
	 * @param int $attachment_id Attachment ID.
	 *
	 * @return string Empty when image is considered healthy.
	 */
	private function detect_broken_attachment_reason( $attachment_id ) {
		$attachment_id = absint( $attachment_id );
		if ( $attachment_id <= 0 ) {
			return '';
		}

		$file_path = get_attached_file( $attachment_id );
		if ( is_string( $file_path ) && '' !== trim( $file_path ) && ! file_exists( $file_path ) ) {
			return 'missing_local_file';
		}

		if ( ! $this->settings->is_broken_image_http_check_enabled() ) {
			return '';
		}

		$image_url = wp_get_attachment_url( $attachment_id );
		if ( ! is_string( $image_url ) || '' === trim( $image_url ) ) {
			return '';
		}

		$status_code = $this->get_attachment_http_status( $image_url );
		if ( in_array( $status_code, array( 404, 410 ), true ) ) {
			return 'http_404';
		}

		return '';
	}

	/**
	 * Returns HTTP status code for attachment URL with in-request cache.
	 *
	 * @param string $url Attachment URL.
	 *
	 * @return int
	 */
	private function get_attachment_http_status( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return 0;
		}

		$cache_key = md5( $url );
		if ( isset( $this->attachment_http_status_cache[ $cache_key ] ) ) {
			return (int) $this->attachment_http_status_cache[ $cache_key ];
		}

		$args = array(
			'timeout'     => $this->settings->get_broken_image_http_timeout(),
			'redirection' => 2,
		);

		$response = wp_remote_head( $url, $args );
		$status   = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );

		if ( 405 === $status || 0 === $status ) {
			$get_response = wp_remote_get(
				$url,
				array(
					'timeout'             => $this->settings->get_broken_image_http_timeout(),
					'redirection'         => 2,
					'limit_response_size' => 1,
				)
			);
			$status = is_wp_error( $get_response ) ? 0 : (int) wp_remote_retrieve_response_code( $get_response );
		}

		$this->attachment_http_status_cache[ $cache_key ] = $status;

		return $status;
	}

	/**
	 * Parses numeric price value from raw WooCommerce field.
	 *
	 * @param mixed $price Raw price.
	 *
	 * @return float|null
	 */
	private function parse_price_value( $price ) {
		$price = trim( (string) $price );
		if ( '' === $price ) {
			return null;
		}

		$normalized = wc_format_decimal( $price, wc_get_price_decimals() );
		if ( '' === $normalized ) {
			return null;
		}

		return (float) $normalized;
	}

	/**
	 * Returns whether hidden variation has purchasable stock/price configuration.
	 *
	 * @param WC_Product_Variation $variation Variation object.
	 *
	 * @return bool
	 */
	private function has_hidden_variation_purchasable_configuration( WC_Product_Variation $variation ) {
		$status = sanitize_key( (string) $variation->get_status( 'edit' ) );
		if ( 'publish' === $status ) {
			return false;
		}

		$price = trim( (string) $variation->get_price( 'edit' ) );
		if ( '' === $price ) {
			return false;
		}

		$stock_status = sanitize_key( (string) $variation->get_stock_status( 'edit' ) );
		if ( 'outofstock' === $stock_status ) {
			return false;
		}

		if ( $variation->managing_stock() ) {
			$quantity   = $variation->get_stock_quantity();
			$backorders = sanitize_key( (string) $variation->get_backorders( 'edit' ) );

			if ( ( null === $quantity || (int) $quantity <= 0 ) && ! in_array( $backorders, array( 'yes', 'notify' ), true ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Finalizes run by recalculating issue counts and health score.
	 *
	 * @param int $run_id Run ID.
	 *
	 * @return void
	 */
	private function finalize_run( $run_id ) {
		$run = $this->runs->get_run( $run_id );
		if ( null === $run ) {
			return;
		}

		$total_items = max( 0, (int) $run['total_items'] );
		$this->issues->recalculate_issue_totals( $run_id, $total_items );
		$issues = $this->issues->get_issues_for_run( $run_id );

		$health_score = $this->calculate_health_score( $issues, $total_items );

		$this->runs->append_log( $run_id, __( 'Calculating final score and summary.', 'exatio-catalog-audit' ) );
		$this->runs->mark_completed( $run_id, $health_score );

		$summary = is_array( $run['summary'] ) ? $run['summary'] : array();
		$summary['completed_timestamp'] = time();
		$summary['top_issues'] = array_slice( wp_list_pluck( $issues, 'issue_key' ), 0, 5 );

		$summary_extensions = apply_filters(
			'exatio_catalog_audit_finalize_run_summary',
			array(),
			$run_id,
			$issues,
			$health_score,
			$summary
		);

		if ( is_array( $summary_extensions ) && ! empty( $summary_extensions ) ) {
			foreach ( $summary_extensions as $key => $value ) {
				$key = sanitize_key( (string) $key );
				if ( '' === $key ) {
					continue;
				}
				$summary[ $key ] = $value;
			}
		}

		$this->runs->update_summary( $run_id, $summary );
		$this->runs->append_log( $run_id, __( 'Scan completed.', 'exatio-catalog-audit' ) );
	}

	/**
	 * Calculates weighted health score.
	 *
	 * @param array<int,array<string,mixed>> $issues      Issue summaries.
	 * @param int                            $total_items Total scanned products.
	 *
	 * @return float
	 */
	private function calculate_health_score( array $issues, $total_items ) {
		$total_items = max( 1, absint( $total_items ) );

		$severity_factor = array(
			'high'   => 1.0,
			'medium' => 0.6,
			'low'    => 0.3,
		);

		$severity_cap = array(
			'high'   => 20.0,
			'medium' => 12.0,
			'low'    => 8.0,
		);

		$total_penalty = 0.0;

		foreach ( $issues as $issue ) {
			$affected = isset( $issue['affected_count'] ) ? absint( $issue['affected_count'] ) : 0;
			if ( $affected <= 0 ) {
				continue;
			}

			$severity = isset( $issue['severity'] ) ? sanitize_key( (string) $issue['severity'] ) : 'low';
			$factor   = isset( $severity_factor[ $severity ] ) ? $severity_factor[ $severity ] : 0.3;
			$cap      = isset( $severity_cap[ $severity ] ) ? $severity_cap[ $severity ] : 8.0;
			$share    = $affected / $total_items;

			$penalty       = min( $cap, ( $share * 100 ) * $factor );
			$total_penalty += $penalty;
		}

		$score = max( 0, 100 - $total_penalty );

		return round( $score, 2 );
	}

	/**
	 * Returns product IDs batch for current cursor.
	 *
	 * @param int $offset   Offset.
	 * @param int $batch    Batch size.
	 *
	 * @return array<int,int>
	 */
	private function get_product_ids_batch( $offset, $batch ) {
		$query = new WP_Query(
			array(
				'post_type'              => 'product',
				'post_status'            => $this->config->get_scan_post_statuses(),
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'offset'                 => max( 0, absint( $offset ) ),
				'posts_per_page'         => max( 1, absint( $batch ) ),
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		if ( ! $query->have_posts() ) {
			return array();
		}

		return array_map( 'absint', (array) $query->posts );
	}

	/**
	 * Counts products included in scan.
	 *
	 * @return int
	 */
	private function count_scannable_products() {
		$query = new WP_Query(
			array(
				'post_type'              => 'product',
				'post_status'            => $this->config->get_scan_post_statuses(),
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'no_found_rows'          => false,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		return max( 0, (int) $query->found_posts );
	}

	/**
	 * Builds response payload for given run.
	 *
	 * @param int $run_id Run ID.
	 *
	 * @return array<string,mixed>|WP_Error
	 */
	private function build_payload( $run_id, $history_page = 1, $history_per_page = 20 ) {
		$run = $this->runs->get_run( $run_id );
		if ( null === $run ) {
			return new WP_Error( 'exatio_catalog_audit_run_not_found', __( 'Scan run was not found.', 'exatio-catalog-audit' ) );
		}

		$issues       = $this->issues->get_issues_for_run( $run_id );
		$details      = $this->issues->get_issue_details( $run_id );
		$regression   = isset( $run['summary']['regression'] ) && is_array( $run['summary']['regression'] ) ? $run['summary']['regression'] : array();
		$history_meta = array();
		$history      = $this->build_history_payload( $history_page, $history_per_page, $history_meta );

		return array(
			'run'          => $run,
			'issues'       => $issues,
			'details'      => $details,
			'features'     => $this->features->get_feature_map(),
			'history'      => $history,
			'history_meta' => $history_meta,
			'regression'   => $regression,
		);
	}

	/**
	 * Builds normalized history list with summary counters.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function build_history_payload( $page = 1, $per_page = 20, &$meta = null ) {
		$page     = max( 1, absint( $page ) );
		$per_page = absint( $per_page );

		if ( $per_page <= 0 ) {
			$per_page = 20;
		}

		if ( $per_page > 100 ) {
			$per_page = 100;
		}

		$total_items = $this->runs->count_runs();
		$total_pages = max( 1, (int) ceil( $total_items / $per_page ) );

		if ( $page > $total_pages ) {
			$page = $total_pages;
		}

		$runs = $this->runs->list_runs_paged( $page, $per_page );
		if ( empty( $runs ) ) {
			$meta = array(
				'current_page' => $page,
				'per_page'     => $per_page,
				'total_pages'  => $total_pages,
				'total_items'  => $total_items,
				'has_prev'     => false,
				'has_next'     => false,
			);
			return array();
		}

		$history = array();

		foreach ( $runs as $run ) {
			$run_id = isset( $run['id'] ) ? absint( $run['id'] ) : 0;
			if ( $run_id <= 0 ) {
				continue;
			}

			$issues         = $this->issues->get_issues_for_run( $run_id );
			$total_findings = 0;

			foreach ( $issues as $issue ) {
				$issue_key = isset( $issue['issue_key'] ) ? sanitize_key( (string) $issue['issue_key'] ) : '';
				if ( 'regression_vs_previous_scan' === $issue_key ) {
					continue;
				}
				$total_findings += isset( $issue['affected_count'] ) ? absint( $issue['affected_count'] ) : 0;
			}

			$regression = isset( $run['summary']['regression'] ) && is_array( $run['summary']['regression'] ) ? $run['summary']['regression'] : array();

			$history[] = array(
				'id'               => $run_id,
				'status'           => isset( $run['status'] ) ? sanitize_key( (string) $run['status'] ) : 'unknown',
				'started_at'       => isset( $run['started_at'] ) ? (string) $run['started_at'] : '',
				'finished_at'      => isset( $run['finished_at'] ) ? (string) $run['finished_at'] : '',
				'processed_items'  => isset( $run['processed_items'] ) ? absint( $run['processed_items'] ) : 0,
				'total_items'      => isset( $run['total_items'] ) ? absint( $run['total_items'] ) : 0,
				'progress_percent' => isset( $run['progress_percent'] ) ? (float) $run['progress_percent'] : 0.0,
				'health_score'     => isset( $run['health_score'] ) ? (float) $run['health_score'] : 0.0,
				'total_findings'   => $total_findings,
				'regression_status' => isset( $regression['status'] ) ? sanitize_key( (string) $regression['status'] ) : '',
				'regression_worsened_issue_types' => isset( $regression['worsened_issue_types'] ) ? absint( $regression['worsened_issue_types'] ) : 0,
			);
		}

		$meta = array(
			'current_page' => $page,
			'per_page'     => $per_page,
			'total_pages'  => $total_pages,
			'total_items'  => $total_items,
			'has_prev'     => $page > 1,
			'has_next'     => $page < $total_pages,
		);

		return $history;
	}
}
