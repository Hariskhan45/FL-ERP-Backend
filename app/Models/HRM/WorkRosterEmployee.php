<?php

namespace App\Models\HRM;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WorkRosterEmployee extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'id');
    }

    public function workRoster()
    {
        return $this->belongsTo(WorkRoster::class, 'work_roster_id', 'id');
    }

    public function workingShift()
    {
        return $this->belongsTo(WorkingShift::class, 'working_shift_id', 'id');
    }

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Working Roster Employee created',
            'updated' => 'Working Roster Employee updated',
            'deleted' => 'Working Roster Employee deleted',
            'restored' => 'Working Roster Employee restored',
            default => parent::getActivityMessage($event),
        };
    }
}
