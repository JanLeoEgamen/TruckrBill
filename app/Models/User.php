<?php

namespace App\Models;

use App\Support\TableCache;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\PermissionRegistrar;
use Spatie\Permission\Traits\HasRoles;

// Users and the roles they hold. The rows are read and written with the query
// builder; the model stays Eloquent for the auth, the factories and Spatie's
// roles relation.
class User extends Authenticatable
{
    use HasFactory, HasRoles, Notifiable, SoftDeletes;

    protected const TABLE = 'users';

    protected const PIVOT = 'model_has_roles';

    // companies(), read once per request (the account menu draws twice a page).
    protected ?Collection $companiesCache = null;

    protected $table = self::TABLE;

    // Insertable and updatable columns.
    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'password',
        'profile_completed_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    // Casts apply to Eloquent reads and writes; the query builder methods below
    // hash the password themselves.
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'profile_completed_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    // The person's full name, for display (the sidebar, "created by" ...). It is
    // computed from the two columns, so there is no `name` column to keep in step.
    protected function name(): Attribute
    {
        return Attribute::get(fn () => trim($this->first_name . ' ' . $this->last_name));
    }

    // The same full name as a SQL expression, for the query builder joins that show
    // who a creator / verifier / owner is: User::fullNameSql('verifiers') . ' as x'.
    // CONCAT is not in SQLite (the tests), where || joins strings.
    public static function fullNameSql(string $table = self::TABLE): string
    {
        $first = $table . '.first_name';
        $last = $table . '.last_name';

        return DB::connection()->getDriverName() === 'sqlite'
            ? "TRIM({$first} || ' ' || {$last})"
            : "TRIM(CONCAT({$first}, ' ', {$last}))";
    }

    /* -------- Reads -------- */

    // How many accounts are not set up properly, for the dashboard's setup checklist: with no
    // role (they get 403 everywhere). One query, deleted accounts left out.
    public static function setupGaps(): object
    {
        return TableCache::remember([self::TABLE, 'model_has_roles'], 'dashboard.user_gaps', function () {
            $noRole = DB::table(self::TABLE)
                ->selectRaw('count(*)')
                ->whereNull('deleted_at')
                ->whereNotExists(fn ($roles) => $roles->selectRaw('1')
                    ->from('model_has_roles')
                    ->whereColumn('model_has_roles.model_id', self::TABLE . '.id')
                    ->where('model_has_roles.model_type', self::class));

            return DB::query()->selectSub($noRole, 'without_role')->first();
        });
    }

    // Get all live users with their role names, for the table feed.
    public static function getAll(): Collection
    {
        return TableCache::remember(['users', 'model_has_roles', 'roles'], 'user.all', fn () => self::loadAll());
    }

    // The query behind the cached method above.
    protected static function loadAll(): Collection
    {
        $roles = self::rolesByUser();

        return DB::table(self::TABLE)
            ->whereNull(self::TABLE . '.deleted_at')
            ->select([
                self::TABLE . '.id',
                self::TABLE . '.first_name',
                self::TABLE . '.last_name',
                DB::raw(self::fullNameSql() . ' as name'),
                self::TABLE . '.email',
                self::TABLE . '.created_at',
            ])
            ->orderBy(self::TABLE . '.first_name')
            ->orderBy(self::TABLE . '.last_name')
            ->get()
            ->map(function (object $user) use ($roles) {
                $user->role_names = $roles[$user->id] ?? [];

                return $user;
            });
    }

    // Get one user with their roles, for the edit and view drawers. The row is sent to the
    // browser as it is, so the columns are listed: never the password hash or remember_token.
    public static function findById(int $userId): ?object
    {
        $user = DB::table(self::TABLE)
            ->where('id', $userId)
            ->whereNull('deleted_at')
            ->first(['id', 'first_name', 'last_name', 'email']);

        if (! $user) {
            return null;
        }

        // The view drawer prints the full name; the edit drawer fills the two parts.
        $user->name = trim($user->first_name . ' ' . $user->last_name);

        // Ids tick the checkboxes in the edit drawer, names are printed by the
        // view drawer, so both travel with the record.
        $user->roles = self::roleIdsOfUser($userId);
        $user->role_names = self::roleNamesOfUser($userId);

        return $user;
    }

