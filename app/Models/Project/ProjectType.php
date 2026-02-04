<?php

namespace App\Models\Project;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProjectType extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Project Type created',
            'updated' => 'Project Type updated',
            'deleted' => 'Project Type deleted',
            'restored' => 'Project Type restored',
            default => parent::getActivityMessage($event),
        };
    }
}
