<?php

namespace App\Contracts;

use App\Analytics\AnalyticsCard;
use App\Analytics\AnalyticsChart;
use App\Reports\ReportFilters;

/**
 * The extension seam of the financial dashboard (Phase 3). A later module (expenses / profit & loss) adds figures and
 * charts to the dashboard WITHOUT editing it: implement this interface and list the class in
 * config/analytics_modules/<module>.php (a file returning a list of class names).
 *
 * A contributor receives the dashboard's filters (period, doctor, branch scope is applied by the models) and returns
 * ready-to-draw cards and charts. It must own its own numbers (do not recompute collected / billed / outstanding: ask
 * App\Services\FinancialMetrics, so a profit figure is built on the very same collected total the dashboard shows).
 */
interface AnalyticsContributor
{
    /** Stable id, e.g. "expenses". Used to label the section and to avoid clashes. */
    public function key(): string;

    /** Heading of the section the cards and charts appear under, e.g. "Expenses & profit". */
    public function title(): string;

    /** Permission required to see this section (checked in addition to the dashboard's own), or null for none. */
    public function permission(): ?string;

    /**
     * Headline figures. Money values are integer PAISE (use AnalyticsCard::money()).
     *
     * @return list<AnalyticsCard>
     */
    public function cards(ReportFilters $filters): array;

    /**
     * Charts for the section. Money datasets are integer PAISE (AnalyticsChart converts them for drawing).
     *
     * @return list<AnalyticsChart>
     */
    public function charts(ReportFilters $filters): array;
}
