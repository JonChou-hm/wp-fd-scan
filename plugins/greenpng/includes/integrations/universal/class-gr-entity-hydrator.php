<?php
/**
 * Universal domain entity hydrator: resolves high-level business models
 * (WooCommerce orders, EDD payments, GiveWP donations, Form submissions)
 * from arbitrary hook arguments (including bare numeric IDs).
 *
 * Provides safe, defensive extraction of commercial attributes:
 * value, currency, customer identity, line items, and original client telemetry.
 *
 * @package GreenPNG
 */

declare( strict_types = 1 );

namespace GreenPNG\Integrations\Universal;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use GreenPNG\Integrations\Gr_Semantic_Extractor;

/**
 * Hydrates deep business entities from hook arguments.
 */
final class Gr_Entity_Hydrator {

    /**
     * Resolves deep domain entity attributes from hook context.
     *
     * @param string            $hook      Active WordPress hook name.
     * @param array<int, mixed> $hook_args Positional arguments passed to the hook.
     * @return array{
     *     is_hydrated: bool,
     *     source_entity: ?string,
     *     amount: ?float,
     *     currency: ?string,
     *     email: ?string,
     *     name: ?string,
     *     phone: ?string,
     *     customer_id: ?string,
     *     customer_ip: ?string,
     *     customer_ua: ?string,
     *     transaction_id: ?string,
     *     items: array<int, array<string, mixed>>,
     *     custom_data: array<string, mixed>
     * }
     */
    public static function hydrate( string $hook, array $hook_args ): array {
        $result = array(
            'is_hydrated'    => false,
            'source_entity'  => null,
            'amount'         => null,
            'currency'       => null,
            'email'          => null,
            'name'           => null,
            'phone'          => null,
            'customer_id'    => null,
            'customer_ip'    => null,
            'customer_ua'    => null,
            'transaction_id' => null,
            'items'          => array(),
            'custom_data'    => array(),
        );

        if ( empty( $hook_args ) ) {
            return $result;
        }

        // 1. Try WooCommerce Order resolution.
        $wc = self::hydrate_woocommerce( $hook, $hook_args );
        if ( null !== $wc ) {
            return array_merge( $result, $wc, array( 'is_hydrated' => true ) );
        }

        // 2. Try Easy Digital Downloads (EDD) Payment resolution.
        $edd = self::hydrate_edd( $hook, $hook_args );
        if ( null !== $edd ) {
            return array_merge( $result, $edd, array( 'is_hydrated' => true ) );
        }

        // 3. Try GiveWP Donation resolution.
        $give = self::hydrate_givewp( $hook, $hook_args );
        if ( null !== $give ) {
            return array_merge( $result, $give, array( 'is_hydrated' => true ) );
        }

        // 4. Try Form Plugin entry resolution (WPForms, Fluent Forms, Forminator, CF7).
        $form = self::hydrate_form_submission( $hook, $hook_args );
        if ( null !== $form ) {
            return array_merge( $result, $form, array( 'is_hydrated' => true ) );
        }

        // 5. Try Generic Order/Payment Object resolution.
        foreach ( $hook_args as $arg ) {
            if ( is_object( $arg ) ) {
                $generic = self::hydrate_generic_object( $arg );
                if ( null !== $generic ) {
                    return array_merge( $result, $generic, array( 'is_hydrated' => true ) );
                }
            }
        }

        return $result;
    }

