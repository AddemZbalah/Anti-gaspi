<?php

namespace App\Service;

use App\Entity\Notification;
use App\Entity\Offre;
use App\Entity\Reservation;
use App\Entity\User;
use App\Enum\NotificationType;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Crée les notifications in-app. Ne flush pas : l'appelant flush avec le reste de son traitement.
 */
class Notifier
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function notify(User $user, NotificationType $type, string $message): Notification
    {
        $notification = new Notification()
            ->setUser($user)
            ->setType($type)
            ->setMessage($message)
            ->setIsRead(false);

        $this->em->persist($notification);

        return $notification;
    }

    public function reservationConfirmed(Reservation $reservation): void
    {
        $offre = $reservation->getOffre();
        $start = $offre->getPickupStart();
        $end = $offre->getPickupEnd();
        if (!$start instanceof \DateTimeImmutable || !$end instanceof \DateTimeImmutable) {
            throw new \LogicException('Offre sans créneau de retrait.');
        }

        $this->notify(
            $reservation->getUser(),
            NotificationType::ReservationConfirmee,
            sprintf(
                'Votre réservation « %s » chez %s est confirmée. Code de retrait : %s — retrait le %s entre %s et %s.',
                $offre->getTitle(),
                $offre->getCommerce()?->getName(),
                $reservation->getPickupCode(),
                $start->format('d/m'),
                $start->format('H:i'),
                $end->format('H:i'),
            ),
        );
    }

    /** Prévient les clients qui ont mis le commerce en favori. */
    public function newOffer(Offre $offre): int
    {
        $commerce = $offre->getCommerce() ?? throw new \LogicException('Offre sans commerce.');
        $count = 0;

        foreach ($commerce->getFavorites() as $favorite) {
            $this->notify(
                $favorite->getUser(),
                NotificationType::NouvelleOffre,
                sprintf('%s, l’un de vos commerces favoris, propose « %s » à %s €.', $commerce->getName(), $offre->getTitle(), number_format((float) $offre->getDiscountedPrice(), 2, ',', ' ')),
            );
            ++$count;
        }

        return $count;
    }
}
