<?php

namespace App\Services\ReportingPreview;

use RuntimeException;
use Symfony\Component\Process\Process;

/** Local subprocess transport. Python receives the selected payload without application credentials. */
final class PythonRuntime
{
    public function run(string $entryPoint, array $payload, ?string $python = null): string
    {
        $script = dirname(__DIR__, 3).'/reporting/'.$entryPoint;
        $python ??= $this->executable();
        if (! is_file($python) || ! is_file($script)) {
            throw new RuntimeException('Local Python reporting runtime is unavailable.');
        }

        $input = json_encode($payload, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
        if (strlen($input) > 2 * 1024 * 1024) {
            throw new RuntimeException('The selected data exceeds the local Python input limit.');
        }

        $environment = array_fill_keys(array_keys($_ENV + getenv()), false);
        foreach (['SystemRoot', 'WINDIR', 'TEMP', 'TMP'] as $key) {
            $value = getenv($key);
            if ($value !== false) {
                $environment[$key] = $value;
            }
        }

        $process = new Process([$python, '-I', '-B', $script], dirname($script), $environment, $input, 30);
        try {
            $process->run();
        } catch (\Throwable $exception) {
            throw new RuntimeException('Local Python execution failed.', previous: $exception);
        }

        $output = $process->getOutput();
        if (! $process->isSuccessful() || strlen($output) > 8 * 1024 * 1024) {
            throw new RuntimeException('Local Python execution failed.');
        }

        return $output;
    }

    private function executable(): string
    {
        $configured = getenv('ASSOCMAP_REPORTING_PYTHON');
        if ($configured !== false && $configured !== '') {
            return $configured;
        }

        $localAppData = getenv('LOCALAPPDATA');

        return PHP_OS_FAMILY === 'Windows' && $localAppData
            ? $localAppData.'/Programs/Python/Python312/python.exe'
            : '';
    }
}