    /**
     * Resolves WooCommerce order attributes.
     *
     * @param string            $hook      Hook name.
     * @param array<int, mixed> $hook_args Positional arguments.
     * @return array<string, mixed>|null
     */
    private static function hydrate_woocommerce( string $hook, array $hook_args ): ?array {
        $order = null;

        // Check if any argument is already a WC_Order or has WC_Order interface.
        foreach ( $hook_args as $arg ) {
            if ( is_object( $arg ) ) {
                if ( $arg instanceof \WC_Order || ( method_exists( $arg, 'get_total' ) && method_exists( $arg, 'get_billing_email' ) ) ) {
                    $order = $arg;
                    break;
                }
            } elseif ( is_numeric( $arg ) && (int) $arg > 0 ) {
                // If numeric ID and hook is WooCommerce related, or function exists.
                if ( function_exists( 'wc_get_order' ) && ( false !== strpos( $hook, 'woocommerce' ) || false !== strpos( $hook, 'order' ) || false !== strpos( $hook, 'checkout' ) ) ) {
                    try {
                        $candidate = \wc_get_order( (int) $arg );
                        if ( $candidate instanceof \WC_Order ) {
                            $order = $candidate;
                            break;
                        }
                    } catch ( \Throwable $e ) {
                        // A lookup that throws inside WooCommerce only
                        // disqualifies this argument; the next may still
                        // be the order.
                        continue;
                    }
                }
            }
        }

        if ( null === $order ) {
            return null;
        }

        $items = array();
        if ( method_exists( $order, 'get_items' ) ) {
            try {
                $order_items = $order->get_items();
                if ( is_iterable( $order_items ) ) {
                    foreach ( $order_items as $item ) {
                        if ( is_object( $item ) && method_exists( $item, 'get_name' ) ) {
                            $product_id = method_exists( $item, 'get_product_id' ) ? (string) $item->get_product_id() : '';
                            $items[]    = array(
                                'item_id'   => $product_id,
                                'item_name' => (string) $item->get_name(),
                                'quantity'  => method_exists( $item, 'get_quantity' ) ? (int) $item->get_quantity() : 1,
                                'price'     => method_exists( $item, 'get_total' ) ? (float) $item->get_total() : 0.0,
                            );
                        }
                    }
                }
            } catch ( \Throwable $e ) {
                // A half-read line list would misstate the basket, so
                // the event goes out without items rather than with some.
                $items = array();
            }
        }

        $fname = method_exists( $order, 'get_billing_first_name' ) ? (string) $order->get_billing_first_name() : '';
        $lname = method_exists( $order, 'get_billing_last_name' ) ? (string) $order->get_billing_last_name() : '';
        $name  = trim( $fname . ' ' . $lname );

        $tx_id = method_exists( $order, 'get_transaction_id' ) ? (string) $order->get_transaction_id() : '';
        if ( '' === $tx_id && method_exists( $order, 'get_id' ) ) {
            $tx_id = (string) $order->get_id();
        }

        return array(
            'source_entity'  => 'wc_order',
            'amount'         => (float) $order->get_total(),
            'currency'       => method_exists( $order, 'get_currency' ) ? strtoupper( (string) $order->get_currency() ) : 'USD',
            'email'          => strtolower( trim( (string) $order->get_billing_email() ) ),
            'name'           => '' !== $name ? $name : null,
            'phone'          => method_exists( $order, 'get_billing_phone' ) ? (string) $order->get_billing_phone() : null,
            'customer_id'    => method_exists( $order, 'get_customer_id' ) && (int) $order->get_customer_id() > 0 ? (string) $order->get_customer_id() : null,
            'customer_ip'    => method_exists( $order, 'get_customer_ip_address' ) ? (string) $order->get_customer_ip_address() : null,
            'customer_ua'    => method_exists( $order, 'get_customer_user_agent' ) ? (string) $order->get_customer_user_agent() : null,
            'transaction_id' => '' !== $tx_id ? $tx_id : null,
            'items'          => $items,
        );
    }

    /**
     * Resolves Easy Digital Downloads (EDD) payment attributes.
     *
     * @param string            $hook      Hook name.
     * @param array<int, mixed> $hook_args Positional arguments.
     * @return array<string, mixed>|null
     */
    private static function hydrate_edd( string $hook, array $hook_args ): ?array {
        $payment = null;

        foreach ( $hook_args as $arg ) {
            if ( is_object( $arg ) && isset( $arg->total ) && isset( $arg->email ) ) {
                $payment = $arg;
                break;
            } elseif ( is_numeric( $arg ) && (int) $arg > 0 && false !== strpos( $hook, 'edd' ) ) {
                if ( function_exists( 'edd_get_payment' ) ) {
                    try {
                        $candidate = \edd_get_payment( (int) $arg );
                        if ( is_object( $candidate ) && isset( $candidate->total ) ) {
                            $payment = $candidate;
                            break;
                        }
                    } catch ( \Throwable $e ) {
                        // A lookup that throws inside EDD only disqualifies
                        // this argument.
                        continue;
                    }
                }
            }
        }

        if ( null === $payment ) {
            return null;
        }

        $email = isset( $payment->email ) ? strtolower( trim( (string) $payment->email ) ) : null;
        $name  = trim( (string) ( $payment->first_name ?? '' ) . ' ' . (string) ( $payment->last_name ?? '' ) );

        return array(
            'source_entity'  => 'edd_payment',
            'amount'         => isset( $payment->total ) ? (float) $payment->total : null,
            'currency'       => isset( $payment->currency ) ? strtoupper( (string) $payment->currency ) : 'USD',
            'email'          => '' !== (string) $email ? $email : null,
            'name'           => '' !== $name ? $name : null,
            'phone'          => null,
            'customer_id'    => isset( $payment->user_id ) && (int) $payment->user_id > 0 ? (string) $payment->user_id : null,
            'customer_ip'    => isset( $payment->ip ) ? (string) $payment->ip : null,
            'customer_ua'    => null,
            'transaction_id' => isset( $payment->transaction_id ) ? (string) $payment->transaction_id : null,
            'items'          => array(),
        );
    }

