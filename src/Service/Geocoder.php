<?php

namespace App\Service;

use App\Doctrine\Point;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class Geocoder
{
    public function __construct(private HttpClientInterface $httpClient) {}

    public function geocode(?string $address): ?Point
    {
        if (!$address) {
            return null;
        }

        try {
            $data = $this->httpClient->request('GET', 'https://data.geopf.fr/geocodage/search', [
                'query' => ['q' => $address, 'limit' => 1],
                'timeout' => 5,
            ])->toArray();
        } catch (\Throwable) {
            return null; // API indisponible : le commerce est enregistré sans point
        }

        // Réponse d'un service externe : on vérifie sa forme avant de l'utiliser.
        $features = $data['features'] ?? null;
        $geometry = is_array($features) && is_array($features[0] ?? null) ? ($features[0]['geometry'] ?? null) : null;
        $coords = is_array($geometry) ? ($geometry['coordinates'] ?? null) : null;

        if (!is_array($coords) || !is_numeric($coords[0] ?? null) || !is_numeric($coords[1] ?? null)) {
            return null;
        }

        [$longitude, $latitude] = [(float) $coords[0], (float) $coords[1]];
        if (abs($latitude) > 90 || abs($longitude) > 180) {
            return null;
        }

        return new Point($longitude, $latitude);
    }
}