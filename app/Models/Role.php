<?php

namespace App\Models;

use App\Support\TableCache;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role as SpatieRole;
use Spatie\Permission\PermissionRegistrar;

// Roles and the permissions they hold. The rows are read and written with the
// query builder like the other CRUD models; the class still extends Spatie's
// Role so the users' `roles` relation and the permission checks keep working.
class Role extends SpatieRole
{
    // The permissions the app checks, in the order the picker lists them.
    public const PERMISSIONS = [
        'view roles', 'create roles', 'edit roles', 'delete roles',
        'view users', 'create users', 'edit users', 'delete users',
        'view settings', 'edit settings',
        // The approval matrix. 'manage approvals' edits it (Super Admin only by default: it hands out the right to approve). The
        // other eight say a person MAY be picked as approver of one level (a role holds them); the matrix says who IS. Both are
        // needed to approve, together with the view permission of the flow (App-Support-Approvals).
        'manage approvals',
        'bill-first approvals', 'bill-final approvals', 'bill-check approvals',
        'incident-approve approvals', 'incident-validate approvals', 'incident-charge approvals',
        'adjustment-first approvals', 'adjustment-final approvals',
        'view audit-logs',
        // The search box that jumps to a page. Not for the Customer role.
        'view quick-links',
        'view masterlists', 'edit masterlists',
        // "view trips" / "view bills" see every company; "confirm …" is the trucker side (own company only).
        // (No apostrophes in this list: scripts/harness.php reads every quoted string as a permission.)
        'view trips', 'upload trips', 'manage trips', 'dispatch trips', 'confirm trips', 'share trips',
        // Hides a finished trip from the Trips list, and brings it back. Logistics and Manager hold it.
        'archive trips',
        // What a trip is paid: the rate on a trip and the Rates and Salary matrix lists. The Depot and Depot Head roles do not hold it.
        'view rates',
        // Who gives the 1st approval, the 2nd approval and the check of a bill: the approval permissions above plus the matrix.
        'view bills', 'generate bills', 'adjust bills', 'process bills', 'confirm bills',
        // Problems on trips. "view incidents" sees every company. The depot files a report; who approves it, who validates it
        // and who charges it is the approval permissions above plus the matrix.
        'view incidents', 'report incidents', 'contest incidents', 'resolve incidents',
        // Billing adjustment requests: a trucker asks for a positive or negative amount on its next bill. "view adjustments" sees
        // every company; "request adjustments" is the trucker side (own company only). Approver 01 and 02 are the approval
        // permissions above plus the matrix.
        'view adjustments', 'request adjustments',
        // Pay of the drivers and helpers of our own trucks.
        'view crew-pay',
        // The trucker side: the drivers and helpers of their own company.
        'manage drivers',
        // Messages to everyone or to chosen roles (a holiday cut-off, a depot closure).
        'send announcements',
        // The dashboard cards.
        'view work-queue', 'view dashboard-today', 'view dashboard-reminders', 'view dashboard-calendar',
        'view dashboard-money', 'view dashboard-pipeline', 'view dashboard-trend', 'view dashboard-delivery',
        'view dashboard-truckers',
    ];

    // How the roles page groups the permissions: section => the resources in it
    // (the words after the action in a permission name). Only the picker's layout;
    // nothing is checked against it.
    public const PERMISSION_SECTIONS = [
        'Operations' => ['trips', 'rates', 'bills', 'adjustments', 'incidents', 'drivers', 'crew-pay', 'announcements', 'masterlists', 'work-queue'],
        'Administration' => ['roles', 'users', 'settings', 'approvals', 'audit-logs', 'quick-links'],
    ];

    // The account of a trucking company (users.trucker_id says which).
    public const TRUCKER = 'Trucker';

    // Never on the Trucker role: any of them shows every company, and a trucker may only see their
    // own (the account is linked to it under Master Data, Truckers, Accounts).
    public const NOT_FOR_TRUCKERS = ['view trips', 'view bills', 'view incidents', 'view adjustments'];

