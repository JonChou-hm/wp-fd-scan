<?php
declare(strict_types=1);

namespace StrainovicIT\AbaNinjaShop;


/** Macht aus einer WooCommerce-Bestellung (WC_Order) eine Bestellung. */
final class WooBestellung
{
    /** Schweizer MWST-Sätze, aktuelle und frühere, auf die ein gerundeter Shop-Satz einrastet. */
    private const SAETZE = [8.1, 3.8, 2.6, 7.7, 3.7, 2.5, 0.0];

    /** @param \WC_Order|object $order */
    public static function aus(object $order): Bestellung
    {
        $positionen = self::positionen($order);
        $datum = $order->get_date_created();

        return new Bestellung(
            (string) $order->get_order_number(),
            $datum ? $datum->format('Y-m-d') : gmdate('Y-m-d'),
            (string) $order->get_billing_email(),
            (string) $order->get_billing_company(),
            (string) $order->get_billing_first_name(),
            (string) $order->get_billing_last_name(),
            (string) $order->get_billing_address_1(),
            (string) $order->get_billing_address_2(),
            (string) $order->get_billing_postcode(),
            (string) $order->get_billing_city(),
            (string) $order->get_billing_country(),
            (string) $order->get_billing_phone(),
            $positionen,
            (string) $order->get_billing_state(),
        );
    }

    /**
     * Artikel, Versand und Gebühren einer Bestellung. Eine Erstattung (WC_Order_Refund) führt
     * dieselben Posten mit negativen Werten; mit $vorzeichen = -1 werden sie positiv.
     *
     * @param \WC_Abstract_Order|object $order
     * @return list<Position>
     */
    public static function positionen(object $order, int $vorzeichen = 1): array
    {
        $positionen = [];
        foreach ($order->get_items('line_item') as $item) {
            $produkt = $item->get_product();
            $sku = $produkt ? (string) $produkt->get_sku() : '';
            $positionen[] = self::position((string) $item->get_name(), $sku, $vorzeichen * (float) $item->get_quantity(), $vorzeichen * (float) $item->get_total(), $vorzeichen * (float) $item->get_total_tax());
        }
        $versand = $vorzeichen * (float) $order->get_shipping_total();
        if ($versand > 0) {
            $methode = trim((string) $order->get_shipping_method());
            /* translators: %s: shipping method */
            $bezeichnung = $methode !== '' ? sprintf(__('Shipping: %s', 'strainovic-it-shop-invoices-for-abaninja'), $methode) : __('Shipping', 'strainovic-it-shop-invoices-for-abaninja');
            $positionen[] = self::position($bezeichnung, '', 1, $versand, $vorzeichen * (float) $order->get_shipping_tax());
        }
        foreach ($order->get_items('fee') as $gebuehr) {
            $positionen[] = self::position((string) $gebuehr->get_name(), '', 1, $vorzeichen * (float) $gebuehr->get_total(), $vorzeichen * (float) $gebuehr->get_total_tax());
        }

        return $positionen;
    }

    private static function position(string $name, string $sku, float $menge, float $netto, float $mwst): Position
    {
        return new Position($name, $sku, $menge, round($netto + $mwst, 2), self::satz($netto, $mwst));
    }

    private static function satz(float $netto, float $mwst): float
    {
        if ($netto == 0.0 || $mwst == 0.0) {
            return 0.0;
        }
        $roh = $mwst / $netto * 100;
        foreach (self::SAETZE as $satz) {
            if (abs($roh - $satz) <= 0.25) {
                return $satz;
            }
        }

        return round($roh, 1);
    }
}
