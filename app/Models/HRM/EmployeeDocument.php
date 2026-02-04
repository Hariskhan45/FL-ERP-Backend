<?php

namespace App\Models\HRM;

use App\Models\BaseModel;
use App\Models\General\Upload;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class EmployeeDocument extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Employee Document created',
            'updated' => 'Employee Document updated',
            'deleted' => 'Employee Document deleted',
            'restored' => 'Employee Document restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function document()
    {
        return $this->belongsTo(Upload::class, 'document_id', 'id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
