<?php

use App\Enums\AssetStatusEnum;
use App\Enums\PermissionTypeEnum;
use App\Models\Asset\Asset;
use App\Models\Finance\AccountTransaction;
use App\Models\Finance\Expense;
use App\Models\Finance\GeneralPaymentVoucher;
use App\Models\Finance\GeneralReceiptVoucher;
use App\Models\Finance\InternalTransfer;
use App\Models\General\Upload;
use App\Models\HRM\Employee;
use App\Models\Inventory\RawProduct;
use App\Models\Manufacturing\Filling;
use App\Models\Manufacturing\FillingCalculation;
use App\Models\Manufacturing\ProductAssembly;
use App\Models\Manufacturing\Production;
use App\Models\Manufacturing\ProductionItem;
use App\Models\NecessaryService;
use App\Models\Project\BillOfQuantity;
use App\Models\Project\BillOfQuantityItemType;
use App\Models\Project\Client;
use App\Models\Project\Consultant;
use App\Models\Project\Project;
use App\Models\Purchase\DebitNote;
use App\Models\Purchase\GoodReceiveNote;
use App\Models\Purchase\GoodReceiveNoteItem;
use App\Models\Purchase\LocalPurchaseOrder;
use App\Models\Purchase\PurchaseRequisition;
use App\Models\Purchase\Vendor;
use App\Models\Purchase\VendorBill;
use App\Models\Purchase\VendorPayment;
use App\Models\Sale\CreditNote;
use App\Models\Sale\Customer;
use App\Models\Sale\CustomerPayment;
use App\Models\Sale\DeliveryNote;
use App\Models\Sale\DeliveryNoteItem;
use App\Models\Sale\Quotation;
use App\Models\Sale\SaleInvoice;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use App\Models\Manufacturing\Formulation;
use App\Models\Manufacturing\FormulationVersion;
use App\Models\Pipeline;

if (!function_exists('uploadMedia')) {
    function uploadMedia($file, $path)
    {
        $originalName = $file->getClientOriginalName();
        $extension = $file->getClientOriginalExtension();
        $nameWithoutExtension = str_replace('.' . $extension, '', $originalName);
        $slugName = Str::slug($nameWithoutExtension, '_');
        $fileName = time() . '_' . $slugName . '.' . $extension;
        $publicPath = public_path('uploads');
        if (!File::exists($publicPath)) {
            File::makeDirectory($publicPath, 0775, true); // creates directory
        }
        $uploadedFile = $file->move($publicPath . '/' . $path, $fileName);
        $dbPath = 'uploads' . '/' . $path . '/' . $fileName;

        $fInfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($fInfo, $uploadedFile->getRealPath());
        finfo_close($fInfo);
        $fileSize = filesize($uploadedFile->getRealPath());

        $upload = new Upload();
        $upload->original_name = $originalName;
        $upload->new_name = $fileName;
        $upload->path = $dbPath;
        $upload->size = $fileSize;
        $upload->extension = $extension;
        $upload->type = $mimeType;
        $upload->save();

        return $upload->id;

    }
}

