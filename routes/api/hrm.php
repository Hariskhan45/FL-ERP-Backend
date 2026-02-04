<?php

use App\Http\Controllers\API\HRM\AttendanceController;
use App\Http\Controllers\API\HRM\AttendancePolicyController;
use App\Http\Controllers\API\HRM\EmployeeAdvanceSalaryController;
use App\Http\Controllers\API\HRM\EmployeeCommissionController;
use App\Http\Controllers\API\HRM\EmployeeContractController;
use App\Http\Controllers\API\HRM\EmployeeDocumentController;
use App\Http\Controllers\API\HRM\EmployeeLeaveController;
use App\Http\Controllers\API\HRM\EmployeeLoanController;
use App\Http\Controllers\API\HRM\HolidayController;
use App\Http\Controllers\API\HRM\HRMDashboard;
use App\Http\Controllers\API\HRM\LeaveTypeController;
use App\Http\Controllers\API\HRM\PayrollPeriodController;
use App\Http\Controllers\API\HRM\PayrollController;
use App\Http\Controllers\API\HRM\SalaryComponentController;
use App\Http\Controllers\API\HRM\WorkRosterController;
use App\Http\Controllers\API\HRM\WorkingShiftController;
use App\Models\HRM\EmployeeAttendance;
use Illuminate\Support\Facades\Route;

