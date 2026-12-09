<?php

namespace App\Tests\Security;

use App\Entity\Commerce;
use App\Entity\Offre;
use App\Entity\Reservation;
use App\Entity\User;
use App\Enum\OffreStatus;
use App\Enum\ReservationStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Base des tests de sécurité : chaque test crée ses propres données (e-mails uniques),
 * dans la base de test (`app_test`), jamais dans la base de développement.
 */
abstract class SecurityTestCase extends WebTestCase
{
    protected KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    protected function em(): EntityManagerInterface
    {
        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get('doctrine')->getManager();

        return $em;
    }

    /**
     * @param list<string> $roles
     */
    protected function createUser(array $roles = [], string $password = 'motdepasse123'): User
    {
        $user = new User();
        $user->setMail(sprintf('test-%s@example.test', bin2hex(random_bytes(6))));
        $user->setRoles($roles);
        $user->setCreatedAt(new \DateTimeImmutable());
        $user->setPassword(password_hash($password, \PASSWORD_BCRYPT, ['cost' => 4]));

        $this->em()->persist($user);
        $this->em()->flush();

        return $user;
    }

    protected function createCommerce(User $owner): Commerce
    {
        $commerce = new Commerce()
            ->setName('Commerce '.bin2hex(random_bytes(3)))
            ->setAddress('1 rue de la Paix, Paris')
            ->setCategory('Boulangerie')
            ->setCreatedAt(new \DateTimeImmutable())
            ->setOwner($owner);
        $owner->addCommerce($commerce);

        $this->em()->persist($commerce);
        $this->em()->flush();

        return $commerce;
    }

    protected function createOffre(Commerce $commerce, OffreStatus $status = OffreStatus::ACTIVE, string $pickupStart = '+1 hour', int $quantity = 5): Offre
    {
        $start = new \DateTimeImmutable($pickupStart);
        $offre = new Offre()
            ->setCommerce($commerce)
            ->setTitle('Panier '.bin2hex(random_bytes(3)))
            ->setOriginalPrice('10.00')
            ->setDiscountedPrice('4.00')
            ->setQuantityTotal($quantity)
            ->setQuantityAvailable($quantity)
            ->setPickupStart($start)
            ->setPickupEnd($start->modify('+1 hour'))
            ->setCreatedAt(new \DateTimeImmutable())
            ->setStatus($status);
        $commerce->addOffre($offre);

        $this->em()->persist($offre);
        $this->em()->flush();

        return $offre;
    }

    protected function createReservation(User $user, Offre $offre): Reservation
    {
        $reservation = new Reservation()
            ->setUser($user)
            ->setOffre($offre)
            ->setQuantity(1)
            ->setStatus(ReservationStatus::Confirmed)
            ->setPickupCode(strtoupper(bin2hex(random_bytes(3))));
        $user->addReservation($reservation);
        $offre->addReservation($reservation);

        $this->em()->persist($reservation);
        $this->em()->flush();

        return $reservation;
    }

    /** Recharge une entité depuis la base (et non depuis la mémoire de l'EntityManager). */
    protected function reload(Commerce|Offre|Reservation|User $entity): object
    {
        $this->em()->clear();

        return $this->em()->find($entity::class, $entity->getId()) ?? throw new \LogicException('Entité introuvable.');
    }

    /** Récupère la valeur d'un jeton CSRF affiché dans une page (champ caché `_token` ou `<form>[_token]`). */
    protected function csrfTokenFrom(string $url, string $formAction): string
    {
        $crawler = $this->client->request('GET', $url);
        $input = $crawler->filter(sprintf('form[action="%s"] input[name$="_token"], form[action="%s"] input[name$="[_token]"]', $formAction, $formAction));
        self::assertGreaterThan(0, $input->count(), sprintf('Aucun jeton CSRF trouvé pour %s sur %s.', $formAction, $url));

        return (string) $input->attr('value');
    }
}
