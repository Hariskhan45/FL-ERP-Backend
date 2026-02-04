<?php

namespace App\Models\Project;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Project extends BaseModel
{
    use HasFactory;

    protected $guarded = [];
    protected $with = ['client', 'projectType', 'sites'];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Project created',
            'updated' => 'Project updated',
            'deleted' => 'Project deleted',
            'restored' => 'Project restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function client()
    {
        return $this->belongsTo(Client::class, 'client_id', 'id');
    }

    public function projectType()
    {
        return $this->belongsTo(ProjectType::class, 'project_type_id', 'id');
    }

    public function sites()
    {
        return $this->hasMany(ProjectLocation::class, 'project_id', 'id');
    }
}
