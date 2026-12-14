<?php
/**
 * Shared helper utilities used across public and admin pages.
 */

if (!function_exists('h')) {
    /**
     * Escape a value safely for HTML output.
     */
    function h($value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('postString')) {
    /**
     * Read and trim a string field from $_POST.
     */
    function postString(string $key): string
    {
        $value = $_POST[$key] ?? '';
        return is_string($value) ? trim($value) : '';
    }
}
