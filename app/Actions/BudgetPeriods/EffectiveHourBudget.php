<?php

namespace App\Actions\BudgetPeriods;

use App\Enums\RetainerWarningBasis;
use App\Enums\UnusedHoursPolicy;
use App\Models\BudgetPeriod;
use App\Models\InterimSetting;

/**
 * The effective hour budget of a period (R5.5). Computed here and never stored: base hours, plus hours rolled over from
 * the earlier period, plus billed scope change hours. This is the only place that adds them up.
 */
class EffectiveHourBudget
{
    private const DECIMAL_PLACES = 2;

    public function __construct(
        private UsedHours $usedHours,
        private BilledScopeHours $billedScopeHours,
    ) {}

    /**
     * Includes roll-over always: unused hours are measured against this figure.
     */
    public function forPeriod(BudgetPeriod $period): string
    {
        return bcadd(
            bcadd($period->base_hours, $this->rolledOverInto($period), self::DECIMAL_PLACES),
            $this->billedScopeHours->forPeriod($period),
            self::DECIMAL_PLACES,
        );
    }

    /**
     * The figure the 75% warning uses. The interim setting retainer_warning_basis (Q29) chooses whether roll-over counts.
     */
    public function warningBasisHours(BudgetPeriod $period): string
    {
        if (InterimSetting::retainerWarningBasis() === RetainerWarningBasis::TotalWithRollover) {
            return $this->forPeriod($period);
        }

        return bcadd(
            $period->base_hours,
            $this->billedScopeHours->forPeriod($period),
            self::DECIMAL_PLACES,
        );
    }

    /**
     * Unused hours of the earlier period that pass on: capped, never negative, and only while not expired (R5.3, R5.5).
     */
    private function rolledOverInto(BudgetPeriod $period): string
    {
        $earlier = $this->previousMonthPeriod($period);

        if ($earlier?->unused_hours_policy !== UnusedHoursPolicy::RollOver) {
            return '0.00';
        }

        $expiresOn = $earlier->rollover_expires_on?->toDateString();
        if ($expiresOn !== null && $expiresOn < $period->period_start->toDateString()) {
            return '0.00';
        }

        $unused = bcsub($this->forPeriod($earlier), $this->usedHours->forPeriod($earlier), self::DECIMAL_PLACES);
        if (bccomp($unused, '0', self::DECIMAL_PLACES) <= 0) {
            return '0.00';
        }

        $cap = $earlier->rollover_cap_hours;
        if ($cap !== null && bccomp($unused, $cap, self::DECIMAL_PLACES) > 0) {
            return $cap;
        }

        return $unused;
    }

    /**
     * Only the calendar month directly before. Unused hours expire when a paused retainer missed a month (R5.5, D34).
     */
    private function previousMonthPeriod(BudgetPeriod $period): ?BudgetPeriod
    {
        return BudgetPeriod::query()
            ->where('project_id', $period->project_id)
            ->whereDate('period_start', $period->period_start->copy()->subMonthNoOverflow()->toDateString())
            ->first();
    }
}
