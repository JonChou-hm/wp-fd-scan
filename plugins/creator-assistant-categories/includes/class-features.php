<?php
/**
 * Composition root.
 *
 * @package CreatorAssistantCategories
 */

declare( strict_types=1 );

namespace CreatorAssistantCategories;

use CreatorAssistantCategories\Admin\Admin_Page;
use CreatorAssistantCategories\Admin\Category_Protection;
use CreatorAssistantCategories\Analysis\Batch_Receiver;
use CreatorAssistantCategories\Analysis\Naming_Job;
use CreatorAssistantCategories\Analysis\Run_Monitor;
use CreatorAssistantCategories\Categories\New_Post_Assigner;
use CreatorAssistantCategories\Categories\Primary_Category;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wires every feature of the plugin.
 */
final class Features {

	/**
	 * Registers the hooks of every feature.
	 *
	 * @return void
	 */
	public static function init(): void {
		// The clusters are built on Hub's post summaries: the plugin needs Hub
		// to keep one summary vector per published post.
		add_filter( 'creator_assistant_hub_post_vectorizer_post_summary', '__return_true' );

		// Registered outside is_admin() on purpose: the hooks are cheap, and
		// admin-post.php and the menu-position filter must exist whenever they
		// are asked for (tests included), not only on an admin screen load.
		Admin_Page::init();
		Category_Protection::init();
		Batch_Receiver::init();
		Run_Monitor::init();
		Naming_Job::init();
		New_Post_Assigner::init();
		Primary_Category::init();

		require_once __DIR__ . '/functions.php';

		add_filter( 'creator_assistant_hub_openai_features', array( __CLASS__, 'declare_openai_features' ) );
	}

	/**
	 * Declares the OpenAI feature of this plugin to Hub: the names of the
	 * category tree, so Hub Pro can offer a choice of its model (Hub 1.4.0+;
	 * an older Hub never reads the filter).
	 *
	 * @param array $features Features declared so far, keyed by id.
	 *
	 * @return array The features, with 'categories_tree_names'.
	 */
	public static function declare_openai_features( array $features ): array {
		$features['categories_tree_names'] = array(
			'label'        => __( 'Category tree names', 'creator-assistant-categories' ),
			'plugin'       => __( 'Creator Assistant Categories', 'creator-assistant-categories' ),
			'profile'      => 'reasoning',
			'capabilities' => array( 'structured_output' ),
		);

		return $features;
	}
}
