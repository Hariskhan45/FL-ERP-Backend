<?php

namespace App\Enums;

enum AssetStatusEnum: string
{
    case WORKING = 'working';
    case NOT_WORKING = 'not working';
    case UNDER_MAINTENANCE = 'under maintenance';
    case EXPIRED = 'expired';
}
