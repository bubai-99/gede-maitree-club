<x-layouts.admin :title="__('AGM voting')">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="font-display text-[2rem] leading-tight">{{ __('AGM voting') }}</h1>
            <p class="mt-1 text-ink-2">{{ __('One vote per member family, secret ballot. :count active families can vote.', ['count' => digits($eligible)]) }}</p>
        </div>
        @can('polls.manage')
            <a href="{{ route('admin.polls.create') }}" class="btn btn-primary"><x-icon name="plus" />{{ __('New poll') }}</a>
        @endcan
    </div>

    <div class="mt-6 overflow-x-auto rounded-xl border border-rule bg-card">
        <table class="khata-table">
            <thead><tr><th scope="col">{{ __('Question') }}</th><th scope="col">{{ __('Voting') }}</th><th scope="col">{{ __('Turnout') }}</th><th scope="col">{{ __('Status') }}</th></tr></thead>
            <tbody>
                @forelse ($polls as $poll)
                    <tr>
                        <td><a href="{{ route('admin.polls.show', $poll) }}" class="font-semibold hover:text-sindoor">{{ $poll->tr('question') }}</a></td>
                        <td class="num whitespace-nowrap text-ink-2">{{ local_date($poll->opens_at ?? $poll->created_at, 'j M Y') }} – {{ local_date($poll->endedAt() ?? $poll->closes_at, 'j M Y, g:i a') }}</td>
                        <td class="num whitespace-nowrap">{{ digits($poll->ballots_count) }} / {{ digits($eligible) }}</td>
                        <td>
                            @if ($poll->isOpen())
                                <span class="chip bg-tulsi-wash text-tulsi">{{ __('Voting open') }}</span>
                            @elseif (! $poll->hasStarted())
                                <span class="chip bg-marigold-wash text-turmeric">{{ __('Not started') }}</span>
                            @else
                                <span class="chip bg-paper-2 text-ink-2">{{ __('Closed') }}</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-ink-2">{{ __('No polls yet. Open one before the AGM, and members vote from their app.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-6">{{ $polls->links() }}</div>
</x-layouts.admin>
