<?php
defined('BASEPATH') or exit('No direct script access allowed');

function round_up_po_total($value)
{
    $amount = (float) str_replace(',', '', (string) $value);
    // Remove floating point noise at an exact cent before rounding upward.
    return ceil(round($amount * 100, 8)) / 100;
}
