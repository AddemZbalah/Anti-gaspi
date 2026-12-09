<?php

namespace App\Form;

use App\Entity\User;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\IsTrue;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Création de compte, partagée par l'inscription client et l'inscription commerçant.
 * L'e-mail est validé par les contraintes de User (format, unicité) ; le mot de passe
 * en clair n'est pas mappé : le contrôleur le hache via plainPassword.
 *
 * @extends AbstractType<User>
 */
class RegistrationFormType extends AbstractType
{
    public const MIN_PASSWORD_LENGTH = 8;

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('mail', EmailType::class, [
                'label' => 'Adresse e-mail',
                'attr' => ['autocomplete' => 'email', 'autofocus' => true],
            ])
            ->add('plainPassword', RepeatedType::class, [
                'type' => PasswordType::class,
                'mapped' => false,
                'invalid_message' => 'Les mots de passe ne correspondent pas.',
                'first_options' => [
                    'label' => 'Mot de passe',
                    'help' => self::MIN_PASSWORD_LENGTH.' caractères minimum.',
                    'attr' => ['autocomplete' => 'new-password', 'minlength' => self::MIN_PASSWORD_LENGTH],
                ],
                'second_options' => [
                    'label' => 'Confirmer le mot de passe',
                    'attr' => ['autocomplete' => 'new-password', 'minlength' => self::MIN_PASSWORD_LENGTH],
                ],
                'constraints' => [
                    new NotBlank(message: 'Veuillez saisir un mot de passe.'),
                    new Length(min: self::MIN_PASSWORD_LENGTH, max: 4096, minMessage: 'Le mot de passe doit contenir au moins {{ limit }} caractères.'),
                ],
            ])
            ->add('cgu', CheckboxType::class, [
                'mapped' => false,
                'constraints' => [new IsTrue(message: 'Vous devez accepter les conditions générales d’utilisation.')],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
            'csrf_token_id' => 'register',
        ]);
    }
}
