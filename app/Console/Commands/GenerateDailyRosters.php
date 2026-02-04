<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;
use App\Models\HRM\WorkRoster;
use App\Models\HRM\WorkRosterEmployee;

class GenerateDailyRosters extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'rosters:generate-daily';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Duplicate recurring rosters for today and copy assigned employees.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $today = now()->toDateString();

        $this->info("Generating daily rosters for {$today}...");

        $recurringRosters = WorkRoster::with(['rosterEmployees'])
            ->where('is_recurring', true)
            ->get();

        if ($recurringRosters->isEmpty()) {
            $this->info('No recurring rosters found.');
            return self::SUCCESS;
        }

        DB::beginTransaction();
        try {
            foreach ($recurringRosters as $templateRoster) {
                // Skip if a roster for this shift already exists today
                $existsToday = WorkRoster::where('date', $today)
                    ->where('working_shift_id', $templateRoster->working_shift_id)
                    ->exists();

                if ($existsToday) {
                    $this->line("- Skipped: Shift {$templateRoster->working_shift_id} already has a roster today.");
                    continue;
                }

                // Create new roster for today using template values
                $newRoster = WorkRoster::create([
                    'company_id' => $templateRoster->company_id,
                    'branch_id' => $templateRoster->branch_id,
                    'name' => $templateRoster->name,
                    'date' => $today,
                    'start_time' => $templateRoster->start_time,
                    'end_time' => $templateRoster->end_time,
                    'working_shift_id' => $templateRoster->working_shift_id,
                    'is_holiday' => $templateRoster->is_holiday,
                    'notes' => $templateRoster->notes,
                    'is_recurring' => false, // prevent infinite duplication loops
                    'created_by' => $templateRoster->created_by,
                    'updated_by' => $templateRoster->updated_by,
                ]);

                // Copy assigned employees
                foreach ($templateRoster->rosterEmployees as $assignment) {
                    // Skip if employee already linked to an identical roster today
                    $alreadyAssigned = WorkRosterEmployee::where('work_roster_id', $newRoster->id)
                        ->where('employee_id', $assignment->employee_id)
                        ->exists();

                    if ($alreadyAssigned) {
                        continue;
                    }

                    WorkRosterEmployee::create([
                        'company_id' => $newRoster->company_id,
                        'branch_id' => $newRoster->branch_id,
                        'work_roster_id' => $newRoster->id,
                        'employee_id' => $assignment->employee_id,
                        'working_shift_id' => $newRoster->working_shift_id,
                        'note' => $assignment->note,
                        'created_by' => $assignment->created_by,
                        'updated_by' => $assignment->updated_by,
                    ]);
                }

                $this->line("- Created roster #{$newRoster->id} for shift {$newRoster->working_shift_id}.");
            }

            DB::commit();
            $this->info('Daily roster generation complete.');
            return self::SUCCESS;
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Failed to generate daily rosters', [
                'error' => $e->getMessage(),
            ]);
            $this->error('Failed to generate daily rosters: ' . $e->getMessage());
            return self::FAILURE;
        }
    }
}