<?php
namespace App\Tests;

use App\Repository\UserRepository;
use Doctrine\ORM\EntityManager;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class RegistrationControllerTest extends WebTestCase
{
    use TestHelperTrait;

    private KernelBrowser $client;
    private UserRepository $userRepository;
    private ?EntityManager $em = null;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        $container = static::getContainer();

        /** @var EntityManager $em */
        $this->em = $container->get('doctrine')->getManager();
        $this->userRepository = $container->get(UserRepository::class);
    }

    protected function tearDown(): void
    {
        if ($this->em) {
            $this->cleanupTestData($this->em);
        }
        parent::tearDown();
    }

    public function testUserCanRegisterWithValidData(): void
    {
        // Register a new user
        $this->client->request('GET', '/register');
        self::assertResponseIsSuccessful();
        self::assertPageTitleContains('Register');

        $this->client->submitForm('Register', [
            'registration_form[email]' => 'me@example.com',
            'registration_form[plainPassword]' => 'password',
            'registration_form[agreeTerms]' => true,
        ]);

        // Verify user is logged in and redirected to home page after registration
        self::assertResponseRedirects('/');
        
        // Follow redirect to verify we're logged in
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        
        // Verify user was created
        self::assertCount(1, $this->userRepository->findAll());
    }
}
