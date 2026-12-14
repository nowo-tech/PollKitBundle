<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Symfony\Form;

use Nowo\FormKitBundle\Attribute\FormKitConfig;
use Nowo\FormKitBundle\Form\FormOptionsTrait;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The ballot of a poll (contract section 12.1): the options as radios (single choice) or checkboxes (multiple),
 * labels already formatted for the viewer (text, or the date in the poll's zone). The choices themselves are checked
 * again by the domain (`InvalidChoiceException`). CSRF `nowo_poll_kit`.
 *
 * @extends AbstractType<mixed>
 */
#[FormKitConfig(FormProfile::NAME)]
final class BallotType extends AbstractType
{
    use FormOptionsTrait;

    /**
     * Adds the choice field.
     *
     * @param array<string, mixed> $options
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $multiple = $options['multiple'] === true;
        $choices  = $options['options'];
        $legend   = $options['legend'];
        $this->withBuilder($builder, function () use ($multiple, $choices, $legend): void {
            $this->addTypedField('choices', ChoiceType::class, [
                'label'                     => $legend,
                'translation_domain'        => false,
                'choice_translation_domain' => false,
                'help'                      => false,
                'placeholder'               => false,
                'choices'                   => $choices,
                'expanded'                  => true,
                'attr'                      => ['class' => 'nowo-ui-choice-group'],
                'multiple'                  => $multiple,
                'required'                  => !$multiple,
            ]);
        });
    }

    /**
     * Options: `options` (label => option id), `multiple`, `legend` (the question).
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class'         => null,
            'csrf_protection'    => true,
            'csrf_token_id'      => FormProfile::CSRF,
            'allow_extra_fields' => false,
            'translation_domain' => FormProfile::DOMAIN,
            'options'            => [],
            'multiple'           => false,
            'legend'             => false,
        ]);
        $resolver->setAllowedTypes('options', 'array');
        $resolver->setAllowedTypes('multiple', 'bool');
        $resolver->setAllowedTypes('legend', ['bool', 'string']);
    }

    /**
     * Field names `poll_kit_ballot[...]`.
     */
    public function getBlockPrefix(): string
    {
        return 'poll_kit_ballot';
    }
}
