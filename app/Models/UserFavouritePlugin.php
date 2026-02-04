<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;

class UserFavouritePlugin extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'User Favourite Plugin created',
            'updated' => 'User Favourite Plugin updated',
            'deleted' => 'User Favourite Plugin deleted',
            'restored' => 'User Favourite Plugin restored',
            default => parent::getActivityMessage($event),
        };
    }
}
