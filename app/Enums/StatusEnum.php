<?php

namespace App\Enums;

enum StatusEnum: string
{
    case Draft = 'Draft';
    case Pending = 'Pending';
    case Partial = 'Partial';
    case Rejected = 'Rejected';
    case Completed = 'Completed';
    case OnHold = 'On Hold';
    case QualityCheck = 'Quality Check';
    case Exceeded = 'Exceeded';
    case Contacted = 'Contacted';
    case Resolved = 'Resolved';
    case Approved = 'Approved';
    case Disapproved = 'Disapproved';
    case Cancelled = 'Cancelled';
    case InProgress = 'In Progress';
    case Closed = 'Closed';
    case Open = 'Open';
    case Assigned = 'Assigned';
}
