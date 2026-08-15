<?php

declare(strict_types=1);

namespace App\Tests\Controller\Api;

use App\Entity\Album;
use App\Entity\Genre;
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
class GenreApiTest extends WebTestCase
{
    private ?KernelBrowser $client = null;

    private ?EntityManagerInterface $em = null;

    private int $fixtureGenreId = 0;

    private ?User $moderator = null;

    private ?int $fixtureModeratorId = null;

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
            ->setName('API Genre Fixture '.uniqid('', true))
            ->setSlug('api-genre-fixture-'.bin2hex(random_bytes(4)));

        $this->moderator = (new User())
            ->setEmail(sprintf('genre-api-mod-%s@example.com', $suffix))
            ->setUsername(sprintf('genremod_%s', $suffix));
        $this->moderator->setPassword($hasher->hashPassword($this->moderator, 'modpass123'));
        $this->moderator->setRoles(['ROLE_MODERATOR']);

        $this->em->persist($genre);
        $this->em->persist($this->moderator);
        $this->em->flush();

        $this->fixtureGenreId = (int) $genre->getId();
        $this->fixtureModeratorId = $this->moderator->getId();
    }

    protected function tearDown(): void
    {
        try {
            if ($this->em === null) {
                return;
            }

            $mod = $this->fixtureModeratorId !== null
                ? $this->em->find(User::class, $this->fixtureModeratorId)
                : null;

            if ($mod !== null) {
                foreach ($this->em->getRepository(OAuthAccessToken::class)->findBy(['user' => $mod]) as $token) {
                    $this->em->remove($token);
                }
                foreach ($this->em->getRepository(OAuthRefreshToken::class)->findBy(['user' => $mod]) as $token) {
                    $this->em->remove($token);
                }
                foreach ($this->em->getRepository(OAuthAuthCode::class)->findBy(['user' => $mod]) as $code) {
                    $this->em->remove($code);
                }
                $this->em->remove($mod);
            }

            $g = $this->em->find(Genre::class, $this->fixtureGenreId);
            if ($g !== null) {
                $this->em->remove($g);
            }

            $this->em->flush();
        } finally {
            $this->fixtureModeratorId = null;
            parent::tearDown();
        }
    }

    private function getModeratorBearerToken(): string
    {
        if ($this->moderator === null || $this->client === null) {
            throw new \RuntimeException('Test client or moderator not initialised.');
        }

        return OAuthApiTestHelper::requestPasswordGrantToken(
            $this->client,
            (string) $this->moderator->getUsername(),
            'modpass123',
        );
    }

    public function testListGenresReturns200(): void
    {
        $this->client->request('GET', '/api/v1/genres', server: [
            OAuthApiTestHelper::HTTP_ACCEPT_JSON => OAuthApiTestHelper::ACCEPT_APPLICATION_JSON,
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $decoded = json_decode($this->client->getResponse()->getContent(), true);
        self::assertIsArray($decoded);
        self::assertSame('success', $decoded['status'] ?? null);
        self::assertArrayHasKey('data', $decoded);
        self::assertIsArray($decoded['data']);
        self::assertArrayHasKey('pagination', $decoded['data']);
    }

    public function testListGenresInvalidPageReturns400(): void
    {
        $this->client->request('GET', '/api/v1/genres?page=0', server: [
            OAuthApiTestHelper::HTTP_ACCEPT_JSON => OAuthApiTestHelper::ACCEPT_APPLICATION_JSON,
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $decoded = json_decode($this->client->getResponse()->getContent(), true);
        self::assertIsArray($decoded);
        self::assertSame('error', $decoded['status'] ?? null);
        self::assertSame(400, $decoded['code'] ?? null);
        self::assertSame('page must be a positive integer', $decoded['message'] ?? null);
        self::assertSame('validation_error', $decoded['data'] ?? null);
    }

    public function testShowGenreReturns200(): void
    {
        $this->client->request('GET', '/api/v1/genres/'.$this->fixtureGenreId, server: [
            OAuthApiTestHelper::HTTP_ACCEPT_JSON => OAuthApiTestHelper::ACCEPT_APPLICATION_JSON,
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $data = ApiEnvelopeHelper::successData($this->client->getResponse()->getContent());
        self::assertIsArray($data);
        self::assertSame($this->fixtureGenreId, $data['id'] ?? null);
        self::assertArrayHasKey('name', $data);
        self::assertArrayHasKey('slug', $data);
        self::assertArrayHasKey('_links', $data);
    }

    public function testShowUnknownGenreReturns404(): void
    {
        $this->client->request('GET', '/api/v1/genres/999999999', server: [
            OAuthApiTestHelper::HTTP_ACCEPT_JSON => OAuthApiTestHelper::ACCEPT_APPLICATION_JSON,
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $decoded = ApiEnvelopeHelper::assertClientOrServerError(
            $this->client->getResponse()->getContent(),
            Response::HTTP_NOT_FOUND,
        );
        self::assertStringContainsString('not found', strtolower((string) ($decoded['message'] ?? '')));
    }

    public function testCreateGenreAsModeratorReturns201WithLocation(): void
    {
        $token = $this->getModeratorBearerToken();
        $slug = 'phpunit-genre-'.bin2hex(random_bytes(4));
        $payload = ['name' => 'PHPUnit Genre', 'slug' => $slug];

        $location = null;
        try {
            OAuthApiTestHelper::jsonRequest($this->client, 'POST', '/api/v1/genres', $payload, $token);

            self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
            $location = $this->client->getResponse()->headers->get('Location');
            self::assertNotNull($location);
            self::assertStringContainsString('/genres/', $location);
        } finally {
            if ($location !== null && $location !== '' && preg_match('#/genres/(\d+)#', $location, $m) && $this->em !== null) {
                $newId = (int) $m[1];
                $created = $this->em->find(Genre::class, $newId);
                if ($created !== null) {
                    $this->em->remove($created);
                    $this->em->flush();
                }
            }
        }
    }

    public function testUpdateGenreAsModeratorReturns204(): void
    {
        $token = $this->getModeratorBearerToken();
        $newSlug = 'api-genre-updated-'.bin2hex(random_bytes(4));

        OAuthApiTestHelper::jsonRequest($this->client, 'PUT', '/api/v1/genres/'.$this->fixtureGenreId, [
            'name' => 'Updated Genre Name',
            'slug' => $newSlug,
        ], $token);

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);

        $this->client->request('GET', '/api/v1/genres/'.$this->fixtureGenreId, server: [
            OAuthApiTestHelper::HTTP_ACCEPT_JSON => OAuthApiTestHelper::ACCEPT_APPLICATION_JSON,
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $data = ApiEnvelopeHelper::successData($this->client->getResponse()->getContent());
        self::assertIsArray($data);
        self::assertSame('Updated Genre Name', $data['name'] ?? null);
        self::assertSame($newSlug, $data['slug'] ?? null);
    }

    public function testDeleteUnusedGenreReturns204(): void
    {
        self::assertNotNull($this->em);
        $orphan = (new Genre())
            ->setName('Delete Me Genre')
            ->setSlug('delete-me-genre-'.bin2hex(random_bytes(4)));
        $this->em->persist($orphan);
        $this->em->flush();
        $orphanId = (int) $orphan->getId();

        try {
            $token = $this->getModeratorBearerToken();
            OAuthApiTestHelper::jsonRequest($this->client, 'DELETE', '/api/v1/genres/'.$orphanId, null, $token);

            self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        } finally {
            if ($this->em !== null) {
                $still = $this->em->find(Genre::class, $orphanId);
                if ($still !== null) {
                    $this->em->remove($still);
                    $this->em->flush();
                }
            }
        }
    }

    public function testDeleteGenreInUseReturns409(): void
    {
        self::assertNotNull($this->em);
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);

        $genre = (new Genre())
            ->setName('Genre With Album')
            ->setSlug('genre-with-album-'.bin2hex(random_bytes(4)));
        $owner = (new User())
            ->setEmail('genre-409-owner-'.uniqid('', true).'@example.com')
            ->setUsername('genre409owner_'.uniqid('', true));
        $owner->setPassword($hasher->hashPassword($owner, 'pw12345678'));
        $album = (new Album())
            ->setTitle('Holds Genre')
            ->setArtist('Artist')
            ->setGenre($genre)
            ->setUser($owner);

        $this->em->persist($genre);
        $this->em->persist($owner);
        $this->em->persist($album);
        $this->em->flush();
        $genreId = (int) $genre->getId();
        $albumId = (int) $album->getId();
        $ownerId = (int) $owner->getId();

        try {
            $token = $this->getModeratorBearerToken();
            OAuthApiTestHelper::jsonRequest($this->client, 'DELETE', '/api/v1/genres/'.$genreId, null, $token);

            self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
            $decoded = ApiEnvelopeHelper::assertClientOrServerError(
                $this->client->getResponse()->getContent(),
                Response::HTTP_CONFLICT,
            );
            self::assertStringContainsStringIgnoringCase('cannot delete', (string) ($decoded['message'] ?? ''));
        } finally {
            $alb = $this->em->find(Album::class, $albumId);
            if ($alb !== null) {
                $this->em->remove($alb);
            }
            $u = $this->em->find(User::class, $ownerId);
            if ($u !== null) {
                $this->em->remove($u);
            }
            $g = $this->em->find(Genre::class, $genreId);
            if ($g !== null) {
                $this->em->remove($g);
            }
            $this->em->flush();
        }
    }

    public function testNonModeratorCreateReturns403(): void
    {
        self::assertNotNull($this->em);
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);

        $plain = (new User())
            ->setEmail('genre-plain-'.uniqid('', true).'@example.com')
            ->setUsername('genreplain_'.uniqid('', true));
        $plain->setPassword($hasher->hashPassword($plain, 'plainpass1'));
        $this->em->persist($plain);
        $this->em->flush();
        $plainId = (int) $plain->getId();

        try {
            $token = OAuthApiTestHelper::requestPasswordGrantToken($this->client, (string) $plain->getUsername(), 'plainpass1');

            OAuthApiTestHelper::jsonRequest($this->client, 'POST', '/api/v1/genres', [
                'name' => 'Should Fail',
                'slug' => 'should-fail-'.bin2hex(random_bytes(3)),
            ], $token);

            self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        } finally {
            $managed = $this->em->find(User::class, $plainId);
            if ($managed !== null) {
                foreach ($this->em->getRepository(OAuthAccessToken::class)->findBy(['user' => $managed]) as $t) {
                    $this->em->remove($t);
                }
                foreach ($this->em->getRepository(OAuthRefreshToken::class)->findBy(['user' => $managed]) as $t) {
                    $this->em->remove($t);
                }
                $this->em->remove($managed);
                $this->em->flush();
            }
        }
    }

    public function testUnauthenticatedCreateReturns401(): void
    {
        OAuthApiTestHelper::jsonRequest($this->client, 'POST', '/api/v1/genres', [
            'name' => 'X',
            'slug' => 'x-slug-'.bin2hex(random_bytes(2)),
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }
}
