<?php

namespace App\Http\Controllers\API\Reporting;

use App\Http\Controllers\Controller;
use App\Models\Inventory\RawProduct;
use App\Models\Purchase\GoodReceiveNoteItem;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function workspace(Request $request)
    {

    }

    public function sales(Request $request)
    {

    }

    public function purchase(Request $request)
    {

    }

    public function inventory(Request $request)
    {
        $totalProduct = RawProduct::query()->count();
//        $costValue = RawProduct::query()->sum('cost_price');
        $totalPurchases = GoodReceiveNoteItem::query()->distinct('raw_product')->count();
        $recentPurchases = GoodReceiveNoteItem::query()->orderBy('created_at', 'desc')->limit(10)->get();
        $statusWiseProduct = RawProduct::query()->select('status', RawProduct::query()->raw('count(*) as total'))->groupBy('is_active')->get();


    }

    public function accounting(Request $request)
    {

    }

    public function manufacturing(Request $request)
    {

    }

    public function humanResource(Request $request)
    {

    }
}
