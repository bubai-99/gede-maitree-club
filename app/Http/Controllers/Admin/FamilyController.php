<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DueStatus;
use App\Enums\EnquiryKind;
use App\Enums\FamilyStatus;
use App\Http\Controllers\Controller;
use App\Members\FamilyRegister;
use App\Members\MemberException;
use App\Models\Enquiry;
use App\Models\Family;
use App\Models\Member;
use App\Models\User;
use App\Support\SiteSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Console → Families (members.manage: the Treasurer and Admin): the membership register.
 * List and search, add a family (or make one from a membership application), change details
 * and status, members, and the family's sign-in accounts. A temporary password is shown once.
 */
class FamilyController extends Controller
{
    public function __construct(private readonly FamilyRegister $register) {}

    public function index(Request $request, SiteSettings $site): View
    {
        Gate::authorize('viewAny', Family::class);

        $request->validate([
            'q' => ['nullable', 'string', 'max:60'],
            'status' => ['nullable', Rule::enum(FamilyStatus::class)],
            'area' => ['nullable', 'string', 'max:100'],
        ]);
        $q = trim($request->string('q')->toString());

        $families = Family::query()
            ->when($q !== '', function ($query) use ($q): void {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';
                $digits = User::normalisePhone($q);
                $query->where(fn ($w) => $w->where('family_no', 'ilike', $like)->orWhere('head_name', 'ilike', $like)->orWhere('head_name_bn', 'ilike', $like)
                    ->orWhereHas('members', fn ($m) => $m->where('name', 'ilike', $like))
                    ->when(strlen($digits) >= 4, fn ($w) => $w->orWhere('phone', 'like', '%'.$digits.'%')));
            })
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')->toString()))
            ->when($request->filled('area'), fn ($query) => $query->where('area', $request->string('area')->toString()))
            ->withCount('members')
            ->withExists('users as has_account')
            ->withSum(['dues as due_total' => fn ($d) => $d->where('status', DueStatus::Due->value)], 'amount')
            ->orderBy('family_no')
            ->paginate(30)
            ->withQueryString();

        return view('admin.families.index', [
            'families' => $families,
            'areas' => $site->areaList(),
            'counts' => Family::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    public function create(Request $request, SiteSettings $site): View
    {
        Gate::authorize('update', new Family);

        // "Make a family from this" on a membership application: fill the form from it.
        $enquiry = $request->filled('enquiry')
            ? Enquiry::query()->whereKey($request->integer('enquiry'))->where('kind', EnquiryKind::Join->value)->first()
            : null;
        $payload = $enquiry->payload ?? [];

        return view('admin.families.create', [
            'familyNo' => $this->register->nextFamilyNo(),
            'areas' => $site->areaList(),
            'enquiry' => $enquiry,
            'prefill' => [
                'head_name' => $enquiry?->name,
                'phone' => $enquiry?->phone,
                'email' => $enquiry?->email,
                'address' => $payload['address'] ?? null,
                'area' => $payload['area'] ?? null,
                'dob' => $payload['dob'] ?? null,
                'blood_group' => $payload['blood_group'] ?? null,
                'members' => array_values(array_map(fn (array $m): array => ['name' => $m['name'] ?? '', 'relation' => $m['relation'] ?? '', 'dob' => $m['dob'] ?? ''], is_array($payload['members'] ?? null) ? $payload['members'] : [])),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('update', new Family);

        $data = $request->validate([
            ...$this->familyRules(),
            'family_no' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9][A-Za-z0-9\-\/]*$/', Rule::unique('families', 'family_no')],
            'dob' => ['nullable', 'date', 'before:today', 'after:1900-01-01'],
            'blood_group' => ['nullable', Rule::in(Member::BLOOD_GROUPS)],
            'members' => ['nullable', 'array', 'max:12'],
            'members.*.name' => ['nullable', 'string', 'max:120'],
            'members.*.relation' => ['nullable', 'string', 'max:50'],
            'members.*.dob' => ['nullable', 'date', 'before:today'],
            'make_account' => ['sometimes', 'boolean'],
            'email' => ['nullable', 'email', 'max:255'],
            'enquiry_id' => ['nullable', 'integer'],
        ]);
        $user = $this->user($request);

        $family = $this->register->create(
            [...$this->familyData($data), 'family_no' => mb_strtoupper(trim($data['family_no']))],
            ['dob' => $data['dob'] ?? null, 'blood_group' => $data['blood_group'] ?? null],
            array_values(array_filter(array_map(fn (array $m): array => [
                'name' => trim((string) ($m['name'] ?? '')), 'relation' => $m['relation'] ?? null, 'dob' => $m['dob'] ?? null,
            ], $data['members'] ?? []), fn (array $m): bool => $m['name'] !== '')),
            $user,
        );

        if (isset($data['enquiry_id'])) {
            Enquiry::query()->whereKey($data['enquiry_id'])->where('kind', EnquiryKind::Join->value)->whereNull('handled_at')
                ->update(['handled_at' => now(), 'handled_by' => $user->id]);
        }

        $redirect = redirect()->route('admin.families.show', $family)->with('status', 'Family added.');

        if ($request->boolean('make_account') && $family->phone !== null) {
            try {
                $password = $this->register->makeAccount($family, $family->head_name, $family->phone, $data['email'] ?? null, $user);
                $redirect->with('family_password', Crypt::encryptString((string) json_encode(['name' => $family->head_name, 'phone' => $family->phone, 'password' => $password])));
            } catch (MemberException $e) {
                $redirect->with('error', $e->translated());
            }
        }

        return $redirect;
    }

    public function show(Request $request, Family $family): View
    {
        Gate::authorize('view', $family);

        $slip = $request->session()->get('family_password');

        return view('admin.families.show', [
            'family' => $family,
            'members' => $family->members()->orderByDesc('is_head')->orderBy('id')->get(),
            'accounts' => $family->users()->orderBy('name')->get(),
            'due' => $family->outstanding(),
            'dueMonths' => $family->dues()->where('status', DueStatus::Due->value)->count(),
            'lastPaid' => $family->payments()->whereNotNull('paid_at')->latest('paid_at')->first(),
            'slip' => is_string($slip) ? json_decode(Crypt::decryptString($slip), true) : null,
        ]);
    }

    public function edit(Family $family, SiteSettings $site): View
    {
        Gate::authorize('update', $family);

        return view('admin.families.edit', ['family' => $family, 'areas' => $site->areaList()]);
    }

    public function update(Request $request, Family $family): RedirectResponse
    {
        Gate::authorize('update', $family);

        $data = $request->validate([
            ...$this->familyRules($family),
            'status' => ['required', Rule::enum(FamilyStatus::class)],
        ]);

        $this->register->update($family, [...$this->familyData($data), 'status' => $data['status']], $this->user($request));

        return redirect()->route('admin.families.show', $family)->with('status', 'Family saved.');
    }

    public function storeMember(Request $request, Family $family): RedirectResponse
    {
        Gate::authorize('update', $family);

        $this->register->addMember($family, $this->memberData($request), $this->user($request));

        return back()->with('status', 'Member added.');
    }

    public function updateMember(Request $request, Family $family, Member $member): RedirectResponse
    {
        Gate::authorize('update', $family);

        $this->register->updateMember($member, $this->memberData($request, $member), $this->user($request));

        return back()->with('status', 'Member saved.');
    }

    public function destroyMember(Request $request, Family $family, Member $member): RedirectResponse
    {
        Gate::authorize('update', $family);

        try {
            $this->register->removeMember($member, $this->user($request));
        } catch (MemberException $e) {
            return back()->with('error', $e->translated());
        }

        return back()->with('status', 'Member removed.');
    }

    public function storeAccount(Request $request, Family $family): RedirectResponse
    {
        Gate::authorize('update', $family);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'regex:/^[0-9+\-\s]{10,16}$/'],
            'email' => ['nullable', 'email', 'max:255'],
        ]);
        $phone = User::normalisePhone($data['phone']);

        try {
            $password = $this->register->makeAccount($family, $data['name'], $phone, isset($data['email']) ? mb_strtolower($data['email']) : null, $this->user($request));
        } catch (MemberException $e) {
            return back()->withInput()->with('error', $e->translated());
        }

        return back()->with('status', 'Sign-in account made.')
            ->with('family_password', Crypt::encryptString((string) json_encode(['name' => $data['name'], 'phone' => $phone, 'password' => $password])));
    }

    public function resetPassword(Request $request, Family $family, User $account): RedirectResponse
    {
        Gate::authorize('update', $family);

        try {
            $password = $this->register->resetPassword($family, $account, $this->user($request));
        } catch (MemberException $e) {
            return back()->with('error', $e->translated());
        }

        return back()->with('status', 'New temporary password made. Their other phones are signed out.')
            ->with('family_password', Crypt::encryptString((string) json_encode(['name' => $account->name, 'phone' => (string) $account->phone, 'password' => $password])));
    }

    /**
     * @return array<string, mixed>
     */
    private function familyRules(?Family $family = null): array
    {
        return [
            'head_name' => ['required', 'string', 'max:120'],
            'head_name_bn' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'regex:/^[0-9+\-\s]{10,16}$/'],
            'address' => ['nullable', 'string', 'max:255'],
            'area' => ['nullable', 'string', 'max:100'],
            'joined_on' => ['nullable', 'date', 'before_or_equal:today', 'after:1900-01-01'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function familyData(array $data): array
    {
        return [
            'head_name' => trim((string) $data['head_name']),
            'head_name_bn' => isset($data['head_name_bn']) ? trim((string) $data['head_name_bn']) : null,
            'phone' => isset($data['phone']) ? User::normalisePhone((string) $data['phone']) : null,
            'address' => $data['address'] ?? null,
            'area' => $data['area'] ?? null,
            'joined_on' => $data['joined_on'] ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function memberData(Request $request, ?Member $member = null): array
    {
        $data = $request->validateWithBag('member'.($member->id ?? 'new'), [
            'name' => ['required', 'string', 'max:120'],
            'name_bn' => ['nullable', 'string', 'max:120'],
            'relation' => ['nullable', 'string', 'max:50'],
            'dob' => ['nullable', 'date', 'before:today', 'after:1900-01-01'],
            'phone' => ['nullable', 'string', 'regex:/^[0-9+\-\s]{10,16}$/'],
            'blood_group' => ['nullable', Rule::in(Member::BLOOD_GROUPS)],
            'is_head' => ['sometimes', 'boolean'],
        ]);

        return [
            ...$data,
            'phone' => isset($data['phone']) ? User::normalisePhone((string) $data['phone']) : null,
            'is_head' => $request->boolean('is_head'),
        ];
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
