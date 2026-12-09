<?php

namespace App\Tests\Security;

use PHPUnit\Framework\Attributes\DataProvider;
use App\Entity\Offre;
use App\Entity\Reservation;
use App\Enum\OffreStatus;
use App\Enum\ReservationStatus;

/**
 * /offre/{id}/reserver et /reservation/{id}/annuler : IDOR (changer l'id) et CSRF.
 */
final class ReservationSecurityTest extends SecurityTestCase
{
    public function testUserCanReserveAnOnlineOffer(): void
    {
        $offre = $this->createOffre($this->createCommerce($this->createUser(['ROLE_MERCHANT'])));
        $this->client->loginUser($this->createUser());

        $url = '/offre/'.$offre->getId().'/reserver';
        $token = $this->csrfTokenFrom('/offre/'.$offre->getId(), $url);
        $this->client->request('POST', $url, ['_token' => $token]);

        self::assertResponseRedirects('/mes-reservations');
        /** @var Offre $offre */
        $offre = $this->reload($offre);
        self::assertSame(4, $offre->getQuantityAvailable());
    }

    public function testReservingWithoutCsrfTokenIsRejected(): void
    {
        $offre = $this->createOffre($this->createCommerce($this->createUser(['ROLE_MERCHANT'])));
        $this->client->loginUser($this->createUser());

        $this->client->request('POST', '/offre/'.$offre->getId().'/reserver');

        self::assertResponseStatusCodeSame(403);
        /** @var Offre $offre */
        $offre = $this->reload($offre);
        self::assertSame(5, $offre->getQuantityAvailable());
    }

    /**
     * Faille : en changeant l'id dans l'URL, un client pouvait réserver une offre retirée par le commerçant
     * (ou déjà terminée) et modifier son stock.
     *
     * @return iterable<string, array{OffreStatus, string}>
     */
    public static function unavailableOffers(): iterable
    {
        yield 'offre retirée par le commerçant' => [OffreStatus::CANCELLED, '+1 hour'];
        yield 'créneau de retrait déjà terminé' => [OffreStatus::ACTIVE, '-3 hours'];
    }

    #[DataProvider('unavailableOffers')]
    public function testCannotReserveAnOfferThatIsNotOnline(OffreStatus $status, string $pickupStart): void
    {
        $merchant = $this->createUser(['ROLE_MERCHANT']);
        $offre = $this->createOffre($this->createCommerce($merchant));
        $customer = $this->createUser();
        $this->client->loginUser($customer);

        // L'attaquant récupère un jeton valide pendant que l'offre est en ligne…
        $url = '/offre/'.$offre->getId().'/reserver';
        $token = $this->csrfTokenFrom('/offre/'.$offre->getId(), $url);

        // … puis le commerçant la retire (ou le créneau passe).
        $start = new \DateTimeImmutable($pickupStart);
        $offre->setStatus($status)->setPickupStart($start)->setPickupEnd($start->modify('+1 hour'));
        $this->em()->flush();

        $this->client->request('POST', $url, ['_token' => $token]);

        /** @var Offre $offre */
        $offre = $this->reload($offre);
        self::assertSame(5, $offre->getQuantityAvailable(), 'Le stock d’une offre hors ligne ne doit pas bouger.');
        self::assertCount(0, $this->em()->getRepository(Reservation::class)->findBy(['offre' => $offre]));
    }

    public function testMerchantCannotReserveHisOwnOffer(): void
    {
        $merchant = $this->createUser(['ROLE_MERCHANT']);
        $commerce = $this->createCommerce($this->createUser(['ROLE_MERCHANT']));
        $offre = $this->createOffre($commerce);
        $this->client->loginUser($merchant);

        // Jeton récupéré tant que l'offre appartient à un autre commerce…
        $url = '/offre/'.$offre->getId().'/reserver';
        $token = $this->csrfTokenFrom('/offre/'.$offre->getId(), $url);

        // … puis le commerce devient le sien : il ne doit pas pouvoir réserver son propre panier.
        $commerce->setOwner($merchant);
        $this->em()->flush();

        $this->client->request('POST', $url, ['_token' => $token]);

        /** @var Offre $offre */
        $offre = $this->reload($offre);
        self::assertSame(5, $offre->getQuantityAvailable());
    }

    public function testCannotCancelSomeoneElsesReservation(): void
    {
        $offre = $this->createOffre($this->createCommerce($this->createUser(['ROLE_MERCHANT'])));
        $victim = $this->createUser();
        $reservation = $this->createReservation($victim, $offre);

        $this->client->loginUser($this->createUser());
        $this->client->request('POST', '/reservation/'.$reservation->getId().'/annuler', ['_token' => 'x']);

        self::assertResponseStatusCodeSame(403);
        /** @var Reservation $reservation */
        $reservation = $this->reload($reservation);
        self::assertSame(ReservationStatus::Confirmed, $reservation->getStatus());
    }

    public function testCancellingWithoutCsrfTokenIsRejected(): void
    {
        $offre = $this->createOffre($this->createCommerce($this->createUser(['ROLE_MERCHANT'])));
        $customer = $this->createUser();
        $reservation = $this->createReservation($customer, $offre);

        $this->client->loginUser($customer);
        $this->client->request('POST', '/reservation/'.$reservation->getId().'/annuler');

        self::assertResponseStatusCodeSame(403);
        /** @var Reservation $reservation */
        $reservation = $this->reload($reservation);
        self::assertSame(ReservationStatus::Confirmed, $reservation->getStatus());
    }

    public function testReservationsPageOnlyShowsOwnPickupCodes(): void
    {
        $offre = $this->createOffre($this->createCommerce($this->createUser(['ROLE_MERCHANT'])));
        $other = $this->createReservation($this->createUser(), $offre);

        $this->client->loginUser($this->createUser());
        $this->client->request('GET', '/mes-reservations');

        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString((string) $other->getPickupCode(), (string) $this->client->getResponse()->getContent());
    }
}
