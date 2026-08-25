<?php

namespace App\Sales;

use Carbon\CarbonInterface;

final class IrishMarginVatRate
{
    public static function forDate(CarbonInterface $date): string
    {
        return $date->betweenIncluded('2020-09-01', '2021-02-28') ? '21.00' : '23.00';
    }
}
