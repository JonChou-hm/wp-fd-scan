<?php
/**
 * @fs_premium_only
 */

namespace SrwVendor\Core\Requests;

/**
 * The shop needs something from the customer before the return can move on -
 * a photo, a clarification, a delivery address.
 *
 * AbstractRequest does all the work; the only thing that makes this status
 * different is that an e-mail class is registered for it, so the note staff
 * type on the order screen reaches the customer through {refund_note}.
 */
class AwaitingCustomer extends AbstractRequest
{
}
