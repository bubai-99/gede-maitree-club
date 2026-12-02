<x-layouts.admin :title="__('Data import')">
    <h1 class="font-display text-[2rem] leading-tight">{{ __('Data import') }}</h1>
    <p class="mt-1 text-ink-2 max-w-3xl">{{ __('Bring the club’s existing registers in from a spreadsheet: families first, then family members and unpaid months. Then set what each book held on the day you start.') }}</p>

    <div class="mt-6 grid gap-6 xl:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)] items-start">
        <section class="paper-card p-5 sm:p-6" aria-labelledby="upload-h">
            <h2 id="upload-h" class="font-display text-xl">{{ __('1. Upload a spreadsheet') }}</h2>
            <ol class="mt-3 space-y-1.5 text-[15px] text-ink-2 list-decimal pl-5">
                <li>{{ __('Download the template for what you are importing and fill one row per family, person or month.') }}</li>
                <li>{{ __('Save it as CSV (Excel: File → Save As → CSV UTF-8; Google Sheets: File → Download → CSV).') }}</li>
                <li>{{ __('Upload it. You see every row checked before anything is saved.') }}</li>
            </ol>

            <div class="mt-4 flex flex-wrap gap-2">
                @foreach (\App\Import\ImportKind::cases() as $kind)
                    <a href="{{ route('admin.import.template', $kind) }}" class="btn btn-line btn-sm"><x-icon name="download" />{{ $kind->label() }}</a>
                @endforeach
            </div>

            <form method="POST" action="{{ route('admin.import.upload') }}" enctype="multipart/form-data" class="mt-5 space-y-4">
                @csrf
                <fieldset>
                    <legend class="label">{{ __('The file holds') }}</legend>
                    <div class="grid sm:grid-cols-3 gap-2">
                        @foreach (\App\Import\ImportKind::cases() as $kind)
                            <label class="cursor-pointer">
                                <input type="radio" name="kind" value="{{ $kind->value }}" class="peer sr-only" @checked(old('kind', 'families') === $kind->value)>
                                <span class="flex items-center justify-center text-center px-2 min-h-11 rounded-lg border border-rule bg-card font-semibold text-sm peer-checked:bg-ink peer-checked:text-paper peer-checked:border-ink peer-focus-visible:ring-2 peer-focus-visible:ring-sindoor">{{ $kind->label() }}</span>
                            </label>
                        @endforeach
                    </div>
                    <x-field-error name="kind" />
                </fieldset>
                <div>
                    <label for="f-file" class="label">{{ __('CSV file') }}</label>
                    <input id="f-file" name="file" type="file" accept=".csv,text/csv" required class="block w-full text-[15px] file:btn file:btn-line file:mr-3">
                    <x-field-error name="file" />
                </div>
                <button class="btn btn-primary"><x-icon name="upload" />{{ __('Upload and check') }}</button>
            </form>
        </section>

        <section class="paper-card p-5 sm:p-6" aria-labelledby="opening-h">
            <h2 id="opening-h" class="font-display text-xl">{{ __('2. Opening balances') }}</h2>
            <p class="mt-1 text-[15px] text-ink-2">{{ __('Cash in hand and the bank balance of each book on the day you start. It is not income: the AGM report leaves it out. Set once; to correct it, reverse the line in the khata.') }}</p>

            <ul class="mt-4 divide-y divide-rule">
                @foreach ($books as $row)
                    <li class="py-3 book-{{ $row['book']->code->value }}">
                        <div class="flex items-center gap-2 font-semibold"><span class="inline-block w-2.5 h-2.5 rounded-full bg-[color:var(--book)]"></span>{{ $row['book']->code->label() }}</div>
                        @if ($row['opening'])
                            <p class="text-sm text-tulsi mt-1">{{ __('Set on :date', ['date' => local_date($row['opening']->entry_date, 'j M Y')]) }} · <a href="{{ route('admin.khata.index', ['book' => $row['book']->code->value, 'month' => $row['opening']->entry_date->format('Y-m')]) }}" class="underline">{{ __('See in khata') }}</a></p>
                        @else
                            <form method="POST" action="{{ route('admin.import.opening') }}" class="mt-2 grid grid-cols-2 sm:grid-cols-[1fr_1fr_1fr_auto] gap-2 items-end">
                                @csrf
                                <input type="hidden" name="book" value="{{ $row['book']->id }}">
                                <div><label class="label text-[13px]" for="o-date-{{ $row['book']->id }}">{{ __('As on') }}</label><input id="o-date-{{ $row['book']->id }}" name="date" type="date" class="field h-10" max="{{ now()->toDateString() }}" value="{{ now()->startOfMonth()->toDateString() }}" required></div>
                                <div><label class="label text-[13px]" for="o-cash-{{ $row['book']->id }}">{{ __('Cash (₹)') }}</label><input id="o-cash-{{ $row['book']->id }}" name="cash" type="number" min="0" step="1" inputmode="numeric" class="field h-10" value="0" required></div>
                                <div><label class="label text-[13px]" for="o-bank-{{ $row['book']->id }}">{{ __('Bank (₹)') }}</label><input id="o-bank-{{ $row['book']->id }}" name="bank" type="number" min="0" step="1" inputmode="numeric" class="field h-10" value="0" required></div>
                                <button class="btn btn-line h-10">{{ __('Save') }}</button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
            <x-field-error name="cash" />
        </section>
    </div>

    @if ($history->isNotEmpty())
        <section class="mt-8" aria-labelledby="history-h">
            <h2 id="history-h" class="font-display text-xl">{{ __('Earlier imports') }}</h2>
            <ul class="mt-3 rounded-xl border border-rule bg-card divide-y divide-rule">
                @foreach ($history as $entry)
                    <li class="px-4 py-2.5 text-[15px] flex flex-wrap gap-x-3"><span class="num text-ink-3">{{ local_date($entry->created_at, 'j M Y, g:i a') }}</span><span>{{ $entry->description }}</span><span class="text-ink-3">{{ $entry->causer?->name }}</span></li>
                @endforeach
            </ul>
        </section>
    @endif
</x-layouts.admin>
