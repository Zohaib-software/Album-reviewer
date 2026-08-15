<?php

declare(strict_types=1);

namespace App\Tests\Controller\Api;

use App\Entity\Album;
use App\Entity\Genre;
use App\Entity\Track;
use App\Entity\OAuthAccessToken;
use App\Entity\OAuthAuthCode;
use App\Entity\OAuthRefreshToken;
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
class AlbumApiTest extends WebTestCase
{
    private ?KernelBrowser $client = null;

    private ?EntityManagerInterface $em = null;

    private int $genreId = 0;

    private int $albumId = 0;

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
            ->setName('API Album Test Genre '.uniqid('', true))
            ->setSlug('api-album-test-'.uniqid('', true));

        $this->owner = (new User())
            ->setEmail(sprintf('album-api-owner-%s@example.com', $suffix))
            ->setUsername(sprintf('albumowner_%s', $suffix));
        $this->owner->setPassword($hasher->hashPassword($this->owner, 'testpass123'));

        $album = (new Album())
            ->setTitle('Fixture Album API')
            ->setArtist('Fixture Artist')
            ->setGenre($genre)
            ->setUser($this->owner);

        $this->em->persist($genre);
        $this->em->persist($this->owner);
        $this->em->persist($album);
        $this->em->flush();

        $this->genreId = (int) $genre->getId();
        $this->albumId = (int) $album->getId();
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
                ->setParameter('prefix', 'API Album Test Genre%')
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

    public function testListAlbumsOmitsEmbeddedTracks(): void
    {
        $genre = $this->em->find(Genre::class, $this->genreId);
        self::assertInstanceOf(Genre::class, $genre);

        $album = $this->em->find(Album::class, $this->albumId);
        self::assertInstanceOf(Album::class, $album);

        $track = (new Track())
            ->setTitle('List API Track')
            ->setGenre($genre)
            ->setAlbum($album);
        $this->em->persist($track);
        $this->em->flush();
        $trackId = (int) $track->getId();

        try {
            $this->client->request('GET', '/api/v1/albums', server: [
                OAuthApiTestHelper::HTTP_ACCEPT_JSON => OAuthApiTestHelper::ACCEPT_APPLICATION_JSON,
            ]);
            self::assertResponseStatusCodeSame(Response::HTTP_OK);

            $payload = ApiEnvelopeHelper::successData($this->client->getResponse()->getContent());
            self::assertIsArray($payload);
            $items = $payload['data'] ?? null;
            self::assertIsArray($items);

            $fixtureRow = null;
            foreach ($items as $row) {
                if (\is_array($row) && ($row['id'] ?? null) === $this->albumId) {
                    $fixtureRow = $row;
                    break;
                }
            }
            self::assertIsArray($fixtureRow);
            self::assertArrayNotHasKey('tracks', $fixtureRow);

            $this->client->request('GET', '/api/v1/albums/'.$this->albumId, server: [
                OAuthApiTestHelper::HTTP_ACCEPT_JSON => OAuthApiTestHelper::ACCEPT_APPLICATION_JSON,
            ]);
            self::assertResponseStatusCodeSame(Response::HTTP_OK);
            $single = ApiEnvelopeHelper::successData($this->client->getResponse()->getContent());
            self::assertIsArray($single);
            self::assertArrayHasKey('tracks', $single);
            self::assertIsArray($single['tracks']);
            self::assertNotEmpty($single['tracks']);
        } finally {
            $toRemove = $this->em->find(Track::class, $trackId);
            if ($toRemove !== null) {
                $this->em->remove($toRemove);
                $this->em->flush();
            }
        }
    }

    public function testCreateAlbumReturns201WithLocation(): void
    {
        $token = $this->getBearerToken();
        $payload = [
            'title' => 'PHPUnit API Album',
            'artist' => 'PHPUnit Artist',
            'genreId' => $this->genreId,
        ];

        $location = null;
        try {
            OAuthApiTestHelper::jsonRequest($this->client, 'POST', '/api/v1/albums', $payload, $token);

            self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
            $location = $this->client->getResponse()->headers->get('Location');
            self::assertNotNull($location);
            self::assertStringContainsString('/albums/', $location);
        } finally {
            if ($location !== null && $location !== '' && preg_match('#/albums/(\d+)#', $location, $m) && $this->em !== null) {
                $newId = (int) $m[1];
                $created = $this->em->find(Album::class, $newId);
                if ($created !== null) {
                    $this->em->remove($created);
                    $this->em->flush();
                }
            }
        }
    }

    public function testUpdateAlbumAsOwnerReturns204(): void
    {
        $token = $this->getBearerToken();

        OAuthApiTestHelper::jsonRequest($this->client, 'PUT', '/api/v1/albums/'.$this->albumId, [
            'title' => 'Updated By PHPUnit',
            'artist' => 'Updated Artist',
            'genreId' => $this->genreId,
        ], $token);

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);

        $this->client->request('GET', '/api/v1/albums/'.$this->albumId, server: [
            OAuthApiTestHelper::HTTP_ACCEPT_JSON => OAuthApiTestHelper::ACCEPT_APPLICATION_JSON,
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $data = ApiEnvelopeHelper::successData($this->client->getResponse()->getContent());
        self::assertIsArray($data);
        self::assertSame('Updated By PHPUnit', $data['title'] ?? null);
    }

    public function testDeleteAlbumReturns204(): void
    {
        self::assertNotNull($this->em);
        $genre = $this->em->find(Genre::class, $this->genreId);
        self::assertNotNull($genre);
        $owner = $this->fixtureOwnerId !== null ? $this->em->find(User::class, $this->fixtureOwnerId) : null;
        self::assertNotNull($owner);

        $toDelete = (new Album())
            ->setTitle('Temp delete me')
            ->setArtist('Temp')
            ->setGenre($genre)
            ->setUser($owner);

        $this->em->persist($toDelete);
        $this->em->flush();
        $tempId = (int) $toDelete->getId();

        try {
            $token = $this->getBearerToken();
            OAuthApiTestHelper::jsonRequest($this->client, 'DELETE', '/api/v1/albums/'.$tempId, null, $token);

            self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        } finally {
            if ($this->em !== null) {
                $still = $this->em->find(Album::class, $tempId);
                if ($still !== null) {
                    $this->em->remove($still);
                    $this->em->flush();
                }
            }
        }
    }

    public function testNonOwnerCannotUpdateAlbum(): void
    {
        self::assertNotNull($this->em);
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);

        $other = (new User())
            ->setEmail('other-album-api-'.uniqid('', true).'@example.com')
            ->setUsername('other_album_'.uniqid('', true));
        $other->setPassword($hasher->hashPassword($other, 'otherpass123'));

        $this->em->persist($other);
        $this->em->flush();
        $otherId = (int) $other->getId();

        try {
            $token = OAuthApiTestHelper::requestPasswordGrantToken($this->client, (string) $other->getUsername(), 'otherpass123');

            OAuthApiTestHelper::jsonRequest($this->client, 'PUT', '/api/v1/albums/'.$this->albumId, [
                'title' => 'Hacked',
                'artist' => 'No',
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
        OAuthApiTestHelper::jsonRequest($this->client, 'POST', '/api/v1/albums', [
            'title' => 'X',
            'artist' => 'Y',
            'genreId' => $this->genreId,
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }
}
