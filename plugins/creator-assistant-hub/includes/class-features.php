<?php
/**
 * Features.
 *
 * @package CreatorAssistantHub
 */

declare( strict_types=1 );

namespace CreatorAssistantHub;

use CreatorAssistantHub\Assets\Frontend;
use CreatorAssistantHub\Clients\OpenAi_Client;
use CreatorAssistantHub\Clients\Qdrant_Client;
use CreatorAssistantHub\Features\Cluster_Rest_Controller;
use CreatorAssistantHub\Features\Cron_Vectorizer;
use CreatorAssistantHub\Features\Menu_Order;
use CreatorAssistantHub\Features\Post_Status;
use CreatorAssistantHub\Features\Post_Vectorizer;
use CreatorAssistantHub\Features\Qdrant_Keepalive;
use CreatorAssistantHub\Features\Settings;
use CreatorAssistantHub\Features\Site_Health;
use CreatorAssistantHub\Integrations\Google\Admin_Ui;
use CreatorAssistantHub\Utils\Injection\Post_Content_Injection_Manager;
use CreatorAssistantHub\Utils\Settings_Tabs;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bootstraps all Hub features and wires together the plugin components.
 */
class Features {

	/**
	 * Initializes the plugin by adding support for a specific feature to post types and registering various hooks.
	 *
	 * The method enables a custom feature for post and page post-types, registers actions for handling events
	 * such as post-status transitions, post-saves, and post-deletions, and ensures appropriate functionality
	 * is executed based on these events.
	 *
	 * @param string $plugin_file Absolute path to the main plugin file.
	 *
	 * @return void
	 */
	public static function init( string $plugin_file ): void {
		Plugin::init(
			$plugin_file,
			array(
				'uninstall_plugin' => function (): void {
					Settings::uninstall_plugin();
					Qdrant_Keepalive::unschedule();
					Cron_Vectorizer::deactivate();
				},
			)
		);

		self::register_assets( $plugin_file );
		Settings_Tabs::register_assets( $plugin_file );
		self::init_clients();
		// One manager for every add-on, so the_content is filtered once and
		// the order of the injectors is visible in one place (the filter).
		( new Post_Content_Injection_Manager() )->register();
		Migration::init();
		// A new Qdrant namespace means every collection starts empty: index everything again.
		add_action( 'creator_assistant_hub_qdrant_namespace_changed', array( Post_Vectorizer::class, 'clear_all_post_meta' ) );
		Settings::init( $plugin_file );
		Menu_Order::init();
		Admin_Ui::init();
		Site_Health::init();
		Qdrant_Keepalive::init();
		Post_Vectorizer::init();
		Cron_Vectorizer::init();
		Post_Status::init();
		Cluster_Rest_Controller::init();
		add_filter( 'creator_assistant_hub_openai_features', array( __CLASS__, 'declare_openai_features' ) );
	}

	/**
	 * Declares the OpenAI feature of Hub itself: the summaries of the posts.
	 *
	 * Design decision: one feature for every summary written with
	 * OpenAi_Client::summarize(), Hub's and Creator Assistant Planner's alike:
	 * Planner compares its summaries of plan items with those of the posts, and
	 * a different model on each side of the comparison would make it worse.
	 * Planner says so on this entry ('used_by'), so the site owner knows.
	 *
	 * @param array $features Features declared so far, keyed by id.
	 *
	 * @return array The features, with 'hub_summary'.
	 */
	public static function declare_openai_features( array $features ): array {
		$features['hub_summary'] = array(
			'label'   => __( 'Summaries', 'creator-assistant-hub' ),
			'plugin'  => __( 'Creator Assistant Hub', 'creator-assistant-hub' ),
			'profile' => 'fast',
		);

		return $features;
	}

	/**
	 * Registers shared front-end scripts and styles used across Hub add-ons.
	 *
	 * @param string $plugin_file Absolute path to the main plugin file.
	 *
	 * @return void
	 */
	private static function register_assets( string $plugin_file ): void {
		add_action(
			'init',
			function () use ( $plugin_file ): void {
				Frontend::register_script( $plugin_file, 'creator-assistant-hub__typed', 'typed.js' );
				Frontend::register_style( $plugin_file, 'creator-assistant-hub__ai-animated-border', 'ai-animated-border.css' );
			}
		);
	}

	/**
	 * Instantiates the OpenAI and Qdrant clients from the saved settings.
	 *
	 * The OpenAI client gets its key only once the Creator Assistant terms are
	 * accepted. Public so the tests can call it without the rest of init().
	 *
	 * @return void
	 */
	public static function init_clients(): void {
		$openai_key = Settings::get( Settings::OPENAI_API_KEY_FIELD );
		// Design decision: the terms are checked here, once, instead of in every
		// caller. Add-ons (Planner, Planner Pro, Search) call the client directly
		// for summaries and embeddings, and the readme promises that nothing is
		// sent before the terms are accepted. Without a key every client method
		// returns early. Qdrant is left out on purpose: no content reaches it
		// without an embedding from OpenAI, and the keep-alive ping, the
		// collection migration and the uninstall cleanup still need it.
		if ( $openai_key && true === Settings::get( Settings::ACCEPT_TOS_FIELD ) ) {
			OpenAi_Client::init( $openai_key );
		}

		$qdrant_api_key  = Settings::get( Settings::QDRANT_API_KEY_FIELD );
		$qdrant_endpoint = Settings::get( Settings::QDRANT_ENDPOINT_FIELD );
		if ( $qdrant_api_key && $qdrant_endpoint ) {
			Qdrant_Client::init( $qdrant_api_key, $qdrant_endpoint );
		}
	}
}
