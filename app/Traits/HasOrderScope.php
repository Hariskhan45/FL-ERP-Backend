<?php

namespace App\Traits;

/**
 * Trait for models that should be ordered by created_at desc by default.
 */
trait HasOrderScope
{
    public static function bootHasOrderScope()
    {
        static::addGlobalScope('order', function ($builder) {
            $table = $builder->getModel()->getTable();
            $builder->orderBy("{$table}.created_at", 'desc');
        });
    }
}
