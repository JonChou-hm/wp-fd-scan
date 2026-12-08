<?php

namespace HeurekaDeps\Hcapi\Services;

/**
 * @author Oldřich Taufer <oldrich.taufer@heureka.cz>
 *
 * Request and response key constants for the /order/send endpoint.
 *
 * @see https://sluzby.heureka.cz/napoveda/marketplace-api/
 */
class OrderSend extends AbstractService
{
    /* -----------------------------------------------------------------
     * Response keys
     * -----------------------------------------------------------------*/
    const KEY_ORDER = 'order_id';
    const KEY_INTERNAL = 'internal_id';
    const KEY_VS = 'variableSymbol';
    /* -----------------------------------------------------------------
     * Request keys — payload sent by Heureka
     * -----------------------------------------------------------------*/
    const KEY_PRODUCTS = 'products';
    const KEY_PRODUCTS_TOTAL_PRICE = 'productsTotalPrice';
    const KEY_HEUREKA_ID = 'heureka_id';
    const KEY_DELIVERY_ID = 'deliveryId';
    const KEY_PAYMENT_ID = 'paymentId';
    const KEY_DELIVERY_PRICE = 'deliveryPrice';
    const KEY_PAYMENT_PRICE = 'paymentPrice';
    const KEY_E_LICENCE = 'eLicence';
    const KEY_NOTE = 'note';
    const KEY_PAYMENT_ONLINE_TYPE = 'paymentOnlineType';
    const KEY_CUSTOMER = 'customer';
    const KEY_DELIVERY_ADDRESS = 'deliveryAddress';
    /* --- products[] sub-fields --- */
    const PRODUCT_ID = 'id';
    const PRODUCT_COUNT = 'count';
    const PRODUCT_PRICE = 'price';
    const PRODUCT_TOTAL_PRICE = 'totalPrice';
    const PRODUCT_PARAMS = 'params';
    const PRODUCT_GIFTS = 'gifts';
    /* --- products[].params[] sub-fields --- */
    const PRODUCT_PARAM_ID = 'id';
    const PRODUCT_PARAM_VALUE = 'value';
    /* --- products[].gifts[] sub-fields --- */
    const PRODUCT_GIFT_NAME = 'name';
    const PRODUCT_GIFT_SHOP_ID = 'shopGiftId';
    /* --- paymentOnlineType sub-fields --- */
    const PAYMENT_ONLINE_TYPE_TITLE = 'title';
    const PAYMENT_ONLINE_TYPE_ID = 'id';
    /* --- customer sub-fields --- */
    const CUSTOMER_FIRSTNAME = 'firstname';
    const CUSTOMER_LASTNAME = 'lastname';
    const CUSTOMER_EMAIL = 'email';
    const CUSTOMER_PHONE = 'phone';
    const CUSTOMER_STREET = 'street';
    const CUSTOMER_CITY = 'city';
    const CUSTOMER_POST_CODE = 'postCode';
    const CUSTOMER_STATE = 'state';
    const CUSTOMER_COMPANY = 'company';
    const CUSTOMER_IC = 'ic';
    const CUSTOMER_DIC = 'dic';
    /* --- deliveryAddress sub-fields --- */
    const DELIVERY_ADDRESS_FIRSTNAME = 'firstname';
    const DELIVERY_ADDRESS_LASTNAME = 'lastname';
    const DELIVERY_ADDRESS_STREET = 'street';
    const DELIVERY_ADDRESS_CITY = 'city';
    const DELIVERY_ADDRESS_POST_CODE = 'postCode';
    const DELIVERY_ADDRESS_STATE = 'state';
    const DELIVERY_ADDRESS_COMPANY = 'company';
    /**
     * @deprecated Use DELIVERY_ADDRESS_ORIGINAL_ID. depotId remained as
     * backward-compat alias but Heureka prefers originalId since 2022-11-30.
     */
    const DELIVERY_ADDRESS_DEPOT_ID = 'depotId';
    /** Unique pickup-point ID from the carrier's list (per Heureka spec 2022-11-30). */
    const DELIVERY_ADDRESS_ORIGINAL_ID = 'originalId';
    public function __construct()
    {
        $this->validator = new \HeurekaDeps\Hcapi\Validators\OrderSend();
    }
}
