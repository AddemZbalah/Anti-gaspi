<?php

namespace App\Controller;

use Symfony\Component\Form\FormError;
use App\Entity\AbstractImage;
use App\Entity\Commerce;
use App\Entity\Offre;
use App\Entity\Reservation;
use App\Entity\User;
use App\Enum\OffreStatus;
use App\Enum\ReservationStatus;
use App\Form\CommerceType;
use App\Service\Geocoder;
use App\Form\OffreType;
use App\Form\PickupCodeType;
use App\Repository\ReservationRepository;
use App\Service\ImageUploader;
use App\Service\Notifier;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/merchant', name: 'app_merchant_')]
#[IsGranted('ROLE_MERCHANT')]
class MerchantDashboardController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    #[Route('', name: 'dashboard', methods: ['GET'])]
    public function index(ReservationRepository $reservationRepository): Response
    {
        $user = $this->currentUser();
        $commerces = $user->getCommerces()->toArray();

        $online = [];
        $past = [];
        foreach ($commerces as $commerce) {
            foreach ($commerce->getOffres() as $offre) {
                $offre->isOnline() ? $online[] = $offre : $past[] = $offre;
            }
        }
        $reviews = [];
        foreach ($commerces as $commerce) {
            array_push($reviews, ...$commerce->getReviews()->toArray());
        }
        usort($reviews, static fn ($a, $b): int => $b->getCreatedAt() <=> $a->getCreatedAt());
        $averageRating = $reviews === [] ? null
            : round(array_sum(array_map(static fn ($r) => $r->getRating(), $reviews)) / count($reviews), 1);

        usort($online, static fn (Offre $a, Offre $b): int => $a->getPickupStart() <=> $b->getPickupStart());
        usort($past, static fn (Offre $a, Offre $b): int => $b->getPickupStart() <=> $a->getPickupStart());

        return $this->render('merchant/dashboard.html.twig', [
            'commerces' => $commerces,
            'pickupForm' => $this->createPickupForm(),
            'onlineOffres' => $online,
            'pastOffres' => array_slice($past, 0, 10),
            'upcoming' => $reservationRepository->findUpcomingForOwner($user),
            'stats' => $reservationRepository->getCollectedStatsForOwner($user),
            'reviews' => array_slice($reviews, 0, 12),
            'reviewCount' => count($reviews),
            'averageRating' => $averageRating,
        ]);
    }

    #[Route('/retrait', name: 'pickup_validate', methods: ['POST'])]
    public function validatePickup(Request $request, ReservationRepository $reservationRepository): Response
    {
        $form = $this->createPickupForm();
        $form->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            $this->addFlash('error', 'Code de retrait invalide ou formulaire expiré.');

            return $this->redirectToRoute('app_merchant_dashboard');
        }

        $code = $form->get('code')->getData();
        $code = \is_string($code) ? $code : '';
        $reservation = $reservationRepository->findOpenByCodeForOwner($this->currentUser(), $code);

        if (!$reservation instanceof Reservation) {
            $this->addFlash('error', sprintf('Aucune réservation en cours avec le code « %s ».', $code));

            return $this->redirectToRoute('app_merchant_dashboard');
        }

        return $this->markCollected($reservation);
    }

    #[Route('/offre/nouvelle', name: 'offre_new', methods: ['GET', 'POST'])]
    public function newOffre(Request $request, Notifier $notifier, ImageUploader $imageUploader, #[MapQueryParameter] ?int $from = null): Response
    {
        $commerces = $this->currentUser()->getCommerces()->toArray();
        if ($commerces === []) {
            $this->addFlash('error', 'Inscrivez d’abord votre commerce pour publier une offre.');

            return $this->redirectToRoute('app_commerce_register');
        }

        $start = new \DateTimeImmutable('today 18:00');
        if ($start < new \DateTimeImmutable()) {
            $start = $start->modify('+1 day');
        }

        $offre = new Offre()
            ->setCommerce($commerces[0])
            ->setPickupStart($start)
            ->setPickupEnd($start->modify('+1 hour'));

        // « Republier » : pré-remplit avec une ancienne offre du commerçant, sur le même horaire au prochain jour possible.
        // Seulement si l'offre source appartient bien au commerçant connecté (le paramètre « from » vient de l'URL).
        $source = $from !== null ? $this->em->find(Offre::class, $from) : null;
        if (!$source instanceof Offre || $source->getCommerce()?->getOwner() !== $this->currentUser()) {
            $source = null;
        }

        $sourceStart = $source?->getPickupStart();
        $sourceEnd = $source?->getPickupEnd();
        if ($source instanceof Offre && $sourceStart instanceof \DateTimeImmutable && $sourceEnd instanceof \DateTimeImmutable) {
            $start = new \DateTimeImmutable('today '.$sourceStart->format('H:i'));
            if ($start < new \DateTimeImmutable()) {
                $start = $start->modify('+1 day');
            }
            $duration = $sourceEnd->getTimestamp() - $sourceStart->getTimestamp();

            $offre
                ->setCommerce($source->getCommerce())
                ->setTitle((string) $source->getTitle())
                ->setDescription($source->getDescription())
                ->setOriginalPrice((string) $source->getOriginalPrice())
                ->setDiscountedPrice((string) $source->getDiscountedPrice())
                ->setQuantityTotal((int) $source->getQuantityTotal())
                ->setPickupStart($start)
                ->setPickupEnd($start->modify(sprintf('+%d seconds', max(900, $duration))));

            foreach ($source->getPreferences() as $preference) {
                $offre->addPreference($preference);
            }
        }

        $sourceImageCount = $source?->getImages()->count() ?? 0;
        $form = $this->createForm(OffreType::class, $offre, ['commerces' => $commerces, 'existing_images' => $sourceImageCount]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->assertOwnsCommerce($offre->getCommerce());
            $offre
                ->setQuantityAvailable((int) $offre->getQuantityTotal())
                ->setCreatedAt(new \DateTimeImmutable())
                ->setStatus(OffreStatus::ACTIVE);

            if ($source instanceof Offre && $sourceImageCount > 0) {
                $imageUploader->copyOffreImages($source, $offre);
            }
            $imageUploader->addToOffre($offre, ImageUploader::uploadedFiles($form->get('photos')->getData()));

            $this->em->persist($offre);
            $notified = $notifier->newOffer($offre);
            $this->em->flush();
            $this->addFlash('success', sprintf('« %s » est en ligne !', $offre->getTitle())
                .($notified > 0 ? sprintf(' %d client(s) qui suivent votre commerce ont été prévenus.', $notified) : ''));

            return $this->redirectToRoute('app_merchant_dashboard');
        }

        return $this->render('merchant/offre_form.html.twig', [
            'form' => $form,
            'offre' => $offre,
            'isNew' => true,
            'sourceImages' => $source?->getImages() ?? [],
        ]);
    }

    #[Route('/offre/{id:offre}/modifier', name: 'offre_edit', methods: ['GET', 'POST'])]
    public function editOffre(Offre $offre, Request $request, ImageUploader $imageUploader): Response
    {
        $this->assertOwnsCommerce($offre->getCommerce());

        $reserved = $offre->getReservedCount();
        $form = $this->createForm(OffreType::class, $offre, [
            'commerces' => $this->currentUser()->getCommerces()->toArray(),
            'images' => array_values($offre->getImages()->toArray()),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ($offre->getQuantityTotal() < $reserved) {
                $form->get('quantityTotal')->addError(new FormError(
                    sprintf('%d panier(s) déjà réservé(s) : la quantité ne peut pas être inférieure.', $reserved)
                ));
            } else {
                $offre->setQuantityAvailable($offre->getQuantityTotal() - $reserved);
                $this->applyImageChanges($form, array_values($offre->getImages()->toArray()), $imageUploader, $offre->removeImage(...));
                $imageUploader->addToOffre($offre, ImageUploader::uploadedFiles($form->get('photos')->getData()));
                $this->em->flush();
                $this->addFlash('success', 'Offre mise à jour.');

                return $this->redirectToRoute('app_merchant_dashboard');
            }
        }

        return $this->render('merchant/offre_form.html.twig', [
            'form' => $form,
            'offre' => $offre,
            'isNew' => false,
        ]);
    }

    #[Route('/offre/{id:offre}/retirer', name: 'offre_close', methods: ['POST'])]
    public function closeOffre(Offre $offre, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('close'.$offre->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Formulaire invalide, veuillez réessayer.');
        }
        $this->assertOwnsCommerce($offre->getCommerce());

        $offre->setStatus(OffreStatus::CANCELLED);
        $this->em->flush();
        $this->addFlash('success', sprintf('« %s » n’est plus visible par les clients. Les réservations existantes restent valables.', $offre->getTitle()));

        return $this->redirectToRoute('app_merchant_dashboard');
    }

    #[Route('/commerce/{id:commerce}/modifier', name: 'commerce_edit', methods: ['GET', 'POST'])]
    public function editCommerce(Commerce $commerce, Request $request, ImageUploader $imageUploader, Geocoder $geocoder): Response
    {
        $this->assertOwnsCommerce($commerce);

        $form = $this->createForm(CommerceType::class, $commerce, [
            'images' => array_values($commerce->getImages()->toArray()),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->applyImageChanges($form, array_values($commerce->getImages()->toArray()), $imageUploader, $commerce->removeImage(...));
            $imageUploader->addToCommerce($commerce, ImageUploader::uploadedFiles($form->get('photos')->getData()));
            $commerce->setLocation($geocoder->geocode($commerce->getAddress()));
            $this->em->flush();
            $this->addFlash('success', 'Informations du commerce mises à jour.');

            return $this->redirectToRoute('app_merchant_dashboard');
        }

        return $this->render('merchant/commerce_form.html.twig', [
            'form' => $form,
            'commerce' => $commerce,
        ]);
    }

    private function markCollected(Reservation $reservation): Response
    {
        if (!in_array($reservation->getStatus(), [ReservationStatus::Pending, ReservationStatus::Confirmed], true)) {
            $this->addFlash('error', 'Cette réservation n’est plus en cours.');
        } else {
            $reservation->setStatus(ReservationStatus::Collected);
            $this->em->flush();
            $this->addFlash('success', sprintf(
                'Retrait validé : %d × « %s » pour %s.',
                $reservation->getQuantity(),
                $reservation->getOffre()->getTitle(),
                $reservation->getUser()->getUserIdentifier(),
            ));
        }

        return $this->redirectToRoute('app_merchant_dashboard');
    }

    /**
     * Applique les choix du formulaire photos (PhotoFields) : suppressions cochées (fichier + ligne)
     * et photo de couverture choisie, qui passe en première position.
     *
     * @template TImage of AbstractImage
     * @template TData
     *
     * @param FormInterface<TData>     $form
     * @param list<TImage>             $images
     * @param callable(TImage): mixed  $detach retire l'image de son parent (orphanRemoval supprime la ligne)
     */
    private function applyImageChanges(FormInterface $form, array $images, ImageUploader $uploader, callable $detach): void
    {
        if (!$form->has('deleteImages')) {
            return;
        }

        $deleted = $form->get('deleteImages')->getData();
        $deleted = \is_array($deleted) ? $deleted : [];
        $cover = $form->get('coverImage')->getData();

        $kept = [];
        foreach ($images as $image) {
            if (\in_array($image, $deleted, true)) {
                $uploader->remove($image);
                $detach($image);
            } else {
                $kept[] = $image;
            }
        }

        usort($kept, static fn (AbstractImage $a, AbstractImage $b): int => [$a !== $cover, $a->getPosition()] <=> [$b !== $cover, $b->getPosition()]);
        foreach ($kept as $i => $image) {
            $image->setPosition($i);
        }
    }

    /**
     * @return FormInterface<array{code: string}|null>
     */
    private function createPickupForm(): FormInterface
    {
        return $this->createForm(PickupCodeType::class, null, [
            'action' => $this->generateUrl('app_merchant_pickup_validate'),
        ]);
    }

    private function currentUser(): User
    {
        /** @var User $user */
        $user = $this->getUser();

        return $user;
    }

    private function assertOwnsCommerce(?Commerce $commerce): void
    {
        if (!$commerce instanceof Commerce || $commerce->getOwner() !== $this->currentUser()) {
            throw $this->createAccessDeniedException();
        }
    }
}
