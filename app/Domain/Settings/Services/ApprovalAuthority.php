<?php

declare(strict_types=1);

namespace App\Domain\Settings\Services;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\User;

/**
 * The one place that says who may decide a request and whether someone may decide their own.
 *
 * The Admin decides everything alone, including what they entered themselves; such a decision is
 * marked (self_decided / self_reversed) so it stays visible, and the database refuses an unmarked
 * one. Anyone else the Admin gives an approval permission still needs a second person. Status
 * checks, posting rules and "never delete" are not decided here and bind the Admin too.
 */
final class ApprovalAuthority
{
    public const Role ADMIN = Role::SuperAdmin;

    public static function isAdmin(User $user): bool
    {
        return $user->hasAnyOf(self::ADMIN);
    }

    /**
     * Whether the user may decide something the given people entered, approved or paid.
     */
    public static function allows(User $user, Permission $permission, ?int ...$others): bool
    {
        return $user->may($permission) && ! self::needsSecondPerson($user, ...$others);
    }

    /**
     * Whether the user had a hand in it and, not being the Admin, must leave it to someone else.
     */
    public static function needsSecondPerson(User $user, ?int ...$others): bool
    {
        return self::isOwn($user, ...$others) && ! self::isAdmin($user);
    }

    public static function isOwn(User $user, ?int ...$others): bool
    {
        return in_array($user->id, $others, true);
    }

    /**
     * The role a decision is recorded under.
     */
    public static function decidingRole(User $user): Role
    {
        foreach ([self::ADMIN, Role::President, Role::Secretary, Role::Accountant, Role::Cashier] as $role) {
            if ($user->hasAnyOf($role)) {
                return $role;
            }
        }

        throw new \LogicException('Only staff decide requests.');
    }
}
