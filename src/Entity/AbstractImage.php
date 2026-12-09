<?php

namespace App\Entity;

use Doctrine\DBAL\Schema\DefaultExpression\CurrentTimestamp;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Champs communs aux photos (commerce, offre) : fichier, position et date d'ajout.
 * MappedSuperclass : pas de table pour cette classe, chaque photo garde sa propre table.
 * La photo de plus petite position sert de couverture.
 */
#[ORM\MappedSuperclass]
abstract class AbstractImage
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    protected ?int $id = null;

    #[ORM\Column(length: 255)]
    protected ?string $filename = null;

    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 0])]
    protected ?int $position = 0;

    #[ORM\Column(options: ['default' => new CurrentTimestamp()])]
    protected ?\DateTimeImmutable $createdAt = null;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    /** Dossier de stockage, relatif à public/ (ex. « uploads/offres »). */
    abstract public function getUploadDir(): string;

    /** Chemin relatif au dossier public/, à passer à asset() : {{ asset(image.path) }}. */
    public function getPath(): string
    {
        return $this->getUploadDir().'/'.$this->filename;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFilename(): ?string
    {
        return $this->filename;
    }

    public function setFilename(string $filename): static
    {
        $this->filename = $filename;

        return $this;
    }

    public function getPosition(): ?int
    {
        return $this->position;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;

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
