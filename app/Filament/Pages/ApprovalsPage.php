<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domain\Reporting\ApprovalQueue;
use App\Domain\Reporting\Data\DecidedItem;
use App\Domain\Reporting\Data\PendingItem;
use App\Domain\Reporting\RecentDecisions;
use App\Domain\Reporting\RecordDescriptor;
use App\Enums\Permission;
use App\Filament\Clusters\Settings\Resources\RatePlans\Actions\RatePlanActions;
use App\Filament\Resources\AuditLog\AuditLogResource;
use App\Filament\Resources\Expenses\Actions\ExpenseActions;
use App\Filament\Resources\FundTransfers\Actions\FundTransferActions;
use App\Filament\Resources\Investments\Actions\InvestmentActions;
use App\Filament\Resources\Investments\Actions\InvestmentTopUpActions;
use App\Filament\Resources\JournalDrafts\Actions\JournalDraftActions;
use App\Filament\Resources\MemberApplications\Actions\RegistrationActions;
use App\Filament\Resources\MemberExits\Actions\MemberExitActions;
use App\Filament\Resources\Payments\Actions\PaymentActions;
use App\Filament\Resources\YearEnds\Actions\YearEndActions;
use App\Filament\Support\Display;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Everything waiting for a decision in one list, decided right there with the same buttons (and
 * confirmations) as on each record's own page, plus what was decided lately.
 */
final class ApprovalsPage extends Page
{
    protected string $view = 'filament.pages.approvals';

    protected static ?string $slug = 'approvals';

    protected static ?int $navigationSort = -1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCheckBadge;

    /** Filter: only this type of request ("payment", "expense"…), or everything. */
    public ?string $type = null;

    /** @var Collection<int, PendingItem>|null */
    private ?Collection $waiting = null;

    public static function getNavigationLabel(): string
    {
        return __('approvals.title');
    }

    public function getTitle(): string
    {
        return __('approvals.title');
    }

    public function getSubheading(): string
    {
        return __('approvals.subheading');
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isStaff()
            && $user->mayAny(...array_values(array_filter(Permission::cases(), fn (Permission $permission): bool => $permission->isApproval())));
    }

    public static function getNavigationBadge(): ?string
    {
        $user = auth()->user();
        $count = $user instanceof User ? app(ApprovalQueue::class)->forUser($user)->count() : 0;

        return $count === 0 ? null : Display::digits($count);
    }

    public function boot(): void
    {
        foreach (self::buttons() as $type => $actions) {
            foreach ($actions as $action) {
                $this->cacheAction($action
                    ->name($type.'_'.$action->getName())
                    ->after(fn () => $this->updateSidebarCount())
                    ->record(fn (array $arguments): ?Model => $this->waitingRecord($type, $arguments['record'] ?? null)));
            }
        }
    }

    /**
     * The menu's count is a separate component; refresh it after a decision.
     */
    private function updateSidebarCount(): void
    {
        $this->dispatch('refresh-sidebar');
    }

    public function filterBy(?string $type): void
    {
        $this->type = $this->type === $type ? null : $type;
    }

    /**
     * The buttons of each record's own page. Financial settings are compared and decided on theirs.
     *
     * @return array<string, list<Action>>
     */
    private static function buttons(): array
    {
        return [
            'payment' => [PaymentActions::approve(), PaymentActions::reject()],
            'registration' => [RegistrationActions::approve(), RegistrationActions::sendBack(), RegistrationActions::reject()],
            'expense' => [ExpenseActions::approve(), ExpenseActions::reject()],
            'transfer' => [FundTransferActions::approve(), FundTransferActions::reject()],
            'investment' => [InvestmentActions::approve(), InvestmentActions::reject()],
            'investment_top_up' => [InvestmentTopUpActions::approve(), InvestmentTopUpActions::reject()],
            'rate_plan' => [RatePlanActions::approve(), RatePlanActions::reject()],
            'exit' => [MemberExitActions::approve(), MemberExitActions::pay()],
            'journal_draft' => [JournalDraftActions::post()],
            'year_end' => [YearEndActions::approve()],
        ];
    }

    /**
     * Only something in the user's own queue can be opened; the Action checks again under a lock.
     */
    private function waitingRecord(string $type, mixed $key): ?Model
    {
        return $this->waiting()
            ->first(fn (PendingItem $item): bool => $item->type === $type && (string) $item->record->getKey() === (string) $key)
            ?->record;
    }

    /**
     * @return Collection<int, PendingItem>
     */
    private function waiting(): Collection
    {
        $user = auth()->user();

        return $this->waiting ??= $user instanceof User ? app(ApprovalQueue::class)->forUser($user) : collect();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $user = auth()->user();
        $this->waiting = null; // something may just have been decided

        if (! $user instanceof User) {
            return ['counts' => [], 'total' => 0, 'pending' => [], 'approved' => [], 'rejected' => [], 'historyUrl' => null];
        }

        $waiting = $this->waiting();
        $decisions = app(RecentDecisions::class);

        return [
            'counts' => $waiting->countBy(fn (PendingItem $item): string => $item->type)->all(),
            'total' => $waiting->count(),
            'pending' => $waiting
                ->when($this->type !== null, fn (Collection $items): Collection => $items->filter(fn (PendingItem $item): bool => $item->type === $this->type))
                ->map(fn (PendingItem $item): array => [
                    ...$this->describe($item->type, $item->record),
                    'since' => $item->since,
                    'actions' => $this->actionsFor($item),
                ])->values()->all(),
            'approved' => $decisions->approved($user)->map(fn (DecidedItem $item): array => [...$this->describe($item->type, $item->record), 'item' => $item])->all(),
            'rejected' => $decisions->rejected($user)->map(fn (DecidedItem $item): array => [...$this->describe($item->type, $item->record), 'item' => $item])->all(),
            'historyUrl' => AuditLogResource::canAccess() ? AuditLogResource::getUrl() : null,
        ];
    }

    /**
     * @return array{key: string, type: string, reference: string, amount: string, party: string, url: string}
     */
    private function describe(string $type, Model $record): array
    {
        $descriptor = app(RecordDescriptor::class);
        $params = $descriptor->params($record);

        return [
            'key' => $type.'-'.$record->getKey(),
            'type' => (string) __('dashboard.type.'.$type),
            'reference' => $params['reference'] ?? '',
            'amount' => $params['amount'] ?? '',
            'party' => $params['party'] ?? $params['method'] ?? '',
            'url' => $descriptor->url($record),
        ];
    }

    /**
     * @return list<Action>
     */
    private function actionsFor(PendingItem $item): array
    {
        $actions = [];

        foreach (self::buttons()[$item->type] ?? [] as $button) {
            $action = $this->getAction($item->type.'_'.$button->getName());
            $action = $action === null ? null : $action(['record' => $item->record->getKey()]);

            if ($action !== null && $action->isVisible()) {
                $actions[] = $action;
            }
        }

        return $actions;
    }
}
