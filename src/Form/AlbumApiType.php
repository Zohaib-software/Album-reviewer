<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Album;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Album JSON payload for REST. CSRF off: API clients use OAuth2 bearer tokens.
 */
class AlbumApiType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, [
                'constraints' => [
                    new NotBlank(message: 'Title is required.'),
                    new Length(max: 255),
                ],
            ])
            ->add('artist', TextType::class, [
                'constraints' => [
                    new NotBlank(message: 'Artist is required.'),
                    new Length(max: 255),
                ],
            ])
            ->add('musicbrainzReleaseGroupId', TextType::class, [
                'required' => false,
                'constraints' => [new Length(max: 36)],
            ])
            ->add('musicbrainzFirstReleaseDate', TextType::class, [
                'required' => false,
                'constraints' => [new Length(max: 64)],
            ])
            ->add('coverImage', TextType::class, [
                'required' => false,
                'constraints' => [new Length(max: 255)],
            ])
            ->add('genreId', IntegerType::class, [
                'mapped' => false,
                'constraints' => [
                    new NotBlank(message: 'genreId is required.'),
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Album::class,
            'csrf_protection' => false,
        ]);
    }
}
