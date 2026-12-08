<?php

namespace AC_SYNC\Includes\Classes\Price {
  if (!defined('ABSPATH')) exit; // Exit if accessed directly
  use AC_SYNC\Includes\Classes\Recharge\Action_Wear_Recharge as Recharge;

  class Action_Wear_Price_Recharger
  {

    private $recharge_type;
    private $base_price;
    private $final_price;

    private static $cachedRechargeType = null;
    private static $cachedRechargeDisabled = null;

    public function __construct($base_price)
    {
      if (self::$cachedRechargeType === null) {
        self::$cachedRechargeType = get_option("_ACTIONWEAR_RECHARGE_TYPE_SELECTED") === "ricarico-brand" ? "brand" : "category";
      }
      $this->recharge_type = self::$cachedRechargeType;
      $this->base_price = floatval($base_price);
    }

    /**
     * Reset static cache. Call when recharge settings change.
     */
    public static function resetCache()
    {
      self::$cachedRechargeType = null;
      self::$cachedRechargeDisabled = null;
    }

    /**
     * Get final price
     *
     * Get the final price based on recharges table price configuration 
     *
     * @param string $brand_id Brand ID of the product (alphanumeric, e.g. "1716A")
     * @param array $cat_ids Array of categories ids which this product contain
     * @return float The final price
     **/
    public function getPrice($brand_id, array $cat_ids)
    {
      if (self::$cachedRechargeDisabled === null) {
        self::$cachedRechargeDisabled = get_option("_ACTIONWEAR_ARE_RECHARGE_TABLES_DISABLED");
      }
      if (self::$cachedRechargeDisabled == 1) {
        $this->final_price = $this->base_price;
        return $this->final_price;
      }

      $method = $this->recharge_type . "Rule";
      $method_param = $this->recharge_type === "brand" ? $brand_id : $cat_ids;
      $rule = $this->{$method}($method_param);
      if ($rule === false) {
        $rule = $this->generalRule();
      }
      $this->final_price = $this->base_price + floatval(number_format($this->base_price * ($rule / 100), 2));
      return $this->final_price;
    }

    /**
     * Match a price bracket in a recharge's details
     *
     * @param array $recharge Recharge data with "details" key
     * @param float $base_price Price to match against brackets
     * @return float The matched percent increment
     */
    private function matchBracket($recharge, $base_price)
    {
      // Recharge::general() returns null when no global table exists, and a table can
      // exist with no brackets: without this guard the code fataled on end(null), and
      // every product import failed with "end(): Argument #1 must be of type array".
      $details = is_array($recharge) && !empty($recharge["details"]) ? (array) $recharge["details"] : [];
      if (empty($details)) {
        throw new \Exception("Nessuna tabella di ricarico configurata: impossibile calcolare il prezzo di vendita. Configura il ricarico nelle impostazioni del plugin.");
      }

      $percent_increment = false;
      foreach ($details as $detail) {
        $price_from = floatval($detail->price_from);
        $price_to = floatval($detail->price_to);
        if (($base_price >= $price_from) && ($base_price <= $price_to)) {
          $percent_increment = floatval($detail->percent);
        }
      }
      if ($percent_increment === false) {
        $last_recharge = end($details);
        $percent_increment = $last_recharge->percent;
      }
      return floatval($percent_increment);
    }

    public function generalRule()
    {
      $recharge = Recharge::general();
      return $this->matchBracket($recharge, $this->base_price);
    }

    /**
     * Se presente una regola di brand di ricarico la applica, sennò restituisce false
     *
     * @see getPrice() Viene utilizzata come tentativo di prelievo di regola brand
     * @return float|false
     **/
    public function brandRule($brand_id)
    {
      $recharge = Recharge::brand($brand_id);
      if ($recharge === false) return false;
      return $this->matchBracket($recharge, $this->base_price);
    }

    public function categoryRule($ids)
    {
      $recharges = Recharge::category($ids);
      if ($recharges === false) return false;
      $percent_increment = [0];
      foreach ($recharges as $recharge) {
        $percent_increment[] = $this->matchBracket($recharge, $this->base_price);
      }
      return floatval(max($percent_increment));
    }
  }
}
