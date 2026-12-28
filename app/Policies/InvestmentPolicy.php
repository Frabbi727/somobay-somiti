<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Investments\Enums\InvestmentStatus;
use App\Domain\Investments\Models\Investment;
use App\Domain\Settings\Services\ApprovalAuthority;
use App\Enums\Area;
use App\Enums\Permission;
use App\Models\User;

/**
 * The accountant or secretary records an investment; the president approves it (§1.3) and is the
 * one who may write it down or close it.
 */
final class InvestmentPolicy
{
    public function viewAny(User $user): bool
    {
        return Area::Accounting->allows($user);
    }

    public function view(User $user, Investment $investment): bool
    {
        return Area::Accounting->allows($user);
    }

    public function create(User $user): bool
    {
        return $user->may(Permission::InvestmentsRecord);
    }

    public function approve(User $user, Investment $investment): bool
    {
        return $investment->status === InvestmentStatus::Pending
            && ApprovalAuthority::allows($user, Permission::InvestmentsApprove, $investment->recorded_by);
    }

    public function reject(User $user, Investment $investment): bool
    {
        return $this->approve($user, $investment);
    }

    public function cancel(User $user, Investment $investment): bool
    {
        return $investment->status === InvestmentStatus::Pending && $investment->recorded_by === $user->id;
    }

    /**
     * More money put into an investment that is already active (recorded now, approved by someone else).
     */
    public function addTopUp(User $user, Investment $investment): bool
    {
        return $investment->status === InvestmentStatus::Active && $user->may(Permission::InvestmentsRecord);
    }

    /**
     * What an active investment is expected to pay (rent, profit) and how often. Tracking only.
     */
    public function setExpectedReturn(User $user, Investment $investment): bool
    {
        return $investment->status === InvestmentStatus::Active && $user->may(Permission::InvestmentsRecord);
    }

    /**
     * Profit received on an active investment (P10.S2).
     */
    public function recordIncome(User $user, Investment $investment): bool
    {
        return in_array($investment->status, [InvestmentStatus::Active, InvestmentStatus::Closed], true)
            && $user->may(Permission::InvestmentsIncome);
    }

    public function impair(User $user, Investment $investment): bool
    {
        return $investment->status === InvestmentStatus::Active && $user->may(Permission::InvestmentsWriteDown);
    }

    public function close(User $user, Investment $investment): bool
    {
        return $investment->status === InvestmentStatus::Active && $user->may(Permission::InvestmentsClose);
    }

    /**
     * Undo an approval made by mistake: someone other than the approver (like reversing a payment).
     */
    public function reverse(User $user, Investment $investment): bool
    {
        return $investment->status === InvestmentStatus::Active
            && ApprovalAuthority::allows($user, Permission::InvestmentsReverse, $investment->approved_by);
    }

    public function update(User $user, Investment $investment): bool
    {
        return false;
    }

    public function delete(User $user, Investment $investment): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, Investment $investment): bool
    {
        return false;
    }
}