    // The job roles BusinessRoleSeeder creates once. An admin can change them afterwards.
    public const BUSINESS_ROLES = [
        self::TRUCKER => ['confirm trips', 'view rates', 'confirm bills', 'request adjustments', 'manage drivers', 'contest incidents', 'view work-queue', 'view dashboard-today', 'view dashboard-calendar'],
        'Logistics' => ['view crew-pay', 'view trips', 'upload trips', 'manage trips', 'share trips', 'archive trips', 'view rates', 'view bills', 'generate bills', 'adjust bills', 'view adjustments', 'view masterlists', 'edit masterlists', 'view incidents', 'resolve incidents', 'bill-first approvals', 'incident-validate approvals', 'adjustment-first approvals', 'send announcements', 'view work-queue', 'view dashboard-today', 'view dashboard-reminders', 'view dashboard-calendar'],
        'Depot' => ['view trips', 'manage trips', 'dispatch trips', 'share trips', 'view incidents', 'report incidents', 'view masterlists', 'view work-queue', 'view dashboard-today', 'view dashboard-reminders', 'view dashboard-calendar'],
        // The head of a depot: all of the Depot. Whether it approves the incident reports it files is the approval matrix's say.
        'Depot Head' => ['view trips', 'manage trips', 'dispatch trips', 'share trips', 'view incidents', 'report incidents', 'incident-approve approvals', 'view masterlists', 'view work-queue', 'view dashboard-today', 'view dashboard-reminders', 'view dashboard-calendar'],
        'Manager' => ['view crew-pay', 'view trips', 'archive trips', 'view rates', 'view bills', 'view adjustments', 'view incidents', 'bill-final approvals', 'incident-charge approvals', 'adjustment-final approvals', 'send announcements', 'view work-queue', 'view dashboard-today', 'view dashboard-calendar', 'view dashboard-money', 'view dashboard-pipeline', 'view dashboard-trend', 'view dashboard-delivery', 'view dashboard-truckers'],
        'Finance' => ['view crew-pay', 'view rates', 'view bills', 'view adjustments', 'process bills', 'bill-check approvals', 'view masterlists', 'view work-queue'],
    ];

    // The seeded role that holds every permission.
    public const SUPER_ADMIN = 'Super Admin';

    // The seeded role everyone who signs up themselves is given (User::giveCustomerRole). Rename it
    // when the product has a better word for its end users; the name is looked up in a few places
    // (grep Role::CUSTOMER).
    public const CUSTOMER = 'Customer';

    // What the Customer role is seeded with. The roles page can change this afterwards; running the
    // seeder again puts it back to this list. Empty until the product has something for them to do.
    public const CUSTOMER_PERMISSIONS = [];

    // Protected roles: they cannot be edited or deleted from the app. Add a
    // name here to lock another role, and remove it to unlock the role again.
    // Nothing in the UI can change this list.
    public const PROTECTED = [
        self::SUPER_ADMIN,
    ];

    // Roles the app looks up by name: they can be edited, but never renamed or deleted.
    // New sign-ups are given the role called Customer (User::giveCustomerRole), so whoever
    // could free that name could decide what every stranger gets.
    public const NAME_LOCKED = [
        self::CUSTOMER,
    ];

    // Table names, matching config/permission.php.
    protected const TABLE = 'roles';

    protected const PIVOT_ROLE = 'role_has_permissions';

    protected const PIVOT_USER = 'model_has_roles';

    protected const TABLE_PERMISSION = 'permissions';

    protected $table = self::TABLE;

    /* -------- Reads -------- */

    // Get every role with the number of permissions and users it has, for the feed.
    public static function getAll(): Collection
    {
        return TableCache::remember(['roles', 'role_has_permissions', 'model_has_roles'], 'role.all', fn () => self::loadAll());
    }

