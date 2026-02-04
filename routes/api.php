<?php

use App\Enums\AssetStatusEnum;
use App\Http\Controllers\API\Admin\AuthController;
use App\Http\Controllers\API\Admin\LocationController;
use App\Http\Controllers\API\Admin\LoginActivityController;
use App\Http\Controllers\API\Admin\SettingController;
use App\Http\Controllers\API\Admin\UserController;
use App\Http\Controllers\API\Asset\AssetController;
use App\Http\Controllers\API\Asset\VehicleController;
use App\Http\Controllers\API\Finance\AccountController;
use App\Http\Controllers\API\Finance\AccountTransactionController;
use App\Http\Controllers\API\Finance\AccountTypeController;
use App\Http\Controllers\API\Finance\BankAccountController;
use App\Http\Controllers\API\Finance\BankController;
use App\Http\Controllers\API\Finance\CurrencyController;
use App\Http\Controllers\API\Finance\ExpenseController;
use App\Http\Controllers\API\Finance\GeneralPaymentVoucherController;
use App\Http\Controllers\API\Finance\GeneralReceiptVoucherController;
use App\Http\Controllers\API\Finance\InternalTransferController;
use App\Http\Controllers\API\Finance\PaymentMethodController;
use App\Http\Controllers\API\Finance\TaxCategoryController;
use App\Http\Controllers\API\General\MenuController;
use App\Http\Controllers\API\General\ModuleController;
use App\Http\Controllers\API\General\PageSectionController;
use App\Http\Controllers\API\General\PluginController;
use App\Http\Controllers\API\Admin\PolicyController;
use App\Http\Controllers\API\HRM\DepartmentController;
use App\Http\Controllers\API\HRM\DesignationController;
use App\Http\Controllers\API\HRM\EmployeeContractController;
use App\Http\Controllers\API\HRM\EmployeeController;
use App\Http\Controllers\API\HRM\PermissionController;
use App\Http\Controllers\API\HRM\WorkingShiftController;
use App\Http\Controllers\API\HRM\AttendanceController;
use App\Http\Controllers\API\Inventory\ProductCategoryController;
use App\Http\Controllers\API\Inventory\UnitController;
use App\Http\Controllers\API\Manufacturing\ProductionController;
use App\Http\Controllers\API\NecessaryServiceController;
use App\Http\Controllers\API\Purchase\DebitNoteController;
use App\Http\Controllers\API\Purchase\GoodReceiveNoteController;
use App\Http\Controllers\API\Purchase\LocalPurchaseOrderController;
use App\Http\Controllers\API\Purchase\PurchaseRequisitionController;
use App\Http\Controllers\API\Purchase\VendorBillController;
use App\Http\Controllers\API\Purchase\VendorController;
use App\Http\Controllers\API\Purchase\VendorPaymentController;
use App\Http\Controllers\API\Purchase\VendorTypeController;
use App\Http\Controllers\API\Sale\CreditNoteController;
use App\Http\Controllers\API\Sale\CustomerController;
use App\Http\Controllers\API\Sale\CustomerPaymentController;
use App\Http\Controllers\API\Sale\CustomerTypeController;
use App\Http\Controllers\API\Sale\DeliveryNoteController;
use App\Http\Controllers\API\Sale\QuotationController;
use App\Http\Controllers\API\Sale\SaleInvoiceController;
use App\Http\Controllers\API\Workspace\CompanyController;
use App\Http\Controllers\API\Workspace\BranchController;
use App\Http\Controllers\API\WorkflowController;
use Barryvdh\DomPDF\Facade\Pdf as PDF;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::post('login', [AuthController::class, 'login']);
Route::post('register', [AuthController::class, 'register']);
Route::prefix('setting')->controller(SettingController::class)->group(function () {
    Route::get('get', 'index');
    Route::post('store', 'store');
});

