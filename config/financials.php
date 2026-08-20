<?php

return [
    'calculation_version' => 1,

    'margin_vat_rates' => [
        ['from' => '2020-01-01', 'to' => '2020-08-31', 'rate' => '23.00'],
        ['from' => '2020-09-01', 'to' => '2021-02-28', 'rate' => '21.00'],
        ['from' => '2021-03-01', 'to' => null, 'rate' => '23.00'],
    ],
];
