<?php

declare(strict_types=1);

namespace App\Tests\Controller\Api;

use App\Entity\Album;
use App\Entity\Genre;
use App\Entity\OAuthAccessToken;
use App\Entity\OAuthAuthCode;
use App\Entity\OAuthRefreshToken;
use App\Entity\Track;
use App\Entity\User;
use App\Tests\Support\ApiEnvelopeHelper;
use App\Tests\Support\OAuthApiTestHelper;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[Group('api')]
class TrackApiTest extends WebTestCase
{
    private ?KernelBrowser $client = null;

    private ?EntityManagerInterface $em = null;

    private int $genreId = 0;

    private int $albumId = 0;

    private int $trackId = 0;

    private ?User $owner = null;

    private ?int $fixtureOwnerId = null;

    protected static function getKernelClass(): string
    {
        return \App\Kernel::class;
    }

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);

        $suffix = bin2hex(random_bytes(4));

        $genre = (new Genre())
            ->setName('API Track Test Genre '.uniqid('', true))
            ->setSlug('api-track-test-'.uniqid('', true));

        $this->owner = (new User())
            ->setEmail(sprintf('track-api-owner-%s@example.com', $suffix))
            ->setUsername(sprintf('trackowner_%s', $suffix));
        $this->owner->setPassword($hasher->hashPassword($this->owner, 'testpass123'));

        $album = (new Album())
            ->setTitle('Fixture Album For Track API')
            ->setArtist('Fixture Artist')
            ->setGenre($genre)
            ->setUser($this->owner);

        $track = (new Track())
            ->setTitle('Fixture Track')
            ->setGenre($genre)
            ->setAlbum($album);

        $this->em->persist($genre);
        $this->em->persist($this->owner);
        $this->em->persist($album);
        $this->em->persist($track);
        $this->em->flush();

        $this->genreId = (int) $genre->getId();
        $this->albumId = (int) $album->getId();
        $this->trackId = (int) $track->getId();
        $this->fixtureOwnerId = $this->owner->getId();
    }

    protected function tearDown(): void
    {
        try {
            if ($this->em === null) {
                return;
            }

            $owner = $this->fixtureOwnerId !== null
                ? $this->em->find(User::class, $this->fixtureOwnerId)
                : null;

            if ($owner !== null) {
                foreach ($this->em->getRepository(OAuthAccessToken::class)->findBy(['user' => $owner]) as $token) {
                    $this->em->remove($token);
                }
                foreach ($this->em->getRepository(OAuthRefreshToken::class)->findBy(['user' => $owner]) as $token) {
                    $this->em->remove($token);
                }
                foreach ($this->em->getRepository(OAuthAuthCode::class)->findBy(['user' => $owner]) as $code) {
                    $this->em->remove($code);
                }
            }

            $track = $this->em->find(Track::class, $this->trackId);
            if ($track !== null) {
                $this->em->remove($track);
            }

            $album = $this->em->find(Album::class, $this->albumId);
            if ($album !== null) {
                $this->em->remove($album);
            }

            if ($owner !== null) {
                $this->em->remove($owner);
            }

            $genres = $this->em->getRepository(Genre::class)
                ->createQueryBuilder('g')
                ->where('g.name LIKE :prefix')
                ->setParameter('prefix', 'API Track Test Genre%')
                ->getQuery()
                ->getResult();
            foreach ($genres as $g) {
                $this->em->remove($g);
            }

            $this->em->flush();
        } finally {
            $this->fixtureOwnerId = null;
            parent::tearDown();
        }
    }

    private function getBearerToken(): string
    {
        if ($this->owner === null || $this->client === null) {
            throw new \RuntimeException('Test client or owner not initialised.');
        }

        return OAuthApiTestHelper::requestPasswordGrantToken(
            $this->client,
            (string) $this->owner->getUsername(),
            'testpass123',
        );
    }

    public function testListTracksInvalidLimitQueryReturns400(): void
    {
        $this->client->request('GET', '/api/v1/tracks?limit=0', server: [
            OAuthApiTestHelper::HTTP_ACCEPT_JSON => OAuthApiTestHelper::ACCEPT_APPLICATION_JSON,
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $decoded = json_decode($this->client->getResponse()->getContent(), true);
        self::assertIsArray($decoded);
        self::assertSame('validation_error', $decoded['data'] ?? null);
        self::assertSame('limit must be a positive integer between 1 and 50', $decoded['message'] ?? null);
    }

    public function testCreateTrackViaNestedAlbumReturns201WithLocationAndSelfLink(): void
    {
        $token = $this->getBearerToken();
        $payload = [
            'title' => 'PHPUnit API Track',
            'genreId' => $this->genreId,
        ];

        $location = null;
        try {
            OAuthApiTestHelper::jsonRequest(
                $this->client,
                'POST',
                '/api/v1/albums/'.$this->albumId.'/tracks',
                $payload,
                $token,
            );

            self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
            $location = $this->client->getResponse()->headers->get('Location');
            self::assertNotNull($location);
            self::assertStringContainsString('/tracks/', $location);
            $data = ApiEnvelopeHelper::successData($this->client->getResponse()->getContent());
            self::assertIsArray($data);
            self::assertArrayHasKey('_links', $data);
            self::assertIsArray($data['_links']);
            self::assertArrayHasKey('self', $data['_links']);
        } finally {
            if ($location !== null && $location !== '' && preg_match('#/tracks/(\d+)#', $location, $m) && $this->em !== null) {
                $newId = (int) $m[1];
                $created = $this->em->find(Track::class, $newId);
                if ($created !== null) {
                    $this->em->remove($created);
                    $this->em->flush();
                }
            }
        }
    }

    /** Runs early (name sort) so content-creation rate limits from sibling tests do not affect this case. */
    public function test0FlatPostTrackWithAlbumIdInBodyReturnsCreated(): void
    {
        $token = $this->getBearerToken();
        $payload = [
            'title' => 'PHPUnit Flat Track',
            'genreId' => $this->genreId,
            'albumId' => $this->albumId,
        ];

        $location = null;
        try {
            OAuthApiTestHelper::jsonRequest($this->client, 'POST', '/api/v1/tracks', $payload, $token);

            self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
            $location = $this->client->getResponse()->headers->get('Location');
            self::assertNotNull($location);
        } finally {
            if ($location !== null && $location !== '' && preg_match('#/tracks/(\d+)#', $location, $m) && $this->em !== null) {
                $newId = (int) $m[1];
                $created = $this->em->find(Track::class, $newId);
                if ($created !== null) {
                    $this->em->remove($created);
                    $this->em->flush();
                }
            }
        }
    }

    public function testCreateNestedTrackAlbumNotFoundReturns404(): void
    {
        $token = $this->getBearerToken();

        OAuthApiTestHelper::jsonRequest(
            $this->client,
            'POST',
            '/api/v1/albums/999999/tracks',
            ['title' => 'Orphan', 'genreId' => $this->genreId],
            $token,
        );

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testCreateNestedTrackUnauthenticatedReturns401(): void
    {
        OAuthApiTestHelper::jsonRequest(
            $this->client,
            'POST',
            '/api/v1/albums/'.$this->albumId.'/tracks',
            ['title' => 'No auth', 'genreId' => $this->genreId],
        );

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    public function testCreateNestedTrackInvalidReturns400(): void
    {
        $token = $this->getBearerToken();

        OAuthApiTestHelper::jsonRequest(
            $this->client,
            'POST',
            '/api/v1/albums/'.$this->albumId.'/tracks',
            ['title' => '', 'genreId' => $this->genreId],
            $token,
        );

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
    }

    public function testUpdateTrackAsOwnerReturns204(): void
    {
        $token = $this->getBearerToken();

        OAuthApiTestHelper::jsonRequest($this->client, 'PUT', '/api/v1/tracks/'.$this->trackId, [
            'title' => 'Updated Track Title',
            'genreId' => $this->genreId,
        ], $token);

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);

        $this->client->request('GET', '/api/v1/tracks/'.$this->trackId, server: [
            OAuthApiTestHelper::HTTP_ACCEPT_JSON => OAuthApiTestHelper::ACCEPT_APPLICATION_JSON,
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $data = ApiEnvelopeHelper::successData($this->client->getResponse()->getContent());
        self::assertIsArray($data);
        self::assertSame('Updated Track Title', $data['title'] ?? null);
    }

    public function testDeleteTrackReturns204(): void
    {
        self::assertNotNull($this->em);
        $genre = $this->em->find(Genre::class, $this->genreId);
        self::assertNotNull($genre);
        $album = $this->em->find(Album::class, $this->albumId);
        self::assertNotNull($album);

        $toDelete = (new Track())
            ->setTitle('Temp track delete')
            ->setGenre($genre)
            ->setAlbum($album);

        $this->em->persist($toDelete);
        $this->em->flush();
        $tempId = (int) $toDelete->getId();

        try {
            $token = $this->getBearerToken();
            OAuthApiTestHelper::jsonRequest($this->client, 'DELETE', '/api/v1/tracks/'.$tempId, null, $token);

            self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        } finally {
            if ($this->em !== null) {
                $still = $this->em->find(Track::class, $tempId);
                if ($still !== null) {
                    $this->em->remove($still);
                    $this->em->flush();
                }
            }
        }
    }

    public function testNonOwnerCannotUpdateTrack(): void
    {
        self::assertNotNull($this->em);
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);

        $other = (new User())
            ->setEmail('other-track-api-'.uniqid('', true).'@example.com')
            ->setUsername('other_track_'.uniqid('', true));
        $other->setPassword($hasher->hashPassword($other, 'otherpass123'));

        $this->em->persist($other);
        $this->em->flush();
        $otherId = (int) $other->getId();

        try {
            $token = OAuthApiTestHelper::requestPasswordGrantToken($this->client, (string) $other->getUsername(), 'otherpass123');

            OAuthApiTestHelper::jsonRequest($this->client, 'PUT', '/api/v1/tracks/'.$this->trackId, [
                'title' => 'Hacked',
                'genreId' => $this->genreId,
            ], $token);

            self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        } finally {
            $otherManaged = $this->em->find(User::class, $otherId);
            if ($otherManaged !== null) {
                foreach ($this->em->getRepository(OAuthAccessToken::class)->findBy(['user' => $otherManaged]) as $t) {
                    $this->em->remove($t);
                }
                foreach ($this->em->getRepository(OAuthRefreshToken::class)->findBy(['user' => $otherManaged]) as $t) {
                    $this->em->remove($t);
                }
                $this->em->remove($otherManaged);
                $this->em->flush();
            }
        }
    }

    public function testUnauthenticatedCreateReturns401(): void
    {
        OAuthApiTestHelper::jsonRequest($this->client, 'POST', '/api/v1/tracks', [
            'title' => 'X',
            'genreId' => $this->genreId,
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }
}
