<?php

namespace Database\Seeders;

use App\Models\Purchase\PurchaseRequisitionStatus;
use Illuminate\Database\Seeder;

class PurchaseRequisitionStatusSeeder extends Seeder
{
    /**
     * Seed the user's database.
     */
    public function run(): void
    {
        PurchaseRequisitionStatus::query()->insert([
            [
                'name' => 'Draft',
                'description' => 'Purchase requisition is in draft state'
            ],
            [
                'name' => 'Pending',
                'description' => 'Purchase requisition is pending for approval'
            ],
            [
                'name' => 'Approved',
                'description' => 'Purchase requisition is approved'
            ],
            [
                'name' => 'Rejected',
                'description' => 'Purchase requisition is rejected'
            ],
            [
                'name' => 'Cancelled',
                'description' => 'Purchase requisition is cancelled'
            ],
        ]);
    }
}
