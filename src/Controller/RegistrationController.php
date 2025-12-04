<?php

namespace App\Controller;

use App\Entity\User;
use App\Form\RegistrationFormType;
use App\Repository\UserRepository;
use App\Security\LoginAuthenticator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\RateLimiter;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

class RegistrationController extends AbstractController
{
    #[Route('/register', name: 'app_register')]
    #[RateLimiter(name: 'registration')]
    public function register(Request $request, UserPasswordHasherInterface $userPasswordHasher, Security $security, EntityManagerInterface $entityManager, UserRepository $userRepository): Response
    {
        $user = new User();
        $session = $request->getSession();
        $savedEmail = $session->get('registration_email');
        if ($savedEmail) {
            $user->setEmail($savedEmail);
            $session->remove('registration_email');
        }
        
        $form = $this->createForm(RegistrationFormType::class, $user);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            if (!$form->isValid()) {
                $emailError = $form->get('email')->getErrors();
                foreach ($emailError as $error) {
                    if (str_contains($error->getMessage(), 'already an account')) {
                        $this->addFlash('info', 'There is already an account associated with this email. Please login instead.');
                        return $this->redirectToRoute('app_login');
                    }
                }

                $usernameError = $form->get('username')->getErrors();
                if (count($usernameError) > 0) {
                    foreach ($usernameError as $error) {
                        if (str_contains($error->getMessage(), 'already taken')) {
                            $this->addFlash('error', 'This username is already taken.');
                            break;
                        }
                    }
                    $session->set('registration_email', $form->get('email')->getData());
                    return $this->redirectToRoute('app_register');
                }
            }

            if ($form->isValid()) {
                $username = $user->getUsername();
                
                if (!$username) {
                    $username = $this->generateUsernameFromEmail($user->getEmail(), $userRepository);
                    $user->setUsername($username);
                }

                $plainPassword = $form->get('plainPassword')->getData();
                $user->setPassword($userPasswordHasher->hashPassword($user, $plainPassword));

                $entityManager->persist($user);
                $entityManager->flush();

                return $security->login($user, LoginAuthenticator::class, 'main');
            }
        }

        return $this->render('registration/register.html.twig', [
            'registrationForm' => $form,
        ]);
    }

    private function generateUsernameFromEmail(string $email, UserRepository $userRepository): string
    {
        $base = strtolower(explode('@', $email)[0]);
        $base = preg_replace('/[^a-z0-9_-]/', '', $base);
        
        if (strlen($base) < 3) {
            $base = 'user' . $base;
        }
        
        if (strlen($base) > 27) {
            $base = substr($base, 0, 27);
        }

        $username = $base;
        $counter = 1;

        while ($userRepository->findOneByUsername($username)) {
            $suffix = (string)$counter;
            $maxLength = 30 - strlen($suffix);
            $username = substr($base, 0, $maxLength) . $suffix;
            $counter++;
        }

        return $username;
    }
}
