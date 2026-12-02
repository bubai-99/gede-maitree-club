<?php

namespace App\Models;

use App\Enums\EnquiryKind;
use Database\Factories\EnquiryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something sent from a website form: contact, membership application,
 * catering enquiry, volunteer offer or photos.
 */
#[Fillable(['kind', 'name', 'phone', 'email', 'payload', 'locale'])]
class Enquiry extends Model
{
    /** @use HasFactory<EnquiryFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => EnquiryKind::class,
            'payload' => 'array',
            'handled_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function open(Builder $query): void
    {
        $query->whereNull('handled_at');
    }

    /**
     * Only the kinds this person deals with (EnquiryKind::ability()).
     *
     * @param  Builder<Enquiry>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        $query->whereIn('kind', array_map(fn (EnquiryKind $kind): string => $kind->value, EnquiryKind::visibleTo($user)));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
