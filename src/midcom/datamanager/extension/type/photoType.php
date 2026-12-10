<?php
/**
 * @copyright CONTENT CONTROL GmbH, http://www.contentcontrol-berlin.de
 */

namespace midcom\datamanager\extension\type;

use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\AbstractType;

/**
 * Experimental photo type
 */
class photoType extends AbstractType
{
    /**
     * {@inheritdoc}
     */
    public function configureOptions(OptionsResolver $resolver) : void
    {
        // Only the defaults that differ from imageType
        $resolver->setOptions('widget_config', function (OptionsResolver $resolver) {
            $resolver->setDefault('show_title', false);
        });
        $resolver->setOptions('type_config', function (OptionsResolver $resolver) {
            $resolver->setDefault('do_not_save_archival', false);
        });
    }

    public function getParent() : ?string
    {
        return imageType::class;
    }
}