if (!function_exists('generateCode')) {
    function generateCode($type): array
    {
        if ($type == 'vendor') {
            return generateCodePattern($type, 'VN', Vendor::query(), 'vendor_number');
        } elseif ($type == 'purchase_requisition') {
            return generateCodePattern($type, 'PR', PurchaseRequisition::query(), 'pr_code');
        } elseif ($type == 'local_purchase_order') {
            return generateCodePattern($type, 'PO', LocalPurchaseOrder::query(), 'po_number');
        } elseif ($type == 'good_receive_note') {
            return generateCodePattern($type, 'GRN', GoodReceiveNote::query(), 'grn_number');
        } elseif ($type == 'vendor_bill') {
            return generateCodePattern($type, 'VB', VendorBill::query(), 'bill_number');
        } elseif ($type == 'production') {
            return generateCodePattern($type, 'BTH', Production::query(), 'batch_number');
        } elseif ($type == 'product_assembly') {
            return generateCodePattern($type, 'FL', ProductAssembly::query(), 'formula_code');
        } elseif ($type == 'employee') {
            return generateCodePattern($type, 'EMP', Employee::query(), 'employee_code');
        } elseif ($type == 'customer') {
            return generateCodePattern($type, 'CST', Customer::query(), 'customer_code');
        } elseif ($type == 'raw_material') {
            return generateCodePattern($type, 'RM', RawProduct::query(), 'item_code');
        } elseif ($type == 'asset') {
            return generateCodePattern($type, 'ASSET', Asset::query(), 'code');
        } elseif ($type == 'service') {
            return generateCodePattern($type, 'SER', NecessaryService::query(), 'service_code');
        } elseif ($type == 'filling') {
            return generateCodePattern($type, 'FL', Filling::query(), 'filling_code');
        } elseif ($type == 'vendor_bill_payment') {
            return generateCodePattern($type, 'VP', VendorPayment::query(), 'payment_code');
        } elseif ($type == 'quotation') {
            return generateCodePattern($type, 'QT', Quotation::query(), 'quotation_code');
        } elseif ($type == 'delivery_note') {
            return generateCodePattern($type, 'DN', DeliveryNote::query(), 'delivery_note_code');
        } elseif ($type == 'sale_invoice') {
            return generateCodePattern($type, 'SI', SaleInvoice::query(), 'sale_invoice_code');
        } elseif ($type == 'customer_payment') {
            return generateCodePattern($type, 'CP', CustomerPayment::query(), 'payment_code');
        } elseif ($type == 'account_transaction') {
            return generateCodePattern($type, 'TRX', AccountTransaction::query(), 'transaction_code');
        }
//        elseif ($type == 'general_payment_voucher') {
//            return generateCodePattern($type, 'GPV', Expense::query(), 'expense_code');
//        }
        elseif ($type == 'credit_note') {
            return generateCodePattern($type, 'CN', CreditNote::query(), 'credit_note_code');
        } elseif ($type == 'debit_note') {
            return generateCodePattern($type, 'DN', DebitNote::query(), 'debit_note_code');
        } elseif ($type == 'general_payment_voucher') {
            return generateCodePattern($type, 'GPV', GeneralPaymentVoucher::query(), 'payment_voucher_code');
        } elseif ($type == 'general_receipt_voucher') {
            return generateCodePattern($type, 'GRV', GeneralReceiptVoucher::query(), 'receipt_voucher_code');
        } elseif ($type == 'project') {
            return generateCodePattern($type, 'PROJ', Project::query(), 'project_code');
        } elseif ($type == 'client') {
            return generateCodePattern($type, 'CLIENT', Client::query(), 'client_code');
        } elseif ($type == 'bill_of_quantity') {
            return generateCodePattern($type, 'BOQ', BillOfQuantity::query(), 'bill_of_quantity_code');
        } elseif ($type == 'bill_of_quantity_item_type') {
            return generateCodePattern($type, 'BIT', BillOfQuantityItemType::query(), 'item_type_code');
        } elseif ($type == 'consultant') {
            return generateCodePattern($type, 'CONST', Consultant::query(), 'consultant_code');
        } elseif ($type == 'internal-transfer') {
            return generateCodePattern($type, 'IT', InternalTransfer::query(), 'internal_transfer_code');
        } elseif ($type == 'sale_order') {
            return generateCodePattern($type, 'SO', \App\Models\Sale\SaleOrder::query(), 'sale_order_code');
        } elseif ($type == 'formulations') {
            return generateCodePattern($type, 'FL', Formulation::query(), 'formula_code');
        } elseif ($type == 'pipeline') {
            return generateCodePattern($type, 'PL', Pipeline::query(), 'code');
        } else {
            return [];
        }
    }
}