Route::middleware('timezone')->group(function () {
    Route::middleware(['auth:sanctum', 'verify.ip', 'maintenance', 'branch.context'])->group(function () {
        Route::post('logout', [AuthController::class, 'logout']);
        Route::get('me', [AuthController::class, 'me']);

        Route::post('/user/unlock', [AuthController::class, 'unlock']);
        Route::prefix('user')->controller(UserController::class)->group(function () {
            Route::post('/handle-favourite-plugin', 'handleFavouritePlugin');
            Route::get('/get-login-rules/{user}', 'getUserLoginRules');
            Route::post('/store-login-rule', 'storeUserLoginRule');
            Route::get('/delete-login-rule/{rule}', 'deleteLoginRule');
        });

        Route::prefix('plugin')->controller(PluginController::class)->group(function () {
            Route::get('/permitted/{user}', 'getPermittedPlugins');
        });

        Route::prefix('login-activity')->group(function () {
            Route::get('/', [LoginActivityController::class, 'index']);
        });

        Route::prefix('company')->group(function () {
            Route::get('/list/{user}', [CompanyController::class, 'companyList']);
            Route::get('/branch/list/{user}', [CompanyController::class, 'branchList']);
            Route::get('/branch/types', [CompanyController::class, 'branchTypeList']);
            Route::get('/{companyId}/branches', [BranchController::class, 'index']);
            Route::get('/', [CompanyController::class, 'index']);
            Route::post('/', [CompanyController::class, 'store']);
            Route::get('/edit/{company}', [CompanyController::class, 'edit']);
            Route::post('/update/{company}', [CompanyController::class, 'update']);
            Route::delete('/{company}', [CompanyController::class, 'destroy']);
            Route::get('/{company}', [CompanyController::class, 'show']);
        });

        Route::prefix('branch')->group(function () {
            Route::post('/store', [BranchController::class, 'store']);
            Route::get('/{branch}', [BranchController::class, 'show']);
            Route::put('/{branch}', [BranchController::class, 'update']);
            Route::delete('/{branch}', [BranchController::class, 'destroy']);
            Route::put('/{branch}/activate', [BranchController::class, 'activate']);
            Route::put('/{branch}/deactivate', [BranchController::class, 'deactivate']);
            Route::get('/types/list', [BranchController::class, 'getBranchTypes']);
        });

        Route::prefix('customer')->group(function () {
            Route::get('/', [CustomerController::class, 'index']);
            Route::post('/', [CustomerController::class, 'store']);
            Route::get('/{customer}', [CustomerController::class, 'show']);
            Route::get('/edit/{customer}', [CustomerController::class, 'edit']);
            Route::post('/update/{customer}', [CustomerController::class, 'update']);
            Route::delete('/{customer}', [CustomerController::class, 'destroy']);
            Route::post('/print', [CustomerController::class, 'printCustomers']);
            Route::post('/update-credit-limit/{customer}', [CustomerController::class, 'updateCreditLimit']);
          	Route::post('/update-data/{customer}', [CustomerController::class, 'updateCustomerData']);
            Route::get('/search-walk-in', [CustomerController::class, 'searchWalkIn']);
        });

        Route::prefix('customer-type')->group(function () {
            Route::get('/', [CustomerTypeController::class, 'index']);
            Route::post('/', [CustomerTypeController::class, 'store']);
            Route::get('/{customerType}', [CustomerTypeController::class, 'show']);
            Route::get('/edit/{customerType}', [CustomerTypeController::class, 'edit']);
            Route::post('/update/{customerType}', [CustomerTypeController::class, 'update']);
            Route::delete('/{customerType}', [CustomerTypeController::class, 'destroy']);
        });

        Route::prefix('employee')->group(function () {
            Route::get('/', [EmployeeController::class, 'index']);
            Route::post('/', [EmployeeController::class, 'store']);
            
            // New Employee and Assignment API endpoints (must be before /{user} route)
            Route::get('/active', [EmployeeController::class, 'getActiveEmployees']);
            Route::get('/quality-control', [EmployeeController::class, 'getQualityControlEmployees']);
            
            Route::get('/{user}', [EmployeeController::class, 'show']);
            Route::get('/edit/{user}', [EmployeeController::class, 'edit']);
            Route::post('/update/{employeeId}', [EmployeeController::class, 'update']);
            Route::post('/delete', [EmployeeController::class, 'destroy']);
            
            Route::delete('/{user}', [EmployeeController::class, 'delete']);
        });

        Route::prefix('vendor')->group(function () {
            Route::get('/', [VendorController::class, 'index']);
            Route::post('/', [VendorController::class, 'store']);
            Route::get('/check-name', [VendorController::class, 'checkVendorName']);
            Route::get('/{vendor}', [VendorController::class, 'show']);
            Route::get('/edit/{vendor}', [VendorController::class, 'edit']);
            Route::post('/update/{vendor}', [VendorController::class, 'update']);
            Route::post('/delete', [VendorController::class, 'destroy']);
            Route::post('/print', [VendorController::class, 'printVendors']);
        });

        Route::prefix('purchase-requisition')->group(function () {
            Route::get('/', [PurchaseRequisitionController::class, 'index']);
            Route::post('/', [PurchaseRequisitionController::class, 'store']);
            Route::get('/pending', [PurchaseRequisitionController::class, 'getPendingPurchaseRequisitions']);
            Route::get('/{purchaseRequisition}', [PurchaseRequisitionController::class, 'show']);
            Route::get('/edit/{purchaseRequisition}', [PurchaseRequisitionController::class, 'edit']);
            Route::post('/update/{purchaseRequisition}', [PurchaseRequisitionController::class, 'update']);
            Route::delete('/{purchaseRequisition}', [PurchaseRequisitionController::class, 'destroy']);
            Route::post('/by-statuses', [PurchaseRequisitionController::class, 'getPurchaseRequisitionByStatus']);
            Route::get('/items/{purchaseRequisition}', [PurchaseRequisitionController::class, 'getPurchaseRequisitionItems']);
            Route::post('/items/mark-complete', [PurchaseRequisitionController::class, 'markComplete']);
            Route::post('/print', [PurchaseRequisitionController::class, 'printPurchaseRequisitions']);
        });

        Route::prefix('product-categories')->group(function () {
            Route::get('/', [ProductCategoryController::class, 'index']);
            Route::post('/', [ProductCategoryController::class, 'store']);
            Route::post('/update/{productCategory}', [ProductCategoryController::class, 'update']);
            Route::delete('/{productCategory}', [ProductCategoryController::class, 'destroy']);
        });

        Route::prefix('asset')->group(function () {
            Route::get('/', [AssetController::class, 'index']);
            Route::post('/', [AssetController::class, 'store']);
            Route::post('/update/{asset}', [AssetController::class, 'update']);
            Route::delete('/{asset}', [AssetController::class, 'destroy']);
        });

        Route::prefix('working-shift')->group(function () {
            Route::get('/', [WorkingShiftController::class, 'index']);
            Route::post('/', [WorkingShiftController::class, 'store']);
            Route::post('/update/{asset}', [WorkingShiftController::class, 'update']);
            Route::delete('/{asset}', [WorkingShiftController::class, 'destroy']);
        });

        Route::prefix('hrm')->group(function () {
            Route::prefix('attendance-policy')->group(function () {
                Route::get('/all', [\App\Http\Controllers\API\HRM\AttendancePolicyController::class, 'index']);
                Route::post('/store', [\App\Http\Controllers\API\HRM\AttendancePolicyController::class, 'store']);
                Route::get('/show/{attendancePolicy}', [\App\Http\Controllers\API\HRM\AttendancePolicyController::class, 'show']);
                Route::post('/update/{attendancePolicy}', [\App\Http\Controllers\API\HRM\AttendancePolicyController::class, 'update']);
                Route::post('/toggle-status/{attendancePolicy}', [\App\Http\Controllers\API\HRM\AttendancePolicyController::class, 'toggleStatus']);
                Route::post('/assign-employees/{attendancePolicy}', [\App\Http\Controllers\API\HRM\AttendancePolicyController::class, 'assignEmployees']);
                Route::delete('/{attendancePolicy}', [\App\Http\Controllers\API\HRM\AttendancePolicyController::class, 'destroy']);
            });
            
            Route::prefix('attendance')->group(function () {
                Route::post('/check-policy', [AttendanceController::class, 'checkEmployeePolicy']);
                Route::post('/mark', [AttendanceController::class, 'markAttendance']);
                Route::get('/stats', [AttendanceController::class, 'getAttendanceStats']);
                Route::get('/employee/{user}', [AttendanceController::class, 'show']);
                Route::post('/store', [AttendanceController::class, 'store']);
                Route::post('/update', [AttendanceController::class, 'update']);
                Route::get('/employee-attendance', [AttendanceController::class, 'getEmployeeAttendance']);
            });
        });

        Route::prefix('units')->group(function () {
            Route::get('/', [UnitController::class, 'index']);
            Route::post('/', [UnitController::class, 'store']);
            Route::post('/update/{unit}', [UnitController::class, 'update']);
            Route::delete('/{unit}', [UnitController::class, 'destroy']);
        });

        Route::prefix('stock-alerts')->group(function () {
            Route::get('/', [App\Http\Controllers\API\Inventory\StockAlertController::class, 'index']);
        });

//    Route::apiResource('units', UnitController::class);
        Route::get('countries', [LocationController::class, 'countries']);
        Route::get('states/{countryId}', [LocationController::class, 'states']);
        Route::get('cities/{countryId}/{stateId}', [LocationController::class, 'cities']);
        Route::apiResource('vendor-type', VendorTypeController::class);
//    Route::resource('sale-orders', SaleOrderController::class);
Route::post('sale-orders/{saleOrder}/cancel', [App\Http\Controllers\API\Sale\SaleOrderController::class, 'cancel']);
        Route::get('representatives/{vendor}', [VendorController::class, 'representatives']);
        Route::apiResource('currency', CurrencyController::class);
        Route::apiResource('bank', BankController::class);


        Route::apiResource('department', DepartmentController::class);
        Route::apiResource('designation', DesignationController::class);
        Route::get('department/designations/{departmentId}', [DesignationController::class, 'getDesignationsByDepartment']);

        Route::controller(EmployeeContractController::class)->prefix('contract')->group(function () {
            Route::get('/all', 'index');
            Route::post('/store', 'store');
            Route::get('/show/{employeeContract}', 'show');
            Route::get('/edit/{employeeContract}', 'edit');
            Route::post('/update/{employeeContract}', 'update');
            Route::delete('/{employeeContract}', 'destroy');
            Route::post('/delete/{employeeContract}', 'destroy'); // Add POST delete route
        });

        Route::apiResource('tax-category', TaxCategoryController::class);
        Route::apiResource('vehicle', VehicleController::class);

        Route::prefix('bank-account')->group(function () {
            Route::get('/', [BankAccountController::class, 'index']);
            Route::post('/', [BankAccountController::class, 'store']);
            Route::get('/{bankAccount}', [BankAccountController::class, 'show']);
            Route::get('/edit/{bankAccount}', [BankAccountController::class, 'edit']);
            Route::post('/update/{bankAccount}', [BankAccountController::class, 'update']);
            Route::delete('/{bankAccount}', [BankAccountController::class, 'destroy']);
            Route::get('/by-customer/{customer}', [BankAccountController::class, 'getBankAccountsByCustomer']);
        });

        Route::prefix('local-purchase-order')->group(function () {
            Route::get('/', [LocalPurchaseOrderController::class, 'index']);
            Route::post('/', [LocalPurchaseOrderController::class, 'store']);
            Route::get('/pending', [LocalPurchaseOrderController::class, 'getPendingLocalPurchaseOrders']);
            Route::get('/{localPurchaseOrder}', [LocalPurchaseOrderController::class, 'show']);
            Route::get('/edit/{localPurchaseOrder}', [LocalPurchaseOrderController::class, 'edit']);
            Route::post('/update/{localPurchaseOrder}', [LocalPurchaseOrderController::class, 'update']);
            Route::put('/{localPurchaseOrder}', [LocalPurchaseOrderController::class, 'update']);
            Route::delete('/{localPurchaseOrder}', [LocalPurchaseOrderController::class, 'destroy']);
            Route::post('/by-statuses', [LocalPurchaseOrderController::class, 'getLocalPurchaseOrderByStatus']);
            Route::get('/by-statuses', [LocalPurchaseOrderController::class, 'getByStatuses']);
            Route::get('/items/{id}', [LocalPurchaseOrderController::class, 'getLocalPurchaseOrderItems']);
            Route::get('/items-for-vendor-bill-conversion/{id}', [LocalPurchaseOrderController::class, 'getLpoItemsForVendorBillConversion']);
            Route::post('/items/mark-complete', [LocalPurchaseOrderController::class, 'markComplete']);
            Route::post('/print', [LocalPurchaseOrderController::class, 'printLocalPurchaseOrder']);
            Route::delete('/{localPurchaseOrder}/attachments/{attachmentId}', [LocalPurchaseOrderController::class, 'deleteAttachment']);
        });

        Route::prefix('good-receive-note')->group(function () {
            Route::get('/', [GoodReceiveNoteController::class, 'index']);
            Route::post('/', [GoodReceiveNoteController::class, 'store']);
            Route::get('/{goodReceiveNote}', [GoodReceiveNoteController::class, 'show']);
            Route::get('/edit/{goodReceiveNote}', [GoodReceiveNoteController::class, 'edit']);
            Route::post('/update/{goodReceiveNote}', [GoodReceiveNoteController::class, 'update']);
            Route::delete('/{goodReceiveNote}', [GoodReceiveNoteController::class, 'destroy']);
            Route::get('/pending/{vendor}', [GoodReceiveNoteController::class, 'pendingGoodReceiveNotes']);
            Route::get('/pending-items-for-billing/{vendor}', [GoodReceiveNoteController::class, 'pendingGrnItemsForVendorBill']);
            Route::post('/print', [GoodReceiveNoteController::class, 'printGoodReceiveNotes']);
            Route::post('/convert-from-lpo', [GoodReceiveNoteController::class, 'convertFromLPO']);
//        Route::get('/items/{localPurchaseOrder}', [GoodReceiveNoteController::class, 'getPurchaseRequisitionItems']);
        });

        Route::prefix('vendor-bill')->group(function () {
            Route::get('/', [VendorBillController::class, 'index']);
            Route::post('/', [VendorBillController::class, 'store']);
            Route::get('/validate-reference', [VendorBillController::class, 'validateReference']);
            Route::get('/{vendorBill}', [VendorBillController::class, 'show']);
            Route::get('/edit/{vendorBill}', [VendorBillController::class, 'edit']);
            Route::post('/update/{vendorBill}', [VendorBillController::class, 'update']);
            Route::delete('/{vendorBill}', [VendorBillController::class, 'destroy']);
            Route::get('/pending/{vendor}', [VendorBillController::class, 'pendingVendorBills']);
            Route::post('/print', [VendorBillController::class, 'printVendorBills']);
            Route::get('/by-vendor/{vendor}', [VendorBillController::class, 'getVendorBillByVendor']);
            Route::get('/for-debit-note/by-vendor/{vendor}', [VendorBillController::class, 'getVendorBillByVendorForDebitNote']);
            Route::post('/convert-from-grn', [VendorBillController::class, 'convertFromGrn']);
            Route::post('/convert-from-lpo', [VendorBillController::class, 'convertFromLpo']);
        });

        Route::prefix('debit-note')->controller(DebitNoteController::class)->group(function () {
            Route::get('/', 'index');
            Route::post('/store', 'store');
            Route::get('show/{debitNote}', 'show');
            Route::get('/edit/{debitNote}', 'edit');
            Route::post('/update/{debitNote}', 'update');
            Route::delete('/{debitNote}', 'destroy');
            Route::post('/print', 'printDebitNotes');
        });

        Route::prefix('vendor-payment')->group(function () {
            Route::get('/', [VendorPaymentController::class, 'index']);
            Route::post('/', [VendorPaymentController::class, 'store']);
            Route::get('/{billPayment}', [VendorPaymentController::class, 'show']);
            Route::get('/edit/{billPayment}', [VendorPaymentController::class, 'edit']);
            Route::post('/update/{billPayment}', [VendorPaymentController::class, 'update']);
            Route::delete('/{billPayment}', [VendorPaymentController::class, 'destroy']);
            Route::post('/print', [VendorPaymentController::class, 'printVendorPayment']);
        });

        Route::prefix('quotation')->group(function () {
            Route::get('/', [QuotationController::class, 'index']);
            Route::post('/', [QuotationController::class, 'store']);
            Route::get('/without-sale-invoice', [QuotationController::class, 'getQuotationsWithoutSaleInvoice']);
            Route::post('/print', [QuotationController::class, 'printQuotations']);
//        Route::get('/pending', [QuotationController::class, 'pendingQuotation']);
            Route::get('/edit/{quotation}', [QuotationController::class, 'edit']);
            Route::post('/update/{quotation}', [QuotationController::class, 'update']);
            Route::delete('/{quotation}', [QuotationController::class, 'destroy']);
            Route::get('/{quotation}', [QuotationController::class, 'show']);
            Route::patch('/{quotation}/status', [QuotationController::class, 'updateStatus']);
            Route::post('/update-sale-order/{id}', [QuotationController::class, 'updateSaleOrder']);
        });
        Route::post('/quotation/pending', [QuotationController::class, 'pendingQuotation']);


        Route::prefix('delivery-note')->group(function () {
            Route::get('/', [DeliveryNoteController::class, 'index']);
            Route::post('/', [DeliveryNoteController::class, 'store']);
            Route::get('/{deliveryNote}', [DeliveryNoteController::class, 'show']);
            Route::get('/edit/{deliveryNote}', [DeliveryNoteController::class, 'edit']);
            Route::post('/update/{deliveryNote}', [DeliveryNoteController::class, 'update']);
            Route::delete('/{deliveryNote}', [DeliveryNoteController::class, 'destroy']);
            Route::post('/print', [DeliveryNoteController::class, 'printDeliveryNotes']);
        });
        Route::post('/delivery-note/pending', [DeliveryNoteController::class, 'pendingDeliveryNotes']);
        Route::post('/delivery-note/pending-for-invoice', [DeliveryNoteController::class, 'getPendingDeliveryNotesForInvoice']);
        Route::post('/delivery-note/items', [DeliveryNoteController::class, 'getDeliveryNoteItems']);
        Route::get('/delivery-note/pending-items-for-billing/{customer}', [DeliveryNoteController::class, 'pendingDeliveryNoteItemsForSaleInvoice']);

        Route::prefix('sale-invoice')->group(function () {
            Route::get('/', [SaleInvoiceController::class, 'index']);
            Route::post('/', [SaleInvoiceController::class, 'store']);
            
            // STEP 14: Formula-wise available stock for sales (must be before /{saleInvoice})
            Route::get('/available-stock', [SaleInvoiceController::class, 'getAvailableStock']);
            Route::get('/formula-stock/{formulaId}', [SaleInvoiceController::class, 'getFormulaStock']);
            
            // STEP 16: Formula-based sale item creation with FIFO allocation
            Route::post('/formula-based-item', [SaleInvoiceController::class, 'createFormulaBasedSaleItem']);
            Route::post('/check-formula-stock', [SaleInvoiceController::class, 'checkFormulaStockAvailability']);
            
            Route::get('/{saleInvoice}', [SaleInvoiceController::class, 'show']);
            Route::get('/edit/{saleInvoice}', [SaleInvoiceController::class, 'edit']);
            Route::post('/update/{saleInvoice}', [SaleInvoiceController::class, 'update']);
            Route::delete('/{saleInvoice}', [SaleInvoiceController::class, 'destroy']);
            Route::post('/print', [SaleInvoiceController::class, 'printSaleInvoices']);
            Route::get('/pending/{customer}', [SaleInvoiceController::class, 'getPendingInvoices']);
            Route::get('/by-customer/{customer}', [SaleInvoiceController::class, 'getSaleInvoicesByCustomer']);
            Route::get('/for-credit-note/by-customer/{customer}', [SaleInvoiceController::class, 'getSaleInvoicesForCreditNoteByCustomer']);
            Route::get('/for-credit-note/by-customer-name', [SaleInvoiceController::class, 'getSaleInvoicesForCreditNoteByCustomerName']);

            //convert to sale invoice from sale order
            Route::post('/convert-to-invoice-from-sale-order', [SaleInvoiceController::class, 'convertToSaleInvoice']);

        });

        Route::prefix('customer-payment')->group(function () {
            Route::get('/', [CustomerPaymentController::class, 'index']);
            Route::post('/', [CustomerPaymentController::class, 'store']);
            Route::get('/{customerPayment}', [CustomerPaymentController::class, 'show']);
            Route::get('/edit/{customerPayment}', [CustomerPaymentController::class, 'edit']);
            Route::put('/{customerPayment}', [CustomerPaymentController::class, 'update']);
            Route::post('/update/{customerPayment}', [CustomerPaymentController::class, 'update']); // Keep for backward compatibility
            Route::delete('/{customerPayment}', [CustomerPaymentController::class, 'destroy']);
            Route::post('/print', [CustomerPaymentController::class, 'printCustomerPayments']);
        });

        Route::prefix('credit-note')->group(function () {
            Route::get('/', [CreditNoteController::class, 'index']);
            Route::post('/store', [CreditNoteController::class, 'store']);
            Route::get('/show/{creditNote}', [CreditNoteController::class, 'show']);
            Route::get('/by-sale-invoice/{saleInvoiceId}', [CreditNoteController::class, 'getByCreditNoteBySaleInvoice']);
            Route::post('/print', [CreditNoteController::class, 'printCreditNotes']);
            Route::post('/update/{creditNote}', [CreditNoteController::class, 'update']);
        });

        Route::prefix('payment-method')->group(function () {
            Route::get('/', [PaymentMethodController::class, 'index']);
            Route::post('/', [PaymentMethodController::class, 'store']);
            Route::get('/{paymentMethod}', [PaymentMethodController::class, 'show']);
            Route::get('/edit/{paymentMethod}', [PaymentMethodController::class, 'edit']);
            Route::post('/update/{paymentMethod}', [PaymentMethodController::class, 'update']);
            Route::delete('/{paymentMethod}', [PaymentMethodController::class, 'destroy']);
        });

        Route::post('subjects', function (Request $request) {
            $subjectType = $request->subjectType;
            $subjectInstance = new $subjectType;
            return response()->json([
                'success' => true,
                'message' => 'Subjects fetched successfully',
                'data' => $subjectInstance->get()
            ]);
        });


        Route::prefix('general-payment-voucher')->group(function () {
            Route::get('/', [GeneralPaymentVoucherController::class, 'index']);
            Route::post('/store', [GeneralPaymentVoucherController::class, 'store']);
            Route::get('/show/{generalPaymentVoucher}', [GeneralPaymentVoucherController::class, 'show']);
            Route::get('/edit/{generalPaymentVoucher}', [GeneralPaymentVoucherController::class, 'edit']);
            Route::post('/update/{generalPaymentVoucher}', [GeneralPaymentVoucherController::class, 'update']);
            Route::delete('/{generalPaymentVoucher}', [GeneralPaymentVoucherController::class, 'destroy']);
            Route::post('/print', [GeneralPaymentVoucherController::class, 'printGeneralPaymentVoucher']);
        });

        Route::prefix('general-receipt-voucher')->group(function () {
            Route::get('/', [GeneralReceiptVoucherController::class, 'index']);
            Route::post('/', [GeneralReceiptVoucherController::class, 'store']);
            Route::get('/{generalReceiptVoucher}', [GeneralReceiptVoucherController::class, 'show']);
            Route::get('/edit/{generalReceiptVoucher}', [GeneralReceiptVoucherController::class, 'edit']);
            Route::post('/update/{generalReceiptVoucher}', [GeneralReceiptVoucherController::class, 'update']);
            Route::delete('/{generalReceiptVoucher}', [GeneralReceiptVoucherController::class, 'destroy']);
        });

        
        Route::prefix('expense')->group(function () {
            Route::get('/', [ExpenseController::class, 'index']);
            Route::post('/', [ExpenseController::class, 'store']);
            Route::get('/{expense}', [ExpenseController::class, 'show']);
            Route::get('/edit/{expense}', [ExpenseController::class, 'edit']);
            Route::post('/update/{expense}', [ExpenseController::class, 'update']);
            Route::delete('/{expense}', [ExpenseController::class, 'destroy']);
        });


        // Finance Routes
Route::prefix('finance')->group(function () {
            Route::controller(InternalTransferController::class)->group(function () {
                Route::get('/', 'index');
                Route::post('/store', 'store');
                Route::get('/show/{internalTransfer}', 'show');
                Route::get('/edit/{internalTransfer}', 'edit');
                Route::post('/update/{internalTransfer}', 'update');
                Route::delete('/{internalTransfer}', 'destroy');
            });
        });

        Route::prefix('account/types')->group(function () {
            Route::get('/', [AccountTypeController::class, 'index']);
            Route::post('/store', [AccountTypeController::class, 'store']);
            Route::get('/{accountType}', [AccountTypeController::class, 'show']);
            Route::post('/update/{accountType}', [AccountTypeController::class, 'update']);
            Route::delete('/{accountType}', [AccountTypeController::class, 'destroy']);
        });

        Route::prefix('account')->group(function () {
            Route::get('/', [AccountController::class, 'index']);
            Route::post('/', [AccountController::class, 'store']);
            Route::get('/{account}', [AccountController::class, 'show']);
            Route::get('/edit/{account}', [AccountController::class, 'edit']);
            Route::post('/update/{account}', [AccountController::class, 'update']);
            Route::delete('/{account}', [AccountController::class, 'destroy']);
            Route::post('/types', [AccountController::class, 'accountTypeList']);
            Route::post('/list', [AccountController::class, 'accountListByParent']);
            Route::post('/general-journal', [AccountController::class, 'getGeneralJournal']);
            Route::get('/configurations/all', [AccountController::class, 'getConfiguration']);
            Route::post('/configurations/store', [AccountController::class, 'storeConfiguration']);
            Route::post('/by-category', [AccountController::class, 'accountsByCategory']);
            Route::get('/leaf-accounts/{code}', [AccountController::class, 'getLeafAccounts']);
            Route::get('/payment-accounts', [AccountController::class, 'getPaymentAccounts']);
            Route::post('/check-balance', [AccountController::class, 'checkBalance']);
        });

        Route::prefix('account-transaction')->group(function () {
            Route::get('/', [AccountTransactionController::class, 'index']);
            Route::post('/', [AccountTransactionController::class, 'store']);
            Route::get('/{accountTransaction}', [AccountTransactionController::class, 'show']);
            Route::get('/edit/{accountTransaction}', [AccountTransactionController::class, 'edit']);
            Route::post('/update/{accountTransaction}', [AccountTransactionController::class, 'update']);
            Route::delete('/{accountTransaction}', [AccountTransactionController::class, 'destroy']);
            Route::post('/by-account', [AccountTransactionController::class, 'getTransactionByAccount']);
        });

        Route::prefix('expense')->group(function () {
            Route::get('/', [ExpenseController::class, 'index']);
            Route::post('/', [ExpenseController::class, 'store']);
            Route::get('/{expense}', [ExpenseController::class, 'show']);
            Route::get('/edit/{expense}', [ExpenseController::class, 'edit']);
            Route::post('/update/{expense}', [ExpenseController::class, 'update']);
            Route::delete('/{expense}', [ExpenseController::class, 'destroy']);
        });


        // Finance Routes
//        Route::prefix('finance')->group(function () {
//            Route::controller(InternalTransferController::class)->group(function () {
//                Route::get('/', 'index');
//                Route::post('/store', 'store');
//                Route::get('/show/{internalTransfer}', 'show');
//                Route::get('/edit/{internalTransfer}', 'edit');
//                Route::post('/update/{internalTransfer}', 'update');
//                Route::delete('/{internalTransfer}', 'destroy');
//            });
//        });
        // Project Routes
//        Route::prefix('project')->group(function () {
//            Route::controller(ProjectController::class)->group(function () {
//                Route::get('/', 'index');
//                Route::post('/store', 'store');
//                Route::get('/show/{project}', 'show');
//                Route::get('/edit/{project}', 'edit');
//                Route::post('/update/{project}', 'update');
//                Route::delete('/{project}', 'destroy');
//            });
//
//            Route::controller(ProjectTypeController::class)->prefix('type')->group(function () {
//                Route::get('/', 'index');
//                Route::post('/store', 'store');
//                Route::get('/show/{projectType}', 'show');
//                Route::get('/edit/{projectType}', 'edit');
//                Route::post('/update/{projectType}', 'update');
//                Route::delete('/{projectType}', 'destroy');
//            });
//
//            Route::prefix('client')->group(function () {
//                Route::controller(ClientController::class)->group(function () {
//                    Route::get('/', 'index');
//                    Route::post('/store', 'store');
//                    Route::get('/show/{client}', 'show');
//                    Route::get('/edit/{client}', 'edit');
//                    Route::post('/update/{client}', 'update');
//                    Route::delete('/{client}', 'destroy');
//                });
//
//                Route::controller(ClientTypeController::class)->prefix('type')->group(function () {
//                    Route::get('/', 'index');
//                    Route::post('/store', 'store');
//                    Route::get('/show/{clientType}', 'show');
//                    Route::get('/edit/{clientType}', 'edit');
//                    Route::post('/update/{clientType}', 'update');
//                    Route::delete('/{clientType}', 'destroy');
//                });
//            });
//
//            Route::prefix('bill-of-quantity')->group(function () {
//                Route::controller(BillOfQuantityController::class)->group(function () {
//                    Route::get('/', 'index');
//                    Route::post('/store', 'store');
//                    Route::get('/show/{billOfQuantity}', 'show');
//                    Route::get('/edit/{billOfQuantity}', 'edit');
//                    Route::post('/update/{billOfQuantity}', 'update');
//                    Route::delete('/{billOfQuantity}', 'destroy');
//                });
//
//                Route::controller(BillOfQuantityItemTypeController::class)->prefix('item-type')->group(function () {
//                    Route::get('/', 'index');
//                    Route::post('/store', 'store');
//                    Route::get('/show/{billOfQuantityItemType}', 'show');
//                    Route::get('/edit/{billOfQuantityItemType}', 'edit');
//                    Route::post('/update/{billOfQuantityItemType}', 'update');
//                    Route::delete('/{billOfQuantityItemType}', 'destroy');
//                });
//            });
//
//
//            Route::controller(ConsultantController::class)->prefix('consultant')->group(function () {
//                Route::get('/', 'index');
//                Route::post('/store', 'store');
//                Route::get('/show/{consultant}', 'show');
//                Route::get('/edit/{consultant}', 'edit');
//                Route::post('/update/{consultant}', 'update');
//                Route::delete('/{consultant}', 'destroy');
//            });
//        });

//        Route::prefix('hrm')->group(function () {
//            Route::controller(HolidayController::class)->prefix('holiday')->group(function () {
//                Route::get('/', 'index');
//                Route::post('/store', 'store');
//                Route::get('/{holiday}', 'show');
//                Route::get('/edit/{holiday}', 'edit');
//                Route::post('/update/{holiday}', 'update');
//                Route::delete('/{holiday}', 'destroy');
//            });
//
//            Route::controller(EmployeeLoanController::class)->prefix('employee-loan')->group(function () {
//                Route::get('/', 'index');
//                Route::post('/store', 'store');
//                Route::get('/{employeeLoan}', 'show');
//                Route::get('/edit/{employeeLoan}', 'edit');
//                Route::post('/update/{employeeLoan}', 'update');
//                Route::delete('/{employeeLoan}', 'destroy');
//            });
//
//            Route::controller(LeaveTypeController::class)->prefix('leave-type')->group(function () {
//                Route::get('/', 'index');
//                Route::post('/store', 'store');
//                Route::get('/{leaveType}', 'show');
//                Route::get('/edit/{leaveType}', 'edit');
//                Route::post('/update/{leaveType}', 'update');
//                Route::delete('/{leaveType}', 'destroy');
//            });
//
//            Route::controller(PayrollPeriodController::class)->prefix('payroll-period')->group(function () {
//                Route::get('/', 'index');
//                Route::post('/store', 'store');
//                Route::get('/{payrollPeriod}', 'show');
//                Route::get('/edit/{payrollPeriod}', 'edit');
//                Route::post('/update/{payrollPeriod}', 'update');
//                Route::delete('/{payrollPeriod}', 'destroy');
//            });
//
//            Route::controller(SalaryComponentController::class)->prefix('salary-component')->group(function () {
//                Route::get('/', 'index');
//                Route::post('/store', 'store');
//                Route::get('/{salaryComponent}', 'show');
//                Route::get('/edit/{salaryComponent}', 'edit');
//                Route::post('/update/{salaryComponent}', 'update');
//                Route::delete('/{salaryComponent}', 'destroy');
//            });
//        });

//        Route::prefix('reports')->group(function () {
//            Route::post('raw-products', [ReportController::class, 'rawProductStock']);
//            Route::post('finish-goods', [ReportController::class, 'finishGoodsStock']);
//            Route::get('stock-report', [ReportController::class, 'stockReport']);
//            Route::post('sales', [ReportController::class, 'salesReport']);
//            Route::post('purchase-report', [ReportController::class, 'purchaseReport']);
//            Route::post('expense-report', [ReportController::class, 'expenseReport']);
//            Route::post('income-report', [ReportController::class, 'incomeReport']);
//            Route::post('vendor-account', [ReportController::class, 'vendorAccountReport']);
//            Route::post('vendor-statement', [ReportController::class, 'vendorStatementReport']);
//            Route::post('customer-account', [ReportController::class, 'customerAccountReport']);
//            Route::post('customer-statement', [ReportController::class, 'customerStatementReport']);
//            Route::get('trial-balance-sheet', [ReportController::class, 'getTrialBalanceSheet']);
//        });

        Route::prefix('menu')->group(function () {
            Route::get('permitted', [MenuController::class, 'getMenus']);
//            Route::post('by-plugin', [MenuController::class, 'getMenus']);
        });

        Route::get('generate-code/{type}', function ($type) {
            return response()->json([
                'success' => true,
                'message' => 'Code generated successfully',
                'data' => generateCode($type)
            ]);
        });

        // Get existing pipeline code for validation
        Route::get('pipeline-code/{code}', function ($code) {
            $exists = \App\Models\Pipeline::where('code', $code)->exists();
            return response()->json([
                'success' => true,
                'data' => ['exists' => $exists]
            ]);
        });

        Route::prefix('permission')->controller(PermissionController::class)->group(function () {
            Route::post('by-employee', 'getPermission');
            Route::post('roles', 'getRoles');
            Route::post('plugin-categories', 'getPluginCategories');
            Route::post('plugins', 'getPlugins');
            Route::post('menus', 'getMenus');
            Route::post('menu-actions', 'getMenuActions');
            Route::post('update-permission', 'updateUserPermission');
        });

        /* Helpdesk Routes */
//        Route::prefix('helpdesk')->group(function () {
//            Route::prefix('received-call')->controller(ReceivedCallController::class)->group(function () {
//                Route::get('/', 'index');
//                Route::post('/store', 'store');
//                Route::get('/{receivedCall}', 'show');
//                Route::get('/edit/{receivedCall}', 'edit');
//                Route::post('/update/{receivedCall}', 'update');
//                Route::delete('/{receivedCall}', 'destroy');
//                Route::post('/update/status/{receivedCall}', 'updateStatus');
//                Route::post('/assign/{receivedCall}', 'assign');
//            });
//
//            Route::prefix('visitor')->controller(VisitorController::class)->group(function () {
//                Route::get('/', 'index');
//                Route::post('/store', 'store');
//                Route::get('/{visitor}', 'show');
//                Route::get('/edit/{visitor}', 'edit');
//                Route::post('/update/{visitor}', 'update');
//                Route::delete('/{visitor}', 'destroy');
//                Route::post('/update/status/{visitor}', 'updateStatus');
//                Route::post('/assign/{visitor}', 'assign');
//            });
//        });

//        Route::prefix('dashboard')->group(function () {
//            Route::prefix('finance')->controller(FinanceDashboard::class)->group(function () {
//
//            });
//
//            Route::prefix('purchase')->controller(PurchaseDashboard::class)->group(function () {
//
//            });
//
//            Route::prefix('sale')->controller(SaleDashboard::class)->group(function () {
//
//            });
//
//            Route::prefix('manufacturing')->controller(ManufacturingDashboard::class)->group(function () {
//
//            });
//
//            Route::prefix('project')->controller(ProjectDashboard::class)->group(function () {
//
//            });
//
//            Route::prefix('hrm')->controller(HRMDashboard::class)->group(function () {
//
//            });
//
//            Route::prefix('workspace')->controller(WorkspaceDashboard::class)->group(function () {
//
//            });
//
//            Route::prefix('inventory')->controller(InventoryDashboard::class)->group(function () {
////                Route::post('statistics', 'getStatistics');
////                Route::post('chart', 'getChartValues');
////                Route::get('recent-purchases', 'getRecentPurchases');
//            });
//
//            Route::prefix('helpdesk')->controller(HelpdeskDashboard::class)->group(function () {
//
//            });
//        });

        Route::apiResource('permission', PermissionController::class);
//    Route::get('permission/user/{userId}', [PermissionController::class, 'getPermissionsByUserId']);
        Route::post('permissions', [PermissionController::class, 'getPermission']);
        Route::apiResource('module', ModuleController::class);
        Route::apiResource('menu', MenuController::class);
        Route::apiResource('page-section', PageSectionController::class);
        Route::apiResource('necessary-service', NecessaryServiceController::class);

        // Pipeline Management Routes
        Route::get('pipelines/active', [\App\Http\Controllers\API\PipelineController::class, 'active']);
        Route::get('pipelines/by-model/{model}', [\App\Http\Controllers\API\PipelineController::class, 'byModel']);
        Route::get('pipelines/{id}/stages', [\App\Http\Controllers\API\PipelineController::class, 'stages']);
        Route::post('pipelines/{id}/duplicate', [\App\Http\Controllers\API\PipelineController::class, 'duplicate']);
        Route::apiResource('pipelines', \App\Http\Controllers\API\PipelineController::class);
        
        Route::apiResource('pipeline-stages', \App\Http\Controllers\API\PipelineStageController::class);

        // Pipeline Transition Routes
        Route::prefix('pipelines')->group(function () {
            Route::get('/{pipeline}/transition-rules', [\App\Http\Controllers\API\PipelineTransitionController::class, 'getTransitionRules']);
            Route::post('/{pipeline}/transition-rules', [\App\Http\Controllers\API\PipelineTransitionController::class, 'saveTransitionRules']);
            Route::get('/{pipeline}/stages/{currentStage}/allowed-transitions', [\App\Http\Controllers\API\PipelineTransitionController::class, 'getAllowedTransitions']);
        });
        
        Route::post('/productions/{production}/validate-transition', [\App\Http\Controllers\API\PipelineTransitionController::class, 'validateTransition']);

        Route::get('permission/types', function () {
            return permissionTypes();
        });

        Route::get('asset/get/statuses', function () {
            return response()->json([
                'success' => true,
                'message' => 'Asset statuses',
                'data' => AssetStatusEnum::cases()
            ]);
        });

        Route::get('getUpdatedTransactionCode', function () {
            return generateCode('account_transaction')['account_transaction'];
        });

        Route::get('latest-record/{type}', function ($type) {
            switch ($type) {
                case 'raw-product':
                    $record = \App\Models\Inventory\RawProduct::query()->latest()->first();
                    break;
                case 'production':
                    $record = \App\Models\Manufacturing\Production::query()->latest()->first();
                    break;
                case 'filling':
                    $record = \App\Models\Manufacturing\Filling::query()->latest()->first();
                    break;
                case 'good-receive-note':
                    $record = \App\Models\Purchase\GoodReceiveNote::query()->latest()->first();
                    break;
                case 'vendor-bill':
                    $record = \App\Models\Purchase\VendorBill::query()->latest()->first();
                    break;
                case 'delivery-note':
                    $record = \App\Models\Sale\DeliveryNote::query()->latest()->first();
                    break;
                case 'sale-invoice':
                    $record = \App\Models\Sale\SaleInvoice::query()->latest()->first();
                    break;
                case 'vendor-bill-payments':
                    $record = \App\Models\Purchase\VendorPayment::query()->latest()->first();
                    break;
                case 'customer-payments':
                    $record = \App\Models\Sale\CustomerPayment::query()->latest()->first();
                    break;
                default:
                    return response()->json([
                        'success' => false,
                        'message' => 'Data type is not correct',
                    ]);
            }

            return response()->json([
                'success' => true,
                'message' => 'Asset statuses',
                'data' => $record
            ]);
        });

        
        // New Pipeline and Stage API endpoints
        Route::get('/pipelines-stages/production', [ProductionController::class, 'getProductionPipelinesForModel']);
        
        // Production Reserve System
        Route::post('/productions/calculate-reserves', [ProductionController::class, 'calculateProductionReserves']);
        
        // Production Status Update with Strict Validation (Step 8)
        Route::post('/productions/{id}/update-status-validated', [ProductionController::class, 'updateProductionStatusValidated']);
        
       Route::get('/productions/{id}/current-stage', [ProductionController::class, 'getCurrentStage']);
        Route::get('/productions/{id}/next-stages', [ProductionController::class, 'getNextStages']);
        Route::get('/productions/{id}/pipeline-stages', [ProductionController::class, 'getPipelineStages']);
        Route::get('/productions/{id}/allowed-statuses', [ProductionController::class, 'getAllowedStatuses']);
        Route::post('/productions/{id}/update-status', [ProductionController::class, 'updateProductionStatus']);
        Route::get('/productions/{id}/materials', [ProductionController::class, 'getProductionMaterials']);
        Route::get('/productions/{id}/consumed-items', [ProductionController::class, 'getConsumedItems']);
        Route::get('/productions/{id}/consumption', [ProductionController::class, 'getProductionConsumption']);
        Route::get('/materials/{id}/stock-quantity', [ProductionController::class, 'getMaterialStockQuantity']);
        Route::get('/productions/{production}/stock-transactions', [ProductionController::class, 'getStockTransactions']);
        Route::get('/productions/{production}/stock-movements', [ProductionController::class, 'getStockTransactions']);

        // New Status and Workflow API endpoints
        Route::prefix('workflow')->controller(WorkflowController::class)->group(function () {
            Route::get('/statuses', 'getWorkflowStatuses');
            Route::post('/{id}/update-status', 'updateProductionStatus');
            Route::post('/productions/update-status', 'updateProductionStatusWithFilling'); // Enhanced version with filling stage support
            Route::get('/{id}/materials', 'getProductionMaterials');
            Route::post('/{id}/consume-materials', 'consumeMaterials');
            Route::get('/reverse-status/{id}', 'checkReverseStatus');
            Route::post('/assign', 'assignWorkflow');
            Route::post('/{id}/complete', 'completeWorkflow');
            Route::post('/validate-consumption', 'validateConsumption');
        });

        // Admin routes (Policy & Permission management)
        // require __DIR__ . '/api/admin.php';
    });
});

Route::post('add-new-menu', [MenuController::class, 'addNewMenus']);
Route::get('test/product-valuation/{id}', function ($id) {
    return response()->json([
        'success' => true,
        'message' => 'Asset statuses',
        'data' => getValuatedUnitPrice($id)
    ]);
});

Route::post('generate-pdf', function (Request $request) {
    $htmlContent = "
    <html lang=\"en\">
      <head>
        <style>
          body { font-family: Arial, sans-serif; }
          .styled-div { background-color: #f0f0f0; padding: 20px; margin: 10px 0; border-radius: 8px; }
        </style>
        <title>Report</title>
      </head>
      <body>
        " . $request->getContent() . "
      </body>
    </html>
    ";

    // Load the HTML content into DOMPDF.
    $pdf = PDF::loadHTML($htmlContent);

    // Stream the PDF back to the client.
    return $pdf->download();
});

// System Configuration Profile Routes
Route::middleware(['auth:sanctum'])->group(function () {
    require_once __DIR__ . '/api/system-configuration-profile.php';
});