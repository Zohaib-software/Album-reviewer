<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Album;
use App\Entity\Genre;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class AlbumType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title')
            ->add('artist')
            ->add('musicbrainzReleaseGroupId', TextType::class, [
                'required' => false,
                'label' => 'MusicBrainz ID (release group)',
                'attr' => [
                    'class' => 'form-control mb-mbid-input',
                    'readonly' => true,
                    'placeholder' => '—',
                ],
            ])
            ->add('musicbrainzFirstReleaseDate', TextType::class, [
                'required' => false,
                'label' => 'First release date',
                'attr' => [
                    'class' => 'form-control mb-date-input',
                    'readonly' => true,
                    'placeholder' => '—',
                ],
            ])
            ->add('genre', EntityType::class, [
                'class' => Genre::class,
                'choice_label' => 'name',
            ])
            ->add('tracks', CollectionType::class, [
                'entry_type' => TrackCollectionType::class,
                'entry_options' => ['label' => false],
                'allow_add' => true,
                'allow_delete' => true,
                'by_reference' => false,
                'label' => false,
                'required' => false,
                'attr' => [
                    'class' => 'tracks-collection',
                ],
            ])
            ->add('currentCoverImage', HiddenType::class, [
                'mapped' => false,
                'required' => false,
            ])
            ->add('coverUpload', FileType::class, [
                'mapped' => false,
                'required' => false,
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Album::class,
        ]);
    }
}
