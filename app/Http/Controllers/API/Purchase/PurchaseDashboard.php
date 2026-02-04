<?php

namespace App\Http\Controllers\API\Purchase;

use App\Http\Controllers\API\BaseAPIController;
use App\Http\Controllers\Controller;
use App\Models\Purchase\GoodReceiveNoteVendorBill;
use App\Models\Purchase\Vendor;
use App\Models\Purchase\VendorBill;
use App\Models\Sale\Customer;
use App\Models\Sale\DeliveryNoteSaleInvoice;
use App\Models\Sale\SaleInvoice;
use Illuminate\Http\Request;

class PurchaseDashboard extends BaseAPIController
{
    public function getStatistics(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {
                $totalVendors = Vendor::query()->count();
                $totalPurchases = VendorBill::query()->sum('bill_amount');
                
                // Calculate total purchased products
                $totalProducts = GoodReceiveNoteVendorBill::query()
                    ->with(['goodReceiveNote.rawProducts'])
                    ->get()
                    ->sum(function ($vendorBill) {
                        return $vendorBill->goodReceiveNote->rawProducts->sum('received_quantity');
                    });
                
//                $finishGoodSaleInvoices = DeliveryNoteSaleInvoice::query()
//                    ->whereHas('saleInvoice', function ($query) {
//                        $query->where('invoice_for', 1);
//                    })
//                    ->get();
//
//                $soldFinishGoods = 0;
//                $soldFinishGoodsValue = 0;
//                foreach ($finishGoodSaleInvoices as $finishGoodSaleInvoice) {
//                    $soldFinishGoods += $finishGoodSaleInvoice->deliveryNote->deliveryNoteItems->count();
//                    $soldFinishGoodsValue += $finishGoodSaleInvoice->deliveryNote->deliveryNoteItems->sum('grand_total');
//                }

                return [
                    'totalVendors' => $totalVendors,
                    'totalPurchases' => $totalPurchases,
                    'totalProducts' => $totalProducts,
//                    'soldFinishGoods' => $soldFinishGoods,
//                    'soldFinishGoodsValue' => $soldFinishGoodsValue
                ];
            },
            'Purchase statistics retrieved successfully',
            'Failed to retrieve purchase statistics'
        );
    }

    public function getMonthWisePurchases(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {
                // Define month names for mapping
                $months = [
                    1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
                    5 => 'May', 6 => 'Jun', 7 => 'Jul', 8 => 'Aug',
                    9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dec'
                ];

                $currentYear = now()->year; // Get the current year

                // Group invoices by month for the current year and calculate total sales
                $salesData = VendorBill::query()
                    ->whereYear('created_at', $currentYear) // Filter by current year
                    ->get()
                    ->groupBy(function ($bill) {
                        return (int)$bill->created_at->format('m'); // Group by month number
                    })
                    ->map(function ($bills, $month) {
                        return [
                            'month' => $month,
                            'total_purchases' => $bills->sum('bill_amount'),
                        ];
                    });

                // Ensure each month is represented in the result for the current year
                return collect($months)->map(function ($monthName, $month) use ($salesData) {
                    return [
                        'month' => $monthName,
                        'total_purchases' => $salesData->get($month)['total_purchases'] ?? 0,
                    ];
                })->values();
            },
            'Month-wise purchases retrieved successfully',
            'Failed to retrieve month-wise purchases'
        );
    }

    public function getTopTenPurchases(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {

                // vendor-wise top 10 sales
                $vendorWiseTopTenPurchases = VendorBill::query()->get();

                $vendorWiseSalesData = [];
                foreach ($vendorWiseTopTenPurchases as $vendorWiseTopTenPurchase) {
                    $vendorId = $vendorWiseTopTenPurchase->vendor_id;

                    if (isset($vendorWiseSalesData[$vendorId])) {
                        $vendorWiseSalesData[$vendorId]['total_purchases'] += $vendorWiseTopTenPurchase->bill_amount;
                    } else {
                        $vendorWiseSalesData[$vendorId] = [
                            'vendor' => $vendorWiseTopTenPurchase->vendor->name,
                            'total_purchases' => $vendorWiseTopTenPurchase->bill_amount
                        ];
                    }
                }

                // Sort and limit to top 10 vendors
                usort($vendorWiseSalesData, function ($a, $b) {
                    return $b['total_purchases'] <=> $a['total_purchases'];
                });

                $vendorWiseSalesData = array_slice($vendorWiseSalesData, 0, 10);

                // product-wise top 10 purchases
                $purchases = GoodReceiveNoteVendorBill::query()->get();

                $productWiseTopTenPurchases = [];
                foreach ($purchases as $purchase) {
                    foreach ($purchase->goodReceiveNote->rawProducts as $rawProduct) {
                        $productId = $rawProduct->raw_product_id;

                        if (isset($productWiseTopTenSales[$productId])) {
                            $productWiseTopTenPurchases[$productId]['total_purchases'] += $rawProduct->grand_total;
                        } else {
                            $productWiseTopTenPurchases[$productId] = [
                                'product' => $rawProduct->rawProduct->title . ' (' . $rawProduct->rawProduct->item_code . ')',
                                'total_purchases' => $rawProduct->grand_total
                            ];
                        }
                    }
                }

                // Sort and limit to top 10 products
                usort($productWiseTopTenPurchases, function ($a, $b) {
                    return $b['total_purchases'] <=> $a['total_purchases'];
                });

                $productWiseTopTenPurchases = array_slice($productWiseTopTenPurchases, 0, 10);

                return [
                    'vendorWiseTopTenPurchases' => $vendorWiseSalesData,
                    'productWiseTopTenPurchases' => $productWiseTopTenPurchases
                ];
            },
            'Top 10 purchases retrieved successfully',
            'Failed to retrieve Top 10 purchases'
        );
    }

    public function getRecentPurchases(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {
                $goodReceiveNoteVendorBills = GoodReceiveNoteVendorBill::query()
                    ->orderBy('created_at', 'desc')
                    ->limit(5)
                    ->get();

                $recentPurchases = [];

                foreach ($goodReceiveNoteVendorBills as $goodReceiveNoteVendorBill) {
                    $vendorBill = $goodReceiveNoteVendorBill->vendorBill;
                    $goodReceiveNote = $goodReceiveNoteVendorBill->goodReceiveNote;
                    $vendor = $vendorBill->vendor;
                    $vendorRepresentative = $vendorBill->vendorRepresentative;
                    $billAmount = $vendorBill->bill_amount;
                    $billDate = $vendorBill->bill_date;
                    $rawProducts = $goodReceiveNote->rawProducts;
                    foreach ($rawProducts as $rawProduct) {
                        $recentPurchases[] = [
                            'vendor' => $vendor->name . ' (' . $vendor->vendor_number . ')',
                            'vendorRepresentative' => optional($vendorRepresentative)->name,
                            'item' => $rawProduct->rawProduct->title . ' (' . $rawProduct->rawProduct->item_code . ')',
                            'quantity' => $rawProduct->received_quantity,
                            'unit' => $rawProduct->rawProduct->unit->name,
                            'purchase_price' => $rawProduct->unit_price,
                            'grand_total' => $rawProduct->grand_total,
                            'created_at' => $rawProduct->created_at,
                            'invoice_date' => $billDate,
                        ];
                    }
                }

                return array_slice($recentPurchases, 0, 5);
            },
            'Recent purchases retrieved successfully',
            'Failed to retrieve recent purchases'
        );
    }
}
