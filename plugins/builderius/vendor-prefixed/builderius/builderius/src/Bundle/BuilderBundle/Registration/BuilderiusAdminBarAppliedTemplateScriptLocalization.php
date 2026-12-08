<?php

namespace Builderius\Bundle\BuilderBundle\Registration;

use Builderius\Bundle\TemplateBundle\Provider\Template\BuilderiusTemplateProviderInterface;

/**
 * Exposes the id of the Builderius template applied to the current front-end
 * request (resolved by apply-rules through the editable-CPT provider) to the
 * admin-bar JS. The front end uses it to reload when the editor broadcasts a
 * save of that template over the `builderius.previewSync` BroadcastChannel.
 *
 * The resolved id is the editable-CPT post id, which equals the editor's
 * `entityMeta.id`, so the FE↔editor match works in both dev and live modes.
 */
class BuilderiusAdminBarAppliedTemplateScriptLocalization extends AbstractBuilderiusBuilderScriptLocalization
{
    const OBJECT_NAME = 'builderiusAdminBar';
    const PROPERTY_NAME = 'appliedTemplate';

    public function __construct(private BuilderiusTemplateProviderInterface $templateProvider)
    {
    }

    /**
     * @inheritDoc
     */
    public function getPropertyData()
    {
        $ids = [];
        $template = $this->templateProvider->getTemplate();
        if ($template) {
            $ids[] = $template->getId();
        }

        return [
            'channel' => 'builderius.previewSync',
            'ids' => $ids,
        ];
    }
}
