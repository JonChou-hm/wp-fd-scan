<?php
/**
 * A cart line as the rules engine sees it.
 *
 * @package WholesaleOrderRules
 */

namespace WholesaleOrderRules\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable snapshot of one cart item, independent of WooCommerce classes.
 */
final class CartLine {

	/**
	 * Cart item key.
	 *
	 * @var string
	 */
	private $key;

	/**
	 * Product ID (the parent product for variations).
	 *
	 * @var int
	 */
	private $product_id;

	/**
	 * Variation ID, or 0.
	 *
	 * @var int
	 */
	private $variation_id;

	/**
	 * Quantity.
	 *
	 * @var int
	 */
	private $quantity;

	/**
	 * Regular (non-sale) unit price, the base for wholesale tiers.
	 *
	 * @var float
	 */
	private $regular_price;

	/**
	 * Line subtotal as currently charged, before coupons.
	 *
	 * @var float
	 */
	private $subtotal;

	/**
	 * Product category IDs.
	 *
	 * @var int[]
	 */
	private $category_ids;

	/**
	 * Display name used in messages.
	 *
	 * @var string
	 */
	private $name;

	/**
	 * Constructor.
	 *
	 * @param string $key           Cart item key.
	 * @param int    $product_id    Product ID (parent for variations).
	 * @param int    $variation_id  Variation ID, or 0.
	 * @param int    $quantity      Quantity.
	 * @param float  $regular_price Regular unit price.
	 * @param float  $subtotal      Line subtotal.
	 * @param int[]  $category_ids  Category IDs.
	 * @param string $name          Product name.
	 */
	public function __construct(
		string $key,
		int $product_id,
		int $variation_id,
		int $quantity,
		float $regular_price,
		float $subtotal,
		array $category_ids = array(),
		string $name = ''
	) {
		$this->key           = $key;
		$this->product_id    = $product_id;
		$this->variation_id  = $variation_id;
		$this->quantity      = max( 0, $quantity );
		$this->regular_price = max( 0.0, $regular_price );
		$this->subtotal      = max( 0.0, $subtotal );
		$this->category_ids  = array_map( 'intval', $category_ids );
		$this->name          = $name;
	}

	/**
	 * Cart item key.
	 *
	 * @return string
	 */
	public function key(): string {
		return $this->key;
	}

	/**
	 * Product ID.
	 *
	 * @return int
	 */
	public function product_id(): int {
		return $this->product_id;
	}

	/**
	 * Variation ID.
	 *
	 * @return int
	 */
	public function variation_id(): int {
		return $this->variation_id;
	}

	/**
	 * Quantity.
	 *
	 * @return int
	 */
	public function quantity(): int {
		return $this->quantity;
	}

	/**
	 * Regular unit price.
	 *
	 * @return float
	 */
	public function regular_price(): float {
		return $this->regular_price;
	}

	/**
	 * Line subtotal.
	 *
	 * @return float
	 */
	public function subtotal(): float {
		return $this->subtotal;
	}

	/**
	 * Category IDs.
	 *
	 * @return int[]
	 */
	public function category_ids(): array {
		return $this->category_ids;
	}

	/**
	 * Product name.
	 *
	 * @return string
	 */
	public function name(): string {
		return $this->name;
	}
}
