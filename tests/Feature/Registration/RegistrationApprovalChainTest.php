<?php

declare(strict_types=1);

use App\Domain\Members\Registration\Actions\DecideRegistration;
use App\Domain\Members\Registration\Enums\MemberApplicationStatus;
use App\Domain\Members\Registration\Enums\RegistrationDecisionType;
use App\Domain\Members\Registration\Services\RegistrationTimeline;
use App\Domain\Reporting\ApprovalQueue;
use App\Enums\Role;
use App\Support\Time\YearMonth;

/*
| Registrations submitted before 2026-12-28 carry a chain (secretary, then president). They finish
| with the Admin's one decision, and what was decided before stays on record.
*/

it('finishes a registration that was halfway through the old chain, keeping the earlier decision', function (): void {
    app()->setLocale('en');
    approvedPlan('2026-07', '500');
    $secretary = userWithRole(Role::Secretary);
    $application = submittedRegistration();
    $application->forceFill(['approval_chain' => ['secretary', 'president'], 'current_step' => 1])->save();
    $application->decisions()->create([
        'submission_no' => $application->submission_no, 'step' => 0, 'role' => Role::Secretary,
        'user_id' => $secretary->id, 'decision' => RegistrationDecisionType::Approve,
    ]);

    expect(app(ApprovalQueue::class)->forUser(admin())->pluck('type')->all())->toBe(['registration'])
        ->and(app(ApprovalQueue::class)->forUser(userWithRole(Role::President))->all())->toBe([])
        ->and($application->fresh()?->currentRole())->toBe(Role::SuperAdmin);

    $application = app(DecideRegistration::class)(admin(), $application->fresh(), RegistrationDecisionType::Approve, null, 1, YearMonth::parse('2026-07'));

    expect($application->status)->toBe(MemberApplicationStatus::Approved)
        ->and($application->decisions()->orderBy('id')->pluck('role')->all())->toBe([Role::Secretary, Role::SuperAdmin])
        ->and(array_map(fn ($step): string => $step->label, app(RegistrationTimeline::class)->steps($application)))
        ->toContain('Secretary approval', 'Admin approval');
});
