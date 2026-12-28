<?php

declare(strict_types=1);

namespace App\Domain\Settings\Actions;

use App\Domain\Governance\Enums\ResolutionSubject;
use App\Domain\Governance\Services\RequiredResolutions;
use App\Domain\Notifications\Services\WorkflowNotifier;
use App\Domain\Settings\Contracts\RatePlanUsage;
use App\Domain\Settings\Enums\ApprovalDecision;
use App\Domain\Settings\Enums\RatePlanStatus;
use App\Domain\Settings\Events\RatePlanApproved;
use App\Domain\Settings\Models\RatePlan;
use App\Domain\Settings\Services\ApprovalAuthority;
use App\Domain\Settings\Services\RatePlanRules;
use App\Domain\Shared\Exceptions\DomainRuleViolation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Spatie\Activitylog\Support\CauserResolver;

/**
 * One approval makes the plan approved; an approved plan for the same month that no due
 * uses yet is superseded by it.
 */
final class ApproveRatePlan
{
    public function __construct(
        private readonly RequiredResolutions $resolutions,
        private readonly RatePlanRules $rules,
        private readonly RatePlanUsage $usage,
        private readonly CauserResolver $causer,
        private readonly WorkflowNotifier $notifier,
    ) {}

    public function __invoke(User $actor, RatePlan $plan, ?string $comment = null): RatePlan
    {
        return $this->causer->withCauser($actor, fn (): RatePlan => DB::transaction(function () use ($actor, $plan, $comment): RatePlan {
            $locked = RatePlan::query()->whereKey($plan->getKey())->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('approve', $locked);

            if ($locked->status !== RatePlanStatus::PendingApproval) {
                throw DomainRuleViolation::because('rates.errors.not_pending', ['code' => $locked->code]);
            }

            // Phase 9: where configured, a plan is approved only on the strength of a passed resolution.
            $this->resolutions->assertSatisfied(ResolutionSubject::RatePlan, $locked->resolution_id);

            // An Admin who approved this submission earlier in another role keeps that row and completes it.
            if (! $locked->hasDecided($actor)) {
                $locked->approvals()->create([
                    'submission_no' => $locked->submission_no,
                    'user_id' => $actor->id,
                    'role' => ApprovalAuthority::decidingRole($actor),
                    'decision' => ApprovalDecision::Approve,
                    'comment' => $comment === null || trim($comment) === '' ? null : trim($comment),
                ]);
            }

            $this->finalise($locked, ApprovalAuthority::isOwn($actor, $locked->created_by));
            $this->notifier->outcome($locked, 'approved', [$locked->created_by]);

            return $locked;
        }, attempts: 3));
    }

    private function finalise(RatePlan $plan, bool $selfDecided): void
    {
        $this->rules->assertMonthOpen($plan);

        $current = RatePlan::query()
            ->where('status', RatePlanStatus::Approved)
            ->where('effective_from', $plan->effective_from->toDateString())
            ->lockForUpdate()
            ->first();

        if ($current !== null) {
            if ($this->usage->isReferenced($current)) {
                throw DomainRuleViolation::because('rates.errors.month_in_use', ['code' => $current->code]);
            }

            $current->forceFill(['status' => RatePlanStatus::Superseded])->save();
            $plan->supersedes_id = $current->id;
        }

        $plan->forceFill([
            'status' => RatePlanStatus::Approved,
            'approved_at' => CarbonImmutable::now(),
            'self_decided' => $selfDecided,
        ])->save();

        event(new RatePlanApproved($plan));
    }
}
