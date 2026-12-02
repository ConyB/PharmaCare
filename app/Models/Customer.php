<?php

namespace App\Models;

use App\Enums\RecordStatus;
use App\Support\Text;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A customer of the organization, shared by all its branches. `organization_id` and `status` are not fillable: the
 * server sets them (addTo() and the status actions). Customers are deactivated, never deleted (sales refer to them
 * since L12, prescriptions will in L14). There is no uniqueness rule: two customers may share a name, phone or email.
 */
#[Fillable(['name', 'phone', 'email', 'address', 'notes'])]
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => RecordStatus::class,
        ];
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * Every sale of this customer, in every branch. Who may see which is decided by SalePolicy::limitToVisible().
     *
     * @return HasMany<Sale, $this>
     */
    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    /**
     * Only this organization's customers. Always call it explicitly.
     *
     * @param  Builder<Customer>  $query
     * @return Builder<Customer>
     */
    public function scopeForOrganization(Builder $query, Organization|int $organization): Builder
    {
        return $query->where('organization_id', $organization instanceof Organization ? $organization->getKey() : $organization);
    }

    /**
     * The phone as a tel: link: spaces (every kind JavaScript's `\s` knows) and hyphens removed, + and ( ) kept, as the
     * prototype did. The stored phone only ever holds digits, + ( ) - and whitespace, and Blade escapes the result.
     */
    public function telHref(): ?string
    {
        return $this->phone === null || $this->phone === ''
            ? null
            : 'tel:'.preg_replace('/['.Text::JS_SPACE.'-]/u', '', $this->phone);
    }

    /**
     * The email as a mailto: link. The address is percent-encoded (the @ is kept) because the frozen email pattern
     * accepts `a@b.c?bcc=x`, and that must not add mail headers.
     */
    public function mailtoHref(): ?string
    {
        return $this->email === null || $this->email === ''
            ? null
            : 'mailto:'.str_replace('%40', '@', rawurlencode($this->email));
    }

    /**
     * The one place a customer is created, for the Add form and for the CSV import, so both set the owner and the
     * status the same way. Values must already be validated. A key that is missing (for example `notes` for a user
     * who may not write notes) is not set, so the column stays NULL.
     *
     * @param  array{name: string, phone?: ?string, email?: ?string, address?: ?string, notes?: ?string}  $values
     */
    public static function addTo(int $organizationId, array $values): self
    {
        $customer = new self($values);
        $customer->organization_id = $organizationId;
        $customer->status = RecordStatus::Active;
        $customer->save();

        return $customer;
    }
}
