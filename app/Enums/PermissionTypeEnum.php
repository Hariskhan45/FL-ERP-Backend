<?php

namespace App\Enums;

enum PermissionTypeEnum: string
{
    case View = 'view';
    case Edit = 'edit';
    case Delete = 'delete';
    case Print = 'print';
    case Export = 'export';
    case Import = 'import';
    case Approve = 'approve';
    case Reject = 'reject';
    case Create = 'create';
    case Update = 'update';
}
