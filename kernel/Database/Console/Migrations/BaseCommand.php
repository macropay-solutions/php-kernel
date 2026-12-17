<?php

namespace MacropaySolutions\Kernel\Database\Console\Migrations;

use MacropaySolutions\Kernel\Cache\DatabaseStore;
use MacropaySolutions\Kernel\Console\Command;
use MacropaySolutions\Kernel\Contracts\Cache\Lock;
use MacropaySolutions\Kernel\Contracts\Cache\LockProvider;

class BaseCommand extends Command
{
    use \MacropaySolutions\Framework\Traitables\MacropaySolutionsKernelDatabaseConsoleMigrationsBaseCommand;

    /**
     * Get all the migration paths.
     *
     * @return array
     */
    protected function getMigrationPaths()
    {
        // Here, we will check to see if a path option has been defined. If it has we will
        // use the path relative to the root of the installation folder so our database
        // migrations may be run for any customized path from within the application.
        if ($this->input->hasOption('path') && $this->option('path')) {
            return collect($this->option('path'))->map(function ($path) {
                return !$this->usingRealPath()
                    ? $this->app->basePath() . '/' . $path
                    : $path;
            })->all();
        }

        return array_merge(
            $this->migrator->paths(),
            [$this->getMigrationPath()]
        );
    }

    /**
     * Determine if the given path(s) are pre-resolved "real" paths.
     *
     * @return bool
     */
    protected function usingRealPath()
    {
        return $this->input->hasOption('realpath') && $this->option('realpath');
    }

    /**
     * The lock that keeps migrate and migrate:rollback from running at the same time, or null with the database
     * cache store: its lock table may not exist yet (fresh install) or be dropped by db:wipe (migrate:fresh).
     */
    protected function getMigrationLock(): ?Lock
    {
        $store = $this->app->make('cache')->store()->getStore();

        if ($store instanceof DatabaseStore || !$store instanceof LockProvider) {
            return null;
        }

        return $store->lock(
            MigrateCommand::FRAMEWORK_MIGRATE_LOCK,
            $this->app->make('config')->get('database.migrations_lock_ttl', 300)
        );
    }

    /**
     * Get the path to the migration directory.
     *
     * @return string
     */
    protected function getMigrationPath()
    {
        return $this->app->databasePath() . DIRECTORY_SEPARATOR . 'migrations';
    }
}
