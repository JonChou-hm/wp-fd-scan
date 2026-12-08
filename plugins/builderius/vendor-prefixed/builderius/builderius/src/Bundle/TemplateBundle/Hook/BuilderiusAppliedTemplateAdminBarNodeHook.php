<?php

namespace Builderius\Bundle\TemplateBundle\Hook;

use Builderius\Bundle\TemplateBundle\Provider\Template\BuilderiusTemplateProviderInterface;
use Builderius\Swoop\Bundle\HookBundle\Model\AbstractAction;
use WP_Admin_Bar;

/**
 * Adds an "Edit: <name>" child node under the `builderius` admin-bar
 * item on front-end dev-preview pages, linking to the editor (new tab) for the
 * template applied to the current request.
 *
 * IMPORTANT: this is a wp_hook on `admin_bar_menu`, NOT an AdminBarNode, on
 * purpose. AdminBarNode conditions are evaluated on `init` (before the main
 * query is built); calling the template provider there resolves nothing and
 * caches a null result for the whole request, which then breaks the actual
 * front-end template rendering. Resolving the template inside getFunction() —
 * which runs when `admin_bar_menu` fires during rendering (query ready) — avoids
 * that, and lets us add the node only when a template actually applies.
 */
class BuilderiusAppliedTemplateAdminBarNodeHook extends AbstractAction
{
    private ?BuilderiusTemplateProviderInterface $templateProvider = null;

    public function setTemplateProvider(BuilderiusTemplateProviderInterface $provider): static
    {
        $this->templateProvider = $provider;

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getFunction(...$args)
    {
        $wpAdminBar = $args[0] ?? null;
        if (!$wpAdminBar instanceof WP_Admin_Bar || null === $this->templateProvider) {
            return;
        }

        $template = $this->templateProvider->getTemplate();
        if (!$template) {
            return;
        }

        $label = $template->getTitle() ?: $template->getName();

        // Open the editor on THIS applicant so the resolved template is applied
        // in-context. Build from the current request URL and ensure ?builderius.
        $url = home_url(add_query_arg([]));
        $url = remove_query_arg(['builderius'], $url);
        $url = add_query_arg('builderius', '1', $url);

        $wpAdminBar->add_node([
            'parent' => 'builderius',
            'id' => 'builderius-applied-template',
            'title' => '<span class="ab-item">' . sprintf(
                /* translators: %s: applied Builderius template title */
                esc_html__('Edit: %s', 'builderius'),
                esc_html($label)
            ) . '</span>',
            'href' => $url,
            'meta' => ['target' => '_blank'],
        ]);
    }
}
