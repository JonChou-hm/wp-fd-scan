<?php
/**
 * Plugin Name: Optimize SEO Easy Fields
 * Requires Plugins: advanced-custom-fields
 * Description: Just simple fields for improve SEO
 * Version: 1.1
 * Author: Tom Baumgarten
 * Author URI: https://www.tombgtn.fr/
 * Text Domain: optimize-seo-easy-fields
 * Domain Path: /languages
 * License: GPL2
 */
declare(strict_types=1);

namespace OSEF;

if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! defined( 'OPTIMIZE_SEO_EASY_FIELDS_FILE' ) ) define( 'OPTIMIZE_SEO_EASY_FIELDS_FILE', __FILE__ );

if (!class_exists('\OSEF\OSEFPlugin')) {

	/**
	* 
	*/
	class OSEFPlugin {
		
		/**
		 * @var Singleton
		 * @access private
		 * @static
		 */
		private static $_instance = null;

		/**
		* Méthode qui crée l'unique instance de la classe
		* si elle n'existe pas encore puis la retourne.
		*
		* @param void
		* @return Singleton
		*/
		public static function getInstance() {
			if(is_null(self::$_instance)) self::$_instance = new OSEFPlugin();
			return self::$_instance;
		}
		
		/**
		* Constructeur de la classe
		*
		* @param void
		* @return void
		*/
		private function __construct() {
			$this->addHooks();
		}
		
		/**
		* Crochets Wordpress
		*
		* @param void
		* @return void
		*/
		public function addHooks() {
			add_filter( 'wp_title', array($this, 'changeTitle'), 10, 1 );
			add_filter( 'document_title', array($this, 'changeTitle'), 10, 1 );
			add_action( 'wp_head', array($this, 'displayDescription') );
			add_filter( 'wp_robots', array($this, 'changeRobots'), 10, 1 );
			
			add_filter( 'manage_post_posts_columns', array($this, 'addCustomColumns') );
			add_action( 'manage_post_posts_custom_column', array($this, 'addCustomColumnsContent'), 10, 2 );
			add_filter( 'manage_page_posts_columns', array($this, 'addCustomColumns') );
			add_action( 'manage_page_posts_custom_column', array($this, 'addCustomColumnsContent'), 10, 2 );
			add_action( 'admin_print_styles', array($this, 'addAdminStyle') );

			add_action( 'acf/include_fields', array($this, 'registerOSEFFields') );
		}

		/**
		* Change la balise title
		*
		* @param void
		* @return void
		*/
		public function changeTitle($title) {
			if (!function_exists('get_field') || !get_field('osef_title')) return $title;
			return esc_html(get_field('osef_title'));
		}

		/**
		* Affiche une balise meta description
		*
		* @param void
		* @return void
		*/
		public function displayDescription() {
			if (!function_exists('get_field') || !current_theme_supports('meta-description') || !get_field('osef_description')) return;
			echo wp_kses('<meta name="description" content="' . esc_attr(get_field('osef_description')) . '">', array('meta'=>array('name'=>array(), 'content'=>array())));
		}

		/**
		* Change les directives pour la balise robots
		*
		* @param void
		* @return void
		*/
		public function changeRobots($robots_directives) {
			if (!function_exists('get_field') || !current_theme_supports('meta-robots') || !get_field('osef_robots')) return $robots_directives;
			return array_merge($robots_directives, array_fill_keys(get_field('osef_robots'), true));
		}
		
		/**
		* Ajoute une colonne pour prévisualiser le rendu sur les moteurs de recherche
		*
		* @param void
		* @return void
		*/
		public function addCustomColumns($columns) {
			$columns['osef_preview'] = __('SEO', 'optimize-seo-easy-fields');
			return $columns;
		}

		/**
		* Ajoute le contenu de la colonne pour prévisualiser le rendu sur les moteurs de recherche
		*
		* @param void
		* @return void
		*/
		public function addCustomColumnsContent($column, $post_id) {
			if ($column==='osef_preview') {
				if (get_field('osef_robots', $post_id) && in_array('noindex', get_field('osef_robots', $post_id))) {
					echo '<span title="' . esc_attr__('Page non indexée', 'optimize-seo-easy-fields') . '">⛔</span>';
				} else if (get_field('osef_title', $post_id) && get_field('osef_description', $post_id)) {
					echo '<span title="' . esc_attr__('Description et titre renseignés', 'optimize-seo-easy-fields') . '">🟢</span>';
				} else if (get_field('osef_description', $post_id)) {
					echo '<span title="' . esc_attr__('Description renseignée', 'optimize-seo-easy-fields') . '">🟡</span>';
				} else if (get_field('osef_title', $post_id)) {
					echo '<span title="' . esc_attr__('Titre renseigné', 'optimize-seo-easy-fields') . '">🟠</span>';
				} else {
					echo '<span title="' . esc_attr__('Aucun titre ni description renseigné', 'optimize-seo-easy-fields') . '">🔴</span>​';
				}
			}
		}

		/**
		* Ajoute du style à l'admin
		*
		* @param void
		* @return void
		*/
		public function addAdminStyle() {
			echo '<style type="text/css">';
			echo '.column-osef_preview { width:30px !important; }';
			echo '</style>';
		}

		/**
		* Crée les champs ACF pour le SEO
		*
		* @param void
		* @return void
		*/
		public function registerOSEFFields() {
			if (!function_exists('acf_add_local_field_group')) return;
	
			acf_add_local_field_group( array(
				'key' => 'osef_group_seo',
				'title' => __('SEO', 'optimize-seo-easy-fields'),
				'fields' => array(
					array(
						'key' => 'osef_field_title',
						'label' => __('Titre de la page', 'optimize-seo-easy-fields'),
						'name' => 'osef_title',
						'aria-label' => '',
						'type' => 'text',
						'instructions' => '',
						'required' => 0,
						'conditional_logic' => 0,
						'wrapper' => array(
							'width' => '',
							'class' => '',
							'id' => '',
						),
						'default_value' => '',
						'maxlength' => 60,
						'allow_in_bindings' => 0,
						'placeholder' => '',
						'prepend' => '',
						'append' => '',
					),
					array(
						'key' => 'osef_field_description',
						'label' => __('Description de la page', 'optimize-seo-easy-fields'),
						'name' => 'osef_description',
						'aria-label' => '',
						'type' => 'textarea',
						'instructions' => '',
						'required' => 0,
						'conditional_logic' => 0,
						'wrapper' => array(
							'width' => '',
							'class' => '',
							'id' => '',
						),
						'default_value' => '',
						'acfe_textarea_code' => 0,
						'maxlength' => 160,
						'allow_in_bindings' => 0,
						'rows' => 2,
						'placeholder' => '',
						'new_lines' => '',
					),
					array(
						'key' => 'osef_field_robots',
						'label' => __('Balise Robots', 'optimize-seo-easy-fields'),
						'name' => 'osef_robots',
						'aria-label' => '',
						'type' => 'checkbox',
						'instructions' => '',
						'required' => 0,
						'conditional_logic' => 0,
						'wrapper' => array(
							'width' => '',
							'class' => '',
							'id' => '',
						),
						'choices' => array(
							'noindex' => __('Ne pas indexer la page', 'optimize-seo-easy-fields'),
							'nofollow' => __('Ne pas faire suivre les liens', 'optimize-seo-easy-fields'),
						),
						'default_value' => array(
						),
						'return_format' => 'value',
						'allow_custom' => 0,
						'allow_in_bindings' => 0,
						'layout' => 'vertical',
						'toggle' => 0,
						'save_custom' => 0,
						'custom_choice_button_text' => '',
					),
				),
				'location' => array(
					array(
						array(
							'param' => 'post_type',
							'operator' => '==',
							'value' => 'post',
						),
					),
					array(
						array(
							'param' => 'post_type',
							'operator' => '==',
							'value' => 'page',
						),
					),
				),
				'menu_order' => 0,
				'position' => 'side',
				'style' => 'default',
				'label_placement' => 'left',
				'instruction_placement' => 'label',
				'hide_on_screen' => '',
				'active' => true,
				'description' => '',
				'show_in_rest' => 0,
				'display_title' => '',
				'enable_acf_abilities' => 1,
				'ai_description' => '',
			) );
		}

	}

	\OSEF\OSEFPlugin::getInstance();
}
