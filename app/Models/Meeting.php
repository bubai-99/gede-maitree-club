<?php

namespace App\Models;

use App\Enums\MeetingKind;
use App\Models\Concerns\Bilingual;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * A committee meeting or the AGM: scheduled with an agenda, then minutes, decisions and who came.
 *
 * Members see a meeting (agenda, and minutes once published) when it is the AGM or the committee
 * ticked "open to members". Published minutes are locked until the secretary reopens them.
 *
 * @property list<int>|null $attendees committee members (user ids) who were present
 * @property list<string>|null $decisions
 * @property list<string>|null $decisions_bn
 */
#[Fillable(['kind', 'title', 'title_bn', 'held_on', 'starts_at', 'place', 'place_bn', 'agenda', 'agenda_bn', 'open_to_members', 'minutes', 'minutes_bn', 'decisions', 'decisions_bn', 'attendees', 'members_present', 'created_by'])]
class Meeting extends Model
{
    use Bilingual;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => MeetingKind::class,
            'held_on' => 'date',
            'starts_at' => 'datetime',
            'open_to_members' => 'boolean',
            'attendees' => 'array',
            'decisions' => 'array',
            'decisions_bn' => 'array',
            'members_present' => 'integer',
            'minutes_published_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<Poll, $this>
     */
    public function polls(): HasMany
    {
        return $this->hasMany(Poll::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'minutes_published_by');
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    public function isUpcoming(): bool
    {
        return ! $this->isCancelled() && $this->starts_at !== null && $this->starts_at->isFuture();
    }

    public function hasMinutes(): bool
    {
        return trim((string) $this->minutes) !== '' || ($this->decisions ?? []) !== [];
    }

    public function minutesPublished(): bool
    {
        return $this->minutes_published_at !== null;
    }

    /**
     * Decisions in the page's language (Bengali list when it has one).
     *
     * @return list<string>
     */
    public function decisionList(): array
    {
        $bn = $this->decisions_bn ?? [];

        return app()->getLocale() === 'bn' && $bn !== [] ? $bn : ($this->decisions ?? []);
    }

    /**
     * Committee members who were present.
     *
     * @return Collection<int, User>
     */
    public function presentCommittee(): Collection
    {
        $ids = $this->attendees ?? [];

        return $ids === [] ? collect() : User::query()->whereIn('id', $ids)->orderBy('name')->get();
    }

    /**
     * What members may see: the AGM and meetings opened to them.
     *
     * @param  Builder<Meeting>  $query
     */
    public function scopeForMembers(Builder $query): void
    {
        $query->where('open_to_members', true);
    }
}
