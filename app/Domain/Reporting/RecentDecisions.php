<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

use App\Domain\Accounting\Enums\ExpenseStatus;
use App\Domain\Accounting\Enums\TransferStatus;
use App\Domain\Accounting\Models\Expense;
use App\Domain\Accounting\Models\FundTransfer;
use App\Domain\Accounting\Models\JournalDraft;
use App\Domain\Contributions\Models\Payment;
use App\Domain\Exits\Models\MemberExit;
use App\Domain\Investments\Enums\InvestmentStatus;
use App\Domain\Investments\Enums\InvestmentTopUpStatus;
use App\Domain\Investments\Models\Investment;
use App\Domain\Investments\Models\InvestmentTopUp;
use App\Domain\Members\Registration\Enums\RegistrationDecisionType;
use App\Domain\Members\Registration\Models\MemberApplication;
use App\Domain\Members\Registration\Models\MemberApplicationDecision;
use App\Domain\Reporting\Data\DecidedItem;
use App\Domain\Settings\Enums\ApprovalDecision;
use App\Domain\Settings\Enums\FinancialSettingsStatus;
use App\Domain\Settings\Models\FinancialSettingsVersion;
use App\Domain\Settings\Models\RatePlan;
use App\Domain\Settings\Models\RatePlanApproval;
use App\Domain\YearEnd\Models\YearEnd;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * The latest approvals and rejections across every queue, read from what the records themselves
 * store (as RecordTimeline does). The full history is the audit log.
 */
final class RecentDecisions
{
    /**
     * @return Collection<int, DecidedItem>
     */
    public function approved(User $viewer, int $limit = 10): Collection
    {
        return $this->latest($viewer, $limit, [
            ...$this->stored('payment', Payment::query()->with('member')->whereNotNull('approved_at'), 'approved_at', 'approved_by', $limit),
            ...$this->stored('expense', Expense::query()->whereNotNull('approved_at'), 'approved_at', 'approved_by', $limit),
            ...$this->stored('transfer', FundTransfer::query()->whereNotNull('approved_at'), 'approved_at', 'approved_by', $limit),
            ...$this->stored('investment', Investment::query()->whereNotNull('approved_at'), 'approved_at', 'approved_by', $limit),
            ...$this->stored('investment_top_up', InvestmentTopUp::query()->with('investment')->whereNotNull('approved_at'), 'approved_at', 'approved_by', $limit),
            ...$this->stored('exit', MemberExit::query()->with('member')->whereNotNull('approved_at'), 'approved_at', 'approved_by', $limit),
            ...$this->stored('year_end', YearEnd::query()->whereNotNull('approved_at'), 'approved_at', 'approved_by', $limit),
            ...$this->stored('financial_settings', FinancialSettingsVersion::query()->with('proposer')->where('status', FinancialSettingsStatus::Approved), 'decided_at', 'decided_by', $limit),
            ...$this->vouchers($limit),
            ...$this->ratePlans(ApprovalDecision::Approve, $limit),
            ...$this->registrations([RegistrationDecisionType::Approve], $limit),
        ]);
    }

    /**
     * Rejected, or sent back for correction.
     *
     * @return Collection<int, DecidedItem>
     */
    public function rejected(User $viewer, int $limit = 10): Collection
    {
        // Except for payments, a rejection is final and has no time of its own: the last update is that moment.
        return $this->latest($viewer, $limit, [
            ...$this->stored('payment', Payment::query()->with('member')->whereNotNull('rejected_at'), 'rejected_at', 'rejected_by', $limit),
            ...$this->stored('expense', Expense::query()->where('status', ExpenseStatus::Rejected), 'updated_at', 'rejected_by', $limit),
            ...$this->stored('transfer', FundTransfer::query()->where('status', TransferStatus::Rejected), 'updated_at', 'rejected_by', $limit),
            ...$this->stored('investment', Investment::query()->where('status', InvestmentStatus::Rejected), 'updated_at', 'rejected_by', $limit),
            ...$this->stored('investment_top_up', InvestmentTopUp::query()->with('investment')->where('status', InvestmentTopUpStatus::Rejected), 'updated_at', 'rejected_by', $limit),
            ...$this->stored('financial_settings', FinancialSettingsVersion::query()->with('proposer')->where('status', FinancialSettingsStatus::Rejected), 'decided_at', 'decided_by', $limit),
            ...$this->ratePlans(ApprovalDecision::Reject, $limit),
            ...$this->registrations([RegistrationDecisionType::Return, RegistrationDecisionType::Reject], $limit),
        ]);
    }

