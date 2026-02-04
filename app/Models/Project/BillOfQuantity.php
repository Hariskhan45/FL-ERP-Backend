<?php

namespace App\Models\Project;

use App\Models\BaseModel;
use App\Models\General\ContactPerson;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BillOfQuantity extends BaseModel
{
    use HasFactory;

    protected $guarded = [];
    protected $with = ['project', 'projectSite', 'client', 'clientContactPerson', 'consultant', 'consultantContactPerson'];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Bill Of Quantity created',
            'updated' => 'Bill Of Quantity updated',
            'deleted' => 'Bill Of Quantity deleted',
            'restored' => 'Bill Of Quantity restored',
            default => parent::getActivityMessage($event),
        };
    }

    /**
     * Get the project that owns the BillOfQuantity
     */
    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function projectSite()
    {
        return $this->belongsTo(ProjectLocation::class, 'project_site_id');
    }

    /**
     * Get the client that owns the BillOfQuantity
     */
    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * Get the client contact person that owns the BillOfQuantity
     */
    public function clientContactPerson()
    {
        return $this->belongsTo(ContactPerson::class, 'client_contact_person_id');
    }

    /**
     * Get the consultant that owns the BillOfQuantity
     */
    public function consultant()
    {
        return $this->belongsTo(Consultant::class);
    }

    /**
     * Get the consultant contact person that owns the BillOfQuantity
     */
    public function consultantContactPerson()
    {
        return $this->belongsTo(ContactPerson::class, 'consultant_contact_person_id');
    }

    /**
     * Get the items that owns the BillOfQuantity
     */
    public function items()
    {
        return $this->hasMany(BillOfQuantityItem::class);
    }
}
