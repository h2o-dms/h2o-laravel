<?php

namespace App\Http\Controllers\App;

use App\Exports\ListingExcel;
use App\Http\Controllers\Controller;
use App\Http\Requests\VehicleSales\SoldStockIndexRequest;
use App\ListViews\ListViewManager;
use App\Models\Sale;
use App\Sales\Queries\SoldStockQuery;
use App\Sales\VehicleSaleData;
use App\Sales\VehicleSaleStatus;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class SoldStockController extends Controller
{
    public function __invoke(SoldStockIndexRequest $request, SoldStockQuery $query, ListViewManager $views): Response|StreamedResponse
    {
        $filters = $request->filters();

        $format = fn (Sale $sale): array => VehicleSaleData::forIndex($sale);
        if ($request->route('excel')) {
            return ListingExcel::query($query->query($filters), $format, $views->forListing($request->user(), 'sold_vehicles'));
        }
        $sales = $query->get($filters)->through($format);

        return Inertia::render('App/VehicleSales/Index', [
            'sales' => $sales,
            'filters' => $filters,
            'statuses' => VehicleSaleStatus::options(),
            'summary' => $query->summary(),
            'list_view' => $views->forListing($request->user(), 'sold_vehicles'),
        ]);
    }
}