    // Check whether a live user exists (before updating or deleting one).
    public static function existsById(int $userId): bool
    {
        return DB::table(self::TABLE)
            ->where('id', $userId)
            ->whereNull('deleted_at')
            ->exists();
    }

    // The trucking companies this account may work for, by name; empty for staff. `trucker_id` is the active one.
    public function companies(): Collection
    {
        return $this->companiesCache ??= $this->trucker_id === null
            ? collect()
            : TruckerUser::companiesOf((int) $this->id, (int) $this->trucker_id);
    }

    // Which of these (lowercase) addresses already belong to an account. Deleted ones count:
    // `email` stays unique for them, so they could not register again.
    public static function takenEmails(array $emails): array
    {
        return DB::table(self::TABLE)
            ->whereIn(DB::raw('lower(email)'), $emails)
            ->pluck('email')
            ->map(fn (string $email) => strtolower($email))
            ->all();
    }

    // Whether the user holds the Super Admin role. Such an account is never deleted
    // (UserController::destroy, ProfileController::destroy and deleteUser() all ask).
    public static function isSuperAdmin(int $userId): bool
    {
        return DB::table(self::PIVOT)
            ->join('roles', 'roles.id', '=', self::PIVOT . '.role_id')
            ->where(self::PIVOT . '.model_type', self::class)
            ->where(self::PIVOT . '.model_id', $userId)
            ->where('roles.name', Role::SUPER_ADMIN)
            ->exists();
    }

    // Role names of every user, keyed by user id: the feed needs them in one query.
    public static function rolesByUser(): Collection
    {
        return DB::table(self::PIVOT)
            ->join('roles', 'roles.id', '=', self::PIVOT . '.role_id')
            ->where(self::PIVOT . '.model_type', self::class)
            ->orderBy('roles.name')
            ->get([self::PIVOT . '.model_id', 'roles.name'])
            ->groupBy('model_id')
            ->map(fn (Collection $rows) => $rows->pluck('name')->all());
    }

    // Role ids of every user, and the permissions given to an account itself (outside any
    // role), both keyed by user id: AccessGuard asks them for each row of the users table.
    public static function roleIdMap(): array
    {
        return TableCache::remember([self::PIVOT], 'user.role_ids', fn () => DB::table(self::PIVOT)
            ->where('model_type', self::class)
            ->get(['model_id', 'role_id'])
            ->groupBy('model_id')
            ->map(fn (Collection $rows) => $rows->map(fn (object $row) => (int) $row->role_id)->all())
            ->all());
    }

    public static function directPermissionMap(): array
    {
        return TableCache::remember(['model_has_permissions', 'permissions'], 'user.direct_permissions', fn () => DB::table('model_has_permissions')
            ->join('permissions', 'permissions.id', '=', 'model_has_permissions.permission_id')
            ->where('model_has_permissions.model_type', self::class)
            ->get(['model_has_permissions.model_id', 'permissions.name'])
            ->groupBy('model_id')
            ->map(fn (Collection $rows) => $rows->pluck('name')->all())
            ->all());
    }

    // Ids of one user's roles, for the checkboxes in the edit drawer.
    public static function roleIdsOfUser(int $userId): array
    {
        return DB::table(self::PIVOT)
            ->where('model_type', self::class)
            ->where('model_id', $userId)
            ->pluck('role_id')
            ->map(fn ($roleId) => (int) $roleId)
            ->all();
    }

    // Names of one user's roles, for the view drawer.
    public static function roleNamesOfUser(int $userId): array
    {
        return DB::table(self::PIVOT)
            ->join('roles', 'roles.id', '=', self::PIVOT . '.role_id')
            ->where(self::PIVOT . '.model_type', self::class)
            ->where(self::PIVOT . '.model_id', $userId)
            ->orderBy('roles.name')
            ->pluck('roles.name')
            ->all();
    }

    /* -------- Writes -------- */

