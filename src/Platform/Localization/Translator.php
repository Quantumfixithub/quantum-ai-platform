<?php

declare(strict_types=1);

namespace QuantumAI\Platform\Localization;

/**
 * Lightweight translator. Translation strings live in JSON files under
 * lang/{locale}/ — one file per module (e.g. lang/en/crm.json).
 * Admins add languages and translate strings from the dashboard;
 * the platform ships with English as the base, and the missing-key
 * fallback chain is: requested locale → 'en' → raw key.
 *
 * Usage:
 *   $t->get('crm.customer_created')
 *   $t->get('support.ticket_opened', ['number' => 'TKT-001'])
 *
 * Placeholder syntax: {variable_name} in the translation string.
 * Same syntax in WhatsApp message templates, workflow action config,
 * and dashboard notifications — one convention everywhere.
 */
final class Translator
{
    /** @var array<string, array<string, string>> file => [key => translation] */
    private array $cache = [];

    public function __construct(
        private readonly string $langPath,
        private string $locale = 'en',
        private readonly string $fallbackLocale = 'en',
    ) {
    }

    public function setLocale(string $locale): void
    {
        $this->locale = $locale;
    }

    public function getLocale(): string
    {
        return $this->locale;
    }

    /**
     * Translate a dot-separated key: "{file}.{key}"
     * e.g. "crm.customer_created", "support.ticket_status_open"
     *
     * @param array<string, string> $replacements {variable} substitutions
     */
    public function get(string $key, array $replacements = []): string
    {
        [$file, $msgKey] = $this->parseKey($key);

        $translation = $this->loadTranslation($file, $msgKey, $this->locale)
            ?? $this->loadTranslation($file, $msgKey, $this->fallbackLocale)
            ?? $key; // last resort: return the raw key

        return $replacements !== []
            ? $this->interpolate($translation, $replacements)
            : $translation;
    }

    /** Alias for get() — easier to type in view templates. */
    public function t(string $key, array $replacements = []): string
    {
        return $this->get($key, $replacements);
    }

    /**
     * Return all translations for a locale (for export/edit in the dashboard).
     * @return array<string, array<string, string>>  file => [key => translation]
     */
    public function allForLocale(string $locale): array
    {
        $result = [];
        $files = glob($this->langPath . "/{$locale}/*.json") ?: [];

        foreach ($files as $file) {
            $name = basename($file, '.json');
            $result[$name] = $this->loadFile($file);
        }

        return $result;
    }

    /**
     * List all available locales (directories under $langPath).
     * @return array<int, string>
     */
    public function availableLocales(): array
    {
        $dirs = glob($this->langPath . '/*', GLOB_ONLYDIR) ?: [];

        return array_map('basename', $dirs);
    }

    /**
     * Write or update a translation string for the given locale.
     * Used by the dashboard "Translations" editor.
     */
    public function set(string $locale, string $file, string $key, string $value): void
    {
        $dir = $this->langPath . "/{$locale}";
        if (!is_dir($dir)) {
            mkdir($dir, 0750, recursive: true);
        }

        $filePath = "{$dir}/{$file}.json";
        $existing = is_file($filePath) ? $this->loadFile($filePath) : [];
        $existing[$key] = $value;

        file_put_contents($filePath, json_encode($existing, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        // Bust the in-memory cache for this file.
        unset($this->cache["{$locale}/{$file}"]);
    }

    private function parseKey(string $key): array
    {
        $dot = strpos($key, '.');
        if ($dot === false) {
            return ['general', $key];
        }

        return [substr($key, 0, $dot), substr($key, $dot + 1)];
    }

    private function loadTranslation(string $file, string $key, string $locale): ?string
    {
        $cacheKey = "{$locale}/{$file}";
        if (!isset($this->cache[$cacheKey])) {
            $filePath = $this->langPath . "/{$locale}/{$file}.json";
            $this->cache[$cacheKey] = is_file($filePath) ? $this->loadFile($filePath) : [];
        }

        return $this->cache[$cacheKey][$key] ?? null;
    }

    private function loadFile(string $path): array
    {
        $content = file_get_contents($path);
        if ($content === false) return [];

        $data = json_decode($content, true);

        return is_array($data) ? $data : [];
    }

    private function interpolate(string $template, array $replacements): string
    {
        $search = array_map(static fn (string $k) => '{' . $k . '}', array_keys($replacements));

        return str_replace($search, array_values($replacements), $template);
    }
}
