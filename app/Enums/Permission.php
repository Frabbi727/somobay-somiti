<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * What a staff role may see or do. The Admin (super admin) holds every permission and cannot lose
 * one; the Admin decides which other role holds which (Settings › Role permissions). defaultRoles()
 * is the starting point.
 *
 * Some rules are never a tick-box and stay in code: only the Admin may decide something they
 * entered themselves (ApprovalAuthority), the Admin's approval above the large-amount thresholds,
 * user management and these permissions (Admin), and the auditor staying read-only (isWrite()
 * permissions can never be given to the auditor).
 */
enum Permission: string implements HasLabel
{
    // Seeing parts of the panel (Area).
    case ViewMembers = 'view.members';
    case ViewCollections = 'view.collections';
    case ViewAccounting = 'view.accounting';
    case ViewGovernance = 'view.governance';
    case ViewRatePlans = 'view.rate_plans';
    case ViewMessaging = 'view.messaging';
    case ViewFinancialReports = 'view.financial_reports';
    case ViewMemberReports = 'view.member_reports';
    case ViewCashReports = 'view.cash_reports';
    case ViewAuditLog = 'view.audit_log';

    // Members.
    case MembersInvite = 'members.invite';
    case RegistrationsDecide = 'registrations.decide';
    case MembersCreate = 'members.create';
    case MembersUpdate = 'members.update';
    case MembersDeactivate = 'members.deactivate';
    case MembersPortalPassword = 'members.portal_password';

    // Collections.
    case PaymentsRecord = 'payments.record';
    case PaymentsApprove = 'payments.approve';
    case PaymentsReverse = 'payments.reverse';
    case DuesGenerate = 'dues.generate';
    case DuesWaive = 'dues.waive';
    case AdvanceRefund = 'advance.refund';
    case AdvanceRefundReverse = 'advance.reverse_refund';
    case ExpensesRecord = 'expenses.record';
    case ExpensesApprove = 'expenses.approve';
    case ExpensesReverse = 'expenses.reverse';
    case TransfersRecord = 'transfers.record';
    case TransfersApprove = 'transfers.approve';
    case TransfersReverse = 'transfers.reverse';

    // Accounting.
    case AccountsManage = 'accounts.manage';
    case JournalsManage = 'journals.manage';
    case JournalsPost = 'journals.post';
    case JournalsReverse = 'journals.reverse';
    case FiscalYearsOpen = 'fiscal_years.open';
    case PeriodsLock = 'periods.lock';
    case StatementsImport = 'statements.import';
    case StatementsMatch = 'statements.match';
    case IntegrityRun = 'integrity.run';

    // Investments, year-end and dividends.
    case InvestmentsRecord = 'investments.record';
    case InvestmentsApprove = 'investments.approve';
    case InvestmentsIncome = 'investments.income';
    case InvestmentsWriteDown = 'investments.write_down';
    case InvestmentsClose = 'investments.close';
    case InvestmentsReverse = 'investments.reverse';
    case YearEndPrepare = 'year_end.prepare';
    case YearEndApprove = 'year_end.approve';
    case DividendsSettle = 'dividends.settle';

    // Governance and exits.
    case MeetingsManage = 'meetings.manage';
    case ResolutionsManage = 'resolutions.manage';
    case ExitsRequest = 'exits.request';
    case ExitsApprove = 'exits.approve';
    case ExitsPay = 'exits.pay';
    case ExitsReversePayout = 'exits.reverse_payout';

    // Settings.
    case RatePlansDraft = 'rate_plans.draft';
    case RatePlansApprove = 'rate_plans.approve';
    case RatePlansLinkResolution = 'rate_plans.link_resolution';
    case RatePlansCancel = 'rate_plans.cancel';
    case FinancialSettingsPropose = 'financial_settings.propose';
    case FinancialSettingsApprove = 'financial_settings.approve';
    case SmsTemplatesEdit = 'sms_templates.edit';
    case SomitiProfileEdit = 'somiti_profile.edit';
    case OpeningImport = 'opening.import';

    // Somiti rules (terms).
    case TermsPublish = 'terms.publish';

