<?php

namespace App\Http\Controllers\API\Sale;

use App\Http\Controllers\API\BaseAPIController;
use App\Http\Controllers\Controller;
use App\Models\Manufacturing\ProductAssembly;
use App\Models\Sale\Customer;
use App\Models\Sale\DeliveryNoteSaleInvoice;
use App\Models\Sale\SaleInvoice;
use Illuminate\Http\Request;

class SaleDashboard extends BaseAPIController
{
    public function getStatistics(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {
                $totalCustomer = Customer::query()->count();
                $totalSales = SaleInvoice::query()->sum('total_amount');
                $finishGoodSaleInvoices = DeliveryNoteSaleInvoice::query()
                    ->whereHas('saleInvoice', function ($query) {
                        $query->where('invoice_for', 1);
                    })
                    ->get();

                $soldFinishGoods = 0;
                $soldFinishGoodsValue = 0;
                foreach ($finishGoodSaleInvoices as $finishGoodSaleInvoice) {
                    $soldFinishGoods += $finishGoodSaleInvoice->deliveryNote->deliveryNoteItems->count();
                    $soldFinishGoodsValue += $finishGoodSaleInvoice->deliveryNote->deliveryNoteItems->sum('grand_total');
                }

                return [
                    'totalCustomer' => $totalCustomer,
                    'totalSales' => $totalSales,
                    'soldFinishGoods' => $soldFinishGoods,
                    'soldFinishGoodsValue' => $soldFinishGoodsValue
                ];
            },
            'Sale statistics retrieved successfully',
            'Failed to retrieve sale statistics'
        );
    }

    public function getMonthWiseSales(Request $request)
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
                $salesData = SaleInvoice::query()
                    ->whereYear('created_at', $currentYear) // Filter by current year
                    ->whereNull('deleted_at')
                    ->get()
                    ->groupBy(function ($invoice) {
                        return (int)$invoice->created_at->format('m'); // Group by month number
                    })
                    ->map(function ($invoices, $month) {
                        return [
                            'month' => $month,
                            'total_sales' => $invoices->sum('total_amount'),
                        ];
                    });

                // Ensure each month is represented in the result for the current year
                return collect($months)->map(function ($monthName, $month) use ($salesData) {
                    return [
                        'month' => $monthName,
                        'total_sales' => $salesData->get($month)['total_sales'] ?? 0,
                    ];
                })->values();
            },
            'Month-wise sales retrieved successfully',
            'Failed to retrieve month-wise sales'
        );
    }

    public function getTopTenSales(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {

                // customer-wise top 10 sales
                $totalSales = SaleInvoice::query()->get();

                $customerWiseSalesData = [];
                $salePersonWiseSalesData = [];
                foreach ($totalSales as $totalSale) {
                    $customerId = $totalSale->customer_id;
                    $salesmanId = $totalSale->salesman_id;

                    if (isset($customerWiseSalesData[$customerId])) {
                        $customerWiseSalesData[$customerId]['total_sales'] += $totalSale->total_amount;
                        $salePersonWiseSalesData[$salesmanId]['total_sales'] += $totalSale->total_amount;
                    } else {
                        $customerWiseSalesData[$customerId] = [
                            'customer' => $totalSale->customer->name,
                            'total_sales' => $totalSale->total_amount
                        ];

                        $salePersonWiseSalesData[$salesmanId] = [
                            'salesman' => $totalSale->salesman->name,
                            'total_sales' => $totalSale->total_amount
                        ];
                    }
                }

                // Sort and limit to top 10 customers
                usort($customerWiseSalesData, function ($a, $b) {
                    return $b['total_sales'] <=> $a['total_sales'];
                });

                usort($salePersonWiseSalesData, function ($a, $b) {
                    return $b['total_sales'] <=> $a['total_sales'];
                });

                $customerWiseSalesData = array_slice($customerWiseSalesData, 0, 10);
                $salePersonWiseSalesData = array_slice($salePersonWiseSalesData, 0, 10);

                // product-wise top 10 sales
                $sales = DeliveryNoteSaleInvoice::query()
                    ->with(['deliveryNote.deliveryNoteItems.product'])
                    ->get();

                $productWiseTopTenSales = [];
                foreach ($sales as $sale) {
                    foreach ($sale->deliveryNote->deliveryNoteItems as $deliveryNoteItem) {
                        $productId = $deliveryNoteItem->raw_product_id;

                        if (isset($productWiseTopTenSales[$productId])) {
                            $productWiseTopTenSales[$productId]['total_sales'] += $deliveryNoteItem->grand_total;
                        } else {
                            $productWiseTopTenSales[$productId] = [
                                'product' => $deliveryNoteItem->product->title . ' (' . $deliveryNoteItem->product->item_code . ')',
                                'total_sales' => $deliveryNoteItem->grand_total
                            ];
                        }
                    }
                }

                // Sort and limit to top 10 products
                usort($productWiseTopTenSales, function ($a, $b) {
                    return $b['total_sales'] <=> $a['total_sales'];
                });
                $productWiseTopTenSales = array_slice($productWiseTopTenSales, 0, 10);

                // product wise top 10 sales
                $formulaWiseTopTenSales = [];
                foreach($sales as $sale) {
                    foreach($sale->deliveryNote->deliveryNoteItems as $deliveryNoteItem) {
                        $productAssemblyId = $deliveryNoteItem->product_assembly_id;
                        if(isset($formulaWiseTopTenSales[$productAssemblyId])) {
                            $formulaWiseTopTenSales[$productAssemblyId]['total_sales'] += $deliveryNoteItem->grand_total;
                        } else {
                            $formulaWiseTopTenSales[$productAssemblyId] = [
                                'product' => $deliveryNoteItem->productAssembly->formula_name,
                                'total_sales' => $deliveryNoteItem->grand_total
                            ];
                        }
                    }
                }

                usort($formulaWiseTopTenSales, function($a, $b) {
                    return $b['total_sales'] <=> $a['total_sales'];
                });

                $formulaWiseTopTenSales = array_slice($formulaWiseTopTenSales, 0, 10);

                return [
                    'customerWiseTopTenSales' => $customerWiseSalesData,
                    'productWiseTopTenSales' => $productWiseTopTenSales,
                    'formulaWiseTopTenSales' => $formulaWiseTopTenSales,
                    'salesPersonWiseTopTenSales' => $salePersonWiseSalesData
                ];
            },
            'Top 10 sales retrieved successfully',
            'Failed to retrieve Top 10 sales'
        );
    }

    public function getRecentSales(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {
                $deliveryNotesSaleInvoices = DeliveryNoteSaleInvoice::query()
                    ->orderBy('created_at', 'desc')
                    ->limit(5)
                    ->get();

                $recentSales = [];

                foreach ($deliveryNotesSaleInvoices as $deliveryNotesSaleInvoice) {
                    $saleInvoice = $deliveryNotesSaleInvoice->saleInvoice;
                    $deliveryNote = $deliveryNotesSaleInvoice->deliveryNote;
                    $customer = $saleInvoice->customer;
                    $contactPerson = $saleInvoice->contactPerson;
                    $salesman = $saleInvoice->salesman;
                    $totalAmount = $saleInvoice->total_amount;
                    $invoiceDate = $saleInvoice->invoice_date;
                    $deliveryNoteItems = $deliveryNote->deliveryNoteItems;
                    foreach ($deliveryNoteItems as $deliveryNoteItem) {
                        $recentSales[] = [
                            'customer' => $customer->name . ' (' . $customer->customer_code . ')',
                            'contactPerson' => $contactPerson->name,
                            'salesperson' => $salesman->name,
                            'product' => $deliveryNoteItem->productAssembly->formula_name,
                            'item' => $deliveryNoteItem->product->title . ' (' . $deliveryNoteItem->product->item_code . ')',
                            'quantity' => $deliveryNoteItem->delivered_quantity,
                            'unit' => $deliveryNoteItem->product->unit->name,
                            'sale_price' => $deliveryNoteItem->sale_price,
                            'grand_total' => $deliveryNoteItem->grand_total,
                            'created_at' => $deliveryNoteItem->created_at,
                            'invoice_date' => $invoiceDate,
                        ];
                    }
                }

                return array_slice($recentSales, 0, 5);
            },
            'Recent sales retrieved successfully',
            'Failed to retrieve recent sales'
        );
    }
}
