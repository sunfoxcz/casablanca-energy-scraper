<?php

declare(strict_types=1);

namespace Sunfox\CasablancaEnergyScraper\Console;

use Composer\InstalledVersions;
use Nette\CommandLine\Ansi;
use Nette\CommandLine\Attributes as Cli;
use Nette\CommandLine\Command;
use Nette\CommandLine\Console;
use Nette\CommandLine\Normalizers;
use Nette\CommandLine\ParseResult;
use Nette\CommandLine\Runner;
use Nette\CommandLine\UsageException;
use Sunfox\CasablancaEnergyScraper\CasablancaClient;
use Sunfox\CasablancaEnergyScraper\Internal\Credentials;

/** @internal */
final readonly class Application
{
    public function __construct(
        private Console $out = new Console(),
        private Console $err = new Console(STDERR),
        private ?CasablancaClient $client = null,
    ) {}

    /** @param list<string>|null $argv */
    public function run(?array $argv = null): int
    {
        $program = new Command('casablanca-energy-scraper', commandRequired: true);
        $program->addSection('Commands')->addCommandsFrom($this);
        $program->addSection('Examples')->addText(<<<'HELP'
              casablanca-energy-scraper summary --pages 2
              casablanca-energy-scraper detail 2026-11
              casablanca-energy-scraper power --limit 6
            HELP);
        $program->addSection('Credentials')->addText(<<<'HELP'
              Set `CASABLANCA_EMAIL` and `CASABLANCA_PASSWORD` in your shell
              or in `.env` in the current directory.
            HELP);

        $runner = new Runner(
            $program,
            title: static fn(Console $out) => $out->color('aqua', 'Casablanca Energy Scraper'),
            version: InstalledVersions::getPrettyVersion('sunfoxcz/casablanca-energy-scraper'),
            colorFlag: true,
            helpWhenEmpty: true,
            errorExitCode: 1,
            out: $this->out,
            err: $this->err,
        );

        return $runner->run($argv);
    }

    #[Cli\Command('Show monthly energy consumption, newest first')]
    public function summary(
        ParseResult $args,
        #[Cli\Option('Maximum pages to fetch', alias: '-p', valueName: 'N', normalizer: [self::class, 'positive'])]
        int $pages = 1,
        #[Cli\Flag('Fetch every available page', alias: '-a')]
        bool $all = false,
    ): void {
        if ($all && $args->wasProvided('--pages')) {
            throw new UsageException('Choose either `--all` or `--pages`.', $args->command);
        }

        $months = $this->client()->getEnergyConsumption($all ? null : $pages);
        $this->out->writeLine('Monthly energy', 'aqua');
        if ($months === []) {
            $this->out->writeLine('No monthly readings available.');
            return;
        }

        $this->out->writeLine(sprintf('%-7s  %13s  %16s', 'Month', 'Total (kWh)', 'Over limit (kWh)'), 'gray');
        foreach ($months as $item) {
            $this->out->writeLine(sprintf(
                '%04d-%02d  %13.2F  %16.2F',
                $item->year,
                $item->month,
                $item->totalConsumptionKwh,
                $item->overLimitKwh,
            ));
        }
    }

    #[Cli\Command('Show energy consumption by distribution point for one month')]
    public function detail(
        Command $command,
        #[Cli\Argument('Calendar month, e.g. 2026-11', name: 'YYYY-MM')]
        string $period,
    ): void {
        if (preg_match('/^([1-9]\d{3})-(0[1-9]|1[0-2])$/D', $period, $match) !== 1) {
            throw new UsageException('Enter a month as `YYYY-MM`, for example `2026-11`.', $command);
        }

        $points = $this->client()->getEnergyConsumptionDetail((int) $match[1], (int) $match[2]);
        $this->out->writeLine("Energy by distribution point  ·  $period", 'aqua');
        $this->out->writeLine(
            sprintf('%-12s  %12s  %16s  %s', 'Code', 'Total (kWh)', 'Over limit (kWh)', 'Location'),
            'gray',
        );
        foreach ($points as $point) {
            $this->out->writeLine(sprintf(
                '%s  %12.2F  %16.2F  %s',
                Ansi::pad(self::label($point->locationCode ?? '—'), 12),
                $point->totalConsumptionKwh,
                $point->overLimitKwh,
                self::label($point->locationName),
            ));
        }
    }

    #[Cli\Command('Show five-minute power readings by distribution point')]
    public function power(
        ParseResult $args,
        #[Cli\Option('Latest samples per point', alias: '-l', valueName: 'N', normalizer: [self::class, 'positive'])]
        int $limit = 3,
        #[Cli\Flag('Show every sample in the rolling graph', alias: '-a')]
        bool $all = false,
    ): void {
        if ($all && $args->wasProvided('--limit')) {
            throw new UsageException('Choose either `--all` or `--limit`.', $args->command);
        }

        $series = $this->client()->getPowerSeries();
        $this->out->writeLine('Power readings  ·  Europe/Prague', 'aqua');
        foreach ($series as $point) {
            $this->out->writeLine();
            $this->out->writeLine(
                $this->out->color('aqua', self::label($point->locationCode)) . '  ' . self::label($point->locationName),
            );
            $this->out->writeLine(sprintf('%-23s  %12s', 'Local time and offset', 'Power (kW)'), 'gray');
            $readings = $all ? $point->readings : array_slice($point->readings, -$limit);
            foreach ($readings as $reading) {
                $value = $reading->powerKw === null
                    ? $this->out->color('yellow', 'missing')
                    : (string) $reading->powerKw;
                $time = $reading->timestamp->format('Y-m-d H:i P');
                $this->out->writeLine($time . '  ' . Ansi::pad($value, 12, STR_PAD_LEFT));
            }
        }
    }

    public static function positive(mixed $value): int
    {
        return Normalizers::int($value, min: 1);
    }

    private function client(): CasablancaClient
    {
        if ($this->client !== null) {
            return $this->client;
        }

        $credentials = Credentials::fromDirectory('.');
        return new CasablancaClient($credentials->email, $credentials->password);
    }

    private static function label(string $text): string
    {
        return (string) preg_replace('/\p{Cc}+/u', ' ', $text);
    }
}
