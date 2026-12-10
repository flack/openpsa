<?php
/**
 * @copyright CONTENT CONTROL GmbH, http://www.contentcontrol-berlin.de
 */

namespace midcom\datamanager\extension\type;

use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\OptionsResolver\Options;
use midcom\datamanager\extension\transformer\multipleTransformer;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\ChoiceList\Loader\CallbackChoiceLoader;
use Symfony\Component\Form\AbstractType;

/**
 * Select type
 */
class selectType extends AbstractType
{
    /**
     * {@inheritdoc}
     */
    public function configureOptions(OptionsResolver $resolver) : void
    {
        $choice_loader = function (Options $options) {
            if (!empty($options['choices'])) {
                return null;
            }
            $config = $options['type_config'];
            return new CallbackChoiceLoader(function () use ($config) {
                $list = $config['options'];
                if (empty($list) && isset($config['option_callback'])) {
                    $classname = $config['option_callback'];
                    $list = (new $classname($config['option_callback_arg']))->list_all();
                }

                $choices = [];
                foreach ($list as $key => $label) {
                    // symfony expects only strings
                    $choices[(string) $label] = (string) $key;
                }
                return $choices;
            });
        };

        $map_multiple = function (Options $options) {
            return !empty($options['type_config']['allow_multiple']);
        };

        $resolver->setDefaults([
            'choice_loader' => $choice_loader,
            'multiple' => $map_multiple,
            'placeholder' => false
        ]);

        $resolver->setOptions('type_config', function (OptionsResolver $resolver, Options $parent) {
            $resolver->setIgnoreUndefined()->setDefaults([
                'options' => [],
                'option_callback' => null,
                'option_callback_arg' => null,
                'allow_other' => false,
                'allow_multiple' => ($parent['dm2_type'] == 'mnrelation'),
                'require_corresponding_option' => true,
                'multiple_storagemode' => 'serialized',
                'multiple_separator' => '|'
            ]);
        });
        $resolver->setOptions('widget_config', function (OptionsResolver $resolver) {
            $resolver->setIgnoreUndefined()->setDefaults([
                'height' => 6,
                'jsevents' => []
            ]);
        });
    }

    /**
     * {@inheritdoc}
     */
    public function buildForm(FormBuilderInterface $builder, array $options) : void
    {
        if ($options['multiple'] && !empty($options['dm2_type']) && $options['dm2_type'] != 'mnrelation') {
            $builder->addModelTransformer(new multipleTransformer($options));
        }
    }

    /**
     * {@inheritdoc}
     */
    public function buildView(FormView $view, FormInterface $form, array $options) : void
    {
        if ($options['multiple']) {
            $view->vars['attr']['size'] = max(1, $options['widget_config']['height']);
        }
        $view->vars['attr'] = array_merge($view->vars['attr'], $options['widget_config']['jsevents']);
    }

    public function getParent() : ?string
    {
        return ChoiceType::class;
    }
}
