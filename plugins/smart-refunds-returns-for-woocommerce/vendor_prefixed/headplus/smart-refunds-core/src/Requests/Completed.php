<?php

namespace SrwVendor\Core\Requests;

/**
 * The shop has settled the refund and is recording that the case is closed.
 *
 * Deliberately no behaviour of its own: the plugin does NOT create a WooCommerce
 * refund, issue a coupon or change the order status. It cannot know how the
 * refund was agreed with the customer (card, cash, bank transfer, store credit),
 * so the money side stays with the shop and this status is only a record that
 * the process is finished. AbstractRequest stores the status, writes the order
 * note and sends the customer e-mail.
 */
class Completed extends AbstractRequest
{
}
