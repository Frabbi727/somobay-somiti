<?php

declare(strict_types=1);

namespace App\Domain\YearEnd\Actions;

use App\Domain\Accounting\Models\FiscalYear;
use App\Domain\Governance\Enums\ResolutionSubject;
use App\Domain\Governance\Services\RequiredResolutions;
use App\Domain\Notifications\Services\WorkflowNotifier;
use App\Domain\Settings\Services\ApprovalAuthority;
use App\Domain\Shared\Exceptions\DomainRuleViolation;
use App\Domain\YearEnd\Data\AppropriationRates;
use App\Domain\YearEnd\Models\YearEnd;
use App\Domain\YearEnd\Services\YearEndCalculator;
use App\Domain\YearEnd\Services\YearEndPoster;
use App\Models\User;
use App\Support\Money\Bps;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Spatie\Activitylog\Support\CauserResolver;

/**
 * W8 step 6: one approval (T3) posts the year-end. If the books moved since the draft, it is refused
 * until the year-end is prepared again.
 */
final class ApproveYearEnd
{
    public function __construct(
        private readonly YearEndCalculator $calculator,
        private readonly RequiredResolutions $resolutions,
        private readonly YearEndPoster $poster,
        private readonly CauserResolver $causer,
        private readonly WorkflowNotifier $notifier,
    ) {}

    public function __invoke(User $actor, YearEnd $yearEnd): YearEnd
    {
        return $this->causer->withCauser($actor, fn (): YearEnd => DB::transaction(function () use ($actor, $yearEnd): YearEnd {
            $locked = YearEnd::query()->whereKey($yearEnd->getKey())->lockForUpdate()->firstOrFail();

            if (ApprovalAuthority::needsSecondPerson($actor, $locked->prepared_by)) {
                throw DomainRuleViolation::because('year_end.errors.preparer_cannot_approve');
            }

            Gate::forUser($actor)->authorize('approve', $locked);

            $fiscalYear = FiscalYear::query()->whereKey($locked->fiscal_year_id)->lockForUpdate()->firstOrFail();
            $this->resolutions->assertSatisfied(ResolutionSubject::YearEnd, $locked->resolution_id);

            $figures = $this->calculator->calculate($fiscalYear, new AppropriationRates(
                Bps::of($locked->reserve_bps),
                Bps::of($locked->development_fund_bps),
                Bps::of($locked->bad_debt_fund_bps),
                Bps::of($locked->other_funds_bps),
            ));

            if ($figures->fingerprint() !== $locked->fingerprint) {
                throw DomainRuleViolation::because('year_end.errors.stale');
            }

            $locked->update([
                'approved_by' => $actor->id,
                'approved_at' => CarbonImmutable::now(),
                'self_decided' => ApprovalAuthority::isOwn($actor, $locked->prepared_by),
            ]);

            $this->poster->post($actor, $locked, $fiscalYear, $figures);
            $this->notifier->outcome($locked, 'posted', [$locked->prepared_by, $locked->president_approved_by, $locked->accountant_approved_by]);

            return $locked;
        }, attempts: 3));
    }
}
