<?php

namespace App\Service;

use App\Entity\User;
use App\Form\RegistrationFormType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Finalise un compte issu d'un RegistrationFormType valide (inscription client ou commerçant) :
 * mot de passe haché, rôles, dates d'inscription et d'acceptation des CGU.
 */
final readonly class UserRegistrar
{
    public function __construct(private UserPasswordHasherInterface $passwordHasher)
    {
    }

    /**
     * @template T
     *
     * @param FormInterface<T> $form formulaire RegistrationFormType soumis et valide
     * @param list<string>         $roles
     */
    public function register(FormInterface $form, array $roles = []): User
    {
        $user = $form->getData();
        $plainPassword = $form->get('plainPassword')->getData();
        if (!$user instanceof User || !\is_string($plainPassword)) {
            throw new \LogicException(sprintf('Formulaire %s attendu, soumis et valide.', RegistrationFormType::class));
        }

        $now = new \DateTimeImmutable();
        $user->setPassword($this->passwordHasher->hashPassword($user, $plainPassword));
        $user->setRoles($roles);
        $user->setCreatedAt($now);
        $user->setCguValidated($now);

        return $user;
    }
}
