<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\Vehicles\LookupVehicleRegistrationRequest;
use App\Integrations\MotorcheckLookupException;
use App\Integrations\MotorcheckVehicleLookup;
use App\Tenancy\DealerContext;
use Illuminate\Http\JsonResponse;

class VehicleMotorcheckLookupController extends Controller
{
    public function __invoke(
        LookupVehicleRegistrationRequest $request,
        MotorcheckVehicleLookup $lookup,
        DealerContext $dealerContext,
    ): JsonResponse {
        try {
            $result = $lookup->lookup(
                $dealerContext->id(),
                $request->validated('registration'),
                $request->integer('vehicle_id') ?: null,
            );
        } catch (MotorcheckLookupException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json($result);
    }
}
