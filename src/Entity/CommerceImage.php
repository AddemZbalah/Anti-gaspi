<?php

namespace App\Entity;

use App\Repository\CommerceImageRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Photo d'un commerce. Le fichier est stocké dans public/uploads/commerces/{filename}.
 */
#[ORM\Entity(repositoryClass: CommerceImageRepository::class)]
#[ORM\Table(name: 'commerce_images')]
class CommerceImage extends AbstractImage
{
    public const UPLOAD_DIR = 'uploads/commerces';

    #[ORM\ManyToOne(inversedBy: 'images')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Commerce $commerce = null;

    public function getUploadDir(): string
    {
        return self::UPLOAD_DIR;
    }

    public function getCommerce(): ?Commerce
    {
        return $this->commerce;
    }

    public function setCommerce(?Commerce $commerce): static
    {
        $this->commerce = $commerce;

        return $this;
    }
}
