<?php

namespace App\Sales\Financials;

enum VatScheme: string
{
    case Margin = 'margin';
    case Qualifying = 'qualifying';
}