    // Create a user and return their id. The query builder does not go through
    // the model's casts, so the password is hashed here.
    public static function createUser(array $attributes, array $roleIds): int
    {
        $now = now();

        $userId = (int) DB::table(self::TABLE)->insertGetId([
            'first_name' => $attributes['first_name'],
            'last_name' => $attributes['last_name'],
            'email' => $attributes['email'],
            'password' => Hash::make($attributes['password']),
            // An admin typed the details in: nothing left to ask this person (see EnsureProfileIsComplete).
            'profile_completed_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        self::syncUserRoles($userId, $roleIds);

        return $userId;
    }

    // Update a user and replace their roles. A blank password keeps the stored one.
    public static function updateUser(int $userId, array $attributes, array $roleIds): int
    {
        $values = [
            'first_name' => $attributes['first_name'],
            'last_name' => $attributes['last_name'],
            'email' => $attributes['email'],
            'updated_at' => now(),
        ];

        if (! empty($attributes['password'])) {
            $values['password'] = Hash::make($attributes['password']);
        }

        $changed = DB::table(self::TABLE)
            ->where('id', $userId)
            ->whereNull('deleted_at')
            ->update($values);

        self::syncUserRoles($userId, $roleIds);

        return $changed;
    }

    // Soft delete a user and drop their role rows, so a deleted account keeps
    // no access. Nothing restores it: this app has no restore path.
    public static function deleteUser(int $userId): bool
    {
        // Last line of defence: whatever calls this, a Super Admin stays.
        if (self::isSuperAdmin($userId)) {
            return false;
        }

        $now = now();

        $deleted = DB::table(self::TABLE)
            ->where('id', $userId)
            ->whereNull('deleted_at')
            ->update(['deleted_at' => $now, 'updated_at' => $now]) === 1;

        if ($deleted) {
            self::syncUserRoles($userId, []);
        }

        return $deleted;
    }

    // Give a self-registered account the default role, Role::MEMBER (what /register and the first
    // Google sign-in do). It ADDS the role: syncUserRoles() below would replace the
    // user's others. Returns false when the role does not exist yet (PermissionSeeder
    // has not run): the account is then left role-less rather than failing the sign-up.
    public static function giveDefaultRole(int $userId): bool
    {
        $roleId = DB::table('roles')
            ->where('name', Role::MEMBER)
            ->where('guard_name', 'web')
            ->value('id');

        if (! $roleId) {
            return false;
        }

        // The pivot's primary key is (role, model type, model id), so a repeat is ignored.
        DB::table(self::PIVOT)->insertOrIgnore([
            'role_id' => (int) $roleId,
            'model_type' => self::class,
            'model_id' => $userId,
        ]);

        // The permission map is cached, so every write has to drop it.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return true;
    }

    // The active accounts that hold no role at all (id + email): what accounts registered
    // before the default role existed look like. A deleted account never counts: it has
    // no access on purpose (deleteUser() drops its roles).
    public static function rolelessUsers(): array
    {
        return DB::table(self::TABLE)
            ->whereNull('users.deleted_at')
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from(self::PIVOT)
                    ->whereColumn(self::PIVOT . '.model_id', 'users.id')
                    ->where(self::PIVOT . '.model_type', self::class);
            })
            ->orderBy('users.id')
            ->get(['users.id', 'users.email'])
            ->all();
    }

    // Replace a user's roles: delete that user's rows, insert the posted ids.
    public static function syncUserRoles(int $userId, array $roleIds): void
    {
        DB::table(self::PIVOT)
            ->where('model_type', self::class)
            ->where('model_id', $userId)
            ->delete();

        $rows = collect($roleIds)
            ->map(fn ($roleId) => (int) $roleId)
            ->unique()
            ->map(fn (int $roleId) => [
                'role_id' => $roleId,
                'model_type' => self::class,
                'model_id' => $userId,
            ])
            ->values()
            ->all();

        if ($rows) {
            DB::table(self::PIVOT)->insert($rows);
        }

        // The permission map is cached, so every write has to drop it.
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    // Give a self-registered account the Customer role (what /register and the first Google
    // sign-in do). It ADDS the role: syncUserRoles() would replace the user's others. Returns
    // false when the role does not exist yet (PermissionSeeder has not run): the account is
    // then left role-less rather than failing the sign-up.
    public static function giveCustomerRole(int $userId): bool
    {
        $roleId = DB::table('roles')
            ->where('name', Role::CUSTOMER)
            ->where('guard_name', 'web')
            ->value('id');

        if (! $roleId) {
            return false;
        }

        // The pivot's primary key is (role, model type, model id), so a repeat is ignored.
        DB::table(self::PIVOT)->insertOrIgnore([
            'role_id' => (int) $roleId,
            'model_type' => self::class,
            'model_id' => $userId,
        ]);

        // The permission map is cached, so every write has to drop it.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return true;
    }
}
