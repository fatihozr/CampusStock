<?php

declare(strict_types=1);

if (!function_exists('view')) {
    /**
     * Render a view file with optional data array
     */
    function view(string $viewPath, array $data = []): void
    {
        extract($data);
        $baseDir = dirname(__DIR__, 2);
        
        // Convert dot notation to slash (e.g. 'auth.login' -> 'auth/login')
        $viewFile = str_replace('.', '/', $viewPath);
        $fullPath = $baseDir . '/app/Views/' . $viewFile . '.php';

        if (file_exists($fullPath)) {
            require $fullPath;
        } else {
            echo "Görünüm dosyası bulunamadı: " . htmlspecialchars($fullPath);
        }
    }
}

if (!function_exists('base_url')) {
    /**
     * Return base URL of the application
     */
    function base_url(string $path = ''): string
    {
        $envUrl = \App\Config\App::get('APP_URL');
        if (!empty($envUrl)) {
            $baseUrl = rtrim($envUrl, '/\\');
        } else {
            $scriptName = dirname($_SERVER['SCRIPT_NAME'] ?? '');
            $baseUrl = rtrim($scriptName, '/\\');
        }
        
        return $baseUrl . '/' . ltrim($path, '/');
    }
}

if (!function_exists('asset')) {
    /**
     * Return asset URL
     */
    function asset(string $path): string
    {
        return base_url('public/assets/' . ltrim($path, '/'));
    }
}

if (!function_exists('redirect')) {
    /**
     * Redirect to relative path or absolute URL
     */
    function redirect(string $path): never
    {
        if (!headers_sent()) {
            if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
                header('Location: ' . $path);
            } else {
                header('Location: ' . base_url($path));
            }
        }
        exit;
    }
}

if (!function_exists('e')) {
    /**
     * Escape HTML output for security
     */
    function e(string|int|float|null $value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}
