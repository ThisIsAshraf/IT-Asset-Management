<?php

declare(strict_types=1);

namespace App\Services;

final class OAuthService
{
    /**
     * Check whether a provider toggle is enabled in system_settings.
     */
    public static function isEnabled(string $provider): bool
    {
        return match ($provider) {
            'google'    => setting('sso_google_enabled', '0') === '1',
            'microsoft' => setting('sso_microsoft_enabled', '0') === '1',
            default     => false,
        };
    }

    /**
     * Check whether Client ID & Secret are configured for a provider.
     */
    public static function isConfigured(string $provider): bool
    {
        if ($provider === 'google') {
            return trim((string)setting('sso_google_client_id', '')) !== ''
                && trim((string)setting('sso_google_client_secret', '')) !== '';
        }
        if ($provider === 'microsoft') {
            return trim((string)setting('sso_ms_client_id', '')) !== ''
                && trim((string)setting('sso_ms_client_secret', '')) !== '';
        }
        return false;
    }

    /**
     * Exact callback URL to register in Google Cloud Console / Microsoft Entra ID.
     */
    public static function getRedirectUri(string $provider): string
    {
        $base = rtrim(APP_URL, '/');
        return $base . '/?page=oauth-callback&provider=' . urlencode($provider);
    }

    /**
     * Build the external authorization URL and store a single-use CSRF state token in session.
     */
    public static function getAuthorizationUrl(string $provider): string
    {
        if (!self::isEnabled($provider)) {
            throw new \RuntimeException(ucfirst($provider) . ' sign-in is currently disabled by the administrator.');
        }
        if (!self::isConfigured($provider)) {
            throw new \RuntimeException(ucfirst($provider) . ' OAuth Client ID and Secret have not been configured yet in Site Settings.');
        }

        $state = bin2hex(random_bytes(24));
        $_SESSION['_oauth_state']    = $state;
        $_SESSION['_oauth_provider'] = $provider;

        $redirectUri = self::getRedirectUri($provider);

        if ($provider === 'google') {
            $params = [
                'client_id'     => trim((string)setting('sso_google_client_id', '')),
                'redirect_uri'  => $redirectUri,
                'response_type' => 'code',
                'scope'         => 'openid email profile',
                'state'         => $state,
                'prompt'        => 'select_account',
            ];
            return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params);
        }

        if ($provider === 'microsoft') {
            // 'common' supports both personal Microsoft accounts (Outlook/Hotmail/Live) and Microsoft 365 accounts
            $tenant = trim((string)setting('sso_ms_tenant_id', '')) ?: 'common';
            $params = [
                'client_id'     => trim((string)setting('sso_ms_client_id', '')),
                'redirect_uri'  => $redirectUri,
                'response_type' => 'code',
                'scope'         => 'openid email profile User.Read',
                'state'         => $state,
                'prompt'        => 'select_account',
            ];
            return 'https://login.microsoftonline.com/' . rawurlencode($tenant) . '/oauth2/v2.0/authorize?' . http_build_query($params);
        }

        throw new \RuntimeException('Unsupported OAuth provider.');
    }

    /**
     * Exchange authorization code for an access token and return verified user profile ['email', 'name', 'sub'].
     */
    public static function handleCallback(string $provider, string $code, string $state): array
    {
        $expectedState    = (string)($_SESSION['_oauth_state'] ?? '');
        $expectedProvider = (string)($_SESSION['_oauth_provider'] ?? '');
        unset($_SESSION['_oauth_state'], $_SESSION['_oauth_provider']);

        if ($expectedState === '' || !hash_equals($expectedState, $state) || $expectedProvider !== $provider) {
            throw new \RuntimeException('Invalid or expired OAuth security state. Please try signing in again.');
        }

        $redirectUri = self::getRedirectUri($provider);

        if ($provider === 'google') {
            $tokenResp = self::httpPostForm('https://oauth2.googleapis.com/token', [
                'code'          => $code,
                'client_id'     => trim((string)setting('sso_google_client_id', '')),
                'client_secret' => trim((string)setting('sso_google_client_secret', '')),
                'redirect_uri'  => $redirectUri,
                'grant_type'    => 'authorization_code',
            ]);

            $accessToken = (string)($tokenResp['access_token'] ?? '');
            if ($accessToken === '') {
                throw new \RuntimeException('Google token exchange failed: ' . ($tokenResp['error_description'] ?? $tokenResp['error'] ?? 'Unknown error'));
            }

            $userInfo = self::httpGetJson('https://openidconnect.googleapis.com/v1/userinfo', $accessToken);
            $email    = strtolower(trim((string)($userInfo['email'] ?? '')));
            if ($email === '') {
                throw new \RuntimeException('Google account did not return a verified email address.');
            }
            $verified = $userInfo['email_verified'] ?? false;
            if (!($verified === true || $verified === 'true' || $verified === 1 || $verified === '1')) {
                throw new \RuntimeException('Google account email address is not verified.');
            }
            if (!sso_domain_allowed($email, (string)($userInfo['hd'] ?? ''))) {
                throw new \RuntimeException('Only organization Google Workspace accounts can sign in.');
            }

            return [
                'email' => $email,
                'name'  => trim((string)($userInfo['name'] ?? $email)),
                'sub'   => (string)($userInfo['sub'] ?? ''),
            ];
        }

        if ($provider === 'microsoft') {
            $tenant    = trim((string)setting('sso_ms_tenant_id', '')) ?: 'common';
            $tokenResp = self::httpPostForm('https://login.microsoftonline.com/' . rawurlencode($tenant) . '/oauth2/v2.0/token', [
                'code'          => $code,
                'client_id'     => trim((string)setting('sso_ms_client_id', '')),
                'client_secret' => trim((string)setting('sso_ms_client_secret', '')),
                'redirect_uri'  => $redirectUri,
                'grant_type'    => 'authorization_code',
            ]);

            $accessToken = (string)($tokenResp['access_token'] ?? '');
            if ($accessToken === '') {
                throw new \RuntimeException('Microsoft token exchange failed: ' . ($tokenResp['error_description'] ?? $tokenResp['error'] ?? 'Unknown error'));
            }

            $profile = self::httpGetJson('https://graph.microsoft.com/v1.0/me', $accessToken);
            $email   = strtolower(trim((string)($profile['mail'] ?? $profile['userPrincipalName'] ?? '')));
            if ($email === '') {
                throw new \RuntimeException('Microsoft account did not return an email address.');
            }

            return [
                'email' => $email,
                'name'  => trim((string)($profile['displayName'] ?? $email)),
                'sub'   => (string)($profile['id'] ?? ''),
            ];
        }

        throw new \RuntimeException('Unsupported OAuth provider.');
    }

    private static function httpPostForm(string $url, array $fields): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query($fields),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_HTTPHEADER     => ['Accept: application/json', 'Content-Type: application/x-www-form-urlencoded'],
        ]);
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            throw new \RuntimeException('OAuth network error: ' . $err);
        }
        return json_decode($raw, true) ?: [];
    }

    private static function httpGetJson(string $url, string $bearerToken): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_HTTPHEADER     => ['Accept: application/json', 'Authorization: Bearer ' . $bearerToken],
        ]);
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            throw new \RuntimeException('OAuth profile fetch error: ' . $err);
        }
        return json_decode($raw, true) ?: [];
    }
}