    /**
     * Resolves GiveWP donation attributes.
     *
     * @param string            $hook      Hook name.
     * @param array<int, mixed> $hook_args Positional arguments.
     * @return array<string, mixed>|null
     */
    private static function hydrate_givewp( string $hook, array $hook_args ): ?array {
        if ( false === strpos( $hook, 'give' ) ) {
            return null;
        }

        foreach ( $hook_args as $arg ) {
            if ( is_numeric( $arg ) && (int) $arg > 0 && function_exists( 'give_get_payment_meta' ) ) {
                try {
                    $meta = \give_get_payment_meta( (int) $arg );
                    if ( is_array( $meta ) && ! empty( $meta['email'] ) ) {
                        return array(
                            'source_entity'  => 'give_donation',
                            'amount'         => isset( $meta['price'] ) ? (float) $meta['price'] : null,
                            'currency'       => isset( $meta['currency'] ) ? strtoupper( (string) $meta['currency'] ) : 'USD',
                            'email'          => strtolower( trim( (string) $meta['email'] ) ),
                            'name'           => trim( (string) ( $meta['first_name'] ?? '' ) . ' ' . (string) ( $meta['last_name'] ?? '' ) ),
                            'phone'          => null,
                            'customer_id'    => isset( $meta['user_id'] ) && (int) $meta['user_id'] > 0 ? (string) $meta['user_id'] : null,
                            'customer_ip'    => null,
                            'customer_ua'    => null,
                            'transaction_id' => (string) (int) $arg,
                            'items'          => array(),
                        );
                    }
                } catch ( \Throwable $e ) {
                    // A lookup that throws inside GiveWP only disqualifies
                    // this argument.
                    continue;
                }
            }
        }

        return null;
    }

    /**
     * Resolves form submissions (WPForms, Fluent Forms, CF7).
     *
     * @param string            $hook      Hook name.
     * @param array<int, mixed> $hook_args Positional arguments.
     * @return array<string, mixed>|null
     */
    private static function hydrate_form_submission( string $hook, array $hook_args ): ?array {
        // Look for multi-field arrays typical of form submissions.
        foreach ( $hook_args as $arg ) {
            if ( is_array( $arg ) && count( $arg ) >= 2 ) {
                $semantic = Gr_Semantic_Extractor::extract( $arg );
                if ( null !== $semantic['email'] || null !== $semantic['full_name'] || null !== $semantic['amount'] ) {
                    return array(
                        'source_entity'  => 'form_payload',
                        'amount'         => $semantic['amount'],
                        'currency'       => $semantic['currency'],
                        'email'          => $semantic['email'],
                        'name'           => $semantic['full_name'],
                        'phone'          => $semantic['phone'],
                        'customer_id'    => null,
                        'customer_ip'    => null,
                        'customer_ua'    => null,
                        'transaction_id' => null,
                        'items'          => array(),
                    );
                }
            }
        }

        return null;
    }

    /**
     * Resolves generic objects with accessor methods.
     *
     * @param object $obj Candidate object.
     * @return array<string, mixed>|null
     */
    private static function hydrate_generic_object( object $obj ): ?array {
        $email = null;
        if ( method_exists( $obj, 'get_email' ) ) {
            $email = (string) $obj->get_email();
        } elseif ( method_exists( $obj, 'get_user_email' ) ) {
            $email = (string) $obj->get_user_email();
        } elseif ( isset( $obj->user_email ) ) {
            $email = (string) $obj->user_email;
        } elseif ( isset( $obj->email ) ) {
            $email = (string) $obj->email;
        }

        $amount = null;
        if ( method_exists( $obj, 'get_total' ) ) {
            $amount = (float) $obj->get_total();
        } elseif ( method_exists( $obj, 'get_amount' ) ) {
            $amount = (float) $obj->get_amount();
        } elseif ( isset( $obj->total ) ) {
            $amount = (float) $obj->total;
        } elseif ( isset( $obj->amount ) ) {
            $amount = (float) $obj->amount;
        }

        if ( null === $email && null === $amount ) {
            return null;
        }

        return array(
            'source_entity'  => 'generic_object',
            'amount'         => $amount,
            'currency'       => method_exists( $obj, 'get_currency' ) ? strtoupper( (string) $obj->get_currency() ) : ( isset( $obj->currency ) ? strtoupper( (string) $obj->currency ) : 'USD' ),
            'email'          => null !== $email ? strtolower( trim( $email ) ) : null,
            'name'           => method_exists( $obj, 'get_name' ) ? (string) $obj->get_name() : null,
            'phone'          => null,
            'customer_id'    => method_exists( $obj, 'get_user_id' ) ? (string) $obj->get_user_id() : null,
            'customer_ip'    => null,
            'customer_ua'    => null,
            'transaction_id' => method_exists( $obj, 'get_id' ) ? (string) $obj->get_id() : null,
            'items'          => array(),
        );
    }
}
