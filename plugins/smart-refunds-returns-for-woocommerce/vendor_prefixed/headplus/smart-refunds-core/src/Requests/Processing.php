<?php
/**
 * @fs_premium_only
 */

namespace SrwVendor\Core\Requests;

/**
 * Internal working state - the shop is dealing with the return.
 *
 * Intentionally has no e-mail: AbstractRequest::send_email() looks for an e-mail
 * class named after the status and simply skips when none is registered, so this
 * status stays silent for the customer.
 */
class Processing extends AbstractRequest
{
}
