<?php

namespace App\Controller;

use App\Entity\User;
use App\Form\ProfileFormType;
use App\Repository\PreferenceRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
class ProfileController extends AbstractController
{
    #[Route('/profil', name: 'app_profile', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
        EntityManagerInterface $entityManager,
        UserPasswordHasherInterface $passwordHasher,
        PreferenceRepository $preferenceRepository,
    ): Response {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        // Le mot de passe actuel est exigé par ProfileFormType (contrainte UserPassword).
        $form = $this->createForm(ProfileFormType::class, $user);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            if ($form->isValid()) {
                $plainPassword = $form->get('plainPassword')->getData();
                if (\is_string($plainPassword) && $plainPassword !== '') {
                    $user->setPassword($passwordHasher->hashPassword($user, $plainPassword));
                }
                $entityManager->flush();
                $this->addFlash('success', 'Vos informations ont bien été mises à jour.');

                return $this->redirectToRoute('app_profile');
            }

            // Saisie refusée : le compte connecté reprend ses valeurs enregistrées,
            // le formulaire garde la saisie pour l'afficher avec ses erreurs.
            $entityManager->refresh($user);
        }

        return $this->render('profile/index.html.twig', [
            'user' => $user,
            'form' => $form,
            'preferences' => $preferenceRepository->findBy([], ['name' => 'ASC']),
        ]);
    }

    #[Route('/profil/preferences', name: 'app_profile_preferences', methods: ['POST'])]
    public function preferences(Request $request, PreferenceRepository $preferenceRepository, EntityManagerInterface $entityManager): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        if (!$this->isCsrfTokenValid('preferences', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Le formulaire a expiré. Veuillez recommencer.');
        }

        $selectedIds = array_map(static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0, $request->request->all('preferences'));

        foreach ($preferenceRepository->findAll() as $preference) {
            in_array($preference->getId(), $selectedIds, true)
                ? $user->addPreference($preference)
                : $user->removePreference($preference);
        }

        $entityManager->flush();
        $this->addFlash('success', 'Vos préférences ont été enregistrées. Les offres compatibles sont mises en avant sur l’accueil.');

        return $this->redirectToRoute('app_profile');
    }
}
