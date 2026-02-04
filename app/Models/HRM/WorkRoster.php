<?php

namespace App\Models\HRM;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\HRM\WorkingShift;

class WorkRoster extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    public function workingShift()
    {
        return $this->belongsTo(WorkingShift::class);
    }

    public function employees()
    {
        return $this->belongsToMany(\App\Models\HRM\Employee::class, 'work_roster_employees', 'work_roster_id', 'employee_id')
            ->withPivot(['working_shift_id', 'note'])
            ->withTimestamps();
    }

    public function rosterEmployees()
    {
        return $this->hasMany(WorkRosterEmployee::class, 'work_roster_id', 'id');
    }

    public function employee()
    {
        // Use a simpler approach: get the first roster employee's employee relationship
        return $this->hasOne(WorkRosterEmployee::class, 'work_roster_id', 'id')
            ->with('employee');
    }
    
    public function firstEmployee()
    {
        return $this->hasOneThrough(
            Employee::class,
            WorkRosterEmployee::class,
            'work_roster_id', // Foreign key on work_roster_employees table
            'id', // Foreign key on employees table
            'id', // Local key on work_rosters table
            'employee_id' // Local key on work_roster_employees table
        );
    }

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Working Roster created',
            'updated' => 'Working Roster updated',
            'deleted' => 'Working Roster deleted',
            'restored' => 'Working Roster restored',
            default => parent::getActivityMessage($event),
        };
    }
}
