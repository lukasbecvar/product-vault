<?php

namespace App\Manager;

use App\Util\AppUtil;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Class AuthManager
 *
 * Manager for user authentication and authorization system
 *
 * @package App\Manager
 */
class AuthManager
{
    private AppUtil $appUtil;
    private LogManager $logManager;
    private CacheManager $cacheManager;
    private ErrorManager $errorManager;

    public function __construct(
        AppUtil $appUtil,
        LogManager $logManager,
        CacheManager $cacheManager,
        ErrorManager $errorManager,
    ) {
        $this->appUtil = $appUtil;
        $this->logManager = $logManager;
        $this->cacheManager = $cacheManager;
        $this->errorManager = $errorManager;
    }

    /**
     * Get auth token from request
     *
     * @param Request $request The request object
     *
     * @return string The auth token
     */
    public function getAuthTokenFromRequest(Request $request): ?string
    {
        return $request->headers->get('Authorization');
    }

    /**
     * Logout user from system (blacklist auth token)
     *
     * @param string $authToken The auth token
     * @param Security $security The security object
     *
     * @return void
     */
    public function logout(string $authToken, Security $security)
    {
        // get user
        $user = $security->getUser();

        // check if user is set
        if ($user == null) {
            $this->errorManager->handleError(
                message: 'Error to get user by auth token',
                code: JsonResponse::HTTP_UNAUTHORIZED
            );
        }

        // get user identifier
        $userIdentifier = $user->getUserIdentifier();

        // invalidate token
        $this->blacklistToken($authToken);

        // log event logout
        $this->logManager->saveLog(
            name: 'authenticator',
            message: 'User: ' . $userIdentifier . ' logged out',
            level: LogManager::LEVEL_INFO
        );
    }

    /**
     * Get cache key for blacklisted token (independent on auth scheme format and token signature encoding)
     *
     * @param string $authToken The auth token or authorization header value
     *
     * @return string The cache key
     */
    private function getBlacklistKey(string $authToken): string
    {
        // remove auth scheme from token
        $token = preg_replace('/^\s*bearer\s+/i', '', $authToken) ?? $authToken;
        $token = trim($token);

        // remove signature (same signature can be encoded to multiple base64 strings)
        $parts = explode('.', $token);
        if (count($parts) === 3) {
            $token = $parts[0] . '.' . $parts[1];
        }

        return 'blacklisted-token:' . hash('sha256', $token);
    }

    /**
     * Blacklist auth token
     *
     * @param string $authToken The auth token to blacklist
     *
     * @return void
     */
    public function blacklistToken(string $authToken): void
    {
        $this->cacheManager->saveCacheValue(
            key: $this->getBlacklistKey($authToken),
            value: 'blacklisted',
            expirationTTL: (int) $this->appUtil->getEnvValue('JWT_TOKEN_TTL')
        );
    }

    /**
     * Invalidate all user tokens issued before now (for example after password change)
     *
     * @param string $userIdentifier The user identifier (email)
     *
     * @return void
     */
    public function invalidateUserTokens(string $userIdentifier): void
    {
        $this->cacheManager->saveCacheValue(
            key: 'tokens-invalid-before:' . $userIdentifier,
            value: (string) time(),
            expirationTTL: (int) $this->appUtil->getEnvValue('JWT_TOKEN_TTL')
        );
    }

    /**
     * Check if token was issued before user tokens invalidation
     *
     * @param string $authToken The auth token to check
     *
     * @return bool True if token is invalidated, false otherwise
     */
    public function isTokenInvalidated(string $authToken): bool
    {
        // get token payload (token signature is already verified by firewall)
        $payload = explode('.', $authToken)[1] ?? '';
        $payload = json_decode((string) base64_decode(strtr($payload, '-_', '+/')), true);

        // check if payload contains required data
        if (!is_array($payload) || !is_string($payload['username'] ?? null) || !is_int($payload['iat'] ?? null)) {
            return false;
        }

        // get time of last user tokens invalidation
        $invalidBefore = $this->cacheManager->getCacheValue('tokens-invalid-before:' . $payload['username']);

        return $invalidBefore !== null && $payload['iat'] < (int) $invalidBefore;
    }

    /**
     * Check if auth token is blacklisted
     *
     * @param string $authToken The auth token to check
     *
     * @return bool True if token is blacklisted, false otherwise
     */
    public function isTokenBlacklisted(string $authToken): bool
    {
        $key = $this->getBlacklistKey($authToken);

        // check if token is blacklisted
        if (!$this->cacheManager->checkIsCacheValueExists($key)) {
            return false;
        }

        // get blacklisted token from cache
        $value = $this->cacheManager->getCacheValue($key);

        // return true if token is blacklisted
        return $value === 'blacklisted';
    }
}
