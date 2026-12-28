<?php

declare(strict_types=1);

namespace App\Domain\Accounting\Actions;

use App\Domain\Accounting\Data\JournalDraftData;
use App\Domain\Accounting\Data\JournalEntryData;
use App\Domain\Accounting\Data\JournalLineData;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\JournalDraft;
use App\Domain\Accounting\Models\JournalEntry;
use App\Domain\Accounting\Services\Reconciliation;
use App\Domain\Notifications\Services\WorkflowNotifier;
use App\Domain\Settings\Services\ApprovalAuthority;
use App\Domain\Shared\Exceptions\DomainRuleViolation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Turns a draft into a numbered, immutable journal entry. The Admin posts it, or someone they
 * allowed who neither prepared nor last edited the draft (backed by the journal_drafts_poster_differs trigger).
 */
final class PostJournalDraft
{
    public function __construct(
        private readonly PostJournal $post,
        private readonly Reconciliation $reconciliation,
        private readonly WorkflowNotifier $notifier,
    ) {}

    public function __invoke(User $actor, JournalDraft $draft): JournalEntry
    {
        return DB::transaction(function () use ($actor, $draft): JournalEntry {
            $locked = JournalDraft::query()->whereKey($draft->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->isPosted()) {
                throw DomainRuleViolation::because('journal.errors.draft_posted', ['id' => $locked->id]);
            }

            if (ApprovalAuthority::needsSecondPerson($actor, $locked->created_by, $locked->updated_by)) {
                throw DomainRuleViolation::because('journal.errors.post_own_draft');
            }

            Gate::forUser($actor)->authorize('post', $locked);

            $data = new JournalDraftData(
                type: $locked->voucher_type,
                entryDate: $locked->entry_date,
                narration: $locked->narration,
                lines: $locked->lines,
            );

            $this->assertNoRegisterAccounts($data->journalLines());

            $entry = ($this->post)($actor, new JournalEntryData(
                type: $data->type,
                entryDate: $data->entryDate,
                narration: $data->narration,
                lines: $data->journalLines(),
                source: $locked,
            ));

            $locked->journal_entry_id = $entry->id;
            $locked->self_decided = ApprovalAuthority::isOwn($actor, $locked->created_by, $locked->updated_by);
            $locked->save();

            $this->notifier->outcome($locked, 'posted', [$locked->created_by, $locked->updated_by]);

            return $entry;
        }, attempts: 3);
    }

    /**
     * @param  list<JournalLineData>  $lines
     */
    private function assertNoRegisterAccounts(array $lines): void
    {
        $registerIds = Account::query()->whereIn('code', $this->reconciliation->registerAccountCodes())->pluck('code', 'id');

        foreach ($lines as $line) {
            $code = $registerIds->get($line->accountId);

            if ($code !== null) {
                throw DomainRuleViolation::because('journal.errors.register_account', ['code' => $code]);
            }
        }
    }
}
