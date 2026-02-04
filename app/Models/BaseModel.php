<?php

namespace App\Models;

use App\Traits\HasActivityLog;
use App\Traits\HasAuditFields;
use App\Traits\HasBranchScope;
use App\Traits\HasCompanyScope;
use App\Traits\HasOrderScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Base Model with all standard traits.
 *
 * For models that don't need all features, extend Model directly
 * and use only the traits you need:
 *
 * - HasCompanyScope: For company-scoped models (requires company_id column)
 * - HasBranchScope: For branch-scoped models (requires branch_id column)
 * - HasAuditFields: For created_by/updated_by tracking (requires those columns)
 * - HasActivityLog: For activity logging
 * - HasOrderScope: For default ordering by created_at desc
 * - SoftDeletes: For soft delete functionality (requires deleted_at column)
 */
abstract class BaseModel extends Model
{
    use SoftDeletes;
    use HasCompanyScope;
    use HasBranchScope;
    use HasAuditFields;
    use HasActivityLog;
    use HasOrderScope;

    protected $guarded = [];

    /**
     * Default eager loading relationships.
     * Override in child models if needed.
     */
    protected $with = ['createdBy', 'updatedBy'];
}
