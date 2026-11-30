<?php

namespace Base\Company\Tests\Entity;

use Base\Company\Entity\Deadline;
use PHPUnit\Framework\TestCase;

/** A deadline's next date, yearly or not, and an occurrence marked done. */
final class DeadlineTest extends TestCase
{
    private static function day(string $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date);
    }

    public function testAComingDeadlineIsItself(): void
    {
        $deadline = new Deadline('Taxe foncière', self::day('2026-10-15'));

        self::assertSame('2026-10-15', $deadline->next(self::day('2026-09-01'))->format('Y-m-d'));
        self::assertSame(44, $deadline->daysLeft(self::day('2026-09-01')));
        self::assertSame('2026-10-15', $deadline->next(self::day('2026-10-15'))->format('Y-m-d'), 'on the day, still the day');
        self::assertSame(0, $deadline->daysLeft(self::day('2026-10-15')));
    }

    public function testAYearlyDeadlineGonePastIsTheSameDayOfALaterYear(): void
    {
        $deadline = new Deadline('Assemblée générale', self::day('2024-06-30'));

        self::assertTrue($deadline->isYearly(), 'yearly by default');
        self::assertSame('2026-06-30', $deadline->next(self::day('2026-03-01'))->format('Y-m-d'));
        self::assertSame('2027-06-30', $deadline->next(self::day('2026-07-01'))->format('Y-m-d'));
    }

    public function testAOneOffDeadlineGonePastStaysPast(): void
    {
        $deadline = (new Deadline('Déclaration de cessation', self::day('2026-03-31')))->setYearly(false);

        self::assertSame('2026-03-31', $deadline->next(self::day('2026-11-29'))->format('Y-m-d'));
        self::assertSame(-243, $deadline->daysLeft(self::day('2026-11-29')));
    }

    public function testAYearlyOccurrenceMarkedDoneMovesOnToTheNextYear(): void
    {
        $today = self::day('2026-10-01');
        $deadline = new Deadline('Taxe foncière', self::day('2025-10-15'));
        self::assertSame('2026-10-15', $deadline->next($today)->format('Y-m-d'));

        $deadline->markDone($today);

        self::assertSame('2026-10-15', $deadline->getDoneFor()?->format('Y-m-d'));
        self::assertSame('2027-10-15', $deadline->next($today)->format('Y-m-d'));
        self::assertFalse($deadline->isDone($today), 'the next occurrence is still to do');
    }

    public function testAOneOffDeadlineMarkedDoneIsDone(): void
    {
        $today = self::day('2026-10-01');
        $deadline = (new Deadline('Renouvellement du bail commercial', self::day('2026-12-01')))->setYearly(false);
        self::assertFalse($deadline->isDone($today));

        $deadline->markDone($today);

        self::assertTrue($deadline->isDone($today));
        self::assertSame('2026-12-01', $deadline->next($today)->format('Y-m-d'));
    }

    public function testAOneOffDeadlineGonePastAndNotDoneIsOverdue(): void
    {
        $today = self::day('2026-12-01');
        $one = (new Deadline('2065', self::day('2026-11-30')))->setYearly(false);
        self::assertTrue($one->isOverdue($today));
        self::assertFalse($one->isOverdue(self::day('2026-11-30')), 'on the day: not yet');

        $one->setDoneFor(self::day('2026-11-30'));
        self::assertFalse($one->isOverdue($today), 'done: not overdue');

        self::assertFalse((new Deadline('AG', self::day('2026-06-30')))->isOverdue($today), 'yearly: it moves on to its next date');
    }

    public function testTheTimeOfADateIsLeftOut(): void
    {
        $deadline = new Deadline('CFE', new \DateTimeImmutable('2026-12-15 17:45'));

        self::assertSame('2026-12-15 00:00', $deadline->getDueOn()->format('Y-m-d H:i'));
        self::assertSame(1, $deadline->daysLeft(new \DateTimeImmutable('2026-12-14 23:59')));
    }

    public function testTheSirenIsKeptAsItsDigits(): void
    {
        self::assertSame('552032534', (new Deadline('AG', null, '552 032 534'))->getSiren());
        self::assertNull((new Deadline('AG', null, '  '))->getSiren(), 'empty: the site\'s own company');
        self::assertNull((new Deadline('AG'))->getSiren());
    }
}
