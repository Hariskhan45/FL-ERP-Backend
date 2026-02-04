<?php

namespace App\Traits;

trait ActivityTrait
{
    public function recordActivity($activityModal, $activity, $event): void
    {
        $userModel = auth()->user();
        activity()
            ->causedBy($userModel)
            ->performedOn($activityModal)
            ->event($event)
            ->withProperties(['event' => $event])
            ->log($activity);
    }
}