    /**
     * @param  list<DecidedItem>  $items
     * @return Collection<int, DecidedItem>
     */
    private function latest(User $viewer, int $limit, array $items): Collection
    {
        return collect($items)
            ->filter(fn (DecidedItem $item): bool => $viewer->can('view', $item->record))
            ->sortByDesc(fn (DecidedItem $item): int => $item->at->getTimestamp())
            ->take($limit)
            ->values();
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return list<DecidedItem>
     */
    private function stored(string $type, Builder $query, string $at, string $by, int $limit): array
    {
        $records = $query->latest($at)->limit($limit)->get();
        $names = User::query()->whereKey($records->pluck($by)->filter()->unique()->all())->pluck('name', 'id');

        return array_values($records->map(fn (Model $record): DecidedItem => new DecidedItem(
            $type,
            $record,
            $names->get($record->getAttribute($by)),
            CarbonImmutable::parse($record->getAttribute($at)),
            $record->getAttribute('rejection_reason'),
            $record->getAttribute('self_decided') === true,
        ))->all());
    }

    /**
     * @return list<DecidedItem>
     */
    private function vouchers(int $limit): array
    {
        $drafts = JournalDraft::query()->with('journalEntry')->whereNotNull('journal_entry_id')->latest('journal_entry_id')->limit($limit)->get();
        $names = User::query()->whereKey($drafts->pluck('journalEntry.posted_by')->filter()->unique()->all())->pluck('name', 'id');

        return array_values($drafts->map(fn (JournalDraft $draft): DecidedItem => new DecidedItem(
            'journal_draft',
            $draft,
            $names->get($draft->journalEntry?->posted_by),
            CarbonImmutable::parse($draft->getAttribute('updated_at')),
            selfDecided: $draft->self_decided,
        ))->all());
    }

    /**
     * @return list<DecidedItem>
     */
    private function ratePlans(ApprovalDecision $decision, int $limit): array
    {
        $approvals = RatePlanApproval::query()->with('user')->where('decision', $decision)->latest('id')->limit($limit)->get();
        $plans = RatePlan::query()->whereKey($approvals->pluck('rate_plan_id')->all())->get()->keyBy('id');
        $items = [];

        foreach ($approvals as $approval) {
            $plan = $plans->get($approval->rate_plan_id);

            if ($plan !== null) {
                $items[] = new DecidedItem('rate_plan', $plan, $approval->user->name, CarbonImmutable::parse($approval->created_at), $approval->comment, $approval->user_id === $plan->created_by);
            }
        }

        return $items;
    }

    /**
     * @param  list<RegistrationDecisionType>  $types
     * @return list<DecidedItem>
     */
    private function registrations(array $types, int $limit): array
    {
        $decisions = MemberApplicationDecision::query()->with('user')->whereIn('decision', $types)->latest('id')->limit($limit)->get();
        $applications = MemberApplication::query()->whereKey($decisions->pluck('application_id')->all())->get()->keyBy('id');
        $items = [];

        foreach ($decisions as $decision) {
            $application = $applications->get($decision->application_id);

            if ($application !== null) {
                $items[] = new DecidedItem('registration', $application, $decision->user->name, CarbonImmutable::parse($decision->created_at), $decision->reason);
            }
        }

        return $items;
    }
}
