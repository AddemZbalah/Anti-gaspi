<?php

namespace App\Entity;

use App\Repository\OffreImageRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Photo d'une offre (produits du panier). Fichier stocké dans public/uploads/offres/{filename}.
 */
#[ORM\Entity(repositoryClass: OffreImageRepository::class)]
#[ORM\Table(name: 'offre_images')]
class OffreImage extends AbstractImage
{
    public const UPLOAD_DIR = 'uploads/offres';

    #[ORM\ManyToOne(inversedBy: 'images')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Offre $offre = null;

    public function getUploadDir(): string
    {
        return self::UPLOAD_DIR;
    }

    public function getOffre(): ?Offre
    {
        return $this->offre;
    }

    public function setOffre(?Offre $offre): static
    {
        $this->offre = $offre;

        return $this;
    }
}
