<?php

declare(strict_types=1);

/**
 * Global PHP version compatibility polyfills.
 * This file has NO namespace declaration — functions defined here are
 * global and available everywhere, regardless of which namespace the
 * caller is in. It must be required before the autoloader so these
 * functions are available when any class file is first loaded.
 *
 * Include in bootstrap: require __DIR__ . '/src/Core/polyfills.php';
 */

// array_any() — available in PHP 8.4+, polyfilled for PHP 8.2/8.3.
if (!function_exists('array_any')) {
    function array_any(array $array, callable $callback): bool
    {
        foreach ($array as $item) {
            if ($callback($item)) {
                return true;
            }
        }

        return false;
    }
}

// array_all() — available in PHP 8.4+, polyfilled for PHP 8.2/8.3.
if (!function_exists('array_all')) {
    function array_all(array $array, callable $callback): bool
    {
        foreach ($array as $item) {
            if (!$callback($item)) {
                return false;
            }
        }

        return true;
    }
}
