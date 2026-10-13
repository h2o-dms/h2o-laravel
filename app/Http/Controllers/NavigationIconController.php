<?php

namespace App\Http\Controllers;

use App\Branding\NavigationIcons;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class NavigationIconController extends Controller
{
    public function __invoke(NavigationIcons $icons): StreamedResponse
    {
        return $icons->response();
    }
}