if (!function_exists('generateCodePattern')) {
    function generateCodePattern($type, $prefix, $modal, $column): array
    {
        return DB::transaction(function () use ($type, $prefix, $modal, $column) {
            $currentYear = date('y');
            
            // Use lockForUpdate to prevent race conditions
            $query = $modal->orderBy('created_at', 'desc')->orderBy('id', 'desc');
            
            // Check if the model uses SoftDeletes trait
            if (method_exists($modal->getModel(), 'withTrashed')) {
                $query = $query->withTrashed();
            }
            
            $record = $query->lockForUpdate()->first();
            
            if ($record) {
                // Check if the existing code follows the new format (PREFIX-XXXX/YY)
                if (preg_match('/^' . preg_quote($prefix) . '-(\d{4})\/(\d{2})$/', $record->{$column}, $matches)) {
                    $lastSequence = intval($matches[1]);
                    $lastYear = $matches[2];
                    
                    // If it's the same year, increment the sequence
                    if ($lastYear == $currentYear) {
                        $newSequence = $lastSequence + 1;
                    } else {
                        // New year, reset to 1
                        $newSequence = 1;
                    }
                } else {
                    // If the record doesn't match the new format (old format), start from 1
                    $newSequence = 1;
                }
            } else {
                // No records exist, start from 1
                $newSequence = 1;
            }
            
            // Double-check for any records with the generated code to ensure uniqueness
            $sequenceFormatted = str_pad($newSequence, 4, '0', STR_PAD_LEFT);
            $code = "$prefix-$sequenceFormatted/$currentYear";
            
            // Verify the generated code doesn't already exist
            $existingQuery = $modal->where($column, $code);
            if (method_exists($modal->getModel(), 'withTrashed')) {
                $existingQuery = $existingQuery->withTrashed();
            }
            $existingRecord = $existingQuery->first();
            
            while ($existingRecord) {
                $newSequence++;
                $sequenceFormatted = str_pad($newSequence, 4, '0', STR_PAD_LEFT);
                $code = "$prefix-$sequenceFormatted/$currentYear";
                
                $existingQuery = $modal->where($column, $code);
                if (method_exists($modal->getModel(), 'withTrashed')) {
                    $existingQuery = $existingQuery->withTrashed();
                }
                $existingRecord = $existingQuery->first();
            }
            
            return [
                $type => $code
            ];
        });
    }
}

if (!function_exists('generateTransactionNo')) {
    function generateTransactionNo(): string
    {
        $latestTransaction = AccountTransaction::query()
            ->whereNotNull('transaction_no')
            ->orderBy('transaction_no', 'desc')
            ->first();

        if (!$latestTransaction || !preg_match('/TRN-(\d+)/', $latestTransaction->transaction_no, $matches)) {
            $newTrnNumber = 1;
        } else {
            $newTrnNumber = (int)$matches[1] + 1;
        }

        return 'TRN-' . str_pad($newTrnNumber, 5, '0', STR_PAD_LEFT);
    }
}

if (!function_exists('responseSuccess')) {
    function responseSuccess($message, $data = null): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $data
        ]);
    }
}

if (!function_exists('responseError')) {
    function responseError($message, $data = null): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
            'data' => $data
        ]);
    }
}


if (!function_exists('permissionTypes')) {
    function permissionTypes(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'OldPermission types fetched successfully',
            'data' => PermissionTypeEnum::cases()
        ]);
    }
}

if (!function_exists('assetStatuses')) {
    function assetStatuses(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'OldPermission types fetched successfully',
            'data' => AssetStatusEnum::cases()
        ]);
    }
}

// if (!function_exists('getValuatedUnitPrice')) {
//     function getValuatedUnitPrice($productId, $type = 'opening_price')
//     {
//         // Fetch product details including opening stock
//         $product = RawProduct::query()->find($productId);

//         if (!$product) {
//             return null; // or throw an exception
//         }

//         $unitPrice = 0;

//         // Correctly reference the GoodReceiveNoteItem model
//         $purchases = GoodReceiveNoteItem::query()->where('raw_product_id', $productId)->get();

//         // Debugging line to see the purchases
//         // dd($purchases);

//         $productions = $product->product_type === 'raw-material'
//             ? ProductionItem::query()->where('raw_product_id', $productId)->get()
//             : FillingCalculation::query()->where('raw_product_id', $productId)->get();

//         $productEntries = [
//             ['quantity' => $product->opening_stock, 'unit_price' => $type == 'opening_price' ? $product->opening_stock_unit_balance : $product->retail_price]
//         ];

