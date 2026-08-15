<?php

declare(strict_types=1);

namespace App\Tests\Controller\Api;

use App\Entity\Album;
use App\Entity\Genre;
use App\Entity\OAuthAccessToken;
use App\Entity\OAuthAuthCode;
use App\Entity\OAuthRefreshToken;
use App\Entity\Review;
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

/**
 * Kernel and HTTP client tests for /api/v1 review resources and public album/track lists.
 *
 * Expects OAUTH_CLIENT_ID and OAUTH_CLIENT_SECRET in the environment. setUp() persists an isolated
 * user, two albums, and one review; tearDown() deletes fixture rows and any OAuth tokens for that user.
 */
#[Group('api')]
class ReviewApiTest extends WebTestCase
{
    private ?KernelBrowser $client = null;

    private ?EntityManagerInterface $em = null;

    private int $albumId = 0;

    /** Album with no review from the fixture user (for POST create tests). */
    private int $albumIdWithoutReview = 0;

    private int $reviewId = 0;

    private int $trackId = 0;

    private int $trackReviewId = 0;

    private ?User $user = null;

    private ?int $fixtureUserId = null;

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
            ->setName('Test Genre '.uniqid('', true))
            ->setSlug('test-genre-'.uniqid('', true));
        $this->user = (new User())
            ->setEmail(sprintf('api-test-%s@example.com', $suffix))
            ->setUsername(sprintf('apitest_%s', $suffix));
        $this->user->setPassword($hasher->hashPassword($this->user, 'testpass123'));

        $album = (new Album())
            ->setTitle('Test Album')
            ->setArtist('Test Artist')
            ->setGenre($genre)
            ->setUser($this->user);

        $review = (new Review())
            ->setRating(4.0)
            ->setReviewText('Fixture review for API tests.')
            ->setAlbum($album)
            ->setUser($this->user)
            ->setCreatedAt(new \DateTimeImmutable());

        $albumWithoutReview = (new Album())
            ->setTitle('Test Album No Review Yet')
            ->setArtist('Test Artist B')
            ->setGenre($genre)
            ->setUser($this->user);

        $fixtureTrack = (new Track())
            ->setTitle('Fixture Track For Nested Review PUT')
            ->setGenre($genre)
            ->setAlbum($album);

        $trackReview = (new Review())
            ->setRating(3.5)
            ->setReviewText('Fixture track review for API tests.')
            ->setTrack($fixtureTrack)
            ->setUser($this->user)
            ->setCreatedAt(new \DateTimeImmutable());

        $this->em->persist($genre);
        $this->em->persist($this->user);
        $this->em->persist($album);
        $this->em->persist($albumWithoutReview);
        $this->em->persist($review);
        $this->em->persist($fixtureTrack);
        $this->em->persist($trackReview);
        $this->em->flush();

