<?php

namespace App\Http\Controllers\API\Inventory;

use App\Http\Controllers\API\Reporting\InventoryReportController;
use App\Http\Controllers\API\BaseAPIController;
use Illuminate\Http\Request;

class StockAlertController extends BaseAPIController
{
    public function index(Request $request)
    {
        // Delegate to the existing InventoryReportController
        $inventoryReportController = new InventoryReportController();
        return $inventoryReportController->stockAlerts($request);
    }
}
