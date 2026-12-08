<?php
if (!defined('ABSPATH')) exit; // Exit if accessed directly
use AC_SYNC\Includes\Classes\Api\Action_Wear_Api_Route;
use AC_SYNC\Includes\Classes\Api\Action_Wear_API_Response as ApiResponse;
use AC_SYNC\Includes\Classes\Recharge\Action_Wear_Recharge as Recharge;
use AC_SYNC\Includes\Classes\Recharge\Action_Wear_Recharge_Detail as RechargeDetail;
use AC_SYNC\Includes\Classes\Recharge\Action_Wear_Recharge_Type as RechargeType;

$route = new Action_Wear_Api_Route("/create_new_recharge");
$route->setMethods("POST");
$route->setCallback(function () {

  $response = new ApiResponse();
  $data = json_decode(file_get_contents("php://input"));

  // Brand/category entity ids are alphanumeric strings (e.g. "1716A"), not integers.
  $id = isset($data->id) ? sanitize_text_field((string) $data->id) : '';

  try {
    $type = new RechargeType(Recharge::getRechargeTypeConfigured() === "ricarico-categorie" ? "category" : "brand");
    $recharge = new Recharge($type, $id);
    $price = [
      "price_from" => 0.01,
      "price_to" => 5
    ];
    $quantity = [
      "quantity_from" => 1,
      "quantity_to" => 99999
    ];
    $percent = 30;
    $detail = new RechargeDetail($price, $quantity, $percent);
    $detail->addToRecharge($recharge);
    $response->success();
  } catch (\Exception $e) {
    $response->fail($e->getMessage());
    return new WP_REST_Response($response->getResponse(), 422);
  }

  return $response->getResponse();
});
$route->registerRoute();
