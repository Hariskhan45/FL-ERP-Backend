<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\Inventory\RawProduct;
use App\Models\Warehouse\ProductStock;
use App\Models\Inventory\RawProductCategory;
use App\Models\Inventory\Unit;

class PackingMaterialSeeder extends Seeder
{
    /**
     * Run the database seeder for packing materials (Task 13).
     * Seeds sample packing materials with stock data.
     */
    public function run(): void
    {
        // Get or create packing material category
        $packingCategory = RawProductCategory::firstOrCreate(
            ['code' => 'PKG'],
            [
                'name' => 'Packaging Materials',
                'description' => 'Materials used for packing finished goods',
                'created_by' => 1,
            ]
        );

        // Get unit (assuming kg unit exists)
        $kgUnit = Unit::where('name', 'kg')->orWhere('name', 'KG')->first();
        if (!$kgUnit) {
            $kgUnit = Unit::create(['name' => 'kg', 'symbol' => 'kg']);
        }

        // Sample packing materials data
        $packingMaterials = [
            [
                'item_code' => 'RM-PKG-0001',
                'title' => 'Drum',
                'capacity' => 2, // 2 kg capacity
                'capacity_unit' => 'kg',
                'unit_price' => 4, // Rs 4 per drum
                'stock_quantity' => 100, // 100 drums available
            ],
            [
                'item_code' => 'RM-PKG-0002',
                'title' => 'Gallon',
                'capacity' => 5, // 5 kg capacity
                'capacity_unit' => 'kg',
                'unit_price' => 10, // Rs 10 per gallon
                'stock_quantity' => 50, // 50 gallons available
            ],
            [
                'item_code' => 'RM-PKG-0003',
                'title' => 'Small Bag',
                'capacity' => 1, // 1 kg capacity
                'capacity_unit' => 'kg',
                'unit_price' => 2, // Rs 2 per bag
                'stock_quantity' => 200, // 200 bags available
            ],
            [
                'item_code' => 'RM-PKG-0004',
                'title' => 'Large Container',
                'capacity' => 10, // 10 kg capacity
                'capacity_unit' => 'kg',
                'unit_price' => 20, // Rs 20 per container
                'stock_quantity' => 30, // 30 containers available
            ],
            [
                'item_code' => 'RM-PKG-0005',
                'title' => 'Bottle - 500ml',
                'capacity' => 0.5, // 0.5 kg capacity
                'capacity_unit' => 'kg',
                'unit_price' => 1.5, // Rs 1.5 per bottle
                'stock_quantity' => 500, // 500 bottles available
            ],
        ];

        foreach ($packingMaterials as $materialData) {
            // Create or update raw product
            $rawProduct = RawProduct::updateOrCreate(
                ['item_code' => $materialData['item_code']],
                [
                    'raw_product_category_id' => $packingCategory->id,
                    'title' => $materialData['title'],
                    'product_type' => 'packing',
                    'unit_id' => $kgUnit->id,
                    'sub_unit_id' => $kgUnit->id,
                    'retail_price' => $materialData['capacity'], // Store capacity in retail_price
                    'value_per_unit' => $materialData['unit_price'],
                    'opening_stock' => $materialData['stock_quantity'],
                    'opening_stock_unit_balance' => $materialData['unit_price'],
                    'opening_stock_total_balance' => $materialData['stock_quantity'] * $materialData['unit_price'],
                    'purchase_description' => "Packaging material: {$materialData['title']} with {$materialData['capacity']}{$materialData['capacity_unit']} capacity",
                    'sale_description' => "Packaging material: {$materialData['title']}",
                    'is_active' => true,
                    'created_by' => 1,
                ]
            );

            // Create or update product stock
            ProductStock::updateOrCreate(
                [
                    'raw_product_id' => $rawProduct->id,
                    'stock_type' => 'packing_material',
                ],
                [
                    'unit_id' => $kgUnit->id,
                    'sub_unit_id' => $kgUnit->id,
                    'capacity' => $materialData['capacity'],
                    'capacity_unit' => $materialData['capacity_unit'],
                    'quantity' => $materialData['stock_quantity'],
                    'unit_price' => $materialData['unit_price'],
                    'stock_status' => 'in_stock',
                    'notes' => "Sample packing material: {$materialData['title']}",
                    'created_by' => 1,
                ]
            );

            $this->command->info("Created/Updated packing material: {$materialData['title']} ({$materialData['stock_quantity']} units)");
        }

        $this->command->info('Packing materials seeded successfully!');
    }
}
