<?php

namespace Base\Company\Form;

use Base\Company\Siren;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * A SIREN typed as people write it: shown in groups of three
 * ("552 032 534"), stored as its nine digits, refused unless its Luhn key
 * holds. Empty is null - the field is optional unless the form says
 * otherwise.
 */
final class SirenType extends AbstractType
{
    public function getParent(): string
    {
        return TextType::class;
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addModelTransformer(new CallbackTransformer(
            static fn (mixed $siren): string => null === $siren || '' === $siren ? '' : (Siren::format((string) $siren) ?? (string) $siren),
            // What does not read as nine digits is kept as it was typed, for the constraint to refuse it.
            static fn (mixed $typed): ?string => null === $typed || '' === trim((string) $typed) ? null : (Siren::normalize((string) $typed) ?? trim((string) $typed)),
        ));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'required' => false,
            'attr' => ['inputmode' => 'numeric', 'autocomplete' => 'off', 'placeholder' => '552 032 534'],
            'constraints' => [new Callback(static function (mixed $siren, ExecutionContextInterface $context): void {
                if (null !== $siren && '' !== $siren && !Siren::isValid((string) $siren)) {
                    $context->buildViolation('company.siren.invalid')->setTranslationDomain('validators')->addViolation();
                }
            })],
        ]);
    }

    public function getBlockPrefix(): string
    {
        return 'company_siren';
    }
}
