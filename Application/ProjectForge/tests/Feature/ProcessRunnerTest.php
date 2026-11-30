<?php

namespace Tests\Feature;

use App\Services\ProcessRunner;
use RuntimeException;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ProcessRunnerTest extends TestCase
{
    public function test_native_process_receives_a_clean_environment_and_literal_arguments(): void
    {
        $runner = app(ProcessRunner::class);
        $this->assertSame('clean', $runner->run([PHP_BINARY, '-r', 'echo getenv("APP_KEY") === false && getenv("DB_PASSWORD") === false ? "clean" : "inherited";']));
        $this->assertSame('literal; echo injected', $runner->run([PHP_BINARY, '-r', 'echo $argv[1];', 'literal; echo injected']));
    }

    public function test_all_kernel_slots_deny_exhaustion_then_allow_work_after_release(): void
    {
        $runner = app(ProcessRunner::class);
        $runner->run([PHP_BINARY, '-r', 'echo "setup";']);
        $processes = [];
        $streams = [];
        try {
            for ($slot = 0; $slot < config('process_budget.slots'); $slot++) {
                $stream = new InputStream;
                $lock = storage_path('app/private/process-budgets/'.config('process_budget.kind').'/slot-'.$slot.'.lock');
                $process = new Process(['/usr/bin/flock', $lock, PHP_BINARY, '-r', 'echo "ready\n"; fflush(STDOUT); fgets(STDIN);'], null, null, $stream, 15);
                $process->start();
                $processes[] = $process;
                $streams[] = $stream;
                $this->assertTrue($process->waitUntil(fn ($type, $chunk) => str_contains($chunk, 'ready')));
            }
            try {
                $runner->run([PHP_BINARY, '-r', 'echo "must not run";']);
                $this->fail('Occupied native slots must deny admission.');
            } catch (RuntimeException $exception) {
                $this->assertSame(429, $exception->getCode());
            }
        } finally {
            foreach ($streams as $stream) {
                $stream->write("go\n");
                $stream->close();
            }
            foreach ($processes as $process) {
                $process->wait();
                $process->stop();
            }
        }
        $this->assertSame('after', $runner->run([PHP_BINARY, '-r', 'echo "after";']));
    }

    public function test_native_deadline_terminates_the_command_and_releases_its_slot(): void
    {
        config(['process_budget.seconds' => 1]);
        $runner = app(ProcessRunner::class);
        try {
            $runner->run([PHP_BINARY, '-r', 'sleep(3); echo "too late";']);
            $this->fail('The native deadline must stop the child.');
        } catch (RuntimeException $exception) {
            $this->assertSame(504, $exception->getCode());
        }
        $this->assertSame('after', $runner->run([PHP_BINARY, '-r', 'echo "after";']));
    }

    public function test_output_is_bounded_and_failure_diagnostics_are_not_returned(): void
    {
        config(['process_budget.output_bytes' => 1024]);
        try {
            app(ProcessRunner::class)->run([PHP_BINARY, '-r', 'echo str_repeat("x", 2048);']);
            $this->fail('Diagnostic output must be bounded.');
        } catch (RuntimeException $exception) {
            $this->assertSame(413, $exception->getCode());
            $this->assertSame('Process output budget exceeded.', $exception->getMessage());
        }
    }

    public function test_a_command_exiting_with_the_lock_conflict_code_is_never_retried(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'rf-once-');
        try {
            try {
                app(ProcessRunner::class)->run([PHP_BINARY, '-r', 'file_put_contents($argv[1], "x", FILE_APPEND); exit(75);', $path]);
                $this->fail('A failed command cannot be accepted.');
            } catch (RuntimeException $exception) {
                $this->assertSame(503, $exception->getCode());
            }
            $this->assertSame('x', file_get_contents($path));
        } finally {
            unlink($path);
        }
    }

    public function test_native_file_and_memory_limits_deny_exhaustion(): void
    {
        config(['process_budget.file_bytes' => 1024]);
        $path = tempnam(sys_get_temp_dir(), 'rf-bounded-');
        try {
            try {
                app(ProcessRunner::class)->run([PHP_BINARY, '-r', 'file_put_contents($argv[1], str_repeat("x", 2048));', $path]);
                $this->fail('The native file-size limit must stop excess output.');
            } catch (RuntimeException $exception) {
                $this->assertSame(503, $exception->getCode());
            }
            clearstatcache(true, $path);
            $this->assertLessThanOrEqual(1024, filesize($path));
            try {
                app(ProcessRunner::class)->run([PHP_BINARY, '-d', 'memory_limit=-1', '-r', '$bytes = str_repeat("x", 536870912); echo "unexpected";']);
                $this->fail('Address-space limits must stop memory exhaustion.');
            } catch (RuntimeException $exception) {
                $this->assertSame(503, $exception->getCode());
            }
        } finally {
            unlink($path);
        }
    }

    public function test_unselected_commands_and_increased_slot_limits_are_denied(): void
    {
        foreach ([['/bin/sh', '-c', 'echo forbidden'], [PHP_BINARY, "bad\0argument"]] as $command) {
            try {
                app(ProcessRunner::class)->run($command);
                $this->fail('An unselected process command cannot run.');
            } catch (RuntimeException $exception) {
                $this->assertSame(503, $exception->getCode());
            }
        }
        config(['process_budget.slots' => 3]);
        try {
            app(ProcessRunner::class)->run([PHP_BINARY, '-r', 'echo "forbidden";']);
            $this->fail('Selected concurrency ceilings cannot be increased.');
        } catch (RuntimeException $exception) {
            $this->assertSame(503, $exception->getCode());
        }
    }

    public function test_killing_the_php_worker_does_not_reopen_its_live_native_slot(): void
    {
        config(['process_budget.slots' => 1]);
        $path = tempnam(sys_get_temp_dir(), 'rf-worker-');
        $process = new Process([PHP_BINARY, base_path('tests/Support/process-budget-worker.php'), $path], base_path(), null, null, 12);
        try {
            $process->start();
            $deadline = microtime(true) + 6;
            while (file_get_contents($path) !== 'running' && microtime(true) < $deadline && $process->isRunning()) {
                usleep(10000);
            }
            $this->assertSame('running', file_get_contents($path), $process->getErrorOutput());
            $process->signal(9);
            $process->wait();
            $runner = app(ProcessRunner::class);
            try {
                $runner->run([PHP_BINARY, '-r', 'echo "too early";']);
                $this->fail('A surviving native child must still hold its slot.');
            } catch (RuntimeException $exception) {
                $this->assertSame(429, $exception->getCode());
            }
            $released = false;
            $deadline = microtime(true) + 7;
            do {
                try {
                    $this->assertSame('after', $runner->run([PHP_BINARY, '-r', 'echo "after";']));
                    $released = true;
                } catch (RuntimeException $exception) {
                    if ($exception->getCode() !== 429) {
                        throw $exception;
                    }
                    usleep(100000);
                }
            } while (! $released && microtime(true) < $deadline);
            $this->assertTrue($released, 'The native deadline must eventually free the slot.');
        } finally {
            $process->stop();
            unlink($path);
        }
    }
}
