<?php

namespace Base\Company\Service;

use Base\Company\Entity\Deadline;
use Base\Company\Model\SyncReport;
use Base\Contract\UnitOfWork;
use Base\Database\Repository\Repositories;
use Symfony\Component\Translation\TranslatorBagInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The company's computed obligations (CompanyObligations) written as
 * Deadline rows, so that the list, the dashboard card, "Done" and the
 * reminders treat them as the deadlines typed by hand:
 *
 * - each obligation is one row, found again by its key ("<register>|<code>|<period>"):
 *   running twice adds nothing;
 * - a row whose obligation changed (its date corrected by a newer register,
 *   its details) is updated, its state - done, reminded - following its date;
 * - a computed row whose obligation is no longer given (the profile
 *   changed) is removed unless it is done or past;
 * - rows typed by hand are never touched; computed rows are not yearly
 *   (each year's occurrence is a row of its own) and carry the site's SIREN.
 *
 * The title is the register's, in the site's language when the bundle has
 * the obligation's code (company domain, obligation.<code>).
 */
class DeadlineSync
{
    public function __construct(
        private readonly CompanyObligations $obligations,
        private readonly SiteCompany $company,
        private readonly Repositories $repositories,
        private readonly UnitOfWork $unitOfWork,
        private readonly ?TranslatorInterface $translator = null,
    ) {
    }

    public function sync(?\DateTimeImmutable $today = null): SyncReport
    {
        $today = ($today ?? new \DateTimeImmutable('today'))->setTime(0, 0);
        $obligations = $this->obligations->upcoming($today);
        if (null === $obligations) {
            return new SyncReport(skipped: $this->obligations->unavailable() ?? 'no obligation computed');
        }

        $rows = [];
        foreach ($this->repositories->of(Deadline::class)->findAll() as $deadline) {
            if ($deadline->isComputed()) {
                $rows[$deadline->getObligationKey()] = $deadline;
            }
        }
        $siren = $this->company->siren();
        $added = $updated = $unchanged = $removed = 0;
        $seen = [];
        foreach ($obligations as $obligation) {
            $key = self::key($obligation);
            if (isset($seen[$key])) {
                continue; // one row per key, whatever a register repeats
            }
            $seen[$key] = true;
            $deadline = $rows[$key] ?? null;
            if (null === $deadline) {
                $deadline = (new Deadline($this->title($obligation), $obligation->dueOn, $siren))->setYearly(false)->setObligationKey($key);
                $this->fill($deadline, $obligation);
                $this->unitOfWork->persist($deadline);
                ++$added;
                continue;
            }
            $before = self::state($deadline);
            $deadline->setTitle($this->title($obligation))->setYearly(false)->setSiren($siren)->moveTo($obligation->dueOn);
            $this->fill($deadline, $obligation);
            self::state($deadline) === $before ? ++$unchanged : ++$updated;
        }
        foreach ($rows as $key => $deadline) {
            if (!isset($seen[$key]) && !$deadline->isDone($today) && $deadline->getDueOn() >= $today) {
                $this->unitOfWork->remove($deadline);
                ++$removed;
            }
        }
        $this->unitOfWork->flush();

        return new SyncReport($added, $updated, $removed, $unchanged);
    }

    /** "<register>|<code>|<period>": its date is not in it, so that a corrected date updates the row. */
    public static function key(object $obligation): string
    {
        return mb_substr($obligation->source.'|'.$obligation->code.'|'.$obligation->period, 0, 190);
    }

    private function fill(Deadline $deadline, object $obligation): void
    {
        $deadline
            ->setOffice(null === $obligation->office ? null : mb_substr($obligation->office, 0, 190))
            ->setForm(null === $obligation->form ? null : mb_substr($obligation->form, 0, 64))
            ->setLegalBasis($obligation->legalBasis)
            ->setSourceUrl(null === $obligation->url ? null : mb_substr($obligation->url, 0, 255))
            ->setOnlineDueOn(null !== $obligation->onlineDueOn && $obligation->onlineDueOn->format('Y-m-d') !== $obligation->dueOn->format('Y-m-d') ? $obligation->onlineDueOn : null)
            ->setConfirmed($obligation->confirmed)
            ->setCondition($obligation->condition);
    }

    /** The register's title, or the bundle's words for that obligation in the site's language. */
    private function title(object $obligation): string
    {
        $id = 'obligation.'.$obligation->code;
        if ($this->translates($id)) {
            $from = $obligation->period->from?->earliest();
            $to = $obligation->period->to?->latest() ?? $obligation->period->from?->latest();

            return mb_substr($this->translator->trans($id, [
                'year' => $to?->format('Y') ?? '',
                'month' => $from?->format('m/Y') ?? '',
                'period' => (string) $obligation->period,
            ], 'company'), 0, 160);
        }

        return mb_substr($obligation->title, 0, 160);
    }

    /**
     * Whether the bundle has words for it in the site's language: its locale's catalogue, or a fallback of the same
     * language (fr_FR → fr) - not another language's, where the register's own title is better.
     */
    private function translates(string $id): bool
    {
        if (!$this->translator instanceof TranslatorBagInterface) {
            return false;
        }
        $catalogue = $this->translator->getCatalogue();
        $language = strtok($catalogue->getLocale(), '_-');
        for (; null !== $catalogue && strtok($catalogue->getLocale(), '_-') === $language; $catalogue = $catalogue->getFallbackCatalogue()) {
            if ($catalogue->defines($id, 'company+intl-icu') || $catalogue->defines($id, 'company')) {
                return true;
            }
        }

        return false;
    }

    /** @return list<mixed> what a sync may change on a row */
    private static function state(Deadline $deadline): array
    {
        return [$deadline->getTitle(), $deadline->getDueOn()->format('Y-m-d'), $deadline->isYearly(), $deadline->getSiren(), $deadline->getOffice(), $deadline->getForm(),
            $deadline->getLegalBasis(), $deadline->getSourceUrl(), $deadline->getOnlineDueOn()?->format('Y-m-d'), $deadline->isConfirmed(), $deadline->getCondition()];
    }
}