Route::middleware('timezone')->group(function () {
    Route::middleware(['auth:sanctum', 'verify.ip', 'maintenance'])->group(function () {

        Route::prefix('dashboard')->controller(HRMDashboard::class)->group(function () {
            Route::get('statistics', 'getStatistics');
        });

        Route::controller(EmployeeDocumentController::class)->prefix('holiday')->group(function () {
            Route::get('/all', 'index');
            Route::post('/store', 'store');
            Route::get('/show/{employeeDocument}', 'show');
            Route::get('/edit/{employeeDocument}', 'edit');
            Route::post('/update/{employeeDocument}', 'update');
            Route::delete('/{employeeDocument}', 'destroy');
        });

        Route::controller(HolidayController::class)->prefix('holiday')->group(function () {
            Route::get('/all', 'index');
            Route::post('/store', 'store');
            Route::get('/show/{holiday}', 'show');
            Route::get('/edit/{holiday}', 'edit');
            Route::post('/update/{holiday}', 'update');
            Route::delete('/{holiday}', 'destroy');
        });

        Route::controller(EmployeeLoanController::class)->prefix('employee-loan')->group(function () {
            Route::get('/all', 'index');
            Route::post('/store', 'store');
            Route::get('/show/{employeeLoan}', 'show');
            Route::get('/edit/{employeeLoan}', 'edit');
            Route::post('/update/{employeeLoan}', 'update');
            Route::delete('/{employeeLoan}', 'destroy');
            Route::post('/update-status/{employeeLoan}', 'updateEmployeeLoanStatus');
        });

        Route::controller(EmployeeCommissionController::class)->prefix('employee-commission')->group(function () {
            Route::get('/all', 'index');
            Route::post('/store', 'store');
            Route::get('/show/{employeeCommission}', 'show');
            Route::get('/edit/{employeeCommission}', 'edit');
            Route::post('/update/{employeeCommission}', 'update');
            Route::delete('/{employeeCommission}', 'destroy');
            Route::post('/update-status/{employeeCommission}', 'updateEmployeeCommissionStatus');
        });

        Route::controller(EmployeeContractController::class)->prefix('contract')->group(function () {
            Route::get('/all', 'index');
            Route::post('/store', 'store');
            Route::get('/show/{employeeContract}', 'show');
            Route::get('/edit/{employeeContract}', 'edit');
            Route::post('/update/{employeeContract}', 'update');
            Route::delete('/{employeeContract}', 'destroy');
        });

        Route::controller(LeaveTypeController::class)->prefix('leave-type')->group(function () {
            Route::get('/all', 'index');
            Route::post('/store', 'store');
            Route::get('/show/{leaveType}', 'show');
            Route::get('/edit/{leaveType}', 'edit');
            Route::post('/update/{leaveType}', 'update');
            Route::delete('/{leaveType}', 'destroy');
        });

        Route::controller(PayrollPeriodController::class)->prefix('payroll-period')->group(function () {
            Route::get('/all', 'index');
            Route::post('/store', 'store');
            Route::get('/show/{payrollPeriodId}', 'show');
            Route::get('/edit/{payrollPeriodId}', 'edit');
            Route::post('/update/{payrollPeriodId}', 'update');
            Route::delete('/{payrollPeriodId}', 'destroy');
        });

        Route::controller(SalaryComponentController::class)->prefix('salary-component')->group(function () {
            Route::get('/all', 'index');
            Route::post('/store', 'store');
            Route::get('/show/{salaryComponent}', 'show');
            Route::get('/edit/{salaryComponent}', 'edit');
            Route::post('/update/{salaryComponent}', 'update');
            Route::delete('/delete', 'bulkDestroy');
            Route::delete('/{salaryComponent}', 'destroy');
        });

        Route::controller(AttendanceController::class)->prefix('attendance')->group(function () {
            Route::get('/all', 'index');
            Route::post('/store', 'store');
            Route::get('/show/{salaryComponent}', 'show');
            Route::get('/edit/{salaryComponent}', 'edit');
            Route::post('/update/{salaryComponent}', 'update');
            Route::delete('/{salaryComponent}', 'destroy');
            Route::get('/employees/for-attendance', 'getEmployeesForAttendance');
            Route::post('/update-attendance', 'updateAttendance');
            Route::post('/employee-attendance', 'getEmployeeAttendance');
            
            // New attendance routes as per requirements
            Route::get('/employee/{userId}/policy-check', 'checkEmployeePolicy');
            Route::post('/check-policy', 'checkEmployeePolicy'); // Frontend compatibility
            Route::post('/mark', 'markAttendance');
            Route::post('/stats', 'getAttendanceStats');
            Route::post('/employee/{userId}/history', 'getEmployeeAttendanceHistory');
            Route::get('/history', 'getEmployeeAttendanceHistory'); // Frontend compatibility
            // Verify shift window for a user and date
            Route::post('/verify-shift', 'verifyShiftWindow');
            Route::get('/employee/{userId}/shift', 'verifyShiftWindow'); // Frontend compatibility
        });

        Route::controller(AttendancePolicyController::class)->prefix('attendance-policy')->group(function () {
            Route::get('/all', 'index');
            Route::post('/store', 'store');
            Route::get('/show/{attendancePolicy}', 'show')->where('attendancePolicy', '[0-9]+');
            Route::get('/edit/{attendancePolicy}', 'edit')->where('attendancePolicy', '[0-9]+');
            Route::post('/update/{attendancePolicy}', 'update')->where('attendancePolicy', '[0-9]+');
            Route::delete('/{attendancePolicy}', 'destroy')->where('attendancePolicy', '[0-9]+');
            Route::post('/toggle-status/{attendancePolicy}', 'toggleStatus')->where('attendancePolicy', '[0-9]+');
            Route::post('/assign-employees/{attendancePolicy}', 'assignEmployees')->where('attendancePolicy', '[0-9]+');
        });

        Route::controller(EmployeeLeaveController::class)->prefix('employee-leave')->group(function () {
            Route::get('/all', 'index');
            // Options endpoint to fetch selectable data (e.g., leave types)
            Route::get('/options', 'options');
            Route::post('/store', 'store');
            Route::get('/show/{employeeLeave}', 'show');
            Route::get('/edit/{employeeLeave}', 'edit');
            Route::post('/update/{employeeLeave}', 'update');
            Route::delete('/{employeeLeave}', 'destroy');
            Route::post('/update-status/{employeeLeave}', 'updateEmployeeLeaveStatus');
        });

        Route::controller(EmployeeAdvanceSalaryController::class)->prefix('employee-advance-salary')->group(function () {
            Route::get('/all', 'index');
            Route::post('/store', 'store');
            Route::get('/show/{employeeAdvanceSalary}', 'show');
            Route::get('/edit/{employeeAdvanceSalary}', 'edit');
            Route::post('/update/{employeeAdvanceSalary}', 'update');
            Route::delete('/{employeeAdvanceSalary}', 'destroy');
            Route::post('/update-status/{employeeAdvanceSalary}', 'updateEmployeeAdvanceSalaryStatus');
        });

        Route::controller(WorkingShiftController::class)->prefix('timesheet')->group(function () {
            Route::get('/all', 'index');
            Route::post('/store', 'store');
            Route::get('/show/{workingShift}', 'show');
            Route::get('/edit/{workingShift}', 'edit');
            Route::post('/update/{workingShift}', 'update');
            Route::delete('/{workingShift}', 'destroy');
        });
        Route::controller(WorkRosterController::class)->prefix('workroaster')->group(function () {
            Route::get('/all', 'index');
            Route::post('/store', 'store');
            Route::get('/show/{workRoster}', 'show');
            Route::get('/edit/{workRoster}', 'edit');
            Route::post('/update/{workRoster}', 'update');
            Route::delete('/{workRoster}', 'destroy');
        });

        Route::controller(PayrollController::class)->prefix('payroll')->group(function () {
            Route::get('/all', 'index');
            Route::post('/store', 'store');
            Route::get('/show/{payrollRecord}', 'show');
            Route::get('/edit/{payrollRecord}', 'edit');
            Route::post('/update/{payrollRecord}', 'update');
            Route::delete('/{payrollRecord}', 'destroy');
            Route::post('/generate', 'generatePayroll');
            Route::post('/generate-single', 'generateSingleEmployeePayroll');
            Route::post('/records', 'getPayrollRecords');
            Route::post('/calculate-defaults', 'employeeComponent');
            Route::post('/check-contract', 'checkEmployeeContract');
            
            // Status management routes
            Route::post('/{payrollRecord}/update-status', 'updateStatus');
            Route::post('/bulk-update-status', 'bulkUpdateStatus');
            Route::get('/status-statistics', 'getStatusStatistics');
        });
    });
});
