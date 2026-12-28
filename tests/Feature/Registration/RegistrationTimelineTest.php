<?php

declare(strict_types=1);

use App\Domain\Members\Registration\Actions\DecideRegistration;
use App\Domain\Members\Registration\Data\TimelineStep;
use App\Domain\Members\Registration\Enums\RegistrationDecisionType;
use App\Domain\Members\Registration\Services\RegistrationTimeline;

beforeEach(function (): void {
    app()->setLocale('en');
    approvedPlan('2026-07', '500');
});

/**
 * @return list<string> "key:state"
 */
function shape($application): array
{
    return array_map(fn (TimelineStep $step): string => $step->key.':'.$step->state->value, app(RegistrationTimeline::class)->steps($application));
}

it('shows the configured chain before the first submit', function (): void {
    $application = invite();

    expect(shape($application))->toBe(['submitted:pending', 'step_0:waiting', 'activation:waiting'])
        ->and(app(RegistrationTimeline::class)->headline($application))->toBe('Your registration is incomplete')
        ->and(app(RegistrationTimeline::class)->steps($application)[1]->label)->toBe('Admin approval');
});

it('marks done, pending and waiting steps around the approval', function (): void {
    $application = submittedRegistration();
    expect(shape($application))->toBe(['submitted:done', 'step_0:pending', 'activation:waiting'])
        ->and(app(RegistrationTimeline::class)->headline($application))->toBe('Admin approval pending');

    $application = approveRegistration($application);
    expect(shape($application))->toBe(['submitted:done', 'step_0:done', 'activation:done']);
});

it('shows who sent it back and why', function (): void {
    $application = app(DecideRegistration::class)(admin(), submittedRegistration(), RegistrationDecisionType::Return, 'NID photo unclear');

    $steps = app(RegistrationTimeline::class)->steps($application);
    $decision = app(RegistrationTimeline::class)->decision($application);

    expect(shape($application))->toBe(['submitted:done', 'step_0:returned', 'activation:waiting'])
        ->and($steps[1]->reason)->toBe('NID photo unclear')
        ->and($decision?->reason)->toBe('NID photo unclear')
        ->and(app(RegistrationTimeline::class)->headline($application))->toBe('Please correct your registration');
});
