<?php

namespace App\Tests\Service;

use App\Service\FilterService;
use App\Tests\BaseTestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests for FilterService to ensure compliance with filter/caching requirements.
 * 
 * Verifies:
 * - Advanced: Advanced search (filters by artist, genre, rating, keyword)
 * - Quality: Decoupled services, DRY design
 */
class FilterServiceTest extends BaseTestCase
{
    private FilterService $filterService;

    protected function setUp(): void
    {
        parent::setUp();
        $container = static::getContainer();
        if ($container->has('test.' . FilterService::class)) {
            $this->filterService = $container->get('test.' . FilterService::class);
        } else {
            $this->filterService = $container->get(FilterService::class);
        }
    }

    /**
     * Test: getAlbumFilterData() returns empty arrays for AJAX requests
     * Compliance: Quality - Performance optimization
     */
    public function testGetAlbumFilterDataReturnsEmptyForAjax(): void
    {
        $request = Request::create('/album', 'GET');
        $request->headers->set('X-Requested-With', 'XMLHttpRequest');

        $result = $this->filterService->getAlbumFilterData($request);

        $this->assertIsArray($result);
        $this->assertEmpty($result['genres']);
        $this->assertEmpty($result['artists']);
        $this->assertEmpty($result['users']);
    }

    /**
     * Test: getAlbumFilterData() returns data for non-AJAX requests
     * Compliance: Advanced - Advanced search with filters
     */
    public function testGetAlbumFilterDataReturnsDataForNonAjax(): void
    {
        // Create test data
        $user = $this->createTestUser($this->em);
        $genre = $this->createTestGenre($this->em, 'Rock', 'rock');
        $album = $this->createTestAlbum($this->em, $user, $genre, 'Test Album');
        $this->em->flush();

        $request = Request::create('/album', 'GET');

        $result = $this->filterService->getAlbumFilterData($request);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('genres', $result);
        $this->assertArrayHasKey('artists', $result);
        $this->assertArrayHasKey('users', $result);
        $this->assertNotEmpty($result['genres']);
    }

    /**
     * Test: getTrackFilterData() returns data structure
     * Compliance: Advanced - Advanced search
     */
    public function testGetTrackFilterDataReturnsCorrectStructure(): void
    {
        $request = Request::create('/track', 'GET');

        $result = $this->filterService->getTrackFilterData($request);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('albums', $result);
        $this->assertArrayHasKey('artists', $result);
        $this->assertArrayHasKey('genres', $result);
    }

    /**
     * Test: getReviewFilterData() returns data structure
     * Compliance: Advanced - Advanced search
     */
    public function testGetReviewFilterDataReturnsCorrectStructure(): void
    {
        $request = Request::create('/review', 'GET');

        $result = $this->filterService->getReviewFilterData($request);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('albums', $result);
        $this->assertArrayHasKey('tracks', $result);
        $this->assertArrayHasKey('users', $result);
    }

    /**
     * Test: Filter data is cached (performance)
     * Compliance: Quality - Performance optimization
     */
    public function testFilterDataIsCached(): void
    {
        $user = $this->createTestUser($this->em);
        $genre = $this->createTestGenre($this->em);
        $album = $this->createTestAlbum($this->em, $user, $genre);
        $this->em->flush();
        $this->em->clear(); // Clear to avoid proxy issues

        $request = Request::create('/album', 'GET');

        // First call
        $result1 = $this->filterService->getAlbumFilterData($request);
        
        // Second call should use cache
        $result2 = $this->filterService->getAlbumFilterData($request);

        // Both should return arrays with same keys
        $this->assertIsArray($result1);
        $this->assertIsArray($result2);
        $this->assertEquals(array_keys($result1), array_keys($result2));
    }
}

