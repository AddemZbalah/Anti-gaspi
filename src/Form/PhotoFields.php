<?php

namespace App\Form;

use App\Entity\AbstractImage;
use App\Service\ImageUploader;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Champs photos partagés par CommerceType et OffreType (rendus par _photo_dropzone.html.twig) :
 * - photos : nouveaux fichiers (non mappé, traité par ImageUploader) ;
 * - deleteImages / coverImage : photos déjà enregistrées à supprimer et photo de couverture,
 *   en choix restreints aux images de l'entité (une valeur inventée est refusée par le formulaire).
 * La limite de photos tient compte des suppressions cochées dans la même soumission.
 */
final class PhotoFields
{
    /**
     * @template T
     *
     * @param FormBuilderInterface<T>     $builder
     * @param list<AbstractImage>         $images      photos enregistrées, modifiables dans ce formulaire
     * @param int                         $lockedCount photos ajoutées d'office (reprises d'une offre)
     */
    public static function add(FormBuilderInterface $builder, string $label, array $images = [], int $lockedCount = 0): void
    {
        $builder->add('photos', FileType::class, [
            'label' => $label,
            'mapped' => false,
            'required' => false,
            'multiple' => true,
            'attr' => [
                'accept' => 'image/jpeg,image/png,image/webp',
                'data-max' => max(0, ImageUploader::MAX_IMAGES - count($images) - $lockedCount),
            ],
            'constraints' => [
                new Assert\All([
                    new Assert\Image(
                        maxSize: '8M',
                        mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
                        maxSizeMessage: 'Chaque photo doit faire moins de {{ limit }} {{ suffix }}.',
                        mimeTypesMessage: 'Formats acceptés : JPG, PNG ou WebP.',
                    ),
                ]),
            ],
        ]);

        if ($images !== []) {
            $choice = [
                'mapped' => false,
                'required' => false,
                'expanded' => true,
                'label' => false,
                'choices' => $images,
                'choice_value' => static fn (?AbstractImage $image): string => (string) $image?->getId(),
                'choice_label' => false,
            ];
            $builder
                ->add('deleteImages', ChoiceType::class, $choice + ['multiple' => true])
                ->add('coverImage', ChoiceType::class, $choice + ['placeholder' => false, 'data' => $images[0]]);
        }

        $builder->addEventListener(FormEvents::POST_SUBMIT, static function (FormEvent $event) use ($images, $lockedCount): void {
            $form = $event->getForm();
            $deleted = $form->has('deleteImages') ? $form->get('deleteImages')->getData() : [];
            $added = $form->get('photos')->getData();
            $remaining = max(0, ImageUploader::MAX_IMAGES - $lockedCount - count($images) + (\is_array($deleted) ? count($deleted) : 0));

            if (\is_array($added) && count($added) > $remaining) {
                $form->get('photos')->addError(new FormError(sprintf('Vous pouvez ajouter %d photo(s) au maximum.', $remaining)));
            }
        });
    }
}
