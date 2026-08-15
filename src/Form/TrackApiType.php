<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Track;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Track JSON payload for REST. Duration normalization matches {@see TrackType}.
 */
class TrackApiType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, [
                'constraints' => [
                    new NotBlank(message: 'Track title is required.'),
                    new Length(max: 255),
                ],
            ])
            ->add('duration', TextType::class, [
                'required' => false,
                'constraints' => [new Length(max: 32)],
            ])
            ->add('musicbrainzRecordingId', TextType::class, [
                'required' => false,
                'constraints' => [new Length(max: 36)],
            ])
            ->add('artistDisplay', TextType::class, [
                'required' => false,
                'constraints' => [new Length(max: 255)],
            ])
            ->add('coverImage', TextType::class, [
                'required' => false,
                'constraints' => [new Length(max: 255)],
            ])
            ->add('genreId', IntegerType::class, [
                'mapped' => false,
                'constraints' => [new NotBlank(message: 'genreId is required.')],
            ])
            ->add('albumId', IntegerType::class, [
                'mapped' => false,
                'required' => false,
            ]);

        $builder->addEventListener(FormEvents::PRE_SUBMIT, function (FormEvent $event) {
            $data = $event->getData();
            if (!\is_array($data)) {
                return;
            }
            if (isset($data['duration']) && \is_string($data['duration']) && '' !== trim($data['duration'])) {
                $data['duration'] = self::normalizeDurationString($data['duration']);
                $event->setData($data);
            }
        });
    }

    /** Same rules as {@see TrackType::normalizeDuration()}. */
    private static function normalizeDurationString(string $duration): string
    {
        $parts = explode(':', $duration);

        $hours = 0;
        $minutes = 0;
        $seconds = 0;

        if (3 === count($parts)) {
            $hours = (int) $parts[0];
            $minutes = (int) $parts[1];
            $seconds = (int) $parts[2];
        } elseif (2 === count($parts)) {
            $minutes = (int) $parts[0];
            $seconds = (int) $parts[1];
        } else {
            return $duration;
        }

        if ($seconds >= 60) {
            $minutes += (int) floor($seconds / 60);
            $seconds %= 60;
        }

        if ($minutes >= 60) {
            $hours += (int) floor($minutes / 60);
            $minutes %= 60;
        }

        if ($hours > 0) {
            return sprintf('%d:%02d:%02d', $hours, $minutes, $seconds);
        }

        return sprintf('%d:%02d', $minutes, $seconds);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Track::class,
            'csrf_protection' => false,
        ]);
    }
}
