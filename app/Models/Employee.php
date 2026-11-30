<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * The HR record of a user (one per person). Visibility with hr.view:
 *   own = themself; assigned = + people they manage, lead in a team or head in a department; all.
 * Everyone can open their own record without hr.view.
 */
class Employee extends Model
{
    use SoftDeletes;

    public const SALARY_FIELDS = ['pay_type', 'base_salary', 'allowances', 'pay_currency', 'hourly_cost', 'commission_rate', 'pay_method', 'bank_name', 'bank_account', 'ewallet'];

    protected $fillable = [
        'user_id', 'employee_no', 'job_title', 'department_id', 'manager_id', 'employment_type', 'status', 'hire_date', 'end_date', 'end_reason',
        'work_location', 'personal_email', 'address', 'emergency_name', 'emergency_phone', 'skills', 'notes',
        'pay_type', 'base_salary', 'allowances', 'pay_currency', 'hourly_cost', 'vendor_id', 'created_by',
        'commission_rate', 'pay_method', 'bank_name', 'bank_account', 'ewallet',
    ];

    protected function casts(): array
    {
        return [
            'hire_date' => 'date',
            'end_date' => 'date',
            'skills' => 'array',
            'base_salary' => 'decimal:2',
            'allowances' => 'decimal:2',
            'hourly_cost' => 'decimal:2',
            'commission_rate' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    /** The vendor a contractor is paid through in finance. */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class)->withTrashed();
    }

    public function checklists(): HasMany
    {
        return $this->hasMany(HrChecklist::class);
    }

    /** The HR record of a user, created on first use. */
    public static function for(User $user): self
    {
        return self::withTrashed()->firstOrCreate(['user_id' => $user->id], ['status' => 'active']);
    }

    /** User ids this person manages (directly, as team leader or department head). @return \Illuminate\Support\Collection<int, int> */
    public static function managedUserIds(User $user)
    {
        return self::query()->where('manager_id', $user->id)
            ->orWhereIn('department_id', Department::where('head_id', $user->id)->select('id'))
            ->pluck('user_id')
            ->merge(\Illuminate\Support\Facades\DB::table('team_members')->whereIn('team_id', Team::where('leader_id', $user->id)->select('id'))->pluck('user_id'))
            ->reject(fn ($id) => $id === $user->id)->unique()->values();
    }

    public function scopeVisibleTo(Builder $q, User $user, string $permission = 'hr.view'): Builder
    {
        return match ($user->permissionScope($permission)) {
            'all' => $q,
            'assigned' => $q->where(fn ($q) => $q->where('employees.user_id', $user->id)->orWhereIn('employees.user_id', self::managedUserIds($user))),
            'own' => $q->where('employees.user_id', $user->id),
            default => $q->whereRaw('1 = 0'),
        };
    }

    public function isVisibleTo(User $user, string $permission = 'hr.view'): bool
    {
        return self::query()->visibleTo($user, $permission)->whereKey($this->id)->exists();
    }

    /** Is $user this person's manager (direct, team leader or department head)? */
    public function isManagedBy(User $user): bool
    {
        return self::managedUserIds($user)->contains($this->user_id);
    }

    /** Working hours in a month for the hourly cost: 22 days × 8 hours. */
    public const MONTH_HOURS = 176;

    /**
     * Cost of one hour in USD: the figure in the file, or — left empty — (base + allowances) ÷ 22 ÷ 8 for a
     * monthly salary, converted at today's rate. Null when neither is known.
     */
    public function effectiveHourlyCost(): ?float
    {
        if ($this->hourly_cost !== null) {
            return (float) $this->hourly_cost;
        }

        return $this->autoHourlyCost();
    }

    /** The salary-based hourly cost the system fills in when the field is empty. */
    public function autoHourlyCost(): ?float
    {
        $monthly = (float) $this->base_salary + (float) $this->allowances;
        if ($monthly <= 0 || ($this->pay_type && $this->pay_type !== 'monthly')) {
            return null;
        }
        $currency = $this->pay_currency ?: 'USD';
        try {
            $rate = $currency === 'USD' ? 1.0 : \App\Services\Finance\Expenses::rate($currency, today());
        } catch (\Throwable) {
            return null;
        }

        return round($monthly / $rate / self::MONTH_HOURS, 2);
    }

    /** Bank account or e-wallet, for the payroll line (hidden without salary access). */
    public function payout(): ?string
    {
        $bank = trim(implode(' · ', array_filter([$this->bank_name, $this->bank_account])));

        return trim(implode(' — ', array_filter([$bank, $this->ewallet ? 'محفظة: '.$this->ewallet : null]))) ?: null;
    }

    public function label(): string
    {
        return trim(($this->user?->name ?? '').($this->employee_no ? ' · '.$this->employee_no : ''));
    }
}
