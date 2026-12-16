<?php
defined('BASEPATH') or exit('No direct script access allowed');

function pack_code_order_sql($direction = 'ASC')
{
    $direction = strcasecmp((string) $direction, 'DESC') === 0 ? 'DESC' : 'ASC';

    return "SUBSTRING_INDEX(wp.pack_code, '-', 2) $direction,
            CASE WHEN wp.pack_code REGEXP '^PCK-[0-9]{4}-[0-9]+$'
                 THEN CAST(SUBSTRING_INDEX(wp.pack_code, '-', -1) AS DECIMAL(42,0)) END $direction,
            wp.pack_code $direction";
}
