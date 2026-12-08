<?php

namespace SrwVendor\Core\Requests;

/**
 * The customer called the declaration off.
 *
 * Reached from the cancel link in the confirmation e-mail, and also available
 * in the admin dropdown so staff can record a cancellation made by phone.
 *
 * Nothing is erased when this status is set: the answers and, above all, the
 * submission date are kept, because they are the evidence that a withdrawal
 * was declared and when.
 */
class Cancelled extends AbstractRequest
{
}
