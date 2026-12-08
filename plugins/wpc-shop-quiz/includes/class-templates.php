<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wpcsq_Templates' ) ) {
	class Wpcsq_Templates {

		/**
		 * Get all available template categories with their templates.
		 */
		public static function get_all() {
			return [
				'beauty'      => [
					'label'     => esc_html__( 'Beauty & Skincare', 'wpc-shop-quiz' ),
					'icon'      => '💄',
					'templates' => [
						'skincare_routine' => self::skincare_routine(),
						'fragrance_finder' => self::fragrance_finder(),
					],
				],
				'fashion'     => [
					'label'     => esc_html__( 'Fashion & Clothing', 'wpc-shop-quiz' ),
					'icon'      => '👗',
					'templates' => [
						'style_finder' => self::style_finder(),
					],
				],
				'electronics' => [
					'label'     => esc_html__( 'Electronics & Tech', 'wpc-shop-quiz' ),
					'icon'      => '💻',
					'templates' => [
						'laptop_finder' => self::laptop_finder(),
					],
				],
				'food'        => [
					'label'     => esc_html__( 'Food & Beverage', 'wpc-shop-quiz' ),
					'icon'      => '☕',
					'templates' => [
						'coffee_finder' => self::coffee_finder(),
					],
				],
				'health'      => [
					'label'     => esc_html__( 'Health & Fitness', 'wpc-shop-quiz' ),
					'icon'      => '💪',
					'templates' => [
						'supplement_finder' => self::supplement_finder(),
					],
				],
				'pets'        => [
					'label'     => esc_html__( 'Pets', 'wpc-shop-quiz' ),
					'icon'      => '🐾',
					'templates' => [
						'pet_food_finder' => self::pet_food_finder(),
					],
				],
				'gift'        => [
					'label'     => esc_html__( 'Gifting', 'wpc-shop-quiz' ),
					'icon'      => '🎁',
					'templates' => [
						'gift_finder' => self::gift_finder(),
					],
				],
				'home'        => [
					'label'     => esc_html__( 'Home & Living', 'wpc-shop-quiz' ),
					'icon'      => '🏠',
					'templates' => [
						'mattress_finder' => self::mattress_finder(),
					],
				],
			];
		}

		/**
		 * Get a single template by slug.
		 */
		public static function get_template( $slug ) {
			foreach ( self::get_all() as $cat ) {
				if ( isset( $cat['templates'][ $slug ] ) ) {
					return $cat['templates'][ $slug ];
				}
			}

			return false;
		}

		/**
		 * Build a step array with auto-generated IDs.
		 */
		private static function step( $question, $type, $answers, $required = true ) {
			$step_answers = [];
			foreach ( $answers as $ans ) {
				$a              = [
					'id'    => Wpcsq_Helper::generate_key(),
					'label' => $ans['label'],
					'image' => '',
					'score' => $ans['score'] ?? [],
				];
				$step_answers[] = $a;
			}

			return [
				'id'       => Wpcsq_Helper::generate_key(),
				'question' => $question,
				'type'     => $type,
				'required' => $required,
				'answers'  => $step_answers,
			];
		}

		// ─── Template Definitions ──────────────────────────

		private static function skincare_routine() {
			return [
				'title'       => esc_html__( 'Find Your Skincare Routine', 'wpc-shop-quiz' ),
				'description' => esc_html__( 'Help customers discover the perfect skincare products based on their skin type and concerns.', 'wpc-shop-quiz' ),
				'icon'        => '🧴',
				'steps'       => [
					self::step( __( 'What is your skin type?', 'wpc-shop-quiz' ), 'image', [
						[ 'label' => __( 'Dry', 'wpc-shop-quiz' ), 'score' => [ 'pa_skin-type:dry' => 100 ] ],
						[ 'label' => __( 'Oily', 'wpc-shop-quiz' ), 'score' => [ 'pa_skin-type:oily' => 100 ] ],
						[
							'label' => __( 'Combination', 'wpc-shop-quiz' ),
							'score' => [ 'pa_skin-type:combination' => 100 ]
						],
						[
							'label' => __( 'Sensitive', 'wpc-shop-quiz' ),
							'score' => [ 'pa_skin-type:sensitive' => 100 ]
						],
					] ),
					self::step( __( 'What is your primary skin concern?', 'wpc-shop-quiz' ), 'image', [
						[
							'label' => __( 'Acne & Breakouts', 'wpc-shop-quiz' ),
							'score' => [ 'pa_concern:acne' => 100 ]
						],
						[
							'label' => __( 'Anti-aging & Wrinkles', 'wpc-shop-quiz' ),
							'score' => [ 'pa_concern:anti-aging' => 100 ]
						],
						[
							'label' => __( 'Dark Spots & Hyperpigmentation', 'wpc-shop-quiz' ),
							'score' => [ 'pa_concern:dark-spots' => 100 ]
						],
						[
							'label' => __( 'Hydration & Dryness', 'wpc-shop-quiz' ),
							'score' => [ 'pa_concern:hydration' => 100 ]
						],
					] ),
					self::step( __( 'What is your age range?', 'wpc-shop-quiz' ), 'single', [
						[ 'label' => __( 'Under 25', 'wpc-shop-quiz' ) ],
						[ 'label' => __( '25-35', 'wpc-shop-quiz' ) ],
						[ 'label' => __( '35-50', 'wpc-shop-quiz' ) ],
						[ 'label' => __( '50+', 'wpc-shop-quiz' ) ],
					] ),
					self::step( __( 'What is your preferred price range?', 'wpc-shop-quiz' ), 'single', [
						[
							'label' => __( 'Budget-friendly (Under $30)', 'wpc-shop-quiz' ),
							'score' => [ '_price_lt:30' => 50 ]
						],
						[ 'label' => __( 'Mid-range ($30-$60)', 'wpc-shop-quiz' ) ],
						[ 'label' => __( 'Premium ($60+)', 'wpc-shop-quiz' ), 'score' => [ '_price_gt:60' => 50 ] ],
					] ),
				],
				'settings'    => [
					'result_heading' => esc_html__( 'Your Personalized Skincare Routine', 'wpc-shop-quiz' ),
					'result_desc'    => esc_html__( 'Based on your answers, here are the products we recommend for your skin.', 'wpc-shop-quiz' ),
					'max_results'    => 4,
				],
				'rules'       => [ 'mode' => 'weighted' ],
			];
		}

		private static function fragrance_finder() {
			return [
				'title'       => esc_html__( 'Find Your Signature Scent', 'wpc-shop-quiz' ),
				'description' => esc_html__( 'Guide customers to their perfect fragrance based on preferences and lifestyle.', 'wpc-shop-quiz' ),
				'icon'        => '🌸',
				'steps'       => [
					self::step( __( 'Who is this fragrance for?', 'wpc-shop-quiz' ), 'image', [
						[ 'label' => __( 'For Me', 'wpc-shop-quiz' ) ],
						[ 'label' => __( 'A Gift', 'wpc-shop-quiz' ) ],
					] ),
					self::step( __( 'Which scent family do you prefer?', 'wpc-shop-quiz' ), 'image', [
						[
							'label' => __( 'Floral & Fresh', 'wpc-shop-quiz' ),
							'score' => [ 'pa_scent-family:floral' => 100 ]
						],
						[
							'label' => __( 'Woody & Warm', 'wpc-shop-quiz' ),
							'score' => [ 'pa_scent-family:woody' => 100 ]
						],
						[
							'label' => __( 'Citrus & Energizing', 'wpc-shop-quiz' ),
							'score' => [ 'pa_scent-family:citrus' => 100 ]
						],
						[
							'label' => __( 'Oriental & Exotic', 'wpc-shop-quiz' ),
							'score' => [ 'pa_scent-family:oriental' => 100 ]
						],
					] ),
					self::step( __( 'When do you plan to wear it?', 'wpc-shop-quiz' ), 'single', [
						[ 'label' => __( 'Everyday', 'wpc-shop-quiz' ) ],
						[ 'label' => __( 'Special Occasions', 'wpc-shop-quiz' ) ],
						[ 'label' => __( 'Night Out', 'wpc-shop-quiz' ) ],
						[ 'label' => __( 'Work / Office', 'wpc-shop-quiz' ) ],
					] ),
				],
				'settings'    => [
					'result_heading' => esc_html__( 'Your Signature Scent', 'wpc-shop-quiz' ),
					'result_desc'    => esc_html__( 'We found the perfect fragrances for you.', 'wpc-shop-quiz' ),
					'max_results'    => 3,
				],
				'rules'       => [ 'mode' => 'weighted' ],
			];
		}

		private static function style_finder() {
			return [
				'title'       => esc_html__( 'Discover Your Style', 'wpc-shop-quiz' ),
				'description' => esc_html__( 'Help shoppers find clothing that matches their personal style and preferences.', 'wpc-shop-quiz' ),
				'icon'        => '✨',
				'steps'       => [
					self::step( __( 'How would you describe your style?', 'wpc-shop-quiz' ), 'image', [
						[
							'label' => __( 'Casual & Relaxed', 'wpc-shop-quiz' ),
							'score' => [ 'pa_style:casual' => 100 ]
						],
						[
							'label' => __( 'Classic & Elegant', 'wpc-shop-quiz' ),
							'score' => [ 'pa_style:classic' => 100 ]
						],
						[ 'label' => __( 'Trendy & Bold', 'wpc-shop-quiz' ), 'score' => [ 'pa_style:trendy' => 100 ] ],
						[
							'label' => __( 'Minimalist & Clean', 'wpc-shop-quiz' ),
							'score' => [ 'pa_style:minimalist' => 100 ]
						],
					] ),
					self::step( __( 'What are you shopping for?', 'wpc-shop-quiz' ), 'image', [
						[ 'label' => __( 'Tops', 'wpc-shop-quiz' ), 'score' => [ 'product_cat:tops' => 100 ] ],
						[ 'label' => __( 'Bottoms', 'wpc-shop-quiz' ), 'score' => [ 'product_cat:bottoms' => 100 ] ],
						[ 'label' => __( 'Dresses', 'wpc-shop-quiz' ), 'score' => [ 'product_cat:dresses' => 100 ] ],
						[
							'label' => __( 'Accessories', 'wpc-shop-quiz' ),
							'score' => [ 'product_cat:accessories' => 100 ]
						],
					] ),
					self::step( __( 'What colors do you gravitate toward?', 'wpc-shop-quiz' ), 'multi_image', [
						[ 'label' => __( 'Neutrals', 'wpc-shop-quiz' ), 'score' => [ 'pa_color:neutral' => 80 ] ],
						[ 'label' => __( 'Pastels', 'wpc-shop-quiz' ), 'score' => [ 'pa_color:pastel' => 80 ] ],
						[ 'label' => __( 'Bold & Bright', 'wpc-shop-quiz' ), 'score' => [ 'pa_color:bold' => 80 ] ],
						[ 'label' => __( 'Dark Tones', 'wpc-shop-quiz' ), 'score' => [ 'pa_color:dark' => 80 ] ],
					] ),
					self::step( __( 'What is your budget?', 'wpc-shop-quiz' ), 'single', [
						[ 'label' => __( 'Under $50', 'wpc-shop-quiz' ), 'score' => [ '_price_lt:50' => 50 ] ],
						[ 'label' => __( '$50-$100', 'wpc-shop-quiz' ) ],
						[ 'label' => __( '$100-$200', 'wpc-shop-quiz' ) ],
						[ 'label' => __( '$200+', 'wpc-shop-quiz' ), 'score' => [ '_price_gt:200' => 50 ] ],
					] ),
				],
				'settings'    => [
					'result_heading' => esc_html__( 'Your Style Picks', 'wpc-shop-quiz' ),
					'result_desc'    => esc_html__( 'These items match your unique style perfectly.', 'wpc-shop-quiz' ),
					'max_results'    => 6,
				],
				'rules'       => [ 'mode' => 'weighted' ],
			];
		}

		private static function laptop_finder() {
			return [
				'title'       => esc_html__( 'Find Your Ideal Laptop', 'wpc-shop-quiz' ),
				'description' => esc_html__( 'Recommend the right laptop based on usage, performance needs, and budget.', 'wpc-shop-quiz' ),
				'icon'        => '💻',
				'steps'       => [
					self::step( __( 'What will you primarily use this laptop for?', 'wpc-shop-quiz' ), 'image', [
						[
							'label' => __( 'Work & Productivity', 'wpc-shop-quiz' ),
							'score' => [ 'pa_usage:work' => 100 ]
						],
						[ 'label' => __( 'Gaming', 'wpc-shop-quiz' ), 'score' => [ 'pa_usage:gaming' => 100 ] ],
						[
							'label' => __( 'Creative Work (Photo/Video)', 'wpc-shop-quiz' ),
							'score' => [ 'pa_usage:creative' => 100 ]
						],
						[
							'label' => __( 'Browsing & Streaming', 'wpc-shop-quiz' ),
							'score' => [ 'pa_usage:basic' => 100 ]
						],
					] ),
					self::step( __( 'What screen size do you prefer?', 'wpc-shop-quiz' ), 'single', [
						[
							'label' => __( '13" – Ultra-portable', 'wpc-shop-quiz' ),
							'score' => [ 'pa_screen-size:13' => 100 ]
						],
						[
							'label' => __( '14-15" – Balanced', 'wpc-shop-quiz' ),
							'score' => [ 'pa_screen-size:15' => 100 ]
						],
						[
							'label' => __( '16-17" – Large display', 'wpc-shop-quiz' ),
							'score' => [ 'pa_screen-size:17' => 100 ]
						],
					] ),
					self::step( __( 'How important is battery life?', 'wpc-shop-quiz' ), 'single', [
						[ 'label' => __( 'Very important – All-day battery', 'wpc-shop-quiz' ) ],
						[ 'label' => __( 'Moderate – 6-8 hours is fine', 'wpc-shop-quiz' ) ],
						[ 'label' => __( 'Not important – I stay plugged in', 'wpc-shop-quiz' ) ],
					] ),
					self::step( __( 'What is your budget?', 'wpc-shop-quiz' ), 'single', [
						[ 'label' => __( 'Under $500', 'wpc-shop-quiz' ), 'score' => [ '_price_lt:500' => 50 ] ],
						[ 'label' => __( '$500-$1000', 'wpc-shop-quiz' ) ],
						[ 'label' => __( '$1000-$1500', 'wpc-shop-quiz' ) ],
						[ 'label' => __( '$1500+', 'wpc-shop-quiz' ), 'score' => [ '_price_gt:1500' => 50 ] ],
					] ),
				],
				'settings'    => [
					'result_heading' => esc_html__( 'Your Perfect Laptop', 'wpc-shop-quiz' ),
					'result_desc'    => esc_html__( 'Based on your needs, we recommend these laptops.', 'wpc-shop-quiz' ),
					'max_results'    => 3,
				],
				'rules'       => [ 'mode' => 'weighted' ],
			];
		}

		private static function coffee_finder() {
			return [
				'title'       => esc_html__( 'Discover Your Perfect Coffee', 'wpc-shop-quiz' ),
				'description' => esc_html__( 'Guide coffee lovers to their ideal roast, origin, and flavor profile.', 'wpc-shop-quiz' ),
				'icon'        => '☕',
				'steps'       => [
					self::step( __( 'How do you usually brew your coffee?', 'wpc-shop-quiz' ), 'image', [
						[
							'label' => __( 'Espresso Machine', 'wpc-shop-quiz' ),
							'score' => [ 'pa_brew-method:espresso' => 100 ]
						],
						[
							'label' => __( 'French Press', 'wpc-shop-quiz' ),
							'score' => [ 'pa_brew-method:french-press' => 100 ]
						],
						[
							'label' => __( 'Pour Over / Drip', 'wpc-shop-quiz' ),
							'score' => [ 'pa_brew-method:pour-over' => 100 ]
						],
						[
							'label' => __( 'Cold Brew', 'wpc-shop-quiz' ),
							'score' => [ 'pa_brew-method:cold-brew' => 100 ]
						],
					] ),
					self::step( __( 'What flavor profile do you enjoy?', 'wpc-shop-quiz' ), 'image', [
						[ 'label' => __( 'Bold & Dark', 'wpc-shop-quiz' ), 'score' => [ 'pa_roast:dark' => 100 ] ],
						[
							'label' => __( 'Smooth & Balanced', 'wpc-shop-quiz' ),
							'score' => [ 'pa_roast:medium' => 100 ]
						],
						[
							'label' => __( 'Bright & Fruity', 'wpc-shop-quiz' ),
							'score' => [ 'pa_roast:light' => 100 ]
						],
						[ 'label' => __( 'Not sure – Surprise me!', 'wpc-shop-quiz' ) ],
					] ),
					self::step( __( 'Do you add milk or cream?', 'wpc-shop-quiz' ), 'single', [
						[ 'label' => __( 'Always – I love lattes', 'wpc-shop-quiz' ) ],
						[ 'label' => __( 'Sometimes', 'wpc-shop-quiz' ) ],
						[ 'label' => __( 'Never – Black only', 'wpc-shop-quiz' ) ],
					] ),
				],
				'settings'    => [
					'result_heading' => esc_html__( 'Your Coffee Match', 'wpc-shop-quiz' ),
					'result_desc'    => esc_html__( 'Here are the coffees that match your taste.', 'wpc-shop-quiz' ),
					'max_results'    => 3,
				],
				'rules'       => [ 'mode' => 'weighted' ],
			];
		}

		private static function supplement_finder() {
			return [
				'title'       => esc_html__( 'Find Your Supplements', 'wpc-shop-quiz' ),
				'description' => esc_html__( 'Recommend supplements based on health goals and lifestyle.', 'wpc-shop-quiz' ),
				'icon'        => '💊',
				'steps'       => [
					self::step( __( 'What is your primary health goal?', 'wpc-shop-quiz' ), 'image', [
						[ 'label' => __( 'Energy & Focus', 'wpc-shop-quiz' ), 'score' => [ 'pa_goal:energy' => 100 ] ],
						[
							'label' => __( 'Muscle & Recovery', 'wpc-shop-quiz' ),
							'score' => [ 'pa_goal:muscle' => 100 ]
						],
						[
							'label' => __( 'Immunity & Wellness', 'wpc-shop-quiz' ),
							'score' => [ 'pa_goal:immunity' => 100 ]
						],
						[
							'label' => __( 'Sleep & Relaxation', 'wpc-shop-quiz' ),
							'score' => [ 'pa_goal:sleep' => 100 ]
						],
					] ),
					self::step( __( 'How active is your lifestyle?', 'wpc-shop-quiz' ), 'single', [
						[ 'label' => __( 'Very active – I exercise daily', 'wpc-shop-quiz' ) ],
						[ 'label' => __( 'Moderately active – A few times a week', 'wpc-shop-quiz' ) ],
						[ 'label' => __( 'Sedentary – Mostly desk work', 'wpc-shop-quiz' ) ],
					] ),
					self::step( __( 'Do you have dietary restrictions?', 'wpc-shop-quiz' ), 'multi', [
						[ 'label' => __( 'Vegan', 'wpc-shop-quiz' ), 'score' => [ 'pa_diet:vegan' => 80 ] ],
						[
							'label' => __( 'Gluten-free', 'wpc-shop-quiz' ),
							'score' => [ 'pa_diet:gluten-free' => 80 ]
						],
						[ 'label' => __( 'No restrictions', 'wpc-shop-quiz' ) ],
					] ),
				],
				'settings'    => [
					'result_heading' => esc_html__( 'Your Supplement Stack', 'wpc-shop-quiz' ),
					'result_desc'    => esc_html__( 'These supplements align with your health goals.', 'wpc-shop-quiz' ),
					'max_results'    => 4,
				],
				'rules'       => [ 'mode' => 'weighted' ],
			];
		}

		private static function pet_food_finder() {
			return [
				'title'       => esc_html__( 'Find the Best Food for Your Pet', 'wpc-shop-quiz' ),
				'description' => esc_html__( 'Match pet owners with the ideal food for their furry friend.', 'wpc-shop-quiz' ),
				'icon'        => '🐕',
				'steps'       => [
					self::step( __( 'What type of pet do you have?', 'wpc-shop-quiz' ), 'image', [
						[ 'label' => __( 'Dog', 'wpc-shop-quiz' ), 'score' => [ 'pa_pet-type:dog' => 100 ] ],
						[ 'label' => __( 'Cat', 'wpc-shop-quiz' ), 'score' => [ 'pa_pet-type:cat' => 100 ] ],
					] ),
					self::step( __( 'How old is your pet?', 'wpc-shop-quiz' ), 'single', [
						[
							'label' => __( 'Puppy / Kitten (Under 1 year)', 'wpc-shop-quiz' ),
							'score' => [ 'pa_life-stage:puppy' => 100 ]
						],
						[
							'label' => __( 'Adult (1-7 years)', 'wpc-shop-quiz' ),
							'score' => [ 'pa_life-stage:adult' => 100 ]
						],
						[
							'label' => __( 'Senior (7+ years)', 'wpc-shop-quiz' ),
							'score' => [ 'pa_life-stage:senior' => 100 ]
						],
					] ),
					self::step( __( 'Does your pet have any special dietary needs?', 'wpc-shop-quiz' ), 'multi', [
						[ 'label' => __( 'Grain-free', 'wpc-shop-quiz' ), 'score' => [ 'pa_diet:grain-free' => 80 ] ],
						[
							'label' => __( 'Weight management', 'wpc-shop-quiz' ),
							'score' => [ 'pa_diet:weight-mgmt' => 80 ]
						],
						[
							'label' => __( 'Sensitive stomach', 'wpc-shop-quiz' ),
							'score' => [ 'pa_diet:sensitive' => 80 ]
						],
						[ 'label' => __( 'No special needs', 'wpc-shop-quiz' ) ],
					] ),
				],
				'settings'    => [
					'result_heading' => esc_html__( 'Perfect Food for Your Pet', 'wpc-shop-quiz' ),
					'result_desc'    => esc_html__( 'We found the best options for your furry companion.', 'wpc-shop-quiz' ),
					'max_results'    => 3,
				],
				'rules'       => [ 'mode' => 'weighted' ],
			];
		}

		private static function gift_finder() {
			return [
				'title'       => esc_html__( 'Gift Finder', 'wpc-shop-quiz' ),
				'description' => esc_html__( 'Help shoppers find the perfect gift for any occasion and recipient.', 'wpc-shop-quiz' ),
				'icon'        => '🎁',
				'steps'       => [
					self::step( __( 'Who are you shopping for?', 'wpc-shop-quiz' ), 'image', [
						[ 'label' => __( 'Partner / Spouse', 'wpc-shop-quiz' ) ],
						[ 'label' => __( 'Friend', 'wpc-shop-quiz' ) ],
						[ 'label' => __( 'Parent', 'wpc-shop-quiz' ) ],
						[ 'label' => __( 'Child', 'wpc-shop-quiz' ) ],
					] ),
					self::step( __( 'What is the occasion?', 'wpc-shop-quiz' ), 'image', [
						[ 'label' => __( 'Birthday', 'wpc-shop-quiz' ) ],
						[ 'label' => __( 'Anniversary', 'wpc-shop-quiz' ) ],
						[ 'label' => __( 'Holiday', 'wpc-shop-quiz' ) ],
						[ 'label' => __( 'Just Because', 'wpc-shop-quiz' ) ],
					] ),
					self::step( __( 'What are their interests?', 'wpc-shop-quiz' ), 'multi_image', [
						[
							'label' => __( 'Tech & Gadgets', 'wpc-shop-quiz' ),
							'score' => [ 'product_cat:tech' => 80 ]
						],
						[
							'label' => __( 'Fashion & Style', 'wpc-shop-quiz' ),
							'score' => [ 'product_cat:fashion' => 80 ]
						],
						[ 'label' => __( 'Home & Decor', 'wpc-shop-quiz' ), 'score' => [ 'product_cat:home' => 80 ] ],
						[ 'label' => __( 'Food & Drinks', 'wpc-shop-quiz' ), 'score' => [ 'product_cat:food' => 80 ] ],
					] ),
					self::step( __( 'What is your budget?', 'wpc-shop-quiz' ), 'single', [
						[ 'label' => __( 'Under $25', 'wpc-shop-quiz' ), 'score' => [ '_price_lt:25' => 50 ] ],
						[ 'label' => __( '$25-$50', 'wpc-shop-quiz' ) ],
						[ 'label' => __( '$50-$100', 'wpc-shop-quiz' ) ],
						[ 'label' => __( '$100+', 'wpc-shop-quiz' ), 'score' => [ '_price_gt:100' => 50 ] ],
					] ),
				],
				'settings'    => [
					'result_heading' => esc_html__( 'Gift Ideas We Love', 'wpc-shop-quiz' ),
					'result_desc'    => esc_html__( 'Here are thoughtful gift suggestions based on your answers.', 'wpc-shop-quiz' ),
					'max_results'    => 5,
				],
				'rules'       => [ 'mode' => 'weighted' ],
			];
		}

		private static function mattress_finder() {
			return [
				'title'       => esc_html__( 'Find Your Perfect Mattress', 'wpc-shop-quiz' ),
				'description' => esc_html__( 'Help customers choose the right mattress for their sleep style and preferences.', 'wpc-shop-quiz' ),
				'icon'        => '🛏️',
				'steps'       => [
					self::step( __( 'What is your preferred sleeping position?', 'wpc-shop-quiz' ), 'image', [
						[
							'label' => __( 'Side Sleeper', 'wpc-shop-quiz' ),
							'score' => [ 'pa_firmness:medium-soft' => 100 ]
						],
						[
							'label' => __( 'Back Sleeper', 'wpc-shop-quiz' ),
							'score' => [ 'pa_firmness:medium' => 100 ]
						],
						[
							'label' => __( 'Stomach Sleeper', 'wpc-shop-quiz' ),
							'score' => [ 'pa_firmness:firm' => 100 ]
						],
						[
							'label' => __( 'All Positions', 'wpc-shop-quiz' ),
							'score' => [ 'pa_firmness:medium' => 80 ]
						],
					] ),
					self::step( __( 'Do you experience any pain or discomfort?', 'wpc-shop-quiz' ), 'multi', [
						[ 'label' => __( 'Back Pain', 'wpc-shop-quiz' ), 'score' => [ 'pa_support:back' => 80 ] ],
						[
							'label' => __( 'Shoulder / Hip Pain', 'wpc-shop-quiz' ),
							'score' => [ 'pa_support:pressure-relief' => 80 ]
						],
						[
							'label' => __( 'Overheating at Night', 'wpc-shop-quiz' ),
							'score' => [ 'pa_feature:cooling' => 80 ]
						],
						[ 'label' => __( 'No Issues', 'wpc-shop-quiz' ) ],
					] ),
					self::step( __( 'What size mattress do you need?', 'wpc-shop-quiz' ), 'single', [
						[ 'label' => __( 'Twin / Single', 'wpc-shop-quiz' ), 'score' => [ 'pa_size:twin' => 100 ] ],
						[ 'label' => __( 'Full / Double', 'wpc-shop-quiz' ), 'score' => [ 'pa_size:full' => 100 ] ],
						[ 'label' => __( 'Queen', 'wpc-shop-quiz' ), 'score' => [ 'pa_size:queen' => 100 ] ],
						[
							'label' => __( 'King / California King', 'wpc-shop-quiz' ),
							'score' => [ 'pa_size:king' => 100 ]
						],
					] ),
				],
				'settings'    => [
					'result_heading' => esc_html__( 'Your Mattress Match', 'wpc-shop-quiz' ),
					'result_desc'    => esc_html__( 'Sleep better with a mattress designed for you.', 'wpc-shop-quiz' ),
					'max_results'    => 3,
				],
				'rules'       => [ 'mode' => 'weighted' ],
			];
		}
	}
}
