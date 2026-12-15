<?php

namespace DataCleanup\Retention;

use Illuminate\Console\Command;
use Throwable;

class Run extends Command
{
    protected $signature = 'datacleanup:run
        {--dry-run : Count only, change nothing (overrides config dry_run = false)}
        {--force : Change data even if config has enabled = false or dry_run = true}
        {--only= : Comma-separated subset: orders, reservations, misc}
        {--install : Create the run history table and exit}
        {--rules : Show the effective rules and exit}
        {--history : Show the most recent runs and exit}';

    protected $description = 'Delete or anonymize past orders, reservations and abandoned carts according to config.php.';

    public function handle(): int
    {
        try {
            $rules = Configuration::rules();
        } catch (Throwable $e) {
            $this->error('Configuration error: '.$e->getMessage());

            return 1;
        }

        if ($this->option('install')) {
            Cleanup::install();
            $this->info('Run history table '.Cleanup::RUNS_TABLE.' is ready.');

            return 0;
        }

        if ($this->option('rules')) {
            $this->table(['Rule', 'Value'], collect($rules)->map(fn($v, $k) => [$k, self::format($v)])->values()->all());

            return 0;
        }

        if ($this->option('history')) {
            $rows = array_map(fn(array $r) => [$r['id'], $r['ran_at'], $r['dry_run'] ? 'yes' : 'no', $r['parts'], $r['counts'], $r['duration_ms']], Cleanup::history());
            $this->table(['ID', 'Ran at', 'Dry run', 'Parts', 'Counts', 'ms'], $rows);

            return 0;
        }

        if ($this->option('dry-run') && $this->option('force')) {
            $this->error('--dry-run and --force are mutually exclusive.');

            return 1;
        }

        $dryRun = $rules['dry_run'];
        if ($this->option('dry-run')) {
            $dryRun = true;
        } elseif ($this->option('force')) {
            $dryRun = false;
        } elseif (!$rules['enabled']) {
            $this->info('DataCleanup is disabled (enabled = false). Use --dry-run to count or --force to run.');

            return 0;
        }

        $only = null;
        if ($this->option('only')) {
            $only = array_values(array_filter(array_map('trim', explode(',', strtolower((string)$this->option('only'))))));
            foreach ($only as $part) {
                if (!in_array($part, Cleanup::PARTS, true)) {
                    $this->error('--only accepts: '.implode(', ', Cleanup::PARTS));

                    return 1;
                }
            }
        }

        $this->info(($dryRun ? 'DRY RUN (nothing is changed)' : 'LIVE RUN (data is changed)').' - '.now()->format('Y-m-d H:i'));

        $result = Cleanup::run($dryRun, $only);

        $rows = [];
        foreach ($result['counts'] as $name => $n) {
            $rows[] = [$name, $n];
        }
        $this->table(['Step', $dryRun ? 'Would affect' : 'Affected'], $rows);

        foreach ($result['notes'] as $note) {
            $this->warn($note);
        }
        $this->line('Duration: '.$result['duration_ms'].' ms, run ID '.$result['run_id']);

        return 0;
    }

    private static function format(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_array($value)) {
            return $value ? json_encode($value) : '(none)';
        }

        return (string)$value;
    }
}
