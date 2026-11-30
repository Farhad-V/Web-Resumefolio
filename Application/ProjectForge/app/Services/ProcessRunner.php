<?php

namespace App\Services;

use RuntimeException;
use Symfony\Component\Process\Exception\ExceptionInterface;
use Symfony\Component\Process\Process;

class ProcessRunner
{
    private const MARKER = "__RF_PROCESS_ACQUIRED__\n";

    private const KIND = 'git';

    private const MAX_SLOTS = 2;

    private const MAX_FILE_BYTES = 536870912;

    // Only trusted application jobs may call this seam. No HTTP command input.
    public function run(array $command): string
    {
        $kind = self::KIND;
        $slots = config('process_budget.slots');
        $seconds = config('process_budget.seconds');
        $memory = config('process_budget.memory_bytes');
        $file = config('process_budget.file_bytes');
        $output = config('process_budget.output_bytes');
        $allowed = ['/usr/bin/git'];
        if (app()->environment('testing')) {
            $allowed[] = PHP_BINARY;
        }
        if (PHP_OS_FAMILY !== 'Linux' || config('process_budget.kind') !== $kind || ! is_int($slots) || $slots < 1 || $slots > self::MAX_SLOTS
            || ! is_int($seconds) || $seconds < 1 || $seconds > 30 || ! is_int($memory) || $memory < 33554432 || $memory > 268435456
            || ! is_int($file) || $file < 1 || $file > self::MAX_FILE_BYTES
            || ! is_int($output) || $output < 1 || $output > 65536
            || ! array_is_list($command) || ! in_array($command[0] ?? null, $allowed, true) || count($command) > 32) {
            throw new RuntimeException('Process budget or command is unavailable.', 503);
        }
        foreach ($command as $argument) {
            if (! is_string($argument) || str_contains($argument, "\0")) {
                throw new RuntimeException('Process command is unavailable.', 503);
            }
        }
        $root = storage_path('app/private/process-budgets/'.$kind);
        if (is_link($root) || (! is_dir($root) && ! @mkdir($root, 0700, true) && ! is_dir($root))) {
            throw new RuntimeException('Process budget is unavailable.', 503);
        }
        foreach (['/usr/bin/flock', '/usr/bin/env', '/usr/bin/timeout', '/usr/bin/prlimit', '/bin/sh'] as $binary) {
            if (! is_executable($binary)) {
                throw new RuntimeException('Required process limits are unavailable.', 503);
            }
        }
        for ($slot = 0; $slot < $slots; $slot++) {
            $lock = $root.'/slot-'.$slot.'.lock';
            if (is_link($lock)) {
                throw new RuntimeException('Process budget is unavailable.', 503);
            }
            // The native child inherits the flock descriptor. Killing the PHP
            // worker cannot reopen this slot while its bounded child still lives.
            // This fixed shell fragment never interpolates command arguments.
            $process = new Process(['/usr/bin/flock', '-n', '-E', '75', $lock, '/bin/sh', '-c',
                'printf "__RF_PROCESS_ACQUIRED__\\n"; exec "$@"', 'rf-process',
                '/usr/bin/env', '-i', 'PATH=/usr/bin:/bin', 'LANG=C.UTF-8', 'HOME='.$root,
                '/usr/bin/timeout', '--signal=TERM', '--kill-after=2', (string) $seconds,
                '/usr/bin/prlimit', '--as='.$memory, '--cpu='.$seconds, '--fsize='.$file, '--nofile=64', '--', ...$command],
                $root, null, null, $seconds + 4);
            $captured = '';
            $received = 0;
            try {
                $code = $process->run(function ($type, $chunk) use (&$captured, &$received, $output, $process) {
                    $received += strlen($chunk);
                    if ($received > $output + strlen(self::MARKER)) {
                        throw new RuntimeException('Process output budget exceeded.', 413);
                    }
                    if ($type === Process::OUT) {
                        $captured .= $chunk;
                    }
                    $process->clearOutput();
                    $process->clearErrorOutput();
                });
            } catch (ExceptionInterface) {
                throw new RuntimeException('Process execution failed.', 503);
            } finally {
                if ($process->isRunning()) {
                    $process->stop(0.1, 9);
                }
            }
            $acquired = str_starts_with($captured, self::MARKER);
            if ($code === 75 && ! $acquired) {
                continue;
            }
            if (! $acquired || $code !== 0) {
                throw new RuntimeException(in_array($code, [124, 137], true) ? 'Process deadline exceeded.' : 'Process did not complete.', in_array($code, [124, 137], true) ? 504 : 503);
            }

            return substr($captured, strlen(self::MARKER));
        }
        throw new RuntimeException('All process slots are occupied.', 429);
    }
}