    // The query behind the cached method above.
    protected static function loadAll(): Collection
    {
        $permissions = DB::table(self::PIVOT_ROLE)
            ->selectRaw('count(*)')
            ->whereColumn('role_id', self::TABLE . '.id');

        $users = DB::table(self::PIVOT_USER)
            ->selectRaw('count(*)')
            ->whereColumn('role_id', self::TABLE . '.id');

        return DB::table(self::TABLE)
            ->select([self::TABLE . '.id', self::TABLE . '.name'])
            ->selectSub($permissions, 'permissions_count')
            ->selectSub($users, 'users_count')
            ->orderBy(self::TABLE . '.name')
            ->get()
            ->map(function (object $role) {
                // The feed and the drawers mark a protected role, so the table
                // can show it and the buttons can stay away.
                $role->is_protected = self::isProtectedName($role->name);

                return $role;
            });
    }

    // Get one role with its permissions and user count, for the drawers.
    // Named findOneById because the package's Role::findById() is taken.
    public static function findOneById(int $roleId): ?object
    {
        $role = DB::table(self::TABLE)->where('id', $roleId)->first();

        if (! $role) {
            return null;
        }

        // Ids tick the checkboxes in the edit drawer, names are printed by the
        // view drawer, so both travel with the record.
        $role->permissions = self::permissionIds($roleId);
        $role->permission_names = self::permissionNames($roleId);
        $role->permission_groups = self::groupsOf($role->permissions);
        $role->users_count = self::countUsers($roleId);
        $role->is_protected = self::isProtectedName($role->name);
        // The edit drawer makes the name read only.
        $role->name_locked = self::isNameLockedName($role->name);

        return $role;
    }

    // Every role's name and raw permission names, keyed by role id: what AccessGuard
    // compares with the acting user's own.
    public static function accessById(): array
    {
        return TableCache::remember([self::TABLE, self::PIVOT_ROLE, self::TABLE_PERMISSION], 'role.access', function () {
            $permissions = DB::table(self::PIVOT_ROLE)
                ->join(self::TABLE_PERMISSION, self::TABLE_PERMISSION . '.id', '=', self::PIVOT_ROLE . '.permission_id')
                ->get([self::PIVOT_ROLE . '.role_id', self::TABLE_PERMISSION . '.name'])
                ->groupBy('role_id');

            return DB::table(self::TABLE)
                ->get(['id', 'name'])
                ->mapWithKeys(fn (object $role) => [(int) $role->id => [
                    'name' => $role->name,
                    'permissions' => $permissions->get($role->id, collect())->pluck('name')->all(),
                ]])
                ->all();
        });
    }

    // Raw permission names keyed by id.
    public static function permissionNamesById(): array
    {
        return TableCache::remember([self::TABLE_PERMISSION], 'role.permission_names_by_id', fn () => array_column(self::permissionOptionsRaw(), 'name', 'id'));
    }

    // Check whether the role exists (before updating or deleting it).
    public static function existsById(int $roleId): bool
    {
        return DB::table(self::TABLE)->where('id', $roleId)->exists();
    }

    // Is this role one of the protected ones? Read from the table, so a renamed
    // row cannot keep a lock the list no longer grants.
    public static function isProtected(int $roleId): bool
    {
        $name = DB::table(self::TABLE)->where('id', $roleId)->value('name');

        return $name !== null && self::isProtectedName($name);
    }

    // Is this role name protected?
    public static function isProtectedName(string $name): bool
    {
        return in_array($name, self::PROTECTED, true);
    }

    // The role's name when it may not be renamed or deleted, else null.
    public static function lockedName(int $roleId): ?string
    {
        $name = DB::table(self::TABLE)->where('id', $roleId)->value('name');

        return $name !== null && self::isNameLockedName($name) ? $name : null;
    }

    public static function isNameLockedName(string $name): bool
    {
        return in_array($name, self::NAME_LOCKED, true);
    }

