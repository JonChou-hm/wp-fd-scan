<?php
namespace LSDPACCON;

/** Native inquiries block included in Listdom Free. */
class Block
{
    public static function register(array $blocks): array
    {
        $blocks[] = [
            'name' => 'listdom-connect/inquiries',
            'title' => esc_html__('Listdom Inquiries', 'listdom-connect'),
            'icon' => 'email',
            'category' => 'listdom',
            'attributes' => [],
            'supports' => ['html' => false, 'customClassName' => true],
            'requires' => [self::class, 'available'],
            'render_callback' => [self::class, 'render'],
            'editor_style' => 'lsd-blockeditor',
            'editor_dependencies' => ['lsd-blockeditor-app'],
            'editor' => [
                'type' => 'application',
                'kind' => 'connect',
                'panel' => esc_html__('Listdom Inquiries', 'listdom-connect'),
                'message' => esc_html__('Inquiries appear on the published page.', 'listdom-connect'),
                'controls' => [],
            ],
        ];
        $last = count($blocks) - 1;
        $registry = class_exists('LSD_Controls') && method_exists('LSD_Controls', 'registry')
            ? \LSD_Controls::registry() : null;
        if ($registry && method_exists($registry, 'historical_controls')
            && class_exists('LSD_Controls_Generator_Gutenberg')
            && method_exists('LSD_Controls_Generator_Gutenberg', 'attach'))
        {
            $blocks[$last] = (new \LSD_Controls_Generator_Gutenberg($registry))->attach(
                'inquiries', $blocks[$last]);
        }
        else $blocks[$last] = self::legacy_inquiries($blocks[$last]);

        return $blocks;
    }

    /**
     * Keep the saved block setting when the installed core predates unified controls.
     *
     * @param array $block
     * @return array
     * @throws \JsonException
     */
    private static function legacy_inquiries(array $block): array
    {
        $definition = json_decode((string) file_get_contents(__DIR__ . '/includes/controls/definitions/inquiries.json'), true, 512, JSON_THROW_ON_ERROR);
        $control = $definition['sections']['content'][0];
        $mapping = $definition['compatibility'][$control['id']]['block'];
        $id = $mapping['ids'][0];
        $options = [];
        foreach ($control['options'] as $value => $label)
            $options[] = ['label' => esc_html__($label['text'], $label['domain'] ?? 'listdom-connect'), 'value' => $value];
        $block['attributes'] = [$id => ['type' => 'string', 'default' => $mapping['defaults'][0]]];
        $block['editor']['controls'] = [[
            'key' => $id,
            'label' => esc_html__($control['label']['text'], $control['label']['domain'] ?? 'listdom-connect'),
            'type' => 'select',
            'options' => $options,
        ]];
        return $block;
    }

    public static function available(): bool
    {
        return class_exists('LSD_Integrations_Blockeditor_Addon')
            && method_exists('LSD_Integrations_Blockeditor_Addon', 'output')
            && class_exists(Shortcodes::class)
            && method_exists(Shortcodes::class, 'received')
            && method_exists(Shortcodes::class, 'sent');
    }

    public static function render(array $attributes): string
    {
        if (!self::available()) return '';

        $view = isset($attributes['inquiryView']) && $attributes['inquiryView'] === 'sent' ? 'sent' : 'received';
        return \LSD_Integrations_Blockeditor_Addon::output(function () use ($view)
        {
            return (new Shortcodes())->$view([]);
        }, $attributes, 'listdom-connect/inquiries', esc_html__('Inquiries appear on the published page.', 'listdom-connect'), false);
    }
}
