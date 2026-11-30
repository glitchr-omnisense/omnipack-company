<?php

namespace Base\Company\Service;

use Base\Company\Entity\Deadline;
use Base\Company\Siren;
use Base\Database\Repository\Repositories;

/**
 * The deadlines in the order they come: their next occurrence first - an
 * overdue one (past, not done) before all, as its date has gone. A
 * site keeps a handful to a few dozen, read at once and sorted here - the
 * next date of a yearly one is computed, not stored.
 */
class Deadlines
{
    public function __construct(private readonly Repositories $repositories)
    {
    }

    /**
     * Every deadline still to do, the overdue ones (past, not done) first,
     * then the next; the handled ones left out unless asked for.
     *
     * @return list<Deadline>
     */
    public function upcoming(?int $limit = null, ?\DateTimeImmutable $today = null, bool $all = false): array
    {
        return $this->sorted($this->repositories->of(Deadline::class)->findAll(), $limit, $today, $all);
    }

    /**
     * The deadlines of one company - those carrying its SIREN, and those
     * carrying none (the site's own) - the next first.
     *
     * @return list<Deadline>
     */
    public function of(?string $siren, ?int $limit = null, ?\DateTimeImmutable $today = null, bool $all = false): array
    {
        $siren = Siren::normalize($siren);
        $deadlines = array_filter(
            $this->repositories->of(Deadline::class)->findAll(),
            static fn (Deadline $deadline): bool => null === $deadline->getSiren() || $deadline->getSiren() === $siren,
        );

        return $this->sorted($deadlines, $limit, $today, $all);
    }

    /**
     * @param iterable<Deadline> $deadlines
     *
     * @return list<Deadline>
     */
    private function sorted(iterable $deadlines, ?int $limit, ?\DateTimeImmutable $today, bool $all): array
    {
        $today ??= new \DateTimeImmutable('today');
        $list = [];
        foreach ($deadlines as $deadline) {
            if ($all || !$deadline->isDone($today)) {
                $list[] = $deadline;
            }
        }
        usort($list, static fn (Deadline $a, Deadline $b): int => [$a->next($today), $a->getTitle()] <=> [$b->next($today), $b->getTitle()]);

        return \array_slice($list, 0, $limit);
    }
}
