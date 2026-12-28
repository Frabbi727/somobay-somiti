<?php

declare(strict_types=1);

use App\Domain\Accounting\Actions\ApproveExpense;
use App\Domain\Accounting\Actions\OpenFiscalYear;
use App\Domain\Accounting\Actions\PostJournal;
use App\Domain\Accounting\Actions\PostJournalDraft;
use App\Domain\Accounting\Actions\RecordExpense;
use App\Domain\Accounting\Actions\RejectExpense;
use App\Domain\Accounting\Actions\ReverseExpense;
use App\Domain\Accounting\Actions\SaveJournalDraft;
use App\Domain\Accounting\Data\ExpenseData;
use App\Domain\Accounting\Data\JournalDraftData;
use App\Domain\Accounting\Enums\ExpenseStatus;
use App\Domain\Accounting\Models\Expense;
use App\Domain\Accounting\Models\JournalEntry;
use App\Domain\Reporting\RecordTimeline;
use App\Domain\Shared\Exceptions\DomainRuleViolation;
use App\Enums\Permission;
use App\Enums\Role;
use App\Filament\Pages\ApprovalsPage;
use App\Models\User;
use App\Support\Money\Money;
use Database\Seeders\ChartOfAccountsSeeder;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    travelTo('2026-08-20');
    app()->setLocale('en');
    Filament::setCurrentPanel('admin');
    $this->seed(ChartOfAccountsSeeder::class);
    $this->admin = admin();
    $this->cashier = userWithRole(Role::Cashier);
    app(OpenFiscalYear::class)($this->admin, 2026);
    app(PostJournal::class)($this->admin, simpleEntry('1101', '3101', '50000', '2026-08-01'));
});

function officeExpense(User $by, string $taka = '1500'): Expense
{
    return app(RecordExpense::class)($by, ExpenseData::fromForm([
        'account_id' => account('5101')->id, 'paid_from' => 'cash', 'amount' => Money::ofTaka($taka),
        'spent_on' => '2026-08-18', 'description' => 'Office supplies',
    ]));
}

it('lets the Admin approve and reverse their own entry, and says so in the history', function (): void {
    $expense = app(ApproveExpense::class)($this->admin, officeExpense($this->admin, '25000')); // above the large-expense limit

    expect($expense->status)->toBe(ExpenseStatus::Approved)
        ->and($expense->self_decided)->toBeTrue()
        ->and(collect(app(RecordTimeline::class)->steps($expense))->pluck('reason')->filter()->implode(' '))->toContain(__('timeline.self_decided'));

    $reversed = app(ReverseExpense::class)($this->admin, $expense, 'Shop refunded the money');

    expect($reversed->self_reversed)->toBeTrue()
        ->and(glBalance('5101'))->toBe(0);
    assertBooksTieOut();
});

it('does not mark a decision on someone else’s entry', function (): void {
    expect(app(ApproveExpense::class)($this->admin, officeExpense($this->cashier))->self_decided)->toBeFalse();
});

it('has the database refuse a self-approval that is not marked', function (): void {
    $expense = app(ApproveExpense::class)($this->admin, officeExpense($this->cashier));

    DB::statement('UPDATE expenses SET approved_by = recorded_by WHERE id = ?', [$expense->id]);
})->throws(QueryException::class, 'expenses_checker_differs');

it('still needs a second person when anyone but the Admin approves', function (): void {
    allow(Role::Cashier, Permission::ExpensesApprove);
    $expense = officeExpense($this->cashier->fresh());

    expect(fn () => app(ApproveExpense::class)($this->cashier->fresh(), $expense))->toThrow(AuthorizationException::class)
        ->and(app(ApproveExpense::class)(userWithRole(Role::Cashier), $expense)->status)->toBe(ExpenseStatus::Approved);
});

it('posts an approved entry once, and a rejected one never', function (): void {
    $entries = JournalEntry::query()->count();
    $approved = officeExpense($this->cashier);
    app(ApproveExpense::class)($this->admin, $approved);

    expect(fn () => app(ApproveExpense::class)($this->admin, $approved))->toThrow(DomainRuleViolation::class);

    $rejected = app(RejectExpense::class)($this->admin, officeExpense($this->cashier), 'No bill attached');

    expect(fn () => app(ApproveExpense::class)($this->admin, $rejected))->toThrow(DomainRuleViolation::class)
        ->and(JournalEntry::query()->count())->toBe($entries + 1)
        ->and(glBalance('5101'))->toBe(-150000);
    assertBooksTieOut();
});

