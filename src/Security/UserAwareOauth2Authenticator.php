<?php

declare(strict_types=1);

namespace App\Security;

use FOS\OAuthServerBundle\Model\AccessToken;
use FOS\OAuthServerBundle\Security\Authenticator\Oauth2Authenticator;
use FOS\OAuthServerBundle\Security\Authenticator\Passport\Badge\AccessTokenBadge;
use OAuth2\OAuth2;
use OAuth2\OAuth2AuthenticateException;
use OAuth2\OAuth2ServerException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AccountStatusException;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;

/**
 * Overrides {@see Oauth2Authenticator::authenticate()} so {@see UserBadge} receives the resource
 * owner when the access token is user-bound. The stock implementation passes the OAuth client id.
 *
 * For user-bound tokens, {@see UserBadge} uses a loader that returns the already-verified {@see User}
 * from the access token so the API firewall's `api_user_provider` (username-based) is not asked
 * to resolve `User::getUserIdentifier()` (email) as a username.
 *
 * OAuth `scope` values are mapped to `ROLE_*` strings and merged with the user's roles on the token.
 */
final class UserAwareOauth2Authenticator extends Oauth2Authenticator
{
    /**
     * Verifies the bearer token, applies the user checker for disabled accounts, merges scope into
     * roles, returns {@see SelfValidatingPassport} with {@see AccessTokenBadge}.
     */
    public function authenticate(Request $request): Passport
    {
        try {
            $tokenString = $this->serverService->getBearerToken($request);
            if (null === $tokenString) {
                throw new AuthenticationException('OAuth2 authentication failed: missing access token.');
            }

            /** @var AccessToken $accessToken */
            $accessToken = $this->serverService->verifyAccessToken($tokenString);

            $user = $accessToken->getUser();
            $client = $accessToken->getClient();

            if (null !== $user) {
                try {
                    $this->userChecker->checkPreAuth($user);
                } catch (AccountStatusException $e) {
                    throw new OAuth2AuthenticateException(Response::HTTP_UNAUTHORIZED, OAuth2::TOKEN_TYPE_BEARER, $this->serverService->getVariable(OAuth2::CONFIG_WWW_REALM), 'access_denied', $e->getMessage());
                }
            }

            $roles = (null !== $user) ? $user->getRoles() : [];
            $scope = $accessToken->getScope();

            if (!empty($scope)) {
                foreach (explode(' ', $scope) as $role) {
                    $roles[] = 'ROLE_'.mb_strtoupper($role);
                }
            }

            $roles = array_unique($roles, SORT_REGULAR);

            $accessTokenBadge = new AccessTokenBadge($accessToken, $roles);

            if (null !== $user) {
                $userBadge = new UserBadge(
                    $user->getUserIdentifier(),
                    static fn () => $user,
                );
            } else {
                $userBadge = new UserBadge($client->getUserIdentifier());
            }

            return new SelfValidatingPassport($userBadge, [$accessTokenBadge]);
        } catch (OAuth2ServerException $e) {
            throw new AuthenticationException('OAuth2 authentication failed', 0, $e);
        }
    }
}
