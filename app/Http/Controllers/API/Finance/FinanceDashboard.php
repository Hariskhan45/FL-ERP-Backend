<?php

namespace App\Http\Controllers\API\Finance;

use App\Http\Controllers\API\BaseAPIController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\API\Finance\AccountController;
use App\Models\Finance\AccountType;
use Illuminate\Http\Request;

class FinanceDashboard extends BaseAPIController
{
    public function getReceivablePayable(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {

            },
            'Receivables and payable fetch successfully',
            'Receivables and payable failed to fetch'
        );
    }

    public function getAccountsTotals(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {
                $accountTypes = AccountType::with('accounts')->get();
                $accountTypesArray = $accountTypes->toArray();
                $accountController = new AccountController();

                $accountTypesStatistics = [];
                foreach ($accountTypesArray as &$accountType) {
                    dd($accountController->calculateTotalsWithTransactions($accountType['accounts']));
                    $accountTypesStatistics[] = [
                        'debit' => $accountController->calculateTotalsForAccountType($accountType['accounts'])['debit'],
                        'credit' => $accountController->calculateTotalsForAccountType($accountType['accounts'])['credit'],
                        'balance' => $accountController->calculateTotalsForAccountType($accountType['accounts'])['balance'],
                    ];
                }

                dd($accountTypesStatistics);

                return $accountTypesStatistics;
            },
            'Accounts total fetch successfully',
            'Accounts total failed to fetch'
        );
    }

    public function getCashFlowChart(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {

            },
            'Cash flow chart data fetch successfully',
            'Cash flow chart data failed to fetch'
        );
    }

    public function getRecentTransactions(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {

            },
            'Recent transactions fetch successfully',
            'Recent transactions failed to fetch'
        );
    }
}
