<?php

namespace MacropaySolutions\Kernel\Cache\Console;

use MacropaySolutions\Kernel\Cache\CacheManager;
use MacropaySolutions\Kernel\Cache\TaggedCache;
use MacropaySolutions\Kernel\Console\Command;
use MacropaySolutions\Kernel\Filesystem\Filesystem;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'cache:clear')]
class ClearCommand extends Command
{
    use \MacropaySolutions\Framework\Traitables\MacropaySolutionsKernelCacheConsoleClearCommand;

    /**
     * The console command name.
     *
     * @var string
     */
    protected $name = 'cache:clear';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Flush the application cache';

    /**
     * The cache manager instance.
     *
     * @var \MacropaySolutions\Kernel\Cache\CacheManager
     */
    protected $cache;

    /**
     * The filesystem instance.
     *
     * @var \MacropaySolutions\Kernel\Filesystem\Filesystem
     */
    protected $files;

    /**
     * Create a new cache clear command instance.
     *
     * @param \MacropaySolutions\Kernel\Cache\CacheManager $cache
     * @param \MacropaySolutions\Kernel\Filesystem\Filesystem $files
     * @return void
     */
    public function __construct(CacheManager $cache, Filesystem $files)
    {
        parent::__construct();

        $this->cache = $cache;
        $this->files = $files;
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $this->app->make('events')->dispatch(
            'cache:clearing',
            [$this->argument('store'), $this->tags()]
        );

        $cache = $this->cache();
        $successful = $cache instanceof TaggedCache ? $cache->flush() : $cache->fwd()->flush();

        $this->flushFacades();

        if (!$successful) {
            $this->error('Failed to clear cache. Make sure you have the appropriate permissions.');

            // a deploy script must see the failure
            return self::FAILURE;
        }

        $this->app->make('events')->dispatch(
            'cache:cleared',
            [$this->argument('store'), $this->tags()]
        );

        $this->info('Application cache cleared successfully.');

        return self::SUCCESS;
    }

    /**
     * Flush the real-time facades stored in the cache directory.
     *
     * @return void
     */
    public function flushFacades()
    {
        if (!$this->files->exists($storagePath = storage_path('framework/cache'))) {
            return;
        }

        foreach ($this->files->files($storagePath) as $file) {
            if (preg_match('/facade-.*\.php$/', $file)) {
                $this->files->delete($file);
            }
        }
    }

    /**
     * Get the cache instance for the command.
     *
     * @return \MacropaySolutions\Kernel\Cache\Repository
     */
    protected function cache()
    {
        $cache = $this->cache->store($this->argument('store'));

        return [] === ($t = $this->tags()) ? $cache : $cache->tags($t);
    }

    /**
     * Get the tags passed to the command.
     *
     * @return array
     */
    protected function tags()
    {
        return array_filter(explode(',', $this->option('tags') ?? ''));
    }

    /**
     * Get the console command arguments.
     *
     * @return array
     */
    protected function getArguments()
    {
        return [
            ['store', InputArgument::OPTIONAL, 'The name of the store you would like to clear'],
        ];
    }

    /**
     * Get the console command options.
     *
     * @return array
     */
    protected function getOptions()
    {
        return [
            ['tags', null, InputOption::VALUE_OPTIONAL, 'The cache tags you would like to clear', null],
        ];
    }
}
