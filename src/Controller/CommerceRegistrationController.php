<?php

namespace App\Controller;

use App\Entity\Commerce;
use App\Entity\User;
use App\Form\CommerceType;
use App\Form\RegistrationFormType;
use App\Service\Geocoder;
use App\Service\ImageUploader;
use App\Service\UserRegistrar;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints\Valid;

class CommerceRegistrationController extends AbstractController
{
    #[Route('/commerce/register', name: 'app_commerce_register', methods: ['GET', 'POST'])]
    public function register(
        Request $request,
        EntityManagerInterface $entityManager,
        UserRegistrar $registrar,
        ImageUploader $imageUploader,
        Geocoder $geocoder,
    ): Response {
        $user = $this->getUser();
        $isAuthenticatedUser = $user instanceof User;

        $commerce = new Commerce();
        $form = $this->createForm(CommerceType::class, $commerce);

        // Visiteur : le compte commerçant est créé avec le commerce, via le même formulaire
        // que l'inscription client (contraintes de User comprises, grâce à Valid).
        if (!$isAuthenticatedUser) {
            $form->add('account', RegistrationFormType::class, [
                'data' => new User(),
                'mapped' => false,
                'label' => false,
                'constraints' => [new Valid()],
            ]);
        }

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $user = $user instanceof User ? $user : $registrar->register($form->get('account'), ['ROLE_MERCHANT']);

            if (!in_array('ROLE_MERCHANT', $user->getRoles(), true)) {
                $user->setRoles(array_values([...$user->getRoles(), 'ROLE_MERCHANT']));
            }

            $commerce->setOwner($user);
            $commerce->setCreatedAt(new \DateTimeImmutable());
            $imageUploader->addToCommerce($commerce, ImageUploader::uploadedFiles($form->get('photos')->getData()));
            $commerce->setLocation($geocoder->geocode($commerce->getAddress()));

            $entityManager->persist($user);
            $entityManager->persist($commerce);
            $entityManager->flush();

            if (!$isAuthenticatedUser) {
                $this->addFlash('success', 'Votre compte commerçant est créé, vous pouvez vous connecter.');
            }

            return $this->redirectToRoute($isAuthenticatedUser ? 'app_merchant_dashboard' : 'app_login');
        }

        return $this->render('commerce/registration.html.twig', [
            'form' => $form,
            'isAuthenticatedUser' => $isAuthenticatedUser,
        ]);
    }
}