    // Check whether the role is still held by a live user.
    public static function isAssignedToUsers(int $roleId): bool
    {
        return DB::table(self::PIVOT_USER)
            ->join('users', 'users.id', '=', self::PIVOT_USER . '.model_id')
            ->where(self::PIVOT_USER . '.role_id', $roleId)
            ->where(self::PIVOT_USER . '.model_type', User::class)
            ->whereNull('users.deleted_at')
            ->exists();
    }

    // Ids of the role's permissions, for the checkboxes in the edit drawer.
    public static function permissionIds(int $roleId): array
    {
        return DB::table(self::PIVOT_ROLE)
            ->where('role_id', $roleId)
            ->pluck('permission_id')
            ->map(fn ($permissionId) => (int) $permissionId)
            ->all();
    }

    // Full names of the role's permissions, for the view drawer.
    public static function permissionNames(int $roleId): array
    {
        return DB::table(self::PIVOT_ROLE)
            ->join(self::TABLE_PERMISSION, self::TABLE_PERMISSION . '.id', '=', self::PIVOT_ROLE . '.permission_id')
            ->where(self::PIVOT_ROLE . '.role_id', $roleId)
            ->orderBy(self::TABLE_PERMISSION . '.name')
            ->pluck(self::TABLE_PERMISSION . '.name')
            ->map(fn (string $name) => self::headline($name))
            ->all();
    }

    // How many live users hold the role.
    public static function countUsers(int $roleId): int
    {
        return DB::table(self::PIVOT_USER)
            ->join('users', 'users.id', '=', self::PIVOT_USER . '.model_id')
            ->where(self::PIVOT_USER . '.role_id', $roleId)
            ->where(self::PIVOT_USER . '.model_type', User::class)
            ->whereNull('users.deleted_at')
            ->count();
    }

    // Str::headline for a permission name or a resource.
    public static function headline(string $value): string
    {
        return Str::headline($value);
    }

    // The permission picker's layout: sections (the areas of the app) holding one
    // row per resource ("Users", "Settings") with one checkbox per action
    // (View, Create, Edit ...). Built from the permission NAMES, "<action>
    // <resource>", so a new permission lands in its resource's row with no change
    // here; only a brand new resource has to be given a section in
    // PERMISSION_SECTIONS (until then it is listed under "Other"). A dashboard
    // widget's permission is the exception: its row and its chip's label come from
    // config/dashboard.php, so many widgets share one row.
    public static function permissionGroups(): array
    {
        return TableCache::remember(['permissions'], 'role.permission_groups', fn () => self::loadPermissionGroups());
    }

    // The query behind the cached method above.
    protected static function loadPermissionGroups(): array
    {
        $sectionOf = [];

        foreach (self::PERMISSION_SECTIONS as $section => $resources) {
            foreach ($resources as $resource) {
                $sectionOf[$resource] = $section;
            }
        }

        // section => resource => [permission, ...], in PERMISSIONS order.
        $tree = [];

        $widgets = collect(config('dashboard.widgets'))->keyBy('permission');

        foreach (self::permissionOptionsRaw() as $permission) {
            [$action, $resource] = array_pad(explode(' ', $permission['name'], 2), 2, '');

            if ($resource === '') {
                [$action, $resource] = ['', $action];
            }

            if ($widget = $widgets->get($permission['name'])) {
                [$action, $resource] = [$widget['label'], $widget['row']];
            }

            $section = $sectionOf[$resource] ?? 'Other';

            $tree[$section][$resource][] = [
                'id' => $permission['id'],
                'action' => $action === '' ? self::headline($resource) : Str::headline($action),
                'name' => self::headline($permission['name']),
            ];
        }

        $groups = [];

        // Sections in the order of PERMISSION_SECTIONS, "Other" last.
        foreach ([...array_keys(self::PERMISSION_SECTIONS), 'Other'] as $section) {
            if (empty($tree[$section])) {
                continue;
            }

            $resources = [];

            // Rows in the order the section lists them, strangers after them.
            $order = array_flip(self::PERMISSION_SECTIONS[$section] ?? []);
            $names = array_keys($tree[$section]);
            usort($names, fn ($a, $b) => ($order[$a] ?? 999) <=> ($order[$b] ?? 999));

            foreach ($names as $resource) {
                $resources[] = [
                    'label' => self::headline($resource),
                    'permissions' => $tree[$section][$resource],
                ];
            }

            $groups[] = ['label' => $section, 'resources' => $resources];
        }

        return $groups;
    }

