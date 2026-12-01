<?php

namespace Base\Company\Command;

use Base\Company\Service\DeadlineReminders;
use Base\Company\Service\DeadlineSync;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The administrators reminded of the deadlines coming (company.reminders.days before each), once per step: cron, daily.
 * The computed obligations are synchronised first (company:deadlines:sync), unless --no-sync. Its "today" is the
 * site's (base.opening_hours.timezone, the zone the back office shows the hours in), not PHP's: the framework sets
 * that one to UTC, the day before until 1:00 in Paris.
 */
#[AsCommand(name: 'company:deadlines:remind', description: 'E-mail the administrators the deadlines coming in company.reminders.days')]
final class DeadlinesRemindCommand extends Command
{
    public function __construct(
        private readonly DeadlineReminders $reminders,
        private readonly ?DeadlineSync $sync = null,
        #[Autowire('%base.opening_hours.timezone%')] private readonly string $timezone = 'Europe/Paris',
    ) {
        parent::__construct();
    }

    /** Today in a time zone, as a day of PHP's (midnight, its default zone): the deadlines' days are compared so. */
    public static function today(string $timezone): \DateTimeImmutable
    {
        try {
            $zone = new \DateTimeZone($timezone);
        } catch (\Exception) {
            $zone = new \DateTimeZone('Europe/Paris');
        }

        return new \DateTimeImmutable((new \DateTimeImmutable('now', $zone))->format('Y-m-d'));
    }

    protected function configure(): void
    {
        $this
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'List what is due without sending or remembering it')
            ->addOption('date', null, InputOption::VALUE_REQUIRED, 'The day to remind as (Y-m-d), today by default')
            ->addOption('no-sync', null, InputOption::VALUE_NONE, 'Do not synchronise the computed obligations first');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $today = $input->getOption('date') ? \DateTimeImmutable::createFromFormat('!Y-m-d', $input->getOption('date')) : self::today($this->timezone);
        if (false === $today) {
            $io->error('--date is a day written Y-m-d.');

            return Command::INVALID;
        }

        $dryRun = (bool) $input->getOption('dry-run');
        if (null !== $this->sync && !$input->getOption('no-sync') && !$dryRun) {
            DeadlinesSyncCommand::report($io, $this->sync->sync($today));
        }
        $due = $this->reminders->remind($today, !$dryRun);
        foreach ($due as $reminder) {
            $io->writeln(sprintf(' - %s: %s (in %d day(s))', $reminder['on']->format('Y-m-d'), $reminder['deadline']->getTitle(), $reminder['left']));
        }
        $io->success(sprintf($dryRun ? '%d deadline(s) to remind, nothing sent (dry run).' : '%d deadline(s) reminded.', \count($due)));

        return Command::SUCCESS;
    }
}
