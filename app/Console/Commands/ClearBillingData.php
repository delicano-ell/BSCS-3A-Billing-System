<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ClearBillingData extends Command
{
    protected $signature = 'billing:clear-data {--periods : Also delete billing periods}';

    protected $description = 'Delete billing records after explicit confirmation';

    public function handle(): int
    {
        if (app()->environment('production')) {
            $this->error('This command cannot be run in production.');

            return self::FAILURE;
        }

        $tables = [
            'payments',
            'bill_items',
            'bills',
            'meter_reading_tasks',
            'meter_readings',
            'meters',
            'premises',
            'customers',
        ];

        if ($this->option('periods')) {
            $tables[] = 'billing_periods';
        }

        $this->info('Current row counts:');
        foreach ($tables as $table) {
            $this->line($table.': '.DB::table($table)->count());
        }

        if (! $this->confirmDeletion()) {
            $this->warn('Aborted. No data was changed.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($tables): void {
            $connection = DB::connection();

            if ($connection->getDriverName() === 'pgsql') {
                $wrappedTables = array_map(
                    fn (string $table): string => $connection->getQueryGrammar()->wrapTable($table),
                    $tables,
                );

                DB::statement(
                    'TRUNCATE TABLE '.implode(', ', $wrappedTables).' RESTART IDENTITY CASCADE',
                );

                return;
            }

            foreach ($tables as $table) {
                DB::table($table)->delete();
            }

            if ($connection->getDriverName() === 'sqlite'
                && DB::table('sqlite_master')
                    ->where('type', 'table')
                    ->where('name', 'sqlite_sequence')
                    ->exists()) {
                DB::table('sqlite_sequence')->whereIn('name', $tables)->delete();
            }
        });

        $this->info('Final row counts:');
        foreach ($tables as $table) {
            $this->line($table.': '.DB::table($table)->count());
        }

        return self::SUCCESS;
    }

    private function confirmDeletion(): bool
    {
        return $this->ask('Type DELETE to continue') === 'DELETE';
    }
}
