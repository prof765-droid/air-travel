<?php

declare(strict_types=1);

namespace App\FlightSchedule\Presentation\Console;

use App\FlightSchedule\Infrastructure\Fixtures\FixturesLoader;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:fixtures:load', description: 'Заменить учебное расписание, справочники и сроки продаж исходными данными.')]
final readonly class LoadFixturesCommand
{
    public function __construct(
        private ClockInterface $clock,
        private FixturesLoader $loader,
    ) {
    }

    public function __invoke(OutputInterface $output): int
    {
        $count = $this->loader->reload($this->clock->now());
        $output->writeln(sprintf('Загружено %d рейсов.', $count));

        return Command::SUCCESS;
    }
}
