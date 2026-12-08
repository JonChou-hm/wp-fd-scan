<?php
/**
 * Courier-neutral description of a shipment to quote or create.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping;

final class ShipmentRequest {

	public const TO_OFFICE  = 'office';
	public const TO_ADDRESS = 'address';

	public const PAYER_RECEIVER = 'receiver';
	public const PAYER_SENDER   = 'sender';

	public const TYPE_PACK     = 'pack';
	public const TYPE_DOCUMENT = 'document';

	/**
	 * @param array{name:string,phone:string,agent:string}                                 $sender
	 * @param array{office_code:string,address:?Address}                                   $origin
	 * @param array{name:string,phone:string,email:string,company?:string}                 $receiver
	 * @param string                                                                        $destination_type office|address
	 */
	public function __construct(
		public array $sender,
		public array $origin,
		public array $receiver,
		public string $destination_type,
		public string $office_code,
		public ?Address $address,
		public float $weight_kg,
		public int $pack_count,
		public string $description,
		public string $order_ref,
		public string $currency,
		public ?int $cod_minor = null,
		public ?int $declared_value_minor = null,
		public string $payer = self::PAYER_RECEIVER,
		public string $sender_payment_method = '',
		public string $cod_payout_template = '',
		public bool $allow_inspection = false,
		public bool $sms_notification = false,
		public bool $destination_is_locker = false,
		public int $attempt = 1,
		/** @var float[] weight of each parcel when known; otherwise parcels share the total weight */
		public array $parcel_weights = array(),
		/** "pack" or "document" */
		public string $shipment_type = self::TYPE_PACK,
		/** @var array{l:float,w:float,h:float}|null outer size in cm, when the merchant entered it */
		public ?array $dimensions_cm = null,
		/** the receiver may test the goods before paying (not only look at them) */
		public bool $allow_test = false,
		/** the receiver may accept only part of the shipment */
		public bool $partial_delivery = false,
		public string $invoice_number = '',
		/** parcels are handed in at a parcel locker */
		public bool $origin_is_locker = false,
		/** value of the goods (minor units), for couriers that always state it; null when unknown */
		public ?int $goods_value_minor = null,
		/** @var array<int,array{name:string,rate_bp:int,net_minor:int,gross_minor:int}> order lines for a cash-on-delivery receipt, adding up to the cash on delivery */
		public array $cod_items = array(),
		/** the order did not charge for the delivery and did not make it free: the buyer still owes it */
		public bool $delivery_unpaid = false,
		/** @var array<int,array{name:string,sku:string,quantity:int,line_minor:int,weight_kg:float}> what the parcel holds, for a packing list */
		public array $packing_items = array(),
		/** with a receiver payer, the fixed part of the courier fee the receiver pays (minor units); the sender is billed the rest. 0 = the receiver pays the whole fee. */
		public int $receiver_fixed_minor = 0,
		/** the parcel-locker compartment this one parcel needs (1 small .. 3 large); 0 = whatever the courier's settings say */
		public int $locker_compartment = 0,
		/** a two-way shipment: a second parcel comes back from the receiver (e.g. an exchange) */
		public bool $two_way = false,
		/** the signed documents are returned to the sender (a two-way shipment whose returning parcel is the documents) */
		public bool $return_documents = false,
		/** number of the sale document issued for the order (invoice or sales document), '' when none yet */
		public string $document_number = ''
	) {
		if ( ! in_array( $destination_type, array( self::TO_OFFICE, self::TO_ADDRESS ), true ) ) {
			throw new \InvalidArgumentException( 'Unknown destination type.' );
		}
		if ( self::TO_OFFICE === $destination_type && '' === trim( $office_code ) ) {
			throw new \InvalidArgumentException( 'An office delivery needs an office code.' );
		}
		if ( self::TO_ADDRESS === $destination_type && null === $address ) {
			throw new \InvalidArgumentException( 'An address delivery needs an address.' );
		}
		if ( $parcel_weights && count( $parcel_weights ) !== $pack_count ) {
			throw new \InvalidArgumentException( 'One weight per parcel is needed.' );
		}
		if ( $weight_kg <= 0 || $pack_count < 1 ) {
			throw new \InvalidArgumentException( 'Weight and pack count must be positive.' );
		}
		if ( null !== $cod_minor && $cod_minor <= 0 ) {
			throw new \InvalidArgumentException( 'Cash-on-delivery amount must be positive.' );
		}
		if ( ! in_array( $shipment_type, array( self::TYPE_PACK, self::TYPE_DOCUMENT ), true ) ) {
			throw new \InvalidArgumentException( 'Unknown shipment type.' );
		}
	}

	/** @return float[] weight of every parcel (kg) */
	public function parcels(): array {
		if ( $this->parcel_weights ) {
			return array_map( static fn( $w ) => max( 0.1, round( (float) $w, 3 ) ), array_values( $this->parcel_weights ) );
		}
		return array_fill( 0, $this->pack_count, max( 0.1, round( $this->weight_kg / $this->pack_count, 3 ) ) );
	}
}
