<?php

namespace App\Enums;

enum PurchaseTypeEnum: string
{
    case MATERIAL = 'Material';
    case SERVICE = 'Service';
    case MISCELLANEOUS = 'Miscellaneous';
}
