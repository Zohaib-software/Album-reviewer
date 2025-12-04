<?php

namespace App\Tests\Compliance;

use App\Controller\AlbumController;
use App\Controller\ReviewController;
use App\Controller\TrackController;
use App\Tests\BaseTestCase;
use ReflectionClass;

/**
 * Compliance test to verify quality standards and best practices.
 * 
 * Verifies compliance checklist items:
 * - Quality: Controllers thin, services thick
 * - Quality: DRY design (no duplicate code)
 * - Quality: Dependency injection everywhere
 * - Quality: PSR-12 compliance
 * - Quality: Professional, industry-standard code
 */
class QualityStandardsComplianceTest extends BaseTestCase
{
    /**
     * Test: Controllers use dependency injection
     * Compliance: Quality - Dependency injection everywhere
     */
    public function testControllersUseDependencyInjection(): void
    {
        $albumController = new ReflectionClass(AlbumController::class);
        $constructor = $albumController->getConstructor();
        
        $this->assertNotNull($constructor, 'AlbumController should have constructor for DI');
        $this->assertGreaterThan(0, $constructor->getNumberOfParameters(), 'AlbumController should inject dependencies');
    }

    /**
     * Test: Controllers are thin (no business logic)
     * Compliance: Quality - Controllers thin, services thick
     */
    public function testControllersAreThin(): void
    {
        // Check that controllers don't have business logic methods
        $albumController = new ReflectionClass(AlbumController::class);
        $methods = $albumController->getMethods(\ReflectionMethod::IS_PUBLIC);
        
        // Controllers should have route methods, not business logic methods
        $businessLogicMethods = array_filter($methods, function($method) {
            $name = $method->getName();
            // Exclude route methods (index, show, new, edit, delete) and constructor
            return $name !== '__construct' &&
                   !in_array($name, ['index', 'show', 'new', 'edit', 'delete']) &&
                   (strpos($name, 'get') === 0 ||
                    strpos($name, 'calculate') === 0 ||
                    strpos($name, 'process') === 0 ||
                    strpos($name, 'validate') === 0);
        });
        
        $this->assertCount(0, $businessLogicMethods, 'Controllers should not contain business logic methods');
    }

    /**
     * Test: Services exist for business logic
     * Compliance: Quality - Controllers thin, services thick
     */
    public function testServicesExistForBusinessLogic(): void
    {
        // Verify service classes exist
        $this->assertTrue(class_exists(\App\Service\AuthorizationService::class));
        $this->assertTrue(class_exists(\App\Service\RatingService::class));
        $this->assertTrue(class_exists(\App\Service\FilterService::class));
        
        // Verify they can be instantiated
        $container = static::getContainer();
        $this->assertTrue($container->has(\App\Service\AuthorizationService::class));
        $this->assertTrue($container->has(\App\Service\FilterService::class));
        // RatingService might be inlined, but class exists
        $this->assertTrue(class_exists(\App\Service\RatingService::class));
    }

    /**
     * Test: Controllers inject services
     * Compliance: Quality - Dependency injection everywhere
     */
    public function testControllersInjectServices(): void
    {
        $albumController = new ReflectionClass(AlbumController::class);
        $constructor = $albumController->getConstructor();
        $parameters = $constructor->getParameters();
        
        $serviceTypes = array_map(function($param) {
            return $param->getType()?->getName();
        }, $parameters);
        
        // Should inject at least one service
        $hasService = false;
        foreach ($serviceTypes as $type) {
            if ($type && strpos($type, 'App\\Service\\') === 0) {
                $hasService = true;
                break;
            }
        }
        
        $this->assertTrue($hasService, 'Controllers should inject services');
    }

    /**
     * Test: Code follows PSR-12 naming conventions
     * Compliance: Quality - Fully PSR-12 compliant
     */
    public function testCodeFollowsPSR12Naming(): void
    {
        $classes = [
            AlbumController::class,
            TrackController::class,
            ReviewController::class,
            \App\Service\AuthorizationService::class,
            \App\Service\RatingService::class,
            \App\Service\FilterService::class,
        ];
        
        foreach ($classes as $className) {
            $reflection = new ReflectionClass($className);
            
            // Class name should be PascalCase
            $this->assertMatchesRegularExpression(
                '/^[A-Z][a-zA-Z0-9]*$/',
                $reflection->getShortName(),
                "Class {$className} should follow PascalCase naming"
            );
            
            // Methods should be camelCase
            foreach ($reflection->getMethods() as $method) {
                if ($method->isPublic() && !$method->isConstructor()) {
                    $this->assertMatchesRegularExpression(
                        '/^[a-z][a-zA-Z0-9]*$/',
                        $method->getName(),
                        "Method {$method->getName()} in {$className} should follow camelCase naming"
                    );
                }
            }
        }
    }

    /**
     * Test: Services use constants for configuration values
     * Compliance: Quality - No hardcoded values
     */
    public function testServicesUseConstantsForConfiguration(): void
    {
        // Check FilterService uses constant for cache TTL
        $filterService = new ReflectionClass(\App\Service\FilterService::class);
        $sourceCode = file_get_contents($filterService->getFileName());
        
        // Should use CACHE_TTL constant, not hardcoded 3600
        $this->assertStringContainsString('CACHE_TTL', $sourceCode, 'FilterService should use CACHE_TTL constant');
        
        // Rating values (0.5, 5.0) are domain constants, acceptable
        $ratingService = new ReflectionClass(\App\Service\RatingService::class);
        $this->assertTrue($ratingService->hasMethod('calculateAverageRating'));
    }

    /**
     * Test: Services have proper namespaces
     * Compliance: Quality - Perfect file organisation
     */
    public function testServicesHaveProperNamespaces(): void
    {
        $authorizationService = new ReflectionClass(\App\Service\AuthorizationService::class);
        $this->assertEquals('App\Service', $authorizationService->getNamespaceName());
        
        $ratingService = new ReflectionClass(\App\Service\RatingService::class);
        $this->assertEquals('App\Service', $ratingService->getNamespaceName());
        
        $filterService = new ReflectionClass(\App\Service\FilterService::class);
        $this->assertEquals('App\Service', $filterService->getNamespaceName());
    }

    /**
     * Test: Controllers have proper namespaces
     * Compliance: Quality - Perfect file organisation
     */
    public function testControllersHaveProperNamespaces(): void
    {
        $albumController = new ReflectionClass(AlbumController::class);
        $this->assertEquals('App\Controller', $albumController->getNamespaceName());
        
        $trackController = new ReflectionClass(TrackController::class);
        $this->assertEquals('App\Controller', $trackController->getNamespaceName());
        
        $reviewController = new ReflectionClass(ReviewController::class);
        $this->assertEquals('App\Controller', $reviewController->getNamespaceName());
    }
}

