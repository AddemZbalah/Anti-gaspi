<?php

namespace App\Controller;

use App\Doctrine\Point;
use App\Entity\Offre;
use App\Repository\CommerceRepository;
use App\Service\Geocoder;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Asset\Packages;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;

/** Carte « Autour de moi » : commerces proches d'une position ou d'une adresse. */
class NearbyController extends AbstractController
{
    /** Rayons proposés à l'utilisateur, en kilomètres. */
    public const RADII_KM = [1, 2, 5, 10];
    private const int DEFAULT_RADIUS_KM = 2;

    #[Route('/autour-de-moi', name: 'app_nearby', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('nearby/index.html.twig', [
            'radii' => self::RADII_KM,
            'defaultRadius' => self::DEFAULT_RADIUS_KM,
        ]);
    }

    /**
     * Données JSON pour la carte.
     * Paramètres : soit `lat` + `lng` (géolocalisation du navigateur), soit `q` (adresse saisie), et `radius` en km.
     */
    #[Route('/autour-de-moi/commerces', name: 'app_nearby_data', methods: ['GET'])]
    public function data(
        CommerceRepository $commerceRepository,
        Geocoder $geocoder,
        Packages $assets,
        #[MapQueryParameter(validationFailedStatusCode: Response::HTTP_BAD_REQUEST)] int $radius = self::DEFAULT_RADIUS_KM,
        #[MapQueryParameter] string $q = '',
        #[MapQueryParameter(validationFailedStatusCode: Response::HTTP_BAD_REQUEST)] ?float $lat = null,
        #[MapQueryParameter(validationFailedStatusCode: Response::HTTP_BAD_REQUEST)] ?float $lng = null,
    ): JsonResponse {
        if (!in_array($radius, self::RADII_KM, true)) {
            $radius = self::DEFAULT_RADIUS_KM;
        }

        $query = trim($q);
        if ($query !== '') {
            $point = $geocoder->geocode($query);
            if (!$point instanceof Point) {
                return $this->json(['error' => 'Adresse introuvable. Essayez avec une ville ou un code postal.'], Response::HTTP_NOT_FOUND);
            }
            $lat = $point->latitude;
            $lng = $point->longitude;
        } else {
            if ($lat === null || $lng === null || abs($lat) > 90 || abs($lng) > 180) {
                return $this->json(['error' => 'Position invalide.'], Response::HTTP_BAD_REQUEST);
            }
        }

        $results = [];
        foreach ($commerceRepository->findNear($lat, $lng, $radius * 1000) as ['commerce' => $commerce, 'distance' => $distance]) {
            $offres = $commerce->getOffres()->filter(
                static fn (Offre $o): bool => $o->isOnline() && $o->getQuantityAvailable() > 0
            );
            $firstOffre = $offres->first() ?: null;
            $location = $commerce->getLocation();
            if ($location === null) {
                continue; // findNear() ne renvoie que des commerces géolocalisés
            }

            $results[] = [
                'id' => $commerce->getId(),
                'name' => $commerce->getName(),
                'category' => $commerce->getCategory() ?: 'Commerce',
                'address' => $commerce->getAddress(),
                'lat' => $location->latitude,
                'lng' => $location->longitude,
                'distance' => (int) round($distance),
                'rating' => $commerce->getAverageRating(),
                'image' => ($cover = $commerce->getCoverImage()) ? $assets->getUrl($cover->getPath()) : null,
                'offresCount' => $offres->count(),
                'offreUrl' => $firstOffre ? $this->generateUrl('app_offre_show', ['id' => $firstOffre->getId()]) : null,
            ];
        }

        return $this->json([
            'center' => ['lat' => $lat, 'lng' => $lng],
            'radius' => $radius,
            'commerces' => $results,
        ]);
    }
}
