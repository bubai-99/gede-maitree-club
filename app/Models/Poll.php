<?php

namespace App\Models;

use App\Models\Concerns\Bilingual;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A question member families vote on, usually at the AGM: one vote per family, secret ballot.
 *
 * options: list of {key, label, label_bn}. Voting runs from opens_at (or creation) to
 * closes_at, or until the committee closes it early (closed_at). Results are shown to
 * members once voting has ended; the committee sees the count as it goes.
 *
 * @property list<array{key: string, label: string, label_bn: ?string}> $options
 */
#[Fillable(['meeting_id', 'question', 'question_bn', 'details', 'details_bn', 'options', 'opens_at', 'closes_at', 'created_by'])]
class Poll extends Model
{
    use Bilingual;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'options' => 'array',
            'opens_at' => 'datetime',
            'closes_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Meeting, $this>
     */
    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    /**
     * Who has voted (never what they chose).
     *
     * @return HasMany<PollBallot, $this>
     */
    public function ballots(): HasMany
    {
        return $this->hasMany(PollBallot::class);
    }

    /**
     * Votes per option (counts only).
     *
     * @return HasMany<PollTally, $this>
     */
    public function tallies(): HasMany
    {
        return $this->hasMany(PollTally::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function hasStarted(): bool
    {
        return $this->opens_at === null || $this->opens_at->lte(now());
    }

    public function hasEnded(): bool
    {
        return $this->closed_at !== null || ($this->closes_at !== null && $this->closes_at->lte(now()));
    }

    public function isOpen(): bool
    {
        return $this->hasStarted() && ! $this->hasEnded();
    }

    /**
     * When voting ended: closed early, or the closing time passed.
     */
    public function endedAt(): ?CarbonInterface
    {
        return $this->closed_at ?? ($this->hasEnded() ? $this->closes_at : null);
    }

    /**
     * @param  Builder<Poll>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('closed_at')
            ->where(fn (Builder $q) => $q->whereNull('opens_at')->orWhere('opens_at', '<=', now()))
            ->where(fn (Builder $q) => $q->whereNull('closes_at')->orWhere('closes_at', '>', now()));
    }

    /**
     * The label of an option in the page's language.
     *
     * @param  array{key: string, label: string, label_bn?: ?string}  $option
     */
    public static function optionLabel(array $option): string
    {
        return app()->getLocale() === 'bn' && ($option['label_bn'] ?? '') !== '' ? (string) $option['label_bn'] : $option['label'];
    }

    /**
     * Each option with its votes and share, in the order they were written.
     *
     * @return list<array{key: string, label: string, votes: int, percent: int, leading: bool}>
     */
    public function results(): array
    {
        $counts = $this->tallies()->pluck('votes', 'choice');
        $total = (int) $counts->sum();
        $top = (int) $counts->max();

        return array_map(function (array $option) use ($counts, $total, $top): array {
            $votes = (int) ($counts[$option['key']] ?? 0);

            return [
                'key' => $option['key'],
                'label' => self::optionLabel($option),
                'votes' => $votes,
                'percent' => $total > 0 ? (int) round($votes * 100 / $total) : 0,
                'leading' => $votes > 0 && $votes === $top,
            ];
        }, $this->options);
    }
}
