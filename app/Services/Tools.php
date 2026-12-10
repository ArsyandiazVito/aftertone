<?php

namespace App\Services;

/** Locates optional binaries (ffprobe / ffmpeg) without requiring them. */
class Tools
{
    private static array $cache = [];

    public static function canExec(): bool
    {
        if (! function_exists('proc_open') && ! function_exists('shell_exec')) {
            return false;
        }
        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));

        return ! in_array('shell_exec', $disabled, true) || ! in_array('proc_open', $disabled, true);
    }

    public static function ffprobe(): ?string
    {
        return self::find('ffprobe', config('aftertone.ffprobe'));
    }

    public static function ffmpeg(): ?string
    {
        return self::find('ffmpeg', config('aftertone.ffmpeg'));
    }

    private static function find(string $name, ?string $configured): ?string
    {
        if (array_key_exists($name, self::$cache)) {
            return self::$cache[$name];
        }
        $found = null;
        if (self::canExec()) {
            $candidates = array_filter([$configured, "/usr/bin/{$name}", "/usr/local/bin/{$name}", "/opt/homebrew/bin/{$name}"]);
            foreach ($candidates as $candidate) {
                if (@is_file($candidate) && @is_executable($candidate)) {
                    $found = $candidate;
                    break;
                }
            }
            if (! $found) {
                $which = PHP_OS_FAMILY === 'Windows' ? 'where' : 'command -v';
                $out = trim((string) self::run("{$which} {$name}"));
                $line = strtok($out, "\r\n");
                if ($line && @is_file($line)) {
                    $found = $line;
                }
            }
        }

        return self::$cache[$name] = $found;
    }

    public static function run(string $command): ?string
    {
        if (function_exists('shell_exec')) {
            try {
                $out = @shell_exec($command.' 2>'.(PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null'));

                return is_string($out) ? $out : null;
            } catch (\Throwable) {
                return null;
            }
        }

        return null;
    }
}
