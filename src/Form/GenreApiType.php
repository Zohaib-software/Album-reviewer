<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Genre;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Regex;

/**
 * Genre JSON payload for REST. Matches {@see GenreType} fields; CSRF off for API clients.
 */
class GenreApiType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'constraints' => [
                    new NotBlank(message: 'Name is required.'),
                    new Length(max: 255),
                ],
            ])
            ->add('slug', TextType::class, [
                'constraints' => [
                    new NotBlank(message: 'slug is required.'),
                    new Length(max: 255),
                    new Regex(
                        pattern: '/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                        message: 'slug must be lowercase letters, numbers, and single hyphens (e.g. hip-hop).',
                        htmlPattern: null,
                    ),
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Genre::class,
            'csrf_protection' => false,
        ]);
    }
}
