<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Import\CsvSheet;
use App\Import\DataImporter;
use App\Import\ImportKind;
use App\Import\OpeningBalances;
use App\Models\Book;
use App\Models\User;
use App\Payments\PaymentException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Console → Data import (data.import: the Secretary): bring the club's existing registers in
 * from spreadsheets (families, members, unpaid months) and set each book's opening balance.
 * Upload → check every row → confirm. The file stays on the private disk only until confirmed,
 * and only for the person who uploaded it.
 */
class DataImportController extends Controller
{
    private const DISK = 'local';

    public function index(OpeningBalances $openings): View
    {
        Gate::authorize('data.import');

        return view('admin.import.index', [
            'books' => Book::query()->orderBy('id')->get()->map(fn (Book $book): array => ['book' => $book, 'opening' => $openings->current($book)]),
            'history' => Activity::query()->where('log_name', 'import')->latest()->limit(10)->with('causer')->get(),
        ]);
    }

    public function template(ImportKind $kind): StreamedResponse
    {
        Gate::authorize('data.import');

        return response()->streamDownload(function () use ($kind): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($kind->template() as $row) {
                fputcsv($out, $row, ',', '"', '');
            }
            fclose($out);
        }, 'gmc-'.$kind->value.'-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function upload(Request $request): RedirectResponse
    {
        Gate::authorize('data.import');

        $data = $request->validate([
            'kind' => ['required', Rule::enum(ImportKind::class)],
            'file' => ['required', 'file', 'max:2048', 'mimes:csv,txt'],
        ], ['file.mimes' => __('Save the spreadsheet as CSV (Excel: File → Save As → CSV UTF-8) and upload that.')]);

        $token = (string) Str::uuid();
        $request->file('file')?->storeAs('imports', $token.'.csv', self::DISK);
        $request->session()->put('data_imports.'.$token, ['kind' => $data['kind'], 'name' => $request->file('file')?->getClientOriginalName()]);

        return redirect()->route('admin.import.preview', $token);
    }

    public function preview(Request $request, string $token, DataImporter $importer): View
    {
        Gate::authorize('data.import');
        [$kind, $sheet, $name] = $this->loadUpload($request, $token);

        $missing = $importer->missingColumns($kind, $sheet);
        $plans = $missing === [] ? $importer->plan($kind, $sheet) : [];
        $counts = collect($plans)->countBy('action');

        return view('admin.import.preview', [
            'token' => $token,
            'kind' => $kind,
            'fileName' => $name,
            'missing' => $missing,
            'truncated' => $sheet->truncated,
            'counts' => ['new' => $counts['new'] ?? 0, 'update' => $counts['update'] ?? 0, 'same' => $counts['same'] ?? 0, 'error' => $counts['error'] ?? 0],
            // Errors first, then what will change; unchanged rows last. At most 500 shown.
            'rows' => collect($plans)->sortBy(fn (array $p): int => ['error' => 0, 'new' => 1, 'update' => 2, 'same' => 3][$p['action']] ?? 4)->take(500)->values(),
        ]);
    }

    public function confirm(Request $request, string $token, DataImporter $importer): RedirectResponse
    {
        Gate::authorize('data.import');
        [$kind, $sheet] = $this->loadUpload($request, $token);
        $user = $request->user();
        assert($user instanceof User);

        abort_if($importer->missingColumns($kind, $sheet) !== [], 422);

        // Checked again now: the app may have changed since the preview.
        $summary = $importer->apply($kind, $importer->plan($kind, $sheet), $kind === ImportKind::Families && $request->boolean('make_accounts'), $user);

        Storage::disk(self::DISK)->delete('imports/'.$token.'.csv');
        $request->session()->forget('data_imports.'.$token);

        if ($summary['accounts'] !== []) {
            // Shown once on the next page, then forgotten. Encrypted while it waits in the session.
            $request->session()->put('import_accounts', Crypt::encryptString((string) json_encode($summary['accounts'])));
        }

        return redirect()->route($summary['accounts'] !== [] ? 'admin.import.accounts' : 'admin.import.index')
            ->with('status', __(':created new, :updated updated, :unchanged unchanged, :skipped skipped (errors).', [
                'created' => digits($summary['created']), 'updated' => digits($summary['updated']),
                'unchanged' => digits($summary['unchanged']), 'skipped' => digits($summary['skipped']),
            ]));
    }

    /**
     * The temporary passwords of accounts just made, once: print them as slips for the families.
     */
    public function accounts(Request $request): View|RedirectResponse
    {
        Gate::authorize('data.import');

        $sealed = $request->session()->pull('import_accounts');
        if (! is_string($sealed)) {
            return redirect()->route('admin.import.index')->with('error', __('The temporary passwords were shown once and are gone. A member who lost theirs can use "Forgot password" if their account has an email.'));
        }

        return view('admin.import.accounts', ['accounts' => json_decode(Crypt::decryptString($sealed), true)]);
    }

    public function opening(Request $request, OpeningBalances $openings): RedirectResponse
    {
        Gate::authorize('data.import');

        $data = $request->validate([
            'date' => ['required', 'date', 'before_or_equal:today', 'after:2014-01-01'],
            'book' => ['required', Rule::exists('books', 'id')],
            'cash' => ['required', 'integer', 'min:0', 'max:100000000'],
            'bank' => ['required', 'integer', 'min:0', 'max:100000000'],
        ]);

        if ((int) $data['cash'] + (int) $data['bank'] === 0) {
            return back()->withInput()->withErrors(['cash' => __('Enter the cash in hand, the bank balance, or both.')]);
        }

        $user = $request->user();
        assert($user instanceof User);

        try {
            $openings->set(Book::query()->findOrFail($data['book']), $data['date'], (int) $data['cash'], (int) $data['bank'], $user);
        } catch (PaymentException $e) {
            return back()->withInput()->with('error', __($e->getMessage()));
        }

        return back()->with('status', 'Opening balance saved in the khata.');
    }

    /**
     * @return array{0: ImportKind, 1: CsvSheet, 2: string}
     */
    private function loadUpload(Request $request, string $token): array
    {
        $meta = $request->session()->get('data_imports.'.$token);
        $path = 'imports/'.$token.'.csv';

        abort_unless(is_array($meta) && Str::isUuid($token) && Storage::disk(self::DISK)->exists($path), 404);

        return [ImportKind::from((string) $meta['kind']), CsvSheet::fromFile(Storage::disk(self::DISK)->path($path)), (string) ($meta['name'] ?? '')];
    }
}
