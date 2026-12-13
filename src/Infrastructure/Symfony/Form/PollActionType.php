<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Symfony\Form;

use Nowo\FormKitBundle\Attribute\FormKitConfig;
use Nowo\FormKitBundle\Form\FormOptionsTrait;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * A POST action (withdraw, open, close, reopen, reset, delete), built nameless: the CSRF token and the poll `version`
 * the page showed (a hidden field, so Symfony sees the form as submitted, and a stale page answers POLL_004).
 * CSRF `nowo_poll_kit`.
 *
 * @extends AbstractType<mixed>
 */
#[FormKitConfig(FormProfile::NAME)]
final class PollActionType extends AbstractType
{
    use FormOptionsTrait;

    /**
     * The hidden `version` field (the poll version the page showed).
     *
     * @param array<string, mixed> $options
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $this->withBuilder($builder, function (): void {
            $this->addTypedField('version', HiddenType::class, ['label' => false, 'help' => false, 'placeholder' => false]);
        });
    }

    /**
     * Array data, CSRF `nowo_poll_kit`.
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class'         => null,
            'csrf_protection'    => true,
            'csrf_token_id'      => FormProfile::CSRF,
            'allow_extra_fields' => true,
            'translation_domain' => FormProfile::DOMAIN,
        ]);
    }

    /**
     * Block prefix of the action form.
     */
    public function getBlockPrefix(): string
    {
        return 'poll_kit_action';
    }
}
