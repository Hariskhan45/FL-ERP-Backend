<?php

namespace App\Enums;

enum EventTypeEnum: string
{
    case CREATED = 'CREATED';
    case DELETED = 'DELETED';
    case RETRIEVED = 'RETRIEVED';
    case DETAIL_RETRIEVED = 'DETAIL_RETRIEVED';
    case UPDATED = 'UPDATED';
    case PRINTED = 'PRINTED';
    case PRINT_LABEL = 'PRINT_LABEL';
    case EXPORTED = 'EXPORTED';
    case IMPORTED = 'IMPORTED';
    case RESTORED = 'RESTORED';
    case LOGGED_IN = 'LOGGED_IN';
    case LOGGED_OUT = 'LOGGED_OUT';
    case PASSWORD_RESET = 'PASSWORD_RESET';
    case PASSWORD_CHANGED = 'PASSWORD_CHANGED';
    case PERMISSION_GRANTED = 'PERMISSION_GRANTED';
    case PERMISSION_REVOKED = 'PERMISSION_REVOKED';
    case ROLE_GRANTED = 'ROLE_GRANTED';
    case ROLE_REVOKED = 'ROLE_REVOKED';

    case STATUS_UPDATED = 'STATUS_UPDATED';

    public static function getValues(): array
    {
        return [
            self::CREATED,
            self::DELETED,
            self::RETRIEVED,
            self::UPDATED,
            self::PRINTED,
            self::EXPORTED,
            self::IMPORTED,
            self::RESTORED,
            self::LOGGED_IN,
            self::LOGGED_OUT,
            self::PASSWORD_RESET,
            self::PASSWORD_CHANGED,
            self::PERMISSION_GRANTED,
            self::PERMISSION_REVOKED,
            self::ROLE_GRANTED,
            self::ROLE_REVOKED,
        ];
    }
}
