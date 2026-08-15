<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Album;
use App\Entity\Genre;
use App\Entity\Track;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;

class TrackType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class)
            ->add('duration', TextType::class, [
                'required' => false,
                'attr' => [
                    'placeholder' => 'HH:MM:SS or MM:SS (e.g., 00:03:45 or 3:45)',
                    'pattern' => '^([0-9]{1,2}:)?[0-9]{1,2}:[0-9]{1,2}$',
                ],
                'help' => 'Enter time in HH:MM:SS or MM:SS format. Values will be normalized automatically (e.g., 80 seconds becomes 1:20).',
            ])
            ->add('musicbrainzRecordingId', TextType::class, [
                'required' => false,
                'label' => 'MusicBrainz ID (recording)',
                'attr' => [
                    'class' => 'form-control mb-mbid-input',
                    'readonly' => true,
                    'placeholder' => '—',
                ],
            ])
            ->add('artistDisplay', TextType::class, [
                'required' => false,
                'label' => 'Artist credit',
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
            ->add('album', EntityType::class, [
                'class' => Album::class,
                'required' => false,
                'placeholder' => 'None',
                'choice_label' => function (Album $album) {
                    return $album->getTitle().' - '.$album->getArtist();
                },
                'attr' => [
                    'class' => 'form-control',
                ],
            ])
        ;

        $builder->addEventListener(FormEvents::PRE_SUBMIT, function (FormEvent $event) {
            $data = $event->getData();

            if (isset($data['duration']) && !empty($data['duration'])) {
                $duration = $this->normalizeDuration($data['duration']);
                $data['duration'] = $duration;
                $event->setData($data);
            }
        });

        $builder->addEventListener(FormEvents::PRE_SET_DATA, function (FormEvent $event) {
            $track = $event->getData();

            if ($track && $track->getDuration()) {
                $timeFormat = $this->convertToTimeFormat($track->getDuration());
                $track->setDuration($timeFormat);
            }
        });
    }

    private function normalizeDuration(string $duration): string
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
            $seconds = $seconds % 60;
        }

        if ($minutes >= 60) {
            $hours += (int) floor($minutes / 60);
            $minutes = $minutes % 60;
        }

        if ($hours > 0) {
            return sprintf('%d:%02d:%02d', $hours, $minutes, $seconds);
        }

        return sprintf('%d:%02d', $minutes, $seconds);
    }

    private function convertToTimeFormat(string $duration): string
    {
        $parts = explode(':', $duration);

        if (3 === count($parts)) {
            return $duration;
        } elseif (2 === count($parts)) {
            return sprintf('00:%02d:%02d', (int) $parts[0], (int) $parts[1]);
        }

        return '00:00:00';
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Track::class,
        ]);
    }
}
