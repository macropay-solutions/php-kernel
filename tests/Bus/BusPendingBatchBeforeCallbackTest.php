<?php

namespace MacropaySolutions\Kernel\Tests\Bus;

use MacropaySolutions\Kernel\Bus\Batch;
use MacropaySolutions\Kernel\Bus\Dispatcher;
use MacropaySolutions\Kernel\Database\Schema\Blueprint;
use MacropaySolutions\Kernel\Tests\ApplicationTestCase;
use MacropaySolutions\Kernel\Tests\Fixtures\Bus\BusSteps;

class BusPendingBatchBeforeCallbackTest extends ApplicationTestCase
{
    public static array $seen = [];

    public static function before(Batch $batch): void
    {
        static::$seen[] = $batch->name;
    }

    public function testTheBeforeCallbackRunsWhenTheBatchIsStored(): void
    {
        static::$seen = [];
        $this->app->make('config')->set('queue.batching', ['database' => 'sqlite', 'table' => 'job_batches']);
        $this->db()->getSchemaBuilder()->create('job_batches', static function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('name');
            $table->integer('total_jobs');
            $table->integer('pending_jobs');
            $table->integer('failed_jobs');
            $table->longText('failed_job_ids');
            $table->mediumText('options')->nullable();
            $table->integer('cancelled_at')->nullable();
            $table->integer('created_at');
            $table->integer('finished_at')->nullable();
        });

        $this->app->make(Dispatcher::class)
            ->batch([[BusSteps::class, 'record', ['step' => 'a']]])
            ->name('imports')
            ->before([self::class, 'before'])
            ->dispatch();

        $this->assertSame(['imports'], static::$seen);
    }
}
