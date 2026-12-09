<?php

namespace App\Entity;

use Doctrine\DBAL\Schema\DefaultExpression\CurrentTimestamp;
use App\Repository\FavoriteRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Commerce mis en favori par un utilisateur.
 * Clé primaire composée (user_id, commerce_id) : un commerce ne peut être favori qu'une fois par utilisateur.
 */
#[ORM\Entity(repositoryClass: FavoriteRepository::class)]
#[ORM\Table(name: 'favorites')]
class Favorite
{
    #[ORM\Id]
    #[ORM\ManyToOne(inversedBy: 'favorites')]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?User $user;

    #[ORM\Id]
    #[ORM\ManyToOne(inversedBy: 'favorites')]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?Commerce $commerce;

    #[ORM\Column(options: ['default' => new CurrentTimestamp()])]
    private ?\DateTimeImmutable $createdAt;

    public function __construct(User $user, Commerce $commerce)
    {
        $this->user = $user;
        $this->commerce = $commerce;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getUser(): User
    {
        return $this->user ?? throw new \LogicException('Favori sans utilisateur.');
    }

    public function setUser(?User $user): static
    {
        $this->user = $user;

        return $this;
    }

    public function getCommerce(): Commerce
    {
        return $this->commerce ?? throw new \LogicException('Favori sans commerce.');
    }

    public function setCommerce(?Commerce $commerce): static
    {
        $this->commerce = $commerce;

        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }
}
