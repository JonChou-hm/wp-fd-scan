<?php
declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Services;

use JetpackSocialPostCustomizer\Contracts\BuilderInterface;
use JetpackSocialPostCustomizer\Repositories\OptionRepository;

defined('ABSPATH') || exit;

final class Builder implements BuilderInterface
{
    private TemplateEngine $templateEngine;
    private OptionRepository $options;
    private string $template = '';
    private array $variables = [];

    public function __construct(TemplateEngine $templateEngine, OptionRepository $options)
    {
        $this->templateEngine = $templateEngine;
        $this->options = $options;
        $this->template = (string) $options->get('template', "{title}\n{url}");
    }

    public function build(array $context): string
    {
        if (!$this->validate($context)) {
            return '';
        }

        $placeholders = [];
        foreach ($context as $key => $value) {
            $placeholders['{' . $key . '}'] = (string) $value;
        }

        $this->templateEngine->setPlaceholders($placeholders);

        return $this->templateEngine->render($this->template);
    }

    public function validate(array $context): bool
    {
        return !empty($context['title']);
    }

    public function setTemplate(string $template): self
    {
        $this->template = $template;
        return $this;
    }

    public function getTemplate(): string
    {
        return $this->template;
    }

    public function setVariables(array $variables): self
    {
        $this->variables = $variables;
        return $this;
    }

    public function getVariables(): array
    {
        return $this->variables;
    }

    public function reset(): void
    {
        $this->variables = [];
        $this->templateEngine->clear();
    }

    public function getAvailablePlaceholders(): array
    {
        return [
            '{title}','{excerpt}','{url}','{short_url}','{category}',
            '{categories}','{tags}','{author}','{featured_image}',
            '{site_name}','{site_url}','{date}','{time}','{datetime}',
            '{hashtags}',
        ];
    }
}
