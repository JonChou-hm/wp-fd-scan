<?php
namespace FlowAssistantSEO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Suggested text for the privacy policy of the site
 * (Settings > Privacy > Policy guide).
 */
class Privacy {

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'add_policy_content' ) );
	}

	private static function paragraph( $text ) {
		return '<p>' . esc_html( $text ) . '</p>';
	}

	private static function heading( $text ) {
		return '<p><strong>' . esc_html( $text ) . '</strong></p>';
	}

	private static function items( $texts ) {
		$html = '<ul>';
		foreach ( $texts as $text ) {
			$html .= '<li>' . $text . '</li>';
		}
		return $html . '</ul>';
	}

	private static function link_item( $name, $url ) {
		return esc_html( $name ) . ': <a href="' . esc_url( $url ) . '">' . esc_html( $url ) . '</a>';
	}

	public static function content() {
		$pro = Access::pro();
		if ( $pro ) {
			$html = self::paragraph( __( 'The Flow Assistant SEO plugin helps write articles with an AI and suggests internal links. It collects no data about the visitors of the site, sets no cookie on the public site and sends no data to the author of the plugin without the agreement of an administrator (see "Licences and updates" below).', 'flow-assistant-seo' ) );
		} else {
			$html = self::paragraph( __( 'The Flow Assistant SEO plugin helps write articles with an AI. It collects no data about the visitors of the site, sets no cookie on the public site and sends no data to the author of the plugin without the agreement of an administrator (see "Licences and updates" below).', 'flow-assistant-seo' ) );
		}

		$html .= self::heading( __( 'What the plugin keeps on the site', 'flow-assistant-seo' ) );
		$html .= self::items(
			array(
				esc_html__( 'The plugin settings (language, tone, Elementor model, etc.), in the database of the site.', 'flow-assistant-seo' ),
				esc_html__( 'For each article created or edited with the plugin: the SEO title, the meta description, the main keyword and the language of the article. These values stay saved with the article and are not linked to personal data of visitors.', 'flow-assistant-seo' ),
				esc_html__( 'The plugin does not save the API key, the texts sent to the AI or the answers received. Only the created article is kept, like any WordPress article.', 'flow-assistant-seo' ),
			)
		);

		$html .= self::heading( __( 'What the plugin keeps in the browser of the user', 'flow-assistant-seo' ) );
		$html .= self::items(
			array(
				esc_html__( 'The API key of the user for the chosen AI provider, with the chosen provider and model. They are saved in the browser storage (localStorage), or only for the current session if the user ticks "Do not remember".', 'flow-assistant-seo' ),
				esc_html__( 'The key is never sent to the server of the site or to the author of the plugin. It is only sent to the chosen AI provider.', 'flow-assistant-seo' ),
				esc_html__( 'The user can delete the key at any time with the "Erase key" button. It can be read by anyone who has access to this browser and by a malicious browser extension: use it on a trusted computer, with a dedicated key and a spending limit.', 'flow-assistant-seo' ),
			)
		);

		$html .= self::heading( __( 'What is sent to the AI providers', 'flow-assistant-seo' ) );
		$html .= self::paragraph( __( 'When the user generates an article, their browser sends directly to the chosen provider (Anthropic, OpenAI or Google):', 'flow-assistant-seo' ) );
		$html .= self::items(
			array(
				esc_html__( 'the main keyword, the secondary keywords and the angle entered;', 'flow-assistant-seo' ),
				esc_html__( 'the source text pasted in the "Source" field, if any;', 'flow-assistant-seo' ),
				esc_html__( 'the names of the categories of the site and the tone instructions entered in the settings;', 'flow-assistant-seo' ),
				esc_html__( 'the requested language and length, and the API key for authentication.', 'flow-assistant-seo' ),
			)
		);
		if ( $pro ) {
			$html .= self::paragraph( __( 'When the user clicks "Propose with AI" on the edit screen of an article, their browser sends the title and the text of this article (its last saved version) to the chosen provider, with the language and the tone instructions, to receive a main keyword, an SEO title and a meta description.', 'flow-assistant-seo' ) );
		}
		$html .= self::paragraph( __( 'The connection test only sends the API key, to ask the provider for its list of models.', 'flow-assistant-seo' ) );
		$html .= self::paragraph( __( 'Do not paste personal data in these fields (names, addresses, contact details, information about customers): it would be sent to the provider.', 'flow-assistant-seo' ) );
		$html .= self::paragraph( __( 'These providers process this data under their own terms. The user is responsible for the account and the key they use:', 'flow-assistant-seo' ) );
		$html .= self::items(
			array(
				self::link_item( 'Anthropic (Claude)', 'https://www.anthropic.com/legal/privacy' ),
				self::link_item( 'OpenAI', 'https://openai.com/policies/privacy-policy' ),
				self::link_item( 'Google (Gemini)', 'https://policies.google.com/privacy' ),
			)
		);

		if ( $pro ) {
			$html .= self::heading( __( 'Internal links', 'flow-assistant-seo' ) );
			$html .= self::paragraph( __( 'The search for internal links is done on the server of the site, without sending any content to an external service.', 'flow-assistant-seo' ) );
		}

		$html .= self::heading( __( 'Licences and updates (Freemius)', 'flow-assistant-seo' ) );
		$html .= self::paragraph( __( 'The licences, payments and updates of the Pro version are handled by the Freemius service. Nothing is sent to Freemius as long as no administrator connects the site to Freemius (Account page of the plugin) or activates a Pro licence. Then, the address of the site, the name and e-mail address of the administrator and technical information (versions of WordPress, PHP and the plugin, language of the site) are sent to Freemius, and shared with the author of the plugin. The list of plugins and themes is only sent if the administrator allows it.', 'flow-assistant-seo' ) );
		$html .= self::items(
			array(
				self::link_item( 'Freemius', 'https://freemius.com/privacy/' ),
			)
		);

		$html .= self::heading( __( 'Who has access to what', 'flow-assistant-seo' ) );
		if ( $pro ) {
			$html .= self::paragraph( __( 'Only the authorized users of the site (roles chosen in the settings) can use the generator and the link suggestions.', 'flow-assistant-seo' ) );
		} else {
			$html .= self::paragraph( __( 'Only the authorized users of the site (roles chosen in the settings) can use the generator.', 'flow-assistant-seo' ) );
		}

		$html .= self::heading( __( 'Retention period', 'flow-assistant-seo' ) );
		$html .= self::paragraph( __( 'The values saved with the articles follow the life of the article. The plugin settings are deleted when the plugin is uninstalled (the values saved with each article stay). The API key stays in the browser until the user erases it or clears the site data in their browser.', 'flow-assistant-seo' ) );

		return $html;
	}

	public static function add_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content( 'Flow Assistant SEO', wp_kses_post( self::content() ) );
	}
}
