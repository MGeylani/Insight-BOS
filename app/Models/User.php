<?php

namespace App\Models;

use App\Services\Hr\Schedule;
use App\Support\Permissions;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    protected $fillable = ['name', 'email', 'password', 'phone', 'is_active', 'role_template_id', 'capacity_hours', 'work_days'];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    /** @var array<string, string>|null */
    private ?array $permissionCache = null;

    private ?bool $contractorMemo = null;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'privacy_ack_at' => 'datetime',
            'dashboard_layout' => 'array',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'is_super_admin' => 'boolean',
            'is_guest' => 'boolean',
            'sidebar_collapsed' => 'boolean',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_last_step' => 'integer',
            'capacity_hours' => 'float',
            'work_days' => 'array',
            'notify_prefs' => 'array',
            'digest_sent_at' => 'datetime',
        ];
    }

    /** «Forgot password»: the branded email through the outbox (no queue worker on the hosting). */
    public function sendPasswordResetNotification($token): void
    {
        \App\Services\Mail\AccountMail::reset($this, $token);
    }

    /** Client portal account: a guest tied to one client (and one of its contacts). */
    public function isPortal(): bool
    {
        return $this->is_guest && $this->client_id !== null;
    }

    public function portalClient(): BelongsTo
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /** Access to clients, projects or lists shared with this person (see Services\Tasks\Access). */
    public function accessGrants(): HasMany
    {
        return $this->hasMany(AccessGrant::class);
    }

    public function grants(): HasMany
    {
        return $this->hasMany(UserPermission::class);
    }

    public function roleTemplate(): BelongsTo
    {
        return $this->belongsTo(RoleTemplate::class);
    }

    /**
     * @return array<string, string> permission => scope
     */
    public function permissionMap(): array
    {
        if ($this->permissionCache === null) {
            $this->permissionCache = ($this->relationLoaded('grants') ? $this->grants : $this->grants())->pluck('scope', 'permission')->all();
        }

        return $this->permissionCache;
    }

    /**
     * May $actor administer this account: edit it, set its password, send its set-password link, stop it, or
     * reset its two-step sign-in? A system admin may, for anyone. Anyone else only when the account is not a
     * system admin's and holds nothing beyond what $actor holds, so that managing an account never hands
     * its manager a permission they were not given.
     */
    public function administrableBy(User $actor): bool
    {
        if ($actor->is_super_admin) {
            return true;
        }
        if ($this->is_super_admin) {
            return false;
        }
        foreach ($this->permissionMap() as $permission => $scope) {
            if (! $actor->hasPermission($permission, $scope)) {
                return false;
            }
        }

        return true;
    }

    public function hasPermission(string $permission, ?string $minScope = null): bool
    {
        if ($this->is_super_admin) {
            return true;
        }

        $scope = $this->permissionMap()[$permission] ?? null;

        if ($scope === null) {
            return false;
        }

        return $minScope === null || Permissions::scopeCovers($scope, $minScope);
    }

    public function employee(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Employee::class);
    }

    /** Internal cost of one hour of this person's time (USD): the HR record's figure, or salary ÷ 22 ÷ 8 when it is empty. */
    public function hourlyCost(): ?string
    {
        $cost = Employee::withTrashed()->where('user_id', $this->id)->first()?->effectiveHourlyCost();

        return $cost === null ? null : number_format($cost, 2, '.', '');
    }

    /** May see internal costs and profitability (hourly cost, labor cost, margins). System admin only by default. */
    public function seesCosts(): bool
    {
        return $this->hasPermission('finance.view_costs');
    }

    /** Outside contractor: works on assigned tasks, no attendance, leave or lateness. */
    public function isContractor(): bool
    {
        return $this->contractorMemo ??= Employee::where('user_id', $this->id)->value('employment_type') === 'freelancer';
    }

    /** Has attendance, leave and lateness: staff, not guests and not outside contractors. */
    public function keepsHours(): bool
    {
        return ! $this->is_guest && ! $this->isContractor();
    }

    /** Working days (0 = Sunday … 6 = Saturday). @return list<int> */
    public function workDays(): array
    {
        return Schedule::workDays($this);
    }

    /** Seen in the last 5 minutes (any request). */
    public function isOnline(): bool
    {
        return $this->last_seen_at !== null && $this->last_seen_at->gt(now()->subMinutes(5));
    }

    public function permissionScope(string $permission): ?string
    {
        return $this->is_super_admin ? 'all' : ($this->permissionMap()[$permission] ?? null);
    }

    /**
     * Replace all grants with the given map.
     *
     * @param  array<string, string>  $map
     */
    public function syncPermissions(array $map): void
    {
        $map = Permissions::sanitize($map);
        $this->grants()->delete();
        foreach ($map as $permission => $scope) {
            $this->grants()->create(['permission' => $permission, 'scope' => $scope]);
        }
        $this->permissionCache = null;
        $this->unsetRelation('grants');
    }
}
