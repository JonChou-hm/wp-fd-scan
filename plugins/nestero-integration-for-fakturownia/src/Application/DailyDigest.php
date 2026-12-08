<?php

/**
 * Daily e-mail about documents that need attention.
 *
 * @package Nestero\Fakturownia\Application
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Application;

use Nestero\Fakturownia\Container;
use Nestero\Fakturownia\Integrations\WooCommerce\OrderStatusHelper;

/**
 * Tells the shop owner, once a day, what did not go through.
 *
 * Dokument, który po pięciu ponowieniach skończył jako błąd, był widoczny
 * wyłącznie na pulpicie wtyczki. Kto tam nie zaglądał, dowiadywał się od
 * księgowej przy zamknięciu miesiąca. Mail idzie tylko wtedy, gdy jest o czym
 * pisać, i tylko po włączeniu w ustawieniach.
 */
final class DailyDigest
{
    /**
     * Send the digest when enabled and there is something to report.
     */
    public function send(): void
    {
        $container = Container::getInstance();
        $settings  = $container->settings();

        if ( ! (bool) $settings->get( 'notifications', 'daily_digest', false ) ) {
            return;
        }

        $counts = $this->counts();

        if ( array_sum( $counts ) === 0 ) {
            return;
        }

        $recipient = sanitize_email( (string) $settings->get( 'notifications', 'digest_email', '' ) );
        $recipient = is_email( $recipient ) ? $recipient : (string) get_option( 'admin_email' );

        $lines = array();

        foreach ( self::labels() as $key => $label ) {
            if ( $counts[ $key ] > 0 ) {
                $lines[] = sprintf( '%s: %d', $label, $counts[ $key ] );
            }
        }

        $subject = sprintf(
            /* translators: %s = shop name */
            __( '[%s] Fakturownia: documents that need attention', 'nestero-integration-for-fakturownia' ),
            wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES )
        );

        $body = __( 'Hello,', 'nestero-integration-for-fakturownia' ) . "\n\n"
            . __( 'These invoicing problems are waiting in your store:', 'nestero-integration-for-fakturownia' ) . "\n\n"
            . '- ' . implode( "\n- ", $lines ) . "\n\n"
            . __( 'Open the list:', 'nestero-integration-for-fakturownia' ) . ' ' . admin_url( 'admin.php?page=nestero-fakturownia-sync' ) . "\n";

        $sent = wp_mail( $recipient, $subject, $body );

        $container->logger()->log(
            'daily_digest',
            array_merge( $counts, array( 'sent' => (bool) $sent ) ),
            null,
            null,
            null,
            null,
            null,
            null,
            1,
            $sent ? null : 'digest_failed',
            $sent ? null : __( 'The daily summary e-mail could not be sent.', 'nestero-integration-for-fakturownia' )
        );
    }

    /**
     * Numbers the digest and the sync screen show.
     *
     * @return array<string, int>
     */
    public function counts(): array
    {
        $container  = Container::getInstance();
        $repository = $container->invoiceRepository();
        $settings   = $container->settings();

        $statuses = array_values( array_filter( $settings->triggerStatuses(), array( OrderStatusHelper::class, 'isInvoiceable' ) ) );
        $missing  = $settings->isAutomationEnabled() && $settings->automationMode() !== 'manual'
            ? $repository->findOrdersWithoutDocument( $statuses, CreateInvoiceForOrder::salesKinds(), 30, 1 )['total']
            : 0;

        return array(
            'missing'      => $missing,
            'failed'       => $repository->countForAttention( 'failed' ),
            'needs_review' => $repository->countForAttention( 'needs_review' ),
            'flagged'      => $repository->countForAttention( 'flagged' ),
            'stuck'        => $repository->countForAttention( 'stuck' ),
            'ksef'         => $repository->countForAttention( 'ksef' ),
        );
    }

    /**
     * Human names of the counted groups.
     *
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return array(
            'missing'      => __( 'Paid orders without any document (last 30 days)', 'nestero-integration-for-fakturownia' ),
            'failed'       => __( 'Documents that failed', 'nestero-integration-for-fakturownia' ),
            'needs_review' => __( 'Documents waiting for your decision', 'nestero-integration-for-fakturownia' ),
            'flagged'      => __( 'Issued documents that no longer match their order', 'nestero-integration-for-fakturownia' ),
            'stuck'        => __( 'Documents stuck in the queue', 'nestero-integration-for-fakturownia' ),
            'ksef'         => __( 'Documents without a KSeF confirmation for over a day', 'nestero-integration-for-fakturownia' ),
        );
    }
}
