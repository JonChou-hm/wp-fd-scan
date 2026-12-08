<?php
namespace PISOL\AAOT\ADMIN;

if ( ! defined( 'ABSPATH' ) ) exit;

class Sample_Tags {

    static $instance = null;

    public static function get_instance() {
        if ( is_null( self::$instance ) ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public static function default_tag() {
        $created = get_option( 'pisol_aaot_sample_tag_created', 0 );
        if ( empty( $created ) ) {
            self::create_default_tag();
            update_option( 'pisol_aaot_sample_tag_created', 1 );
        }
    }

    public static function create_default_tag() {
        $tag = array();

        // Never seed if the user already has any fee rules — covers reactivation,
        // migration from another site, or manual creation before this runs.
        if ( self::get_tag_count() > 0 ) {
            return $tag;
        }

        $tag[] = self::bulk_order_tag();
        $tag[] = self::high_value_order_tag();
        $tag[] = self::small_order_tag();
        $tag[] = self::weekend_order_tag();
        $tag[] = self::wholesale_customer_tag();
        $tag[] = self::international_order_tag();
        $tag[] = self::bulk_high_value_order_tag();
        $tag[] = self::international_bulk_order_tag();

        foreach ( $tag as $ship ) {
            self::create_tag( $ship );
        }

        return $tag;
    }

    static function create_tag( $ship ) {
        $post_data = [
            'post_title'  => $ship['pi_title'],
            'post_status' => 'draft',
            'post_type'   => 'pisol_aaot_tags',
        ];

        $post_id = wp_insert_post( $post_data );

        if ( is_wp_error( $post_id ) ) {
            return false;
        }

        if ( ! empty( $ship['pi_conditions'] ) ) {
            update_post_meta( $post_id, '_pisol_aaot_conditions', $ship['pi_conditions'] );
        }

        if ( ! empty( $ship['pi_color'] ) ) {
            update_post_meta( $post_id, '_pisol_aaot_tag_color', sanitize_hex_color( $ship['pi_color'] ) );
        }

        return $post_id;
    }

    static function bulk_order_tag() {
        return [
            'pi_title'      => 'Bulk Order (10+ items)',
            'pi_color'      => '#FF0000',
            'pi_conditions' => [
                'group_0' => [
                    'match_type' => 'all',
                    'conditions' => [
                        'condition_0' => [
                            'type'     => 'total_quantity',
                            'operator' => 'gte',
                            'value'    => '10',
                        ],
                    ],
                ],
            ],
        ];
    }

    static function small_order_tag() {
        return [
            'pi_title'      => 'Small Order (Less than $200)',
            'pi_color'      => '#FFA500',
            'pi_conditions' => [
                'group_0' => [
                    'match_type' => 'all',
                    'conditions' => [
                        'condition_0' => [
                            'type'     => 'order_subtotal',
                            'operator' => 'lt',
                            'value'    => '200',
                        ],
                    ],
                ],
            ],
        ];
    }

    static function weekend_order_tag() {
        return [
            'pi_title'      => 'Weekend Order',
            'pi_color'      => '#9932CC',
            'pi_conditions' => [
                'group_0' => [
                    'match_type' => 'all',
                    'conditions' => [
                        'condition_0' => [
                            'type'     => 'order_day_of_week',
                            'operator' => 'in',
                            'value'    => array('0', '6'),
                        ],
                    ],
                ],
            ],
        ];
    }

    static function high_value_order_tag() {
        return [
            'pi_title'      => 'High Value Order ($500+)',
            'pi_color'      => '#00A651',
            'pi_conditions' => [
                'group_0' => [
                    'match_type' => 'all',
                    'conditions' => [
                        'condition_0' => [
                            'type'     => 'order_subtotal',
                            'operator' => 'gt',
                            'value'    => '500',
                        ],
                    ],
                ],
            ],
        ];
    }

    static function wholesale_customer_tag() {
        return [
            'pi_title'      => 'Wholesale Customer',
            'pi_color'      => '#0066CC',
            'pi_conditions' => [
                'group_0' => [
                    'match_type' => 'all',
                    'conditions' => [
                        'condition_0' => [
                            'type'     => 'user_role',
                            'operator' => 'in',
                            'value'    => array('customer'),
                        ],
                    ],
                ],
            ],
        ];
    }

    static function international_order_tag() {
        $location = get_option( 'woocommerce_default_country', 'US:CA' );
        $parts = explode( ':', $location );
        $base_country = $parts[0]; // 'US'
        
        return [
            'pi_title'      => 'International Order',
            'pi_color'      => '#FF6B35',
            'pi_conditions' => [
                'group_0' => [
                    'match_type' => 'all',
                    'conditions' => [
                        'condition_0' => [
                            'type'     => 'billing_country',
                            'operator' => 'not_in',
                            'value'    => array($base_country),
                        ],
                    ],
                ],
            ],
        ];
    }

    static function bulk_high_value_order_tag() {
        return [
            'pi_title'      => 'Bulk + High Value',
            'pi_color'      => '#8B4789',
            'pi_conditions' => [
                'group_0' => [
                    'match_type' => 'all',
                    'conditions' => [
                        'condition_0' => [
                            'type'     => 'total_quantity',
                            'operator' => 'gte',
                            'value'    => '10',
                        ],
                        'condition_1' => [
                            'type'     => 'order_subtotal',
                            'operator' => 'gt',
                            'value'    => '500',
                        ],
                    ],
                ],
            ],
        ];
    }

    static function international_bulk_order_tag() {
        $location = get_option( 'woocommerce_default_country', 'US:CA' );
        $parts = explode( ':', $location );
        $base_country = $parts[0]; // 'US'
        
        return [
            'pi_title'      => 'International Bulk Order',
            'pi_color'      => '#E74C3C',
            'pi_conditions' => [
                'group_0' => [
                    'match_type' => 'all',
                    'conditions' => [
                        'condition_0' => [
                            'type'     => 'billing_country',
                            'operator' => 'not_in',
                            'value'    => array($base_country),
                        ],
                        'condition_1' => [
                            'type'     => 'total_quantity',
                            'operator' => 'gte',
                            'value'    => '10',
                        ],
                    ],
                ],
            ],
        ];
    }

    public static function get_tag_count() {
        $existing = get_posts([
            'post_type'   => 'pisol_aaot_tags',
            'post_status'    => 'any',
            'numberposts' => 1
        ]);
        return $existing ? count( $existing ) : 0;
    }
}

/* Testing the rule creation on plugin activation */
//add_action('wp_loaded', array('admin\\Sample_Tags', 'create_default_tag'));
