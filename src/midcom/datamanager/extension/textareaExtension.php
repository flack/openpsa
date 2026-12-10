<?php
/**
 * @copyright CONTENT CONTROL GmbH, http://www.contentcontrol-berlin.de
 */

namespace midcom\datamanager\extension;

use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\Form\FormView;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\AbstractTypeExtension;

/**
 * Textarea extension
 */
class textareaExtension extends AbstractTypeExtension
{
    /**
     * {@inheritdoc}
     */
    public function configureOptions(OptionsResolver $resolver) : void
    {
        $map_attr = function (Options $options, $value) {
            $value ??= [];
            $value['rows'] = $options['widget_config']['height'];
            $value['cols'] = $options['widget_config']['width'];

            return $value;
        };
        $resolver->setDefault('attr', $map_attr);

        $resolver->setOptions('widget_config', function (OptionsResolver $resolver) {
            $resolver->setIgnoreUndefined()->setDefaults([
                'height' => 6,
                'width' => 50
            ]);
        });
        // The remaining keys come from textExtension
        $resolver->setOptions('type_config', function (OptionsResolver $resolver) {
            $resolver->setIgnoreUndefined()->setDefaults([
                'output_mode' => 'html',
                'specialchars_quotes' => ENT_QUOTES,
                'specialchars_charset' => 'UTF-8'
            ]);
        });
    }

    public function finishView(FormView $view, FormInterface $form, array $options) : void
    {
        $view->vars['output_mode'] = $options['type_config']['output_mode'];
    }

    public static function getExtendedTypes() : iterable
    {
        return [TextareaType::class];
    }
}
