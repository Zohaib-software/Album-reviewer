<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Album;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

trait AlbumApiTrait
{
    /**
     * Album payload: JMS annotations on `Album` control field exposure; output is decoded to array
     * so `_links` can be merged without a custom JMS handler.
     *
     * @param bool $includeTracks When false (e.g. paginated list), embedded tracks are omitted.
     *
     * @return array<string, mixed>
     */
    private function mapAlbumCollectionItem(Album $album, bool $includeTracks = true): array
    {
        $item = json_decode(
            $this->jmsSerializer->serialize($album, 'json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        $item['_links'] = [
            'self' => $this->generateUrl(
                'api_v1_albums_show',
                ['id' => $album->getId()],
                UrlGeneratorInterface::ABSOLUTE_URL
            ),
        ];

        if (!$includeTracks) {
            unset($item['tracks']);

            return $item;
        }

        if (isset($item['tracks']) && \is_array($item['tracks'])) {
            foreach ($item['tracks'] as $i => $trackRow) {
                if (!\is_array($trackRow) || !isset($trackRow['id'])) {
                    continue;
                }
                $tid = (int) $trackRow['id'];
                $item['tracks'][$i]['_links'] = [
                    'self' => $this->generateUrl(
                        'api_v1_tracks_show',
                        ['id' => $tid],
                        UrlGeneratorInterface::ABSOLUTE_URL
                    ),
                ];
            }
        }

        return $item;
    }

    /** Mirrors {@see \App\Controller\AlbumController::syncAlbumTracks()} for embedded tracks. */
    private function syncAlbumTracksForAlbum(Album $album): void
    {
        foreach ($album->getTracks() as $track) {
            $track->setAlbum($album);
            if (!$track->getGenre()) {
                $track->setGenre($album->getGenre());
            }
        }
    }
}
