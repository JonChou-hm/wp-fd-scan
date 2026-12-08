<?php
/**
 * Template Engine
 *
 * Renders message templates using placeholder replacement.
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Services;

defined('ABSPATH') || exit;

final class TemplateEngine
{
    /** @var array<string,string> */
    private array $placeholders = [];

    public function setPlaceholders(array $placeholders): self
    {
        $normalized = [];
        
        foreach ($placeholders as $key => $value) {
            $normalized[(string) $key] = (string) $value;
        }
        
        $this->placeholders = $normalized;
        
        return $this;
    }

    public function setPlaceholder(string $key, string $value): self
    {
        $this->placeholders[$key] = $value;
        return $this;
    }

    public function removePlaceholder(string $key): self
    {
        unset($this->placeholders[$key]);
        return $this;
    }

    public function getPlaceholders(): array
    {
        return $this->placeholders;
    }

    public function render(string $template): string
    {
        $message = strtr($template, $this->placeholders);
        $message = (string) preg_replace("/(\R){3,}/", "\n\n", $message);
        return trim($message);
    }

    public function clear(): void
    {
        $this->placeholders = [];
    }

    /**
     * Backward compatibility for Builder and legacy code.
     */
    public function reset(): void
    {
        $this->clear();
    }
}
