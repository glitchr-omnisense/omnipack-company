<?php

namespace Base\Company\Command;

use Base\Company\Model\SyncReport;
use Base\Company\Service\DeadlineSync;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** The company's legal and tax obligations of the next twelve months written as deadlines (omnisense/omnistate): cron, daily - company:deadlines:remind runs it first. */
#[AsCommand(name: 'company:deadlines:sync', description: 'Write the company\'s legal and tax obligations of the next twelve months as deadlines')]
final class DeadlinesSyncCommand extends Command
{
    public function __construct(
        private readonly DeadlineSync $sync,
        #[Autowire('%base.opening_hours.timezone%')] private readonly string $timezone = 'Europe/Paris',
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('date', null, InputOption::VALUE_REQUIRED, 'The day to compute from (Y-m-d), today by default');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $today = $input->getOption('date') ? \DateTimeImmutable::createFromFormat('!Y-m-d', $input->getOption('date')) : DeadlinesRemindCommand::today($this->timezone);
        if (false === $today) {
            $io->error('--date is a day written Y-m-d.');

            return Command::INVALID;
        }
        self::report($io, $this->sync->sync($today));

        return Command::SUCCESS;
    }

    public static function report(SymfonyStyle $io, SyncReport $report): void
    {
        if ($report->isSkipped()) {
            $io->note('No obligation computed: '.$report->skipped.'.');

            return;
        }
        $io->success(sprintf('Obligations: %d added, %d updated, %d removed, %d unchanged.', $report->added, $report->updated, $report->removed, $report->unchanged));
    }
}