//         // Order the purchases correctly
//         $purchases = $purchases->sortBy(function ($purchase) use ($product) {
//             return $product->valuation_method === 'LIFO' ? -$purchase->created_at->timestamp : $purchase->created_at->timestamp;
//         });

//         foreach ($purchases as $purchase) {
//             $found = false;
//             foreach ($productEntries as $key => $entry) {
//                 if ($entry['unit_price'] == $purchase->unit_price) {
//                     $productEntries[$key]['quantity'] += $purchase->received_quantity;
//                     $found = true;
//                     break;
//                 }
//             }
//             if (!$found) {
//                 $productEntries[] = ['quantity' => $purchase->received_quantity, 'unit_price' => $purchase->unit_price];
//             }
//         }

//         if ($product->valuation_method === 'LIFO' || $product->valuation_method === 'FIFO') {
//             // Subtract production quantities from the product entries
//             foreach ($productions as $production) {
//                 foreach ($productEntries as $key => $entry) {
//                     if ($entry['quantity'] <= 0) continue; // Skip if no stock left

//                     if ($production->quantity >= $productEntries[$key]['quantity']) {
//                         $production->quantity -= $productEntries[$key]['quantity'];
//                         $productEntries[$key]['quantity'] = 0;
//                     } else {
//                         $productEntries[$key]['quantity'] -= $production->quantity;
//                         break; // Break for FIFO, continue for LIFO if necessary
//                     }
//                 }
//             }

//             // Find the last (or first for FIFO) unit price from the remaining quantities
//             foreach ($productEntries as $entry) {
//                 if ($entry['quantity'] > 0) {
//                     $unitPrice = $entry['unit_price'];
//                     if ($product->valuation_method === 'FIFO') break; // Break on the first match for FIFO
//                     // For LIFO, it naturally takes the last due to the initial ordering
//                 }
//             }
//         } elseif ($product->valuation_method === 'Average') {
//             // Calculate the average unit price
//             // $totalUnitPrices = array_sum(array_column($productEntries, 'unit_price'));
//             // $unitPrice = $totalUnitPrices / count($productEntries);

//             $totalCost = 0;
//             $totalQuantity = 0;

//             foreach ($productEntries as $entry) {
//                 $totalCost += $entry['unit_price'] * $entry['quantity'];
//                 $totalQuantity += $entry['quantity'];
//             }

//             $unitPrice = $totalQuantity > 0 ? $totalCost / $totalQuantity : 0;
//         }

//         return $unitPrice;
//     }
// }