it('lets the Admin post a voucher they wrote, but never an unbalanced one', function (): void {
    $draft = fn (string $credit) => app(SaveJournalDraft::class)($this->admin, null, JournalDraftData::fromForm([
        'voucher_type' => 'JV', 'entry_date' => '2026-08-19', 'narration' => 'Cash to bank',
        'lines' => [
            ['account_id' => account('1111')->id, 'debit' => Money::ofTaka('100'), 'credit' => null],
            ['account_id' => account('1101')->id, 'debit' => null, 'credit' => Money::ofTaka($credit)],
        ],
    ]));

    expect(fn () => app(PostJournalDraft::class)($this->admin, $draft('90')))->toThrow(DomainRuleViolation::class);

    $balanced = $draft('100');
    app(PostJournalDraft::class)($this->admin, $balanced);

    expect($balanced->fresh()?->self_decided)->toBeTrue();
});

it('approves and rejects from the Approvals page', function (): void {
    $first = officeExpense($this->cashier);
    $second = officeExpense($this->cashier, '700');
    $this->actingAs($this->admin);

    $this->get(ApprovalsPage::getUrl())->assertOk()->assertSee('১,৫০০.০০')->assertSee('৭০০.০০');

    Livewire::test(ApprovalsPage::class)
        ->callAction('expense_approve', data: ['confirm_text' => 'wrong'], arguments: ['record' => $first->id])
        ->assertHasActionErrors(['confirm_text']);
    expect($first->fresh()?->status)->toBe(ExpenseStatus::Pending);

    Livewire::test(ApprovalsPage::class)
        ->callAction('expense_approve', data: ['confirm_text' => $first->expense_no], arguments: ['record' => $first->id])
        ->assertHasNoActionErrors();
    Livewire::test(ApprovalsPage::class)
        ->callAction('expense_reject', data: ['reason' => 'No bill attached', 'confirm_text' => $second->expense_no], arguments: ['record' => $second->id])
        ->assertHasNoActionErrors()
        ->assertSee(__('dashboard.nothing_waiting'))
        ->assertSee('No bill attached')
        ->assertSee($this->admin->name);

    expect($first->fresh()?->status)->toBe(ExpenseStatus::Approved)
        ->and($second->fresh()?->status)->toBe(ExpenseStatus::Rejected);
});

it('keeps the Approvals page from everyone without an approval permission', function (Role $role): void {
    $this->actingAs(userWithRole($role))->get(ApprovalsPage::getUrl())->assertForbidden();
})->with([Role::Cashier, Role::Secretary, Role::Accountant, Role::President, Role::Auditor, Role::Member]);

it('moves the approvals to the Admin on upgrade, keeps the old grid in the audit log, and can put it back', function (): void {
    $migration = require database_path('migrations/2026_12_28_000001_single_admin_approval.php');
    $holders = fn (Permission $permission): array => DB::table('role_has_permissions')
        ->join('roles', 'roles.id', '=', 'role_has_permissions.role_id')
        ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
        ->where('permissions.name', $permission->value)->orderBy('roles.name')->pluck('roles.name')->all();

    // The grid as it was: the president and accountant approve payments, the secretary adds members.
    allow(Role::President, Permission::PaymentsApprove);
    allow(Role::Accountant, Permission::PaymentsApprove);
    allow(Role::Secretary, Permission::MembersCreate);
    (new ReflectionMethod($migration, 'moveApprovalsToAdmin'))->invoke($migration);

    expect($holders(Permission::PaymentsApprove))->toBe(['super_admin'])
        ->and($holders(Permission::MembersCreate))->toBe(['super_admin'])
        ->and($holders(Permission::MembersInvite))->toContain('secretary')
        ->and($holders(Permission::PaymentsRecord))->toContain('cashier', 'accountant', 'super_admin')
        ->and(Activity::query()->where('event', 'single_admin_approval')->latest('id')->firstOrFail()->properties['before']['accountant'])->toContain('payments.approve');

    (new ReflectionMethod($migration, 'restoreGrid'))->invoke($migration);

    expect($holders(Permission::PaymentsApprove))->toBe(['accountant', 'president', 'super_admin']);
});
