@php
    $chip = ['error' => ['bg-sindoor/10 text-sindoor-deep', __('Error')], 'new' => ['bg-tulsi-wash text-tulsi', __('New')], 'update' => ['bg-marigold-wash text-turmeric', __('Update')], 'same' => ['bg-paper-2 text-ink-3', __('Unchanged')]];
@endphp
<x-layouts.admin :title="__('Check the import')">
    <a href="{{ route('admin.import.index') }}" class="inline-flex items-center gap-1 h-9 text-sm font-semibold text-ink-2 hover:text-ink -ml-1"><x-icon name="arrow-left" class="w-4 h-4" />{{ __('Data import') }}</a>
    <h1 class="mt-2 font-display text-[2rem] leading-tight">{{ __('Check the import') }}</h1>
    <p class="mt-1 text-ink-2">{{ $kind->label() }} · {{ $fileName }}</p>

    @if ($missing !== [])
        <div class="mt-5 max-w-2xl rounded-lg border-2 border-sindoor/40 bg-sindoor/5 p-4">
            <p class="font-semibold">{{ __('The file is missing columns: :columns', ['columns' => implode(', ', $missing)]) }}</p>
            <p class="text-[15px] text-ink-2 mt-1">{{ __('The first row must name the columns, as in the template.') }} <a href="{{ route('admin.import.template', $kind) }}" class="underline font-semibold">{{ __('Download the template') }}</a></p>
        </div>
    @else
        <div class="mt-5 grid grid-cols-2 sm:grid-cols-4 gap-3 max-w-3xl">
            @foreach (['new' => __('New'), 'update' => __('Update'), 'same' => __('Unchanged'), 'error' => __('Errors (skipped)')] as $key => $label)
                <div class="paper-card p-4"><p class="text-sm text-ink-2">{{ $label }}</p><p class="font-display text-[1.8rem] leading-none num {{ $key === 'error' && $counts['error'] ? 'text-sindoor-deep' : '' }}">{{ digits($counts[$key]) }}</p></div>
            @endforeach
        </div>
        @if ($truncated)<p class="mt-3 text-sindoor-deep">{{ __('Only the first :count rows are read. Split the file and import the rest after.', ['count' => digits(\App\Import\CsvSheet::MAX_ROWS)]) }}</p>@endif

        <form method="POST" action="{{ route('admin.import.confirm', $token) }}" class="mt-5 max-w-3xl paper-card p-5 space-y-3">
            @csrf
            @if ($kind === \App\Import\ImportKind::Families)
                <label class="flex items-start gap-3">
                    <input type="checkbox" name="make_accounts" value="1" class="mt-1 w-5 h-5 accent-[#2b2f36]">
                    <span><span class="font-semibold">{{ __('Make member sign-in accounts') }}</span>
                    <span class="block text-sm text-ink-2">{{ __('For each family head with a mobile number and no account yet. Temporary passwords are shown once on the next page, to print as slips for the families.') }}</span></span>
                </label>
            @endif
            <p class="text-[15px] text-ink-2">{{ __('Rows with errors are skipped; fix them in the spreadsheet and upload it again later (rows already imported then show as unchanged).') }}</p>
            <button class="btn btn-primary" @disabled($counts['new'] + $counts['update'] === 0)><x-icon name="check" />{{ __('Import :count rows', ['count' => digits($counts['new'] + $counts['update'])]) }}</button>
        </form>

        <div class="mt-6 overflow-x-auto rounded-xl border border-rule bg-card">
            <table class="khata-table">
                <thead><tr><th scope="col">{{ __('Line') }}</th><th scope="col">{{ __('Row') }}</th><th scope="col">{{ __('What happens') }}</th><th scope="col">{{ __('Notes') }}</th></tr></thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <td class="num text-ink-3">{{ digits($row['line']) }}</td>
                            <td class="font-semibold">{{ \Illuminate\Support\Str::of($row['key'])->after(':')->replace(':', ' · ') }}</td>
                            <td><span class="chip {{ $chip[$row['action']][0] }}">{{ $chip[$row['action']][1] }}</span></td>
                            <td class="text-[14px]">
                                @foreach ($row['errors'] as $error)<p class="text-sindoor-deep">{{ $error }}</p>@endforeach
                                @foreach ($row['notes'] as $note)<p class="text-ink-2">{{ $note }}</p>@endforeach
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-layouts.admin>
