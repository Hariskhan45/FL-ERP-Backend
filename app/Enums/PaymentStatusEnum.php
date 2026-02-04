<?php

namespace App\Enums;

enum PaymentStatusEnum: string
{
    case PENDING = 'pending';
    case PARTIAL = 'partial';
    case COMPLETED = 'completed';
} 