if (!function_exists('getValuatedUnitPrice')) {
    function getValuatedUnitPrice($productId, $type = 'opening_price')
    {
        // Fetch product details including opening stock
        $product = RawProduct::query()->find($productId);

        if (!$product) {
            return null; // or throw an exception
        }

        $unitPrice = 0;

        // Start with opening stock entry
        $productEntries = [
            [
                'quantity'   => $product->opening_stock,
                'unit_price' => $type === 'opening_price'
                    ? $product->opening_stock_unit_balance
                    : $product->retail_price,
            ]
        ];

        // If opening stock is zero and no purchases exist, use retail price as fallback
        if ($product->opening_stock <= 0) {
            // Check if there are any purchases first
            $purchaseCount = GoodReceiveNoteItem::query()
                ->where('raw_product_id', $productId)
                ->count();
            
            if ($purchaseCount == 0 && $product->retail_price > 0) {
                return round($product->retail_price, 2);
            }
        }

        // Add all purchases (GRN items)
        $purchases = GoodReceiveNoteItem::query()
            ->where('raw_product_id', $productId)
            ->get();

        foreach ($purchases as $purchase) {
            $productEntries[] = [
                'quantity'   => $purchase->received_quantity,
                'unit_price' => $purchase->unit_price,
                'created_at' => $purchase->created_at,
            ];
        }

        // Productions (consumptions)
        $productions = $product->product_type === 'raw-material'
            ? ProductionItem::query()->where('raw_product_id', $productId)->get()
            : FillingCalculation::query()->where('raw_product_id', $productId)->get();

        // Handle valuation methods
        switch ($product->valuation_method) {
            case 'FIFO':
            case 'LIFO':
                // Sort entries based on valuation method
                $productEntries = collect($productEntries)->sortBy(function ($entry) use ($product) {
                    return $product->valuation_method === 'LIFO'
                        ? -($entry['created_at']->timestamp ?? 0)
                        : ($entry['created_at']->timestamp ?? 0);
                })->values()->toArray();

                // Subtract consumed quantities (productions)
                foreach ($productions as $production) {
                    $qtyToConsume = $production->quantity;

                    foreach ($productEntries as $key => &$entry) {
                        if ($qtyToConsume <= 0) break;
                        if ($entry['quantity'] <= 0) continue;

                        if ($qtyToConsume >= $entry['quantity']) {
                            $qtyToConsume -= $entry['quantity'];
                            $entry['quantity'] = 0;
                        } else {
                            $entry['quantity'] -= $qtyToConsume;
                            $qtyToConsume = 0;
                        }
                    }
                }

                // After consumption, take the first remaining positive qty
                foreach ($productEntries as $entry) {
                    if ($entry['quantity'] > 0) {
                        $unitPrice = $entry['unit_price'];
                        break;
                    }
                }
                break;

            case 'Average':
            default:
                // Weighted average calculation
                $totalCost = 0;
                $totalQty  = 0;

                foreach ($productEntries as $entry) {
                    $totalCost += $entry['unit_price'] * $entry['quantity'];
                    $totalQty  += $entry['quantity'];
                }

                $unitPrice = $totalQty > 0 ? $totalCost / $totalQty : 0;
                break;
        }

        return round($unitPrice, 2);
    }
}


if (!function_exists('getStockQuantity')) {
    function getStockQuantity($id)
    {
        $product = RawProduct::query()->find($id);

        if (!$product) {
            return null; // or throw an exception
        }

        $purchases = GoodReceiveNoteItem::query()->where('raw_product_id', $id)->get();

        $production = $product->product_type === 'raw-material'
            ? ProductionItem::query()->where('raw_product_id', $id)->get()
            : FillingCalculation::query()->where('raw_product_id', $id)->get();

        $stockQuantity = $product->opening_stock;

        foreach ($purchases as $purchase) {
            $stockQuantity += $purchase->received_quantity;
        }

        foreach ($production as $item) {
            $stockQuantity -= $item->required_quantity;
        }

        return max($stockQuantity, 0);
    }
}

if (!function_exists('getFinishStockQuantity')) {
    function getFinishStockQuantity($id)
    {
        $productAssembly = ProductAssembly::query()->find($id);

        if (!$productAssembly) {
            return null; // or throw an exception
        }

        $fillingProducts = RawProduct::query()->whereIn('product_type', ['filling-material', 'packing-material'])->get();
        $producedQuantities = [];

        // Fetch all productions for the given product assembly
        $productions = Filling::query()->where('product_assembly_id', $id)->get();

        foreach ($fillingProducts as $fillingProduct) {
            foreach ($productions as $production) {
                // Calculate the total produced quantity for each raw product
                $fillingCalculations = $production->fillingCalculations;
                foreach ($fillingCalculations as $calculation) {
                    if ($calculation->raw_product_id == $fillingProduct->id) {
                        if (!isset($producedQuantities[$fillingProduct->id])) {
                            $producedQuantities[$fillingProduct->id] = 0;
                        }
                        $producedQuantities[$fillingProduct->id] += $calculation->required_quantity;
                    }
                }
            }
        }

        $soldQuantities = [];

        // Fetch all delivery notes for the given product assembly
        $deliveryNotes = DeliveryNoteItem::query()->where('product_assembly_id', $id)->get();

        foreach ($deliveryNotes as $item) {
            if (!isset($soldQuantities[$item->raw_product_id])) {
                $soldQuantities[$item->raw_product_id] = 0;
            }
            $soldQuantities[$item->raw_product_id] += $item->quantity;
        }

        $remainingStock = [];

        foreach ($producedQuantities as $productId => $producedQuantity) {
            $soldQuantity = $soldQuantities[$productId] ?? 0;
            $remainingStock[] = [
                'product' => RawProduct::query()->find($productId),
                'stock' => $producedQuantity - $soldQuantity
            ];
        }

        return $remainingStock;
    }
}