    /**
     * The roles that hold this permission until the Admin changes it. Approvals start with the
     * Admin alone.
     *
     * @return list<Role>
     */
    public function defaultRoles(): array
    {
        $others = match (true) {
            $this->area() !== null => $this->area()->roles(),
            $this->isApproval() => [],
            default => match ($this) {
                self::ViewAuditLog => [Role::President, Role::Auditor],
                self::MembersInvite, self::MembersUpdate, self::MembersDeactivate, self::MembersPortalPassword,
                self::MeetingsManage, self::ResolutionsManage, self::ExitsRequest, self::TermsPublish => [Role::Secretary, Role::President],
                self::PaymentsRecord, self::ExpensesRecord, self::TransfersRecord => [Role::Cashier, Role::Accountant, Role::President],
                self::AccountsManage, self::FiscalYearsOpen => [Role::Accountant],
                self::IntegrityRun => [Role::Accountant, Role::Auditor],
                self::InvestmentsRecord, self::FinancialSettingsPropose, self::RatePlansLinkResolution => [Role::Accountant, Role::Secretary, Role::President],
                self::RatePlansDraft => [Role::Secretary, Role::Accountant],
                self::SmsTemplatesEdit => [Role::Secretary],
                self::SomitiProfileEdit, self::OpeningImport => [Role::President],
                default => [Role::Accountant, Role::President],
            },
        };

        return [Role::SuperAdmin, ...array_values(array_filter($others, fn (Role $role): bool => $role !== Role::SuperAdmin))];
    }

    /**
     * The part of the panel this permission opens, for the "view" permissions.
     */
    public function area(): ?Area
    {
        return match ($this) {
            self::ViewMembers => Area::Members,
            self::ViewCollections => Area::Collections,
            self::ViewAccounting => Area::Accounting,
            self::ViewGovernance => Area::Governance,
            self::ViewRatePlans => Area::RatePlans,
            self::ViewMessaging => Area::Messaging,
            self::ViewFinancialReports => Area::FinancialReports,
            self::ViewMemberReports => Area::MemberReports,
            self::ViewCashReports => Area::CashReports,
            default => null,
        };
    }

    public static function forArea(Area $area): self
    {
        foreach (self::cases() as $permission) {
            if ($permission->area() === $area) {
                return $permission;
            }
        }

        throw new \LogicException("No permission for area {$area->value}.");
    }

    /**
     * Whether it changes anything (everything except looking and running read-only checks).
     */
    public function isWrite(): bool
    {
        return ! str_starts_with($this->value, 'view.') && $this !== self::IntegrityRun;
    }

    /**
     * Whether it approves, reverses or pays out, or otherwise finishes something alone. These start
     * with the Admin only; the Admin may give one to another role, for example to cover an absence.
     */
    public function isApproval(): bool
    {
        return in_array($this, [
            self::RegistrationsDecide, self::MembersCreate,
            self::PaymentsApprove, self::PaymentsReverse, self::DuesWaive, self::AdvanceRefund, self::AdvanceRefundReverse,
            self::ExpensesApprove, self::ExpensesReverse, self::TransfersApprove, self::TransfersReverse,
            self::JournalsPost, self::JournalsReverse,
            self::InvestmentsApprove, self::InvestmentsIncome, self::InvestmentsWriteDown, self::InvestmentsClose, self::InvestmentsReverse,
            self::YearEndApprove, self::DividendsSettle,
            self::ExitsApprove, self::ExitsReversePayout,
            self::RatePlansApprove, self::RatePlansCancel, self::FinancialSettingsApprove,
        ], true);
    }

    /**
     * Whether the role may ever hold it: the auditor stays read-only and the super admin never
     * approves, reverses or posts money.
     */
    public function isLockedFor(Role $role): bool
    {
        return $this->lockReason($role) !== null;
    }

    /**
     * Translation key explaining why the role can never hold it, or null when it may.
     */
    public function lockReason(Role $role): ?string
    {
        return match (true) {
            $role === Role::Member => 'permissions.member_locked',
            $role === Role::Auditor && $this->isWrite() => 'permissions.auditor_locked',
            default => null,
        };
    }

    /**
     * Heading the permission is listed under on the settings page.
     */
    public function group(): string
    {
        return match (true) {
            str_starts_with($this->value, 'view.') => 'view',
            str_starts_with($this->value, 'members.'), str_starts_with($this->value, 'terms.') => 'members',
            in_array(explode('.', $this->value)[0], ['payments', 'dues', 'advance', 'expenses', 'transfers'], true) => 'collections',
            in_array(explode('.', $this->value)[0], ['accounts', 'journals', 'fiscal_years', 'periods', 'statements', 'integrity'], true) => 'accounting',
            in_array(explode('.', $this->value)[0], ['investments', 'year_end', 'dividends'], true) => 'investments',
            in_array(explode('.', $this->value)[0], ['meetings', 'resolutions', 'exits'], true) => 'governance',
            default => 'settings',
        };
    }

    /**
     * Staff roles shown as columns on the settings page.
     *
     * @return list<Role>
     */
    public static function editableRoles(): array
    {
        return [Role::President, Role::Secretary, Role::Cashier, Role::Accountant, Role::Auditor, Role::SuperAdmin];
    }

    public function getLabel(): string
    {
        return __('permissions.permission.'.str_replace('.', '_', $this->value));
    }
}
