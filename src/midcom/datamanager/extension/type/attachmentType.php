<?php
/**
 * @copyright CONTENT CONTROL GmbH, http://www.contentcontrol-berlin.de
 */

namespace midcom\datamanager\extension\type;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use midcom\datamanager\extension\transformer\attachmentTransformer;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Form\Extension\Core\Type\TextType;

/**
 * Attachment type.
 *
 * Contrary to what the name suggests, this handles one single attachment
 */
class attachmentType extends AbstractType
{
    /**
     * {@inheritdoc}
     */
    public function configureOptions(OptionsResolver $resolver) : void
    {
        $resolver->setOptions('widget_config', function (OptionsResolver $resolver) {
            $resolver->setIgnoreUndefined()->setDefaults([
                'map_action_elements' => false,
                'show_title' => true,
                'title_required' => true,
                'show_description' => false,
                'sortable' => false
            ]);
        });
        $resolver->setDefault('error_bubbling', false);
    }

    /**
     * {@inheritdoc}
     */
    public function buildForm(FormBuilderInterface $builder, array $options) : void
    {
        $builder->add('file', FileType::class, ['constraints' => [new File()], 'required' => false]);
        if ($options['widget_config']['show_title']) {
            $builder->add('title', TextType::class, ['required' => $options['widget_config']['title_required']]);
        }
        if ($options['widget_config']['show_description']) {
            $builder->add('description', TextType::class);
        }
        $builder->add('identifier', HiddenType::class);
        if ($options['widget_config']['sortable']) {
            $builder->add('score', HiddenType::class);
        }
        $builder->addViewTransformer(new attachmentTransformer($options['widget_config']));
    }

    /**
     * {@inheritdoc}
     */
    public function getBlockPrefix() : string
    {
        return 'attachment';
    }
}