if (!function_exists('getSoldQuantities')) {
    function getSoldQuantities($id)
    {
        $soldQuantities = [];

        // Fetch all delivery notes for the given product assembly
        $deliveryNotes = DeliveryNote::query()->where('product_assembly_id', $id)->get();

        foreach ($deliveryNotes as $note) {
            foreach ($note->items as $item) {
                if (!isset($soldQuantities[$item->raw_product_id])) {
                    $soldQuantities[$item->raw_product_id] = 0;
                }
                $soldQuantities[$item->raw_product_id] += $item->quantity;
            }
        }

        return $soldQuantities;
    }
}

if (!function_exists('getRemainingStockQuantity')) {
    function getRemainingStockQuantity($id)
    {
        $producedQuantities = getFinishStockQuantity($id);
        $soldQuantities = getSoldQuantities($id);
        $remainingStock = [];

        foreach ($producedQuantities as $productId => $producedQuantity) {
            $soldQuantity = $soldQuantities[$productId] ?? 0;
            $remainingStock[$productId] = $producedQuantity - $soldQuantity;
        }

        return $remainingStock;
    }
}

if (!function_exists('getNewTransactionKey')) {
    function getNewTransactionKey()
    {
        return generateCode('account_transaction')['account_transaction'];
    }
}

//$fillingCalculation = [
//    "2-BTH-24-08-002" => [
//        "id" => 1, // This is the filling calculation ID which is primary key
//        "filling_id" => 90,
//        "product_assembly_id" => 1,
//        "production_id" => 2,
//        "batch_number" => "BTH-24-08-002",
//        "raw_product_id" => 4,
//        "unit_id" => 8,
//        "unit_price" => 10,
//        "retail_price" => 200,
//        "filling_quantity" => 48,
//        "required_quantity" => 6,
//        "total_cost" => 60,
//        "has_segregation" => 1,
//        "capacity" => 8
//    ],
//    "mixed" => [
//        "id" => 2, // This is the filling calculation ID which is primary key
//        "filling_id" => 90,
//        "product_assembly_id" => 1,
//        "production_id" => 2, // production id from maximum filling quantity which is 6kg
//        "batch_number" => "BTH-24-08-002", // batch number from maximum filling quantity which is 6kg
//        "raw_product_id" => 4,
//        "unit_id" => 8,
//        "unit_price" => 10,
//        "retail_price" => 200,
//        "filling_quantity" => 8, // 2kg from one batch and 6kg from another batch
//        "required_quantity" => 1,
//        "total_cost" => 10,
//        "has_segregation" => 1,
//        "capacity" => 8
//    ],
//    "1-BTH-24-08-001" => [
//        "id" => 3, // This is the filling calculation ID which is primary key
//        "filling_id" => 90,
//        "product_assembly_id" => 1,
//        "production_id" => 1,
//        "batch_number" => "BTH-24-08-001",
//        "raw_product_id" => 4,
//        "unit_id" => 8,
//        "unit_price" => 10,
//        "retail_price" => 200,
//        "filling_quantity" => 88,
//        "required_quantity" => 11,
//        "total_cost" => 110,
//        "has_segregation" => 1,
//        "capacity" => 8
//    ]
//];
//
//$mixed = [
//    [
//        "filling_calculation_id" => 2,
//        "filling_id" => 90,
//        "product_assembly_id" => 1,
//        "production_id" => 1,
//        "batch_number" => "BTH-24-08-001",
//        "raw_product_id" => 4,
//        "filling_quantity" => 2
//    ],
//    [
//        "filling_calculation_id" => 2,
//        "filling_id" => 90,
//        "product_assembly_id" => 1,
//        "production_id" => 2,
//        "batch_number" => "BTH-24-08-002",
//        "raw_product_id" => 4,
//        "filling_quantity" => 6
//    ]
//];
