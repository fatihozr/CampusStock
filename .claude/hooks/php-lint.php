<?php

declare(strict_types=1);

/**
 * PostToolUse hook: Claude bir .php dosyasını düzenlediğinde `php -l` çalıştırır.
 * Söz dizimi hatası varsa çıkış kodu 2 ile Claude'a hatayı geri gönderir.
 */

$input = json_decode((string) stream_get_contents(STDIN), true);
$file = $input['tool_input']['file_path'] ?? '';

if (!is_string($file) || !str_ends_with($file, '.php') || !is_file($file)) {
    exit(0);
}

exec('php -l ' . escapeshellarg($file) . ' 2>&1', $output, $code);

if ($code !== 0) {
    fwrite(STDERR, implode(PHP_EOL, $output) . PHP_EOL);
    exit(2);
}

exit(0);
