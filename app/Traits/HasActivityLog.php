<?php

namespace App\Traits;

use App\Enums\EventTypeEnum;

/**
 * Trait for models that should log activity on CRUD operations.
 *
 * Requirements:
 * - Spatie Activity Log package must be installed
 */
trait HasActivityLog
{
    public static function bootHasActivityLog()
    {
        static::created(function ($model) {
            self::recordModelActivity($model, $model->getActivityMessage('created'), EventTypeEnum::CREATED->value);
        });

        static::updated(function ($model) {
            self::recordModelActivity($model, $model->getActivityMessage('updated'), EventTypeEnum::UPDATED->value);
        });

        static::deleted(function ($model) {
            self::recordModelActivity($model, $model->getActivityMessage('deleted'), EventTypeEnum::DELETED->value);
        });

        // Only register restored if using SoftDeletes
        if (method_exists(static::class, 'restoring')) {
            static::restored(function ($model) {
                self::recordModelActivity($model, $model->getActivityMessage('restored'), EventTypeEnum::RESTORED->value);
            });
        }
    }

    /**
     * Record an activity for this model.
     */
    public static function recordModelActivity($model, $description, $eventType)
    {
        if (!auth()->check()) {
            return;
        }
        $userModel = auth()->user();
        activity()
            ->causedBy($userModel)
            ->performedOn($model)
            ->event($eventType)
            ->withProperties(['event' => $eventType])
            ->log($description);
    }

    /**
     * Get the activity message for an event.
     * Override this method in each model to provide custom messages.
     */
    protected function getActivityMessage($event)
    {
        return class_basename($this) . " {$event}";
    }
}
