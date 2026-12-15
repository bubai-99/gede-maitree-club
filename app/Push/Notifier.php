<?php

namespace App\Push;

use App\Enums\FamilyStatus;
use App\Jobs\SendPushMessage;
use App\Models\Family;
use App\Models\PushSubscription;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\App;

/**
 * Who gets a notification. Each person gets it in their own language (users.locale), so the
 * text is built per language by the caller's closure. Nothing is sent when web push has no
 * VAPID keys, or to people without a subscribed browser. Sending waits for the database
 * transaction to commit, so a change that is rolled back never notifies anyone.
 */
class Notifier
{
    /**
     * Every active member family.
     *
     * @param  \Closure(): PushMessage  $message  built with __() in the recipient's language
     */
    public function members(\Closure $message): void
    {
        $this->send(
            User::query()->whereHas('family', fn ($q) => $q->where('status', FamilyStatus::Active->value)),
            $message,
        );
    }

    /**
     * The people of one family.
     *
     * @param  \Closure(): PushMessage  $message
     */
    public function family(Family $family, \Closure $message): void
    {
        $this->send(User::query()->where('family_id', $family->id), $message);
    }

    /**
     * Committee members who hold a permission (the Admin included).
     *
     * @param  \Closure(): PushMessage  $message
     */
    public function committeeWho(string $ability, \Closure $message): void
    {
        $this->send(User::query()->where('is_committee', true), $message, fn (User $user): bool => $user->can($ability));
    }

    /**
     * @param  Builder<User>  $people
     * @param  \Closure(): PushMessage  $message
     * @param  (\Closure(User): bool)|null  $filter
     */
    private function send(Builder $people, \Closure $message, ?\Closure $filter = null): void
    {
        if (! WebPushSender::configured()) {
            return;
        }

        $users = $people->whereIn('id', PushSubscription::query()->select('user_id'))->get(['id', 'locale', 'is_committee', 'family_id']);

        if ($filter !== null) {
            $users = $users->filter($filter);
        }

        $previous = App::getLocale();

        foreach ($users->groupBy(fn (User $u): string => in_array($u->locale, ['en', 'bn'], true) ? $u->locale : (string) config('app.locale')) as $locale => $group) {
            App::setLocale((string) $locale);
            SendPushMessage::dispatch(array_values($group->modelKeys()), $message())->afterCommit();
        }

        App::setLocale($previous);
    }
}
