<?php

namespace Database\Seeders\CompanyWiseSeeder\MarhabaConsultant;

use App\Models\General\Upload;
use App\Models\Manufacturing\ProductCategory;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

class ProductCategorySeeder extends Seeder
{
    /**
     * Seed the user's database.
     */
    public function run(): void
    {
        $userDetails = User::query()->where('email', 'asif@gmail.com')->first();
        Upload::query()->upsert([
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'new_name' => '965_s_s',
                'original_name' => '965_s_s',
                'path' => 'uploads/products/965_s_s.png',
                'extension' => 'png',
                'created_by' => $userDetails->id,
                'updated_by' => $userDetails->id
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'new_name' => '962_s_s',
                'original_name' => '962_s_s',
                'path' => 'uploads/products/962_s_s.png',
                'extension' => 'png',
                'created_by' => $userDetails->id,
                'updated_by' => $userDetails->id
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'new_name' => '140_s_s',
                'original_name' => '140_s_s',
                'path' => 'uploads/products/140_s_s.png',
                'extension' => 'png',
                'created_by' => $userDetails->id,
                'updated_by' => $userDetails->id
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'new_name' => '1121_s_s',
                'original_name' => '1121_s_s',
                'path' => 'uploads/products/1121_s_s.png',
                'extension' => 'png',
                'created_by' => $userDetails->id,
                'updated_by' => $userDetails->id
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'new_name' => '142_s_s',
                'original_name' => '142_s_s',
                'path' => 'uploads/products/142_s_s.png',
                'extension' => 'png',
                'created_by' => $userDetails->id,
                'updated_by' => $userDetails->id
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'new_name' => '143_s_s',
                'original_name' => '143_s_s',
                'path' => 'uploads/products/143_s_s.png',
                'extension' => 'png',
                'created_by' => $userDetails->id,
                'updated_by' => $userDetails->id
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'new_name' => '144_s_s',
                'original_name' => '144_s_s',
                'path' => 'uploads/products/144_s_s.png',
                'extension' => 'png',
                'created_by' => $userDetails->id,
                'updated_by' => $userDetails->id
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'new_name' => '145_s_s',
                'original_name' => '145_s_s',
                'path' => 'uploads/products/145_s_s.png',
                'extension' => 'png',
                'created_by' => $userDetails->id,
                'updated_by' => $userDetails->id
            ],
        ], ['new_name']);
        Schema::disableForeignKeyConstraints();
        ProductCategory::query()->truncate();
        ProductCategory::query()->insert([
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'name' => 'Interior Paints',
                'slug' => 'interior-paints-' . strtotime(now()),
                'thumbnail_id' => Upload::query()->where('new_name', '965_s_s')->first()->id
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'name' => 'Exterior Paints',
                'slug' => 'exterior-paints-' . now(),
                'thumbnail_id' => Upload::query()->where('new_name', '962_s_s')->first()->id
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'name' => 'Automotive Coating',
                'slug' => 'automotive-coating-' . now(),
                'thumbnail_id' => Upload::query()->where('new_name', '140_s_s')->first()->id
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'name' => 'Powder Coating',
                'slug' => 'powder-coating-' . now(),
                'thumbnail_id' => Upload::query()->where('new_name', '1121_s_s')->first()->id
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'name' => 'Floor Coating',
                'slug' => 'floor-coating-' . now(),
                'thumbnail_id' => Upload::query()->where('new_name', '142_s_s')->first()->id
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'name' => 'Wood Coating',
                'slug' => 'wood-coating-' . now(),
                'thumbnail_id' => Upload::query()->where('new_name', '143_s_s')->first()->id
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'name' => 'Marine Coating',
                'slug' => 'marine-coating-' . now(),
                'thumbnail_id' => Upload::query()->where('new_name', '144_s_s')->first()->id
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'name' => 'Industrial Coating',
                'slug' => 'industrial-coating-' . now(),
                'thumbnail_id' => Upload::query()->where('new_name', '145_s_s')->first()->id
            ],
        ]);
        Schema::enableForeignKeyConstraints();
    }
}
