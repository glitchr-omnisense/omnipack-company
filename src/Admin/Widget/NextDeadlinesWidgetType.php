<?php

namespace Base\Company\Admin\Widget;

use Base\Admin\Config\Menu\MenuItem;
use Base\Admin\Widget\PaletteDashboardWidgetTypeInterface;
use Base\Company\Service\Deadlines;
use Base\Company\Service\SiteCompany;
use Base\Company\Siren;

/**
 * The dashboard's card of the next deadlines: the overdue ones (past, not
 * done) first and in red until marked done, then the closest, each with
 * its date and the days left, the company it concerns when it is not the
 * site's own. A dashboard places it by name, its number of rows as a
 * parameter (5 by default):
 *
 *   MenuItem::block('company_deadlines', 'company_widget.deadlines', 'fa-solid fa-calendar-day')->setSize(2)->setParams(['limit' => 5])
 */
final class NextDeadlinesWidgetType implements PaletteDashboardWidgetTypeInterface
{
    public function __construct(private readonly Deadlines $deadlines, private readonly SiteCompany $company)
    {
    }

    public static function getName(): string
    {
        return 'company_deadlines';
    }

    public function getDefaultLabel(): string
    {
        return 'company_widget.deadlines';
    }

    public function getDefaultIcon(): ?string
    {
        return 'fa-solid fa-calendar-day';
    }

    public function getTemplate(): string
    {
        return '@Company/admin/widget/next_deadlines.html.twig';
    }

    public function getTemplateVars(MenuItem $widget): array
    {
        $today = new \DateTimeImmutable('today');
        $limit = max(1, (int) ($widget->getParams()['limit'] ?? 5));
        $own = $this->company->siren();
        $rows = [];
        foreach ($this->deadlines->upcoming($limit, $today) as $deadline) {
            $rows[] = [
                'deadline' => $deadline,
                'on' => $deadline->next($today),
                'left' => $deadline->daysLeft($today),
                'overdue' => $deadline->isOverdue($today),
                'paperPast' => $deadline->isPaperPast($today),
                'siren' => null !== $deadline->getSiren() && $deadline->getSiren() !== $own ? Siren::format($deadline->getSiren()) : null,
            ];
        }

        return ['rows' => $rows];
    }
}
