<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Symfony\Form;

use Nowo\FormKitBundle\Attribute\FormKitConfig;
use Nowo\FormKitBundle\Form\FormOptionsTrait;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\TimezoneType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The create / edit form of a poll (contract section 12.2). Options are one per line (text, `2026-12-24`, or
 * `2026-12-24 18:00` with an optional `- 20:00` end), so the page works without JavaScript; the domain validates
 * everything again and its field errors are mapped back. On edit (`edit: true`) the kind and zone are fixed, the
 * options and the choice rule are only offered while the poll has no ballot (Q-PK-5) and new options can be added.
 * CSRF `nowo_poll_kit`.
 *
 * @extends AbstractType<mixed>
 */
#[FormKitConfig(FormProfile::NAME)]
final class PollType extends AbstractType
{
    use FormOptionsTrait;

    /**
     * Adds the fields.
     *
     * @param array<string, mixed> $options
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $edit     = $options['edit'] === true;
        $locked   = $options['locked'] === true;
        $timezone = $options['timezone'];
        $this->withBuilder($builder, function () use ($edit, $locked, $timezone): void {
            $this->addTypedField('question', TextType::class, ['label' => 'poll_kit.form.question', 'help' => false, 'placeholder' => false, 'required' => true, 'attr' => ['maxlength' => 300, 'autocomplete' => 'off']]);
            $this->addTypedField('description', TextareaType::class, ['label' => 'poll_kit.form.description', 'help' => false, 'placeholder' => false, 'required' => false, 'empty_data' => '', 'attr' => ['rows' => 3]]);
            if (!$edit) {
                $this->addTypedField('option_kind', ChoiceType::class, ['label' => 'poll_kit.form.option_kind', 'help' => false, 'placeholder' => false, 'expanded' => true, 'attr' => ['class' => 'nowo-ui-choice-group'], 'choices' => [
                    'poll_kit.kind.text'     => 'text',
                    'poll_kit.kind.date'     => 'date',
                    'poll_kit.kind.datetime' => 'datetime',
                ]]);
                $this->addTypedField('timezone', TimezoneType::class, ['label' => 'poll_kit.form.timezone', 'help' => 'poll_kit.form.timezone_help', 'placeholder' => false, 'required' => true]);
            }
            if (!$locked) {
                $this->addTypedField('options', TextareaType::class, ['label' => 'poll_kit.form.options', 'help' => 'poll_kit.form.options_help', 'placeholder' => false, 'required' => !$edit, 'empty_data' => '', 'attr' => ['rows' => 6]]);
                $this->addTypedField('mode', ChoiceType::class, ['label' => 'poll_kit.form.mode', 'help' => false, 'placeholder' => false, 'expanded' => true, 'attr' => ['class' => 'nowo-ui-choice-group'], 'choices' => [
                    'poll_kit.mode.single'   => 'single',
                    'poll_kit.mode.multiple' => 'multiple',
                ]]);
                $this->addTypedField('max_choices', IntegerType::class, ['label' => 'poll_kit.form.max_choices', 'help' => 'poll_kit.form.max_choices_help', 'placeholder' => false, 'required' => false, 'attr' => ['min' => 1, 'max' => 50]]);
            }
            if ($edit) {
                $this->addTypedField('add_options', TextareaType::class, ['label' => 'poll_kit.form.add_options', 'help' => 'poll_kit.form.options_help', 'placeholder' => false, 'required' => false, 'empty_data' => '', 'attr' => ['rows' => 3]]);
            }
            $this->addTypedField('results_visibility', ChoiceType::class, ['label' => 'poll_kit.form.results_visibility', 'help' => false, 'placeholder' => false, 'choices' => [
                'poll_kit.results.always'        => 'always',
                'poll_kit.results.after_vote'    => 'after_vote',
                'poll_kit.results.after_close'   => 'after_close',
                'poll_kit.results.managers_only' => 'managers_only',
            ]]);
            $this->addTypedField('voter_visibility', ChoiceType::class, ['label' => 'poll_kit.form.voter_visibility', 'help' => 'poll_kit.form.voter_visibility_help', 'placeholder' => false, 'choices' => [
                'poll_kit.voters.public' => 'public',
                'poll_kit.voters.hidden' => 'hidden',
            ]]);
            $this->addTypedField('closes_at', DateTimeType::class, ['label' => 'poll_kit.form.closes_at', 'help' => 'poll_kit.form.closes_at_help', 'placeholder' => false, 'required' => false, 'widget' => 'single_text', 'input' => 'datetime_immutable', 'model_timezone' => 'UTC', 'view_timezone' => $timezone]);
            if (!$edit) {
                $this->addTypedField('draft', CheckboxType::class, ['label' => 'poll_kit.form.draft', 'help' => false, 'placeholder' => false, 'required' => false, 'attr' => ['class' => '']]);
            } else {
                $this->addTypedField('version', HiddenType::class, ['label' => false, 'help' => false, 'placeholder' => false]);
            }
        });
    }

    /**
     * Options: `edit`, `locked` (the poll has ballots), `timezone` (view zone of the close date).
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class'         => null,
            'csrf_protection'    => true,
            'csrf_token_id'      => FormProfile::CSRF,
            'allow_extra_fields' => false,
            'translation_domain' => FormProfile::DOMAIN,
            'edit'               => false,
            'locked'             => false,
            'timezone'           => 'UTC',
        ]);
        $resolver->setAllowedTypes('edit', 'bool');
        $resolver->setAllowedTypes('locked', 'bool');
        $resolver->setAllowedTypes('timezone', 'string');
    }

    /**
     * Field names `poll_kit_poll[...]`.
     */
    public function getBlockPrefix(): string
    {
        return 'poll_kit_poll';
    }
}