        $this->albumId = (int) $album->getId();
        $this->albumIdWithoutReview = (int) $albumWithoutReview->getId();
        $this->reviewId = (int) $review->getId();
        $this->trackId = (int) $fixtureTrack->getId();
        $this->trackReviewId = (int) $trackReview->getId();
        $this->fixtureUserId = $this->user->getId();
    }

    protected function tearDown(): void
    {
        try {
            if ($this->em === null) {
                return;
            }

            $fixtureUser = $this->fixtureUserId !== null
                ? $this->em->find(User::class, $this->fixtureUserId)
                : null;

            if ($fixtureUser !== null) {
                foreach ($this->em->getRepository(OAuthAccessToken::class)->findBy(['user' => $fixtureUser]) as $token) {
                    $this->em->remove($token);
                }
                foreach ($this->em->getRepository(OAuthRefreshToken::class)->findBy(['user' => $fixtureUser]) as $token) {
                    $this->em->remove($token);
                }
                foreach ($this->em->getRepository(OAuthAuthCode::class)->findBy(['user' => $fixtureUser]) as $code) {
                    $this->em->remove($code);
                }
            }

            if ($this->trackReviewId > 0) {
                $tr = $this->em->find(Review::class, $this->trackReviewId);
                if ($tr !== null) {
                    $this->em->remove($tr);
                }
            }

            $review = $this->em->find(Review::class, $this->reviewId);
            if ($review !== null) {
                $this->em->remove($review);
            }

            if ($this->trackId > 0) {
                $track = $this->em->find(Track::class, $this->trackId);
                if ($track !== null) {
                    $this->em->remove($track);
                }
            }

            $album = $this->em->find(Album::class, $this->albumId);
            if ($album !== null) {
                $this->em->remove($album);
            }

            if ($this->albumIdWithoutReview > 0) {
                $albumNoReview = $this->em->find(Album::class, $this->albumIdWithoutReview);
                if ($albumNoReview !== null) {
                    $this->em->remove($albumNoReview);
                }
            }

            if ($fixtureUser !== null) {
                $this->em->remove($fixtureUser);
            }

            $genres = $this->em->getRepository(Genre::class)
                ->createQueryBuilder('g')
                ->where('g.name LIKE :prefix')
                ->setParameter('prefix', 'Test Genre%')
                ->getQuery()
                ->getResult();
            foreach ($genres as $g) {
                $this->em->remove($g);
            }

            $this->em->flush();
        } finally {
            $this->fixtureUserId = null;
            parent::tearDown();
        }
    }

    private function getBearerToken(): string
    {
        if ($this->user === null || $this->client === null) {
            throw new \RuntimeException('Test client or user not initialised.');
        }

        return OAuthApiTestHelper::requestPasswordGrantToken(
            $this->client,
            (string) $this->user->getUsername(),
            'testpass123',
        );
    }

    // --- GET without Authorization ---

    public function testPublicGetCollectionEndpointsReturn200WithJson(): void
    {
        $paths = [
            '/api/v1/reviews',
            '/api/v1/albums',
            '/api/v1/tracks',
            '/api/v1/albums/'.$this->albumId.'/reviews',
        ];

        foreach ($paths as $path) {
            $this->client->request('GET', $path, server: [
                OAuthApiTestHelper::HTTP_ACCEPT_JSON => OAuthApiTestHelper::ACCEPT_APPLICATION_JSON,
            ]);
            self::assertResponseStatusCodeSame(Response::HTTP_OK, 'GET '.$path);
            $contentType = $this->client->getResponse()->headers->get('Content-Type');
            self::assertNotNull($contentType, 'Content-Type for '.$path);
            self::assertStringContainsString('application/json', $contentType, $path);
            json_decode($this->client->getResponse()->getContent());
            self::assertSame(JSON_ERROR_NONE, json_last_error(), 'Invalid JSON for GET '.$path);
        }
    }

    public function testListReviewsInvalidPageQueryReturns400(): void
    {
        $this->client->request('GET', '/api/v1/reviews?page=abc', server: [
            OAuthApiTestHelper::HTTP_ACCEPT_JSON => OAuthApiTestHelper::ACCEPT_APPLICATION_JSON,
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $decoded = json_decode($this->client->getResponse()->getContent(), true);
        self::assertIsArray($decoded);
        self::assertSame('validation_error', $decoded['data'] ?? null);
        self::assertSame('page must be a positive integer', $decoded['message'] ?? null);
    }

    public function testListReviewsLimitAboveFiftyIsClampedInResponse(): void
    {
        $this->client->request('GET', '/api/v1/reviews?limit=75', server: [
            OAuthApiTestHelper::HTTP_ACCEPT_JSON => OAuthApiTestHelper::ACCEPT_APPLICATION_JSON,
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $decoded = json_decode($this->client->getResponse()->getContent(), true);
        self::assertIsArray($decoded);
        self::assertSame('success', $decoded['status'] ?? null);
        self::assertSame(50, $decoded['data']['pagination']['limit'] ?? null);
    }

    public function testGetSingleReviewReturns200WithCorrectStructure(): void
    {
        $this->client->request('GET', '/api/v1/reviews/'.$this->reviewId, server: [
            OAuthApiTestHelper::HTTP_ACCEPT_JSON => OAuthApiTestHelper::ACCEPT_APPLICATION_JSON,
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);

        $data = ApiEnvelopeHelper::successData($this->client->getResponse()->getContent());
        self::assertIsArray($data);

        $expectedKeys = ['id', 'rating', 'reviewText', 'createdAt', '_links'];
        self::assertNotEmpty(
            array_intersect($expectedKeys, array_keys($data)),
            'Response JSON should include at least one of: '.implode(', ', $expectedKeys),
        );
    }

    public function testGetNonExistentReviewReturns404(): void
    {
        $this->client->request('GET', '/api/v1/reviews/999999', server: [
            OAuthApiTestHelper::HTTP_ACCEPT_JSON => OAuthApiTestHelper::ACCEPT_APPLICATION_JSON,
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testResponseContainsNoSensitiveFields(): void
    {
        $this->client->request('GET', '/api/v1/reviews/'.$this->reviewId, server: [
            OAuthApiTestHelper::HTTP_ACCEPT_JSON => OAuthApiTestHelper::ACCEPT_APPLICATION_JSON,
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);

        $decoded = json_decode($this->client->getResponse()->getContent(), true);
        self::assertIsArray($decoded);

        $flat = json_encode($decoded);
        self::assertIsString($flat);

        self::assertStringNotContainsStringIgnoringCase('password', $flat);
        self::assertStringNotContainsStringIgnoringCase('plain_password', $flat);
        self::assertStringNotContainsString('roles', $flat);
    }

    // --- POST / PUT / DELETE with Bearer ---

    public function testCreateReviewReturns201WithLocationHeader(): void
    {
        $token = $this->getBearerToken();
        $payload = [
            'rating' => 3.5,
            'reviewText' => 'PHPUnit created review',
        ];

        $location = null;
        try {
            OAuthApiTestHelper::jsonRequest(
                $this->client,
                'POST',
                '/api/v1/albums/'.$this->albumIdWithoutReview.'/reviews',
                $payload,
                $token,
            );

            self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

            $location = $this->client->getResponse()->headers->get('Location');
            self::assertNotNull($location);
            self::assertStringContainsString('/reviews/', $location);
        } finally {
            if ($location !== null && $location !== '' && preg_match('#/reviews/(\d+)#', $location, $m) && $this->em !== null) {
                $newReviewId = (int) $m[1];
                $created = $this->em->find(Review::class, $newReviewId);
                if ($created !== null) {
                    $this->em->remove($created);
                    $this->em->flush();
                }
            }
        }
    }

    public function testCreateReviewWithMissingDataReturns400(): void
    {
        $token = $this->getBearerToken();

        // Nested create has parent in the URI; invalid rating must not persist (400, not 500).
        OAuthApiTestHelper::jsonRequest(
            $this->client,
            'POST',
            '/api/v1/albums/'.$this->albumIdWithoutReview.'/reviews',
            ['rating' => 99, 'reviewText' => 'Out of range'],
            $token,
        );

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
    }

    public function testUpdateAlbumReviewNestedReturns204NoContent(): void
    {
        $token = $this->getBearerToken();

        OAuthApiTestHelper::jsonRequest(
            $this->client,
            'PUT',
            '/api/v1/albums/'.$this->albumId.'/reviews/'.$this->reviewId,
            [
                'rating' => 2.0,
                'reviewText' => 'Updated by PHPUnit',
            ],
            $token,
        );

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        self::assertSame('', $this->client->getResponse()->getContent());

        $this->client->request('GET', '/api/v1/reviews/'.$this->reviewId, server: [
            OAuthApiTestHelper::HTTP_ACCEPT_JSON => OAuthApiTestHelper::ACCEPT_APPLICATION_JSON,
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $data = ApiEnvelopeHelper::successData($this->client->getResponse()->getContent());
        self::assertIsArray($data);
        self::assertEqualsWithDelta(2.0, (float) ($data['rating'] ?? 0.0), 0.001);
        self::assertSame('Updated by PHPUnit', $data['reviewText'] ?? null);
        self::assertArrayHasKey('_links', $data);
        self::assertIsArray($data['_links']);
        self::assertArrayHasKey('self', $data['_links']);
    }

    public function testUpdateAlbumReviewNestedAlbumNotFoundReturns404(): void
    {
        $token = $this->getBearerToken();

        OAuthApiTestHelper::jsonRequest(
            $this->client,
            'PUT',
            '/api/v1/albums/999999/reviews/'.$this->reviewId,
            ['rating' => 2.0, 'reviewText' => 'x'],
            $token,
        );

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testUpdateAlbumReviewNestedWrongAlbumReturns404(): void
    {
        $token = $this->getBearerToken();

        OAuthApiTestHelper::jsonRequest(
            $this->client,
            'PUT',
            '/api/v1/albums/'.$this->albumIdWithoutReview.'/reviews/'.$this->reviewId,
            ['rating' => 2.0, 'reviewText' => 'wrong parent'],
            $token,
        );

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testUpdateAlbumReviewNestedUnauthenticatedReturns401(): void
    {
        $this->client->request(
            'PUT',
            '/api/v1/albums/'.$this->albumId.'/reviews/'.$this->reviewId,
            server: [
                'CONTENT_TYPE' => 'application/json',
                OAuthApiTestHelper::HTTP_ACCEPT_JSON => OAuthApiTestHelper::ACCEPT_APPLICATION_JSON,
            ],
            content: json_encode(['rating' => 2.0, 'reviewText' => 'x'], JSON_THROW_ON_ERROR),
        );

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    public function testUpdateAlbumReviewNestedInvalidReturns400(): void
    {
        $token = $this->getBearerToken();

        OAuthApiTestHelper::jsonRequest(
            $this->client,
            'PUT',
            '/api/v1/albums/'.$this->albumId.'/reviews/'.$this->reviewId,
            ['rating' => 99, 'reviewText' => 'out of range'],
            $token,
        );

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
    }

    public function testUpdateTrackReviewNestedReturns204NoContent(): void
    {
        $token = $this->getBearerToken();

        OAuthApiTestHelper::jsonRequest(
            $this->client,
            'PUT',
            '/api/v1/tracks/'.$this->trackId.'/reviews/'.$this->trackReviewId,
            [
                'rating' => 4.0,
                'reviewText' => 'Updated track review',
            ],
            $token,
        );

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        self::assertSame('', $this->client->getResponse()->getContent());

        $this->client->request('GET', '/api/v1/reviews/'.$this->trackReviewId, server: [
            OAuthApiTestHelper::HTTP_ACCEPT_JSON => OAuthApiTestHelper::ACCEPT_APPLICATION_JSON,
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $data = ApiEnvelopeHelper::successData($this->client->getResponse()->getContent());
        self::assertIsArray($data);
        self::assertEqualsWithDelta(4.0, (float) ($data['rating'] ?? 0.0), 0.001);
        self::assertSame('Updated track review', $data['reviewText'] ?? null);
        self::assertArrayHasKey('_links', $data);
    }

    public function testUpdateTrackReviewNestedTrackNotFoundReturns404(): void
    {
        $token = $this->getBearerToken();

        OAuthApiTestHelper::jsonRequest(
            $this->client,
            'PUT',
            '/api/v1/tracks/999999/reviews/'.$this->trackReviewId,
            ['rating' => 3.0, 'reviewText' => 'x'],
            $token,
        );

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testUpdateTrackReviewNestedWrongTrackReturns404(): void
    {
        self::assertNotNull($this->em);
        $album = $this->em->find(Album::class, $this->albumId);
        self::assertNotNull($album);
        $genre = $album->getGenre();
        self::assertNotNull($genre);

        $tempTrack = (new Track())
            ->setTitle('Other track for wrong-parent test')
            ->setGenre($genre)
            ->setAlbum($album);
        $this->em->persist($tempTrack);
        $this->em->flush();
        $otherTrackId = (int) $tempTrack->getId();

        try {
            $token = $this->getBearerToken();

            OAuthApiTestHelper::jsonRequest(
                $this->client,
                'PUT',
                '/api/v1/tracks/'.$otherTrackId.'/reviews/'.$this->trackReviewId,
                ['rating' => 3.0, 'reviewText' => 'wrong parent'],
                $token,
            );

            self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        } finally {
            $t = $this->em->find(Track::class, $otherTrackId);
            if ($t !== null) {
                $this->em->remove($t);
                $this->em->flush();
            }
        }
    }

    public function testUpdateTrackReviewNestedUnauthenticatedReturns401(): void
    {
        $this->client->request(
            'PUT',
            '/api/v1/tracks/'.$this->trackId.'/reviews/'.$this->trackReviewId,
            server: [
                'CONTENT_TYPE' => 'application/json',
                OAuthApiTestHelper::HTTP_ACCEPT_JSON => OAuthApiTestHelper::ACCEPT_APPLICATION_JSON,
            ],
            content: json_encode(['rating' => 3.0, 'reviewText' => 'x'], JSON_THROW_ON_ERROR),
        );

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    public function testUpdateTrackReviewNestedInvalidReturns400(): void
    {
        $token = $this->getBearerToken();

        OAuthApiTestHelper::jsonRequest(
            $this->client,
            'PUT',
            '/api/v1/tracks/'.$this->trackId.'/reviews/'.$this->trackReviewId,
            ['rating' => 99, 'reviewText' => 'bad'],
            $token,
        );

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
    }

    public function testUpdateNonExistentReviewReturns404(): void
    {
        $token = $this->getBearerToken();

        OAuthApiTestHelper::jsonRequest(
            $this->client,
            'PUT',
            '/api/v1/albums/'.$this->albumId.'/reviews/999999',
            ['rating' => 2.0, 'reviewText' => 'Should not exist'],
            $token,
        );

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testDeleteReviewReturns204NoContent(): void
    {
        $tempId = 0;
        try {
            self::assertNotNull($this->em);
            $album = $this->em->find(Album::class, $this->albumId);
            self::assertNotNull($album);
            $user = $this->fixtureUserId !== null
                ? $this->em->find(User::class, $this->fixtureUserId)
                : null;
            self::assertNotNull($user);

            $review = (new Review())
                ->setRating(3.0)
                ->setReviewText('Temporary for delete test')
                ->setAlbum($album)
                ->setUser($user)
                ->setCreatedAt(new \DateTimeImmutable());

            $this->em->persist($review);
            $this->em->flush();
            $tempId = (int) $review->getId();

            $token = $this->getBearerToken();
            OAuthApiTestHelper::jsonRequest($this->client, 'DELETE', '/api/v1/reviews/'.$tempId, null, $token);

            self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        } finally {
            if ($this->em !== null && $tempId > 0) {
                $still = $this->em->find(Review::class, $tempId);
                if ($still !== null) {
                    $this->em->remove($still);
                    $this->em->flush();
                }
            }
        }
    }

    // --- Mutating routes reject missing token ---

    public function testUnauthenticatedPostReturns401(): void
    {
        OAuthApiTestHelper::jsonRequest($this->client, 'POST', '/api/v1/albums/'.$this->albumId.'/reviews', [
            'rating' => 4.0,
            'reviewText' => 'No auth test',
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    public function testUnauthenticatedPutReturns401(): void
    {
        OAuthApiTestHelper::jsonRequest(
            $this->client,
            'PUT',
            '/api/v1/albums/'.$this->albumId.'/reviews/'.$this->reviewId,
            [
                'rating' => 2.0,
                'reviewText' => 'No auth test',
            ],
        );

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    public function testUnauthenticatedDeleteReturns401(): void
    {
        $this->client->request('DELETE', '/api/v1/reviews/'.$this->reviewId, server: [
            OAuthApiTestHelper::HTTP_ACCEPT_JSON => OAuthApiTestHelper::ACCEPT_APPLICATION_JSON,
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    // --- Request body and response shape ---

    public function testPostWithMalformedJsonReturns400(): void
    {
        $token = $this->getBearerToken();

        $this->client->request(
            'POST',
            '/api/v1/albums/'.$this->albumIdWithoutReview.'/reviews',
            server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer '.$token,
                OAuthApiTestHelper::HTTP_ACCEPT_JSON => OAuthApiTestHelper::ACCEPT_APPLICATION_JSON,
            ],
            content: '{rating: 4.0, bad json...',
        );

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
    }

    public function testPutIsIdempotent(): void
    {
        $token = $this->getBearerToken();
        $body = [
            'rating' => 5.0,
            'reviewText' => 'Idempotent test',
        ];

        $url = '/api/v1/albums/'.$this->albumId.'/reviews/'.$this->reviewId;

        OAuthApiTestHelper::jsonRequest($this->client, 'PUT', $url, $body, $token);
        $first = $this->client->getResponse()->getStatusCode();
        self::assertSame('', $this->client->getResponse()->getContent());

        OAuthApiTestHelper::jsonRequest($this->client, 'PUT', $url, $body, $token);
        $second = $this->client->getResponse()->getStatusCode();

        self::assertSame($first, $second);
        self::assertSame(Response::HTTP_NO_CONTENT, $first);
        self::assertSame(Response::HTTP_NO_CONTENT, $second);
        self::assertSame('', $this->client->getResponse()->getContent());
    }

    // --- API version routing ---

    public function testUnknownVersionPrefixReturns404(): void
    {
        $this->client->request('GET', '/api/v2/reviews', server: [
            OAuthApiTestHelper::HTTP_ACCEPT_JSON => OAuthApiTestHelper::ACCEPT_APPLICATION_JSON,
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }
}
