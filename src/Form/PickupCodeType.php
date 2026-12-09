<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Code de retrait saisi par le commerçant (« a1 b2c3 » devient « A1B2C3 »).
 *
 * @extends AbstractType<array{code: string}>
 */
class PickupCodeType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('code', TextType::class, [
            'label' => 'Code de retrait',
            'attr' => [
                'class' => 'code-input',
                'inputmode' => 'text',
                'autocomplete' => 'off',
                'autocapitalize' => 'characters',
                'maxlength' => 12,
                'placeholder' => 'A1B2C3',
            ],
            'constraints' => [
                new Assert\NotBlank(message: 'Saisissez le code présenté par le client.'),
                new Assert\Length(max: 12),
            ],
        ]);

        $builder->get('code')->addModelTransformer(new CallbackTransformer(
            static fn (mixed $code): mixed => $code,
            static fn (mixed $code): string => strtoupper((string) preg_replace('/\s+/', '', \is_string($code) ? $code : '')),
        ));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['csrf_token_id' => 'pickup_validate']);
    }
}
