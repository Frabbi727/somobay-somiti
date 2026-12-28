<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Accounting\Enums\ExpenseStatus;
use App\Domain\Accounting\Models\Expense;
use App\Domain\Settings\Services\ApprovalAuthority;
use App\Enums\Area;
use App\Enums\Permission;
use App\Models\User;

/**
 * Maker-checker for spending: the cashier or accountant records; the Admin (or someone
 * else the Admin allowed) approves, and above the threshold only the Admin.
 */
final class ExpensePolicy
{
    public function viewAny(User $user): bool
    {
        return Area::Collections->allows($user);
    }

    public function view(User $user, Expense $expense): bool
    {
        return Area::Collections->allows($user);
    }

    public function create(User $user): bool
    {
        return $user->may(Permission::ExpensesRecord);
    }

    public function approve(User $user, Expense $expense): bool
    {
        // Locked rule: at or above the large-expense threshold only the Admin approves.
        return $expense->status === ExpenseStatus::Pending
            && (! $expense->needsAdmin() || ApprovalAuthority::isAdmin($user))
            && ApprovalAuthority::allows($user, Permission::ExpensesApprove, $expense->recorded_by);
    }

    /**
     * The same people who may approve it: a large expense waits for the Admin either way.
     */
    public function reject(User $user, Expense $expense): bool
    {
        return $this->approve($user, $expense);
    }

    public function cancel(User $user, Expense $expense): bool
    {
        return $expense->status === ExpenseStatus::Pending && $expense->recorded_by === $user->id;
    }

    public function reverse(User $user, Expense $expense): bool
    {
        return $expense->status === ExpenseStatus::Approved
            && ApprovalAuthority::allows($user, Permission::ExpensesReverse, $expense->approved_by);
    }

    public function update(User $user, Expense $expense): bool
    {
        return false;
    }

    public function delete(User $user, Expense $expense): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, Expense $expense): bool
    {
        return false;
    }
}
