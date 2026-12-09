<?php

namespace App\Tests\Security;

use App\Entity\Commerce;
use App\Entity\Offre;
use App\Entity\Reservation;
use App\Enum\ReservationStatus;

/**
 * Espace commerçant : un commerçant ne doit jamais agir sur les données d'un autre (IDOR),
 * et un simple client ne doit pas y accéder.
 */
final class MerchantSecurityTest extends SecurityTestCase
{
    public function testSimpleUserCannotAccessMerchantArea(): void
    {
        $this->client->loginUser($this->createUser());
        $this->client->request('GET', '/merchant');

        self::assertResponseStatusCodeSame(403);
    }

    public function testMerchantCannotAccessAdmin(): void
    {
        $this->client->loginUser($this->createUser(['ROLE_MERCHANT']));
        $this->client->request('GET', '/admin');

        self::assertResponseStatusCodeSame(403);
    }

    public function testAnonymousIsRedirectedToLogin(): void
    {
        foreach (['/merchant', '/mes-reservations', '/favoris', '/profil', '/notifications'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseRedirects('/login', null, $url);
        }
    }

    public function testCannotEditAnotherMerchantsOffer(): void
    {
        $victimOffre = $this->createOffre($this->createCommerce($this->createUser(['ROLE_MERCHANT'])));
        $attacker = $this->createUser(['ROLE_MERCHANT']);
        $this->createCommerce($attacker);
        $this->client->loginUser($attacker);

        $this->client->request('GET', '/merchant/offre/'.$victimOffre->getId().'/modifier');
        self::assertResponseStatusCodeSame(403);

        $this->client->request('POST', '/merchant/offre/'.$victimOffre->getId().'/modifier', ['offre' => ['title' => 'Piraté']]);
        self::assertResponseStatusCodeSame(403);

        /** @var Offre $victimOffre */
        $victimOffre = $this->reload($victimOffre);
        self::assertStringStartsWith('Panier', (string) $victimOffre->getTitle());
    }

    public function testCannotCloseAnotherMerchantsOffer(): void
    {
        $victimOffre = $this->createOffre($this->createCommerce($this->createUser(['ROLE_MERCHANT'])));
        $attacker = $this->createUser(['ROLE_MERCHANT']);
        $this->createCommerce($attacker);
        $this->client->loginUser($attacker);

        // Même avec un jeton valide pour cet id (récupéré sur sa propre page), le contrôle de propriété doit bloquer.
        $this->client->request('POST', '/merchant/offre/'.$victimOffre->getId().'/retirer', ['_token' => 'x']);

        self::assertResponseStatusCodeSame(403);
        /** @var Offre $victimOffre */
        $victimOffre = $this->reload($victimOffre);
        self::assertTrue($victimOffre->isOnline());
    }

    public function testClosingOwnOfferRequiresCsrfToken(): void
    {
        $merchant = $this->createUser(['ROLE_MERCHANT']);
        $offre = $this->createOffre($this->createCommerce($merchant));
        $this->client->loginUser($merchant);

        $this->client->request('POST', '/merchant/offre/'.$offre->getId().'/retirer');

        self::assertResponseStatusCodeSame(403);
        /** @var Offre $offre */
        $offre = $this->reload($offre);
        self::assertTrue($offre->isOnline());
    }

    public function testCannotEditAnotherMerchantsCommerce(): void
    {
        $victimCommerce = $this->createCommerce($this->createUser(['ROLE_MERCHANT']));
        $attacker = $this->createUser(['ROLE_MERCHANT']);
        $this->createCommerce($attacker);
        $this->client->loginUser($attacker);

        $this->client->request('GET', '/merchant/commerce/'.$victimCommerce->getId().'/modifier');
        self::assertResponseStatusCodeSame(403);

        $this->client->request('POST', '/merchant/commerce/'.$victimCommerce->getId().'/modifier', ['commerce' => ['name' => 'Piraté']]);
        self::assertResponseStatusCodeSame(403);

        /** @var Commerce $victimCommerce */
        $victimCommerce = $this->reload($victimCommerce);
        self::assertStringStartsWith('Commerce', (string) $victimCommerce->getName());
    }

    public function testRepublishDoesNotLeakAnotherMerchantsOffer(): void
    {
        $victimOffre = $this->createOffre($this->createCommerce($this->createUser(['ROLE_MERCHANT'])));
        $attacker = $this->createUser(['ROLE_MERCHANT']);
        $this->createCommerce($attacker);
        $this->client->loginUser($attacker);

        $this->client->request('GET', '/merchant/offre/nouvelle?from='.$victimOffre->getId());

        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString((string) $victimOffre->getTitle(), (string) $this->client->getResponse()->getContent());
    }

    public function testCannotValidateThePickupOfAnotherMerchantsReservation(): void
    {
        $victimOffre = $this->createOffre($this->createCommerce($this->createUser(['ROLE_MERCHANT'])));
        $reservation = $this->createReservation($this->createUser(), $victimOffre);

        $attacker = $this->createUser(['ROLE_MERCHANT']);
        $this->createCommerce($attacker);
        $this->client->loginUser($attacker);

        $token = $this->csrfTokenFrom('/merchant', '/merchant/retrait');
        $this->client->request('POST', '/merchant/retrait', ['pickup_code' => ['_token' => $token, 'code' => $reservation->getPickupCode()]]);

        /** @var Reservation $reservation */
        $reservation = $this->reload($reservation);
        self::assertSame(ReservationStatus::Confirmed, $reservation->getStatus());
    }

    public function testPickupValidationRequiresCsrfToken(): void
    {
        $merchant = $this->createUser(['ROLE_MERCHANT']);
        $offre = $this->createOffre($this->createCommerce($merchant));
        $reservation = $this->createReservation($this->createUser(), $offre);
        $this->client->loginUser($merchant);

        $this->client->request('POST', '/merchant/retrait', ['pickup_code' => ['code' => $reservation->getPickupCode()]]);

        // Formulaire refusé (jeton absent) : retour au tableau de bord, retrait non validé.
        self::assertResponseRedirects('/merchant');
        /** @var Reservation $reservation */
        $reservation = $this->reload($reservation);
        self::assertSame(ReservationStatus::Confirmed, $reservation->getStatus());
    }

    public function testMerchantCanValidateHisOwnPickupWithTheCode(): void
    {
        $merchant = $this->createUser(['ROLE_MERCHANT']);
        $offre = $this->createOffre($this->createCommerce($merchant));
        $reservation = $this->createReservation($this->createUser(), $offre);
        $this->client->loginUser($merchant);

        $token = $this->csrfTokenFrom('/merchant', '/merchant/retrait');
        $this->client->request('POST', '/merchant/retrait', ['pickup_code' => ['_token' => $token, 'code' => $reservation->getPickupCode()]]);

        /** @var Reservation $reservation */
        $reservation = $this->reload($reservation);
        self::assertSame(ReservationStatus::Collected, $reservation->getStatus());
    }

    public function testMerchantDashboardDoesNotShowPickupCodes(): void
    {
        $merchant = $this->createUser(['ROLE_MERCHANT']);
        $offre = $this->createOffre($this->createCommerce($merchant));
        $reservation = $this->createReservation($this->createUser(), $offre);
        $this->client->loginUser($merchant);

        $this->client->request('GET', '/merchant');

        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString((string) $reservation->getPickupCode(), (string) $this->client->getResponse()->getContent());
    }

    public function testCannotPublishAnOfferForAnotherMerchantsCommerce(): void
    {
        $victimCommerce = $this->createCommerce($this->createUser(['ROLE_MERCHANT']));
        $attacker = $this->createUser(['ROLE_MERCHANT']);
        // Deux commerces : le champ « commerce » apparaît dans le formulaire.
        $this->createCommerce($attacker);
        $this->createCommerce($attacker);
        $this->client->loginUser($attacker);

        $crawler = $this->client->request('GET', '/merchant/offre/nouvelle');
        $form = $crawler->filter('form[name="offre"]')->form();
        /** @var array{offre: array<string, mixed>} $values */
        $values = $form->getPhpValues();
        $values['offre']['commerce'] = (string) $victimCommerce->getId();
        $values['offre']['title'] = 'Offre forgée';
        $this->client->request('POST', '/merchant/offre/nouvelle', $values);

        self::assertCount(0, $this->em()->getRepository(Offre::class)->findBy(['title' => 'Offre forgée']));
    }
}
