<?php

namespace Base\Company\Service;

use Base\Company\Entity\Deadline;
use Base\Company\Model\SyncReport;
use Base\Contract\UnitOfWork;
use Base\Database\Repository\Repositories;
use Psr\Log\LoggerInterface;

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
 * Its texts - title, office, legal basis, condition, note - are the register's,
 * in the language CompanyObligations asked (the site's): omnistate owns
 * them, a sync rewrites them on the rows it already holds.
 */
class DeadlineSync
{
    public function __construct(
        private readonly CompanyObligations $obligations,
        private readonly SiteCompany $company,
        private readonly Repositories $repositories,
        private readonly UnitOfWork $unitOfWork,
        private readonly ?LoggerInterface $logger = null,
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
                // A register's code and period identify an obligation in its answer: a repeated pair is the register's
                // error. One row per key - the first -, and it is said, not dropped silently.
                $this->logger?->warning('The obligation register {register} gave {key} twice: the second one ({title}, {date}) is not written.', [
                    'register' => $obligation->source, 'key' => $key, 'title' => $obligation->title, 'date' => $obligation->dueOn->format('Y-m-d'),
                ]);
                continue;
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

    /**
     * "<register>|<code>|<period>": what identifies an obligation in a register's answer (omnistate: its code and its
     * period); its date is not in it, so that a corrected date updates the row.
     */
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
            ->setCondition($obligation->condition)
            ->setRegisterNote($obligation->note ?? null);
    }

    /** The register's title, in the language asked. */
    private function title(object $obligation): string
    {
        return mb_substr($obligation->title, 0, 160);
    }

    /** @return list<mixed> what a sync may change on a row */
    private static function state(Deadline $deadline): array
    {
        return [$deadline->getTitle(), $deadline->getDueOn()->format('Y-m-d'), $deadline->isYearly(), $deadline->getSiren(), $deadline->getOffice(), $deadline->getForm(),
            $deadline->getLegalBasis(), $deadline->getSourceUrl(), $deadline->getOnlineDueOn()?->format('Y-m-d'), $deadline->isConfirmed(), $deadline->getCondition(), $deadline->getRegisterNote()];
    }
}
