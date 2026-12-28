<?php

declare(strict_types=1);

use App\Domain\Settings\Services\ApprovalAuthority;
use App\Domain\Settings\Services\RolePermissions;
use App\Enums\Permission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * One approval by the Admin (super admin), decided on 2026-12-28.
 *
 * - The Admin may decide what they entered themselves, but only when the row says so
 *   (self_decided / self_reversed). An unmarked one is still refused by the database.
 * - Approval permissions move to the Admin. The grid as it was is kept in the audit log.
 * - A year-end has one approval; the president's and accountant's old signatures stay.
 *
 * The CHECKs are NOT VALID so rows written before an older rule are left alone.
 */
return new class extends Migration
{
    private const string BACKUP_EVENT = 'single_admin_approval';

    /** @var array<string, string> table => who entered it */
    private const array DECIDED = [
        'payments' => 'recorded_by',
        'expenses' => 'recorded_by',
        'fund_transfers' => 'recorded_by',
        'investments' => 'recorded_by',
        'investment_top_ups' => 'recorded_by',
    ];

    public function up(): void
    {
        foreach ([...array_keys(self::DECIDED), 'financial_settings_versions', 'journal_drafts', 'member_exits', 'rate_plans', 'year_ends'] as $table) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->boolean('self_decided')->default(false));
        }

        foreach ([...array_keys(self::DECIDED), 'member_exit_payout_reversals'] as $table) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->boolean('self_reversed')->default(false));
        }

        Schema::table('year_ends', function (Blueprint $table): void {
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('approved_at')->nullable();
        });

        foreach (self::DECIDED as $table => $maker) {
            DB::unprepared(<<<SQL
                ALTER TABLE {$table} DROP CONSTRAINT {$table}_checker_differs, DROP CONSTRAINT {$table}_reverser_differs;
                ALTER TABLE {$table} ADD CONSTRAINT {$table}_checker_differs
                    CHECK (approved_by IS NULL OR approved_by <> {$maker} OR self_decided) NOT VALID;
                ALTER TABLE {$table} ADD CONSTRAINT {$table}_reverser_differs
                    CHECK (reversed_by IS NULL OR approved_by IS NULL OR reversed_by <> approved_by OR self_reversed) NOT VALID;
                SQL);
        }

        DB::unprepared(<<<'SQL'
            ALTER TABLE financial_settings_versions DROP CONSTRAINT financial_settings_checker_differs;
            ALTER TABLE financial_settings_versions ADD CONSTRAINT financial_settings_checker_differs
                CHECK (decided_by IS NULL OR decided_by <> proposed_by OR self_decided);
            ALTER TABLE member_exit_payout_reversals DROP CONSTRAINT member_exit_payout_reversals_reverser_differs;
            ALTER TABLE member_exit_payout_reversals ADD CONSTRAINT member_exit_payout_reversals_reverser_differs
                CHECK (reversed_by <> paid_by OR self_reversed);
            ALTER TABLE year_ends ADD CONSTRAINT year_ends_checker_differs
                CHECK (approved_by IS NULL OR approved_by <> prepared_by OR self_decided);

            CREATE OR REPLACE FUNCTION journal_drafts_poster_differs() RETURNS trigger AS $$
            DECLARE
                poster bigint;
            BEGIN
                IF OLD.journal_entry_id IS NULL AND NEW.journal_entry_id IS NOT NULL AND NOT NEW.self_decided THEN
                    SELECT posted_by INTO poster FROM journal_entries WHERE id = NEW.journal_entry_id;

                    IF poster = NEW.created_by OR poster = NEW.updated_by THEN
                        RAISE EXCEPTION 'journal draft % must be posted by someone other than its author', NEW.id
                            USING ERRCODE = 'check_violation';
                    END IF;
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            SQL);

        // Someone who approved half of a plan as president or secretary may, as Admin, still turn it down.
        Schema::table('rate_plan_approvals', function (Blueprint $table): void {
            $table->dropUnique(['rate_plan_id', 'submission_no', 'user_id']);
            $table->unique(['rate_plan_id', 'submission_no', 'user_id', 'decision']);
        });

        $this->moveApprovalsToAdmin();
    }

    /**
     * Only possible while nothing has been self-decided: the old rules refuse such rows.
     */
    public function down(): void
    {
        foreach (self::DECIDED as $table => $maker) {
            DB::unprepared(<<<SQL
                ALTER TABLE {$table} DROP CONSTRAINT {$table}_checker_differs, DROP CONSTRAINT {$table}_reverser_differs;
                ALTER TABLE {$table} ADD CONSTRAINT {$table}_checker_differs CHECK (approved_by IS NULL OR approved_by <> {$maker});
                ALTER TABLE {$table} ADD CONSTRAINT {$table}_reverser_differs
                    CHECK (reversed_by IS NULL OR approved_by IS NULL OR reversed_by <> approved_by) NOT VALID;
                SQL);
        }

        DB::unprepared(<<<'SQL'
            ALTER TABLE financial_settings_versions DROP CONSTRAINT financial_settings_checker_differs;
            ALTER TABLE financial_settings_versions ADD CONSTRAINT financial_settings_checker_differs
                CHECK (decided_by IS NULL OR decided_by <> proposed_by);
            ALTER TABLE member_exit_payout_reversals DROP CONSTRAINT member_exit_payout_reversals_reverser_differs;
            ALTER TABLE member_exit_payout_reversals ADD CONSTRAINT member_exit_payout_reversals_reverser_differs
                CHECK (reversed_by <> paid_by);
            ALTER TABLE year_ends DROP CONSTRAINT year_ends_checker_differs;

            CREATE OR REPLACE FUNCTION journal_drafts_poster_differs() RETURNS trigger AS $$
            DECLARE
                poster bigint;
            BEGIN
                IF OLD.journal_entry_id IS NULL AND NEW.journal_entry_id IS NOT NULL THEN
                    SELECT posted_by INTO poster FROM journal_entries WHERE id = NEW.journal_entry_id;

                    IF poster = NEW.created_by OR poster = NEW.updated_by THEN
                        RAISE EXCEPTION 'journal draft % must be posted by someone other than its author', NEW.id
                            USING ERRCODE = 'check_violation';
                    END IF;
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            SQL);

        Schema::table('rate_plan_approvals', function (Blueprint $table): void {
            $table->dropUnique(['rate_plan_id', 'submission_no', 'user_id', 'decision']);
            $table->unique(['rate_plan_id', 'submission_no', 'user_id']);
        });

        Schema::table('year_ends', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn('approved_at');
        });

        foreach ([...array_keys(self::DECIDED), 'member_exit_payout_reversals'] as $table) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn('self_reversed'));
        }

        foreach ([...array_keys(self::DECIDED), 'financial_settings_versions', 'journal_drafts', 'member_exits', 'rate_plans', 'year_ends'] as $table) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn('self_decided'));
        }

        $this->restoreGrid();
    }

    private function moveApprovalsToAdmin(): void
    {
        $before = $this->grants();
        $inUse = DB::table('users')->exists();
        $couldInvite = $this->holders(Permission::MembersCreate);

        app(RolePermissions::class)->installDefaults();

        $adminId = DB::table('roles')->where('name', ApprovalAuthority::ADMIN->value)->where('guard_name', RolePermissions::GUARD)->value('id');
        $approvals = array_values(array_map(
            fn (Permission $permission): string => $permission->value,
            array_filter(Permission::cases(), fn (Permission $permission): bool => $permission->isApproval()),
        ));

        // Whoever could create members could invite them, and still can.
        $inviteId = DB::table('permissions')->where('name', Permission::MembersInvite->value)->value('id');
        foreach ($couldInvite as $roleId) {
            DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $inviteId, 'role_id' => $roleId]);
        }

        DB::table('role_has_permissions')
            ->whereIn('permission_id', DB::table('permissions')->whereIn('name', $approvals)->select('id'))
            ->where('role_id', '<>', $adminId)
            ->delete();

        foreach (DB::table('permissions')->where('guard_name', RolePermissions::GUARD)->pluck('id') as $permissionId) {
            DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $adminId]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        if ($inUse) {
            activity('permissions')->event(self::BACKUP_EVENT)
                ->withProperties(['before' => $before, 'after' => $this->grants()])
                ->log('approvals moved to the Admin');
        }
    }

    private function restoreGrid(): void
    {
        $properties = DB::table('activity_log')->where('event', self::BACKUP_EVENT)->latest('id')->value('properties');

        if ($properties === null) {
            return;
        }

        /** @var array<string, list<string>> $before */
        $before = json_decode((string) $properties, true, flags: JSON_THROW_ON_ERROR)['before'];
        $roles = DB::table('roles')->where('guard_name', RolePermissions::GUARD)->pluck('id', 'name');
        $permissions = DB::table('permissions')->where('guard_name', RolePermissions::GUARD)->pluck('id', 'name');

        DB::table('role_has_permissions')->whereIn('role_id', $roles->values())->delete();

        foreach ($before as $role => $names) {
            foreach ($names as $name) {
                DB::table('role_has_permissions')->insert(['role_id' => $roles[$role], 'permission_id' => $permissions[$name]]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * @return array<string, list<string>> role => permissions
     */
    private function grants(): array
    {
        $grants = [];

        $rows = DB::table('role_has_permissions')
            ->join('roles', 'roles.id', '=', 'role_has_permissions.role_id')
            ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
            ->where('roles.guard_name', RolePermissions::GUARD)
            ->orderBy('permissions.name')
            ->get(['roles.name as role', 'permissions.name as permission']);

        foreach ($rows as $row) {
            $grants[(string) $row->role][] = (string) $row->permission;
        }

        return $grants;
    }

    /**
     * @return list<int>
     */
    private function holders(Permission $permission): array
    {
        return array_values(DB::table('role_has_permissions')
            ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
            ->where('permissions.name', $permission->value)
            ->pluck('role_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all());
    }
};
