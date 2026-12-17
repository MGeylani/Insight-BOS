<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RoleTemplate;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Support\Permissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));

        $actor = $request->user();
        $users = User::with('roleTemplate:id,name', 'grants')
            ->withCount('grants')
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', "%$search%")->orWhere('email', 'like', "%$search%")))
            ->orderByDesc('is_active')->orderBy('name')
            ->paginate(25)->withQueryString()
            ->through(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'phone' => $u->phone,
                'is_active' => $u->is_active,
                'is_super_admin' => $u->is_super_admin,
                'is_guest' => (bool) $u->is_guest,
                'template' => $u->roleTemplate?->name,
                'grants_count' => $u->grants_count,
                'two_factor' => $u->two_factor_confirmed_at !== null,
                'last_login_at' => $u->last_login_at?->toIso8601String(),
                'can_manage' => $u->administrableBy($actor),
            ]);

        return Inertia::render('admin/users/Index', ['users' => $users, 'filters' => ['search' => $search]]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('admin/users/Form', $this->formProps($request->user()));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $this->assertGrantable($request->user(), $data['permissions']);
        $invite = $request->boolean('send_invite');
        $user = User::create($data['user'] + ($invite && empty($data['user']['password']) ? ['password' => \Illuminate\Support\Str::random(40)] : []));
        $user->syncPermissions($data['permissions']);
        ActivityLogger::log('users.created', $user, "إنشاء مستخدم {$user->name}", ['permissions' => $data['permissions']]);
        if ($invite && $user->is_active) {
            $r = \App\Services\Mail\AccountMail::invite($user, $user->is_guest ? 'guest' : 'team', $request->user());

            return redirect()->route('admin.users.index')->with('success', "تم إنشاء المستخدم وأُرسل إلى {$user->email} رابط لتعيين كلمة المرور. الرابط أدناه احتياطاً.")->with('link', $r['link']);
        }

        return redirect()->route('admin.users.index')->with('success', 'تم إنشاء المستخدم.');
    }

    /** Email a set-password link (new accounts, imported employees, a forgotten password). The link is shown as a fallback. */
    public function invite(Request $request, User $user): RedirectResponse
    {
        $this->assertAdministrable($request->user(), $user);
        abort_if(! $user->is_active || $user->isPortal(), 422, 'الحساب موقوف أو حساب بوابة عميل (من صفحة العميل).');
        $r = \App\Services\Mail\AccountMail::invite($user, $user->is_guest ? 'guest' : 'team', $request->user());

        return back()->with('success', "أُرسل إلى {$user->email} رابط لتعيين كلمة المرور (صالح 3 أيام). الرابط أدناه احتياطاً.")->with('link', $r['link']);
    }

    public function edit(Request $request, User $user): Response
    {
        $this->assertAdministrable($request->user(), $user);

        return Inertia::render('admin/users/Form', $this->formProps($request->user()) + [
            'ownAccount' => $this->ownGrants($request->user(), $user),
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'is_active' => $user->is_active,
                'is_super_admin' => $user->is_super_admin,
                'is_guest' => (bool) $user->is_guest,
                'two_factor' => \App\Services\Auth\TwoFactor::enabled($user),
                'role_template_id' => $user->role_template_id,
                'permissions' => (object) $user->permissionMap(),
            ],
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->assertAdministrable($request->user(), $user);
        $data = $this->validated($request, $user);

        if ($user->is($request->user()) && ! ($data['user']['is_active'] ?? true)) {
            return back()->with('error', 'لا يمكنك إيقاف حسابك.');
        }

        $before = $user->permissionMap();
        // Nobody sets their own permissions: the form sends them back as they are, and anything else is refused.
        if ($this->ownGrants($request->user(), $user) && $this->sorted($data['permissions']) !== $this->sorted($before)) {
            throw ValidationException::withMessages(['permissions' => 'لا يمكنك تعديل صلاحياتك أنت. يعدّلها مدير النظام.']);
        }
        $this->assertGrantable($request->user(), $data['permissions']);
        $user->update($data['user']);
        $user->syncPermissions($data['permissions']);
        ActivityLogger::log('users.updated', $user, "تعديل المستخدم {$user->name}", [
            'fields' => ActivityLogger::diff($user),
            'permissions' => ['from' => $before, 'to' => $data['permissions']],
        ]);

        return redirect()->route('admin.users.index')->with('success', 'تم حفظ التعديلات.');
    }

    public function toggle(Request $request, User $user): RedirectResponse
    {
        $this->assertAdministrable($request->user(), $user);
        if ($user->is($request->user())) {
            return back()->with('error', 'لا يمكنك إيقاف حسابك.');
        }
        $user->update(['is_active' => ! $user->is_active]);
        ActivityLogger::log($user->is_active ? 'users.activated' : 'users.deactivated', $user);

        return back()->with('success', $user->is_active ? 'تم تفعيل الحساب.' : 'تم إيقاف الحساب.');
    }

    /** An account is managed only by someone it does not outrank (User::administrableBy). */
    private function assertAdministrable(User $actor, User $user): void
    {
        abort_unless($user->administrableBy($actor), 403, $user->is_super_admin
            ? 'حساب مدير النظام يعدّله مدير نظام فقط.'
            : 'هذا الحساب يحمل صلاحيات لا تحملها أنت، فيديره مدير النظام.');
    }

    /** Is this the actor's own account, whose permissions they may not set? (A system admin holds everything anyway.) */
    private function ownGrants(User $actor, User $user): bool
    {
        return $user->is($actor) && ! $actor->is_super_admin;
    }

    /**
     * Nobody hands out what they do not hold: each permission given must be one the actor holds, in a scope no
     * wider than their own.
     *
     * @param  array<string, string>  $permissions
     */
    private function assertGrantable(User $actor, array $permissions): void
    {
        if ($actor->is_super_admin) {
            return;
        }
        $beyond = [];
        foreach ($permissions as $permission => $scope) {
            if (! $actor->hasPermission($permission, $scope)) {
                [$module, $action] = explode('.', $permission, 2);
                $beyond[] = config("permissions.modules.$module.label").' ← '.config("permissions.modules.$module.actions.$action");
            }
        }
        if ($beyond) {
            throw ValidationException::withMessages(['permissions' => 'لا تمنح صلاحية لا تحملها أنت، ولا بنطاق أوسع من نطاقك: '.implode('، ', $beyond).'.']);
        }
    }

    /**
     * @param  array<string, string>  $map
     * @return array<string, string>
     */
    private function sorted(array $map): array
    {
        ksort($map);

        return $map;
    }

    /** @return array<string, mixed> */
    private function formProps(User $actor): array
    {
        return [
            'catalog' => Permissions::catalog(),
            'scopes' => config('permissions.scopes'),
            'templates' => RoleTemplate::orderBy('name')->get(['id', 'name', 'permissions']),
            // What the person filling the form may give: everything for a system admin (null), else their own grants.
            'grantable' => $actor->is_super_admin ? null : (object) $actor->permissionMap(),
        ];
    }

    /** @return array{user: array<string, mixed>, permissions: array<string, string>} */
    private function validated(Request $request, ?User $user = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user?->id)],
            'phone' => ['nullable', 'string', 'max:32'],
            'password' => [$user || $request->boolean('send_invite') ? 'nullable' : 'required', 'confirmed', Password::defaults()],
            'is_active' => ['boolean'],
            'role_template_id' => ['nullable', 'exists:role_templates,id'],
            'permissions' => ['array'],
            'permissions.*' => ['string', Rule::in(array_keys(config('permissions.scopes')))],
        ]);

        $fields = collect($data)->only(['name', 'email', 'phone', 'is_active', 'role_template_id'])->all();
        if (! empty($data['password'])) {
            $fields['password'] = $data['password'];
        }

        return ['user' => $fields, 'permissions' => Permissions::sanitize($data['permissions'] ?? [])];
    }
}
