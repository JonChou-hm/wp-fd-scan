<?php
/**
 * @fs_premium_only
 */

namespace SrwVendor\Core\Requests;

/**
 * The request was accepted and the shop is waiting for the goods to arrive.
 *
 * Moving to this status sends the customer the return instructions configured in
 * the plugin settings.
 */
class AwaitingReturn extends AbstractRequest
{
}
