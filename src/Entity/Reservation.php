<?php

namespace App\Entity;

use Doctrine\DBAL\Schema\DefaultExpression\CurrentTimestamp;
use App\Repository\ReservationRepository;
use Doctrine\ORM\Mapping as ORM;
use App\Enum\ReservationStatus;


#[ORM\Entity(repositoryClass: ReservationRepository::class)]
class Reservation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'reservations')]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $user = null;

    #[ORM\ManyToOne(inversedBy: 'reservations')]
    #[ORM\JoinColumn(name: 'offer_id', nullable: false)]
    private ?Offre $offre = null;

    #[ORM\Column(options: ['default' => 1])]
    private ?int $quantity = 1;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $pickupCode = null;

    #[ORM\Column(length: 255, enumType: ReservationStatus::class)]
    private ?ReservationStatus $status = ReservationStatus::Pending;

    #[ORM\Column(nullable: true, options: ['default' => new CurrentTimestamp()])]
    private ?\DateTimeImmutable $reservedAt;

    public function __construct()
    {
    $this->reservedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    /** Relation obligatoire (NOT NULL en base) : toujours renseignée une fois la réservation créée. */
    public function getUser(): User
    {
        return $this->user ?? throw new \LogicException('Réservation sans utilisateur.');
    }

    public function setUser(?User $user): static
    {
        $this->user = $user;

        return $this;
    }

    /** Relation obligatoire (NOT NULL en base) : toujours renseignée une fois la réservation créée. */
    public function getOffre(): Offre
    {
        return $this->offre ?? throw new \LogicException('Réservation sans offre.');
    }

    public function setOffre(?Offre $offre): static
    {
        $this->offre = $offre;

        return $this;
    }

    public function getQuantity(): ?int
    {
        return $this->quantity;
    }

    public function setQuantity(int $quantity): static
    {
        $this->quantity = $quantity;

        return $this;
    }

    public function getPickupCode(): ?string
    {
        return $this->pickupCode;
    }

    public function setPickupCode(?string $pickupCode): static
    {
        $this->pickupCode = $pickupCode;

        return $this;
    }

    public function getStatus(): ReservationStatus
    {
        return $this->status ?? ReservationStatus::Pending;
    }

    public function setStatus(ReservationStatus $status): static
    {
    $this->status = $status;

    return $this;
    }


    public function getReservedAt(): ?\DateTimeImmutable
    {
        return $this->reservedAt;
    }

    public function setReservedAt(?\DateTimeImmutable $reservedAt): static
    {
        $this->reservedAt = $reservedAt;

        return $this;
    }
}
