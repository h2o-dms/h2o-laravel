<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\VehicleSales\SoldStockIndexRequest;
use App\ListViews\ListViewManager;
use App\Models\Sale;
use App\Sales\Queries\SoldStockQuery;
use App\Sales\VehicleSaleData;
use App\Sales\VehicleSaleStatus;
use Inertia\Inertia;
use Inertia\Response;

final class SoldStockController extends Controller
{
    public function __invoke(SoldStockIndexRequest $request, SoldStockQuery $query, ListViewManager $views): Response
    {
        $filters = $request->filters();
        $sales = $query->get($filters);
        $sales->through(fn (Sale $sale): array => VehicleSaleData::forIndex($sale));

        return Inertia::render('App/VehicleSales/Index', [
            'sales' => $sales,
            'filters' => $filters,
            'statuses' => VehicleSaleStatus::options(),
            'summary' => $query->summary(),
            'list_view' => $views->forListing($request->user(), 'sold_vehicles'),
        ]);
    }
}
