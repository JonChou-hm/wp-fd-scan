<?php
/**
 * A courier whose parcels of one request are cancelled and tracked one by one
 * (each parcel has its own number), rather than as one shipment.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping;

interface CancelsParcels {
}
