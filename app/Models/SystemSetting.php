<?php

namespace App\Models;

use Database\Factories\SystemSettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The single settings row of an organization. `organization_id` is not fillable.
 */
#[Fillable([
    'pharmacy_name', 'logo_path', 'phone', 'email', 'address', 'currency_code',
    'receipt_header', 'receipt_footer', 'default_low_stock_threshold', 'expiry_warning_days',
])]
class SystemSetting extends Model
{
    /** @use HasFactory<SystemSettingFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * Only this organization's settings. Always call it explicitly.
     *
     * @param  Builder<SystemSetting>  $query
     * @return Builder<SystemSetting>
     */
    public function scopeForOrganization(Builder $query, Organization|int $organization): Builder
    {
        return $query->where('organization_id', $organization instanceof Organization ? $organization->getKey() : $organization);
    }
}
