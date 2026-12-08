<?php

namespace HeurekaDeps\Hcapi\Services;

/**
 * @author Oldřich Taufer <oldrich.taufer@heureka.cz>
 *
 * Request and response key constants for the PUT /payment/status endpoint.
 *
 * @see https://sluzby.heureka.cz/napoveda/marketplace-api/
 */
class PaymentStatus extends AbstractService
{
    /* --- Response keys --- */
    const KEY_STATUS = 'status';
    /* --- Request keys --- */
    const KEY_ORDER = 'order_id';
    const KEY_DATE = 'date';
    public function __construct()
    {
        $this->validator = new \HeurekaDeps\Hcapi\Validators\PaymentStatus();
    }
}
