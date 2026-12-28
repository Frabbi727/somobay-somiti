<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Settings\Services\ApprovalAuthority;
use App\Domain\YearEnd\Enums\YearEndStatus;
use App\Domain\YearEnd\Models\YearEnd;
use App\Enums\Area;
use App\Enums\Permission;
use App\Models\User;

/**
 * The accountant prepares; the president and an accountant approve (T3) before it posts (§1.3, W8).
 * The accountant who signs is never the one who prepared it.
 */
final class YearEndPolicy
{
    public function viewAny(User $user): bool
    {
        return Area::Accounting->allows($user);
    }

    public function view(User $user, YearEnd $yearEnd): bool
    {
        return Area::Accounting->allows($user);
    }

    public function create(User $user): bool
    {
        return $user->may(Permission::YearEndPrepare);
    }

    public function approve(User $user, YearEnd $yearEnd): bool
    {
        return $yearEnd->status === YearEndStatus::Draft
            && ApprovalAuthority::allows($user, Permission::YearEndApprove, $yearEnd->prepared_by);
    }

    public function update(User $user, YearEnd $yearEnd): bool
    {
        return false;
    }

    public function delete(User $user, YearEnd $yearEnd): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, YearEnd $yearEnd): bool
    {
        return false;
    }
}
