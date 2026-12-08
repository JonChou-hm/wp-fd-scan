<?php

namespace SrwVendor\Core\Requests;

/**
 * The shop accepted the return.
 *
 * Sends the customer the approval together with what they have to do next
 * (arrange a pickup slot, drop the parcel off, and so on). The actual "we are
 * waiting for the parcel" step is AwaitingReturn, which comes later.
 */
class Approved extends AbstractRequest
{
}