    // permissionGroups() narrowed to the given permission ids: only the sections
    // and rows that hold one, each with only its granted actions. The view drawer
    // prints it as it is.
    public static function groupsOf(array $permissionIds): array
    {
        $granted = array_flip($permissionIds);
        $groups = [];

        foreach (self::permissionGroups() as $group) {
            $rows = [];

            foreach ($group['resources'] as $row) {
                $actions = array_values(array_filter($row['permissions'], fn (array $permission) => isset($granted[$permission['id']])));

                if ($actions) {
                    $rows[] = ['label' => $row['label'], 'permissions' => $actions];
                }
            }

            if ($rows) {
                $groups[] = ['label' => __($group['label']), 'resources' => $rows];
            }
        }

        return $groups;
    }

    // Every permission as [id, name] (the raw name), in PERMISSIONS order.
    protected static function permissionOptionsRaw(): array
    {
        return DB::table(self::TABLE_PERMISSION)
            ->get(['id', 'name'])
            ->sortBy(function (object $permission) {
                $position = array_search($permission->name, self::PERMISSIONS, true);

                return $position === false ? count(self::PERMISSIONS) : $position;
            })
            ->map(fn (object $permission) => ['id' => (int) $permission->id, 'name' => $permission->name])
            ->values()
            ->all();
    }

    // Every role as a choice for the user form's picker.
    public static function options(): array
    {
        return TableCache::remember(['roles'], 'role.options', fn () => self::loadOptions());
    }

    // The query behind the cached method above.
    protected static function loadOptions(): array
    {
        return DB::table(self::TABLE)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (object $role) => ['id' => (int) $role->id, 'name' => $role->name])
            ->all();
    }

    /* -------- Writes -------- */

    // Create a role with its permissions and return its id.
    public static function createRole(array $attributes, array $permissionIds): int
    {
        $now = now();

        $roleId = (int) DB::table(self::TABLE)->insertGetId([
            'name' => $attributes['name'],
            'guard_name' => 'web',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        self::syncRolePermissions($roleId, $permissionIds);

        return $roleId;
    }

    // Rename a role and replace its permissions; returns the number of changed rows.
    public static function updateRole(int $roleId, array $attributes, array $permissionIds): int
    {
        $changed = DB::table(self::TABLE)
            ->where('id', $roleId)
            ->update(['name' => $attributes['name'], 'updated_at' => now()]);

        self::syncRolePermissions($roleId, $permissionIds);

        return $changed;
    }

    // Delete a role. The roles table has no soft delete, so the row goes; its
    // permission rows go with it.
    public static function deleteRole(int $roleId): bool
    {
        self::syncRolePermissions($roleId, []);

        return DB::table(self::TABLE)->where('id', $roleId)->delete() === 1;
    }

    // Replace a role's permissions: delete that role's rows, insert the posted ids.
    public static function syncRolePermissions(int $roleId, array $permissionIds): void
    {
        DB::table(self::PIVOT_ROLE)->where('role_id', $roleId)->delete();

        $rows = collect($permissionIds)
            ->map(fn ($permissionId) => (int) $permissionId)
            ->unique()
            ->map(fn (int $permissionId) => ['role_id' => $roleId, 'permission_id' => $permissionId])
            ->values()
            ->all();

        if ($rows) {
            DB::table(self::PIVOT_ROLE)->insert($rows);
        }

        // The permission map is cached, so every write has to drop it.
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}