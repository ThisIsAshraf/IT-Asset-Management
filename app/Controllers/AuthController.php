<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth;
use App\Services\OAuthService;

/**
 * AuthController
 *
 * Manages user authentication, white-label login screen rendering,
 * Google & Microsoft OAuth SSO (restricted to Super Admin pre-approved active users),
 * session establishment with audit trail logging, and secure logout.
 */
final class AuthController extends BaseController
{
    /**
     * Render the corporate sign-in portal (?page=login via GET).
     */
    public static function showLogin(): void
    {
        if (Auth::check()) {
            redirect(url('dashboard'));
        }

        $appName    = setting('app_name', 'NSG IT Assets');
        $appLogo    = setting('app_logo', '');
        $sidebarBg  = setting('sidebar_bg', '#0f172a');
        $headline   = setting('login_headline', 'Enterprise Asset Intelligence');
        $subtitle   = setting('login_subtitle', 'Secure lifecycle tracking, hardware custody, and audit compliance for Noor Staffing Group.');
        $footerNote = setting('login_footer', 'Authorized Personnel Only. All activities are monitored and logged.');

        $googleEnabled = OAuthService::isEnabled('google');
        $msEnabled     = OAuthService::isEnabled('microsoft');

        $logoFsPath = rtrim(ROOT_PATH, '/\\') . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . ltrim($appLogo ?? '', '/\\');
        $hasLogo    = (!empty($appLogo) && file_exists($logoFsPath));

        require ROOT_PATH . '/app/Views/auth/login.php';
    }

    /**
     * Initiate OAuth 2.0 redirect to Google or Microsoft (?page=oauth-login&provider=...).
     */
    public static function oauthRedirect(): void
    {
        $provider = trim((string)($_GET['provider'] ?? ''));

        try {
            $authUrl = OAuthService::getAuthorizationUrl($provider);
            header('Location: ' . $authUrl);
            exit;
        } catch (\Throwable $e) {
            flash('warning', $e->getMessage());
            redirect(url('login'));
        }
    }

    /**
     * Handle OAuth 2.0 callback (?page=oauth-callback&provider=...).
     * Grants login ONLY if the verified Google/Microsoft email is pre-registered & active in `users`.
     */
    public static function oauthCallback(): void
    {
        $provider = trim((string)($_GET['provider'] ?? ''));
        $error    = trim((string)($_GET['error'] ?? ''));

        if ($error !== '') {
            $desc = trim((string)($_GET['error_description'] ?? $error));
            flash('danger', ucfirst($provider) . ' sign-in cancelled or denied: ' . $desc);
            redirect(url('login'));
            return;
        }

        $code  = trim((string)($_GET['code'] ?? ''));
        $state = trim((string)($_GET['state'] ?? ''));

        if ($code === '' || $state === '') {
            flash('danger', 'Incomplete OAuth response received.');
            redirect(url('login'));
            return;
        }

        try {
            $profile = OAuthService::handleCallback($provider, $code, $state);
            $email   = $profile['email'];
            $user    = Auth::loginByVerifiedEmail($email, strtolower($provider));

            if (!$user) {
                audit('sso_login_denied', 'user', null, [
                    'provider' => $provider,
                    'email'    => $email,
                    'reason'   => 'Email not pre-approved or account disabled by Super Admin',
                ]);
                flash('danger', "Access denied for {$email}. Your email must first be added and enabled by a Super Admin in the Users panel.");
                redirect(url('login'));
                return;
            }

            audit('sso_login', 'user', (int)$user['id'], [
                'provider' => $provider,
                'email'    => $email,
            ]);
            flash('success', 'Signed in via ' . ucfirst($provider) . ' as ' . htmlspecialchars((string)$user['name']) . '!');
            redirect(url('dashboard'));
        } catch (\Throwable $e) {
            flash('danger', ucfirst($provider) . ' authentication failed: ' . $e->getMessage());
            redirect(url('login'));
        }
    }

    /**
     * Process sign-in form submission (?page=login via POST).
     */
    public static function login(): void
    {
        if (!password_login_enabled()) {
            audit('password_login_blocked', 'user', null, ['email' => trim((string)($_POST['email'] ?? ''))]);
            flash('danger', 'Password sign-in is disabled. Please use Continue with Google.');
            redirect(url('login'));
            return;
        }

        $email    = trim((string)($_POST['email'] ?? ''));
        $password = (string)($_POST['password'] ?? '');

        if ($email === '' || $password === '') {
            flash('danger', 'Please enter both your email and password.');
            redirect(url('login'));
            return;
        }

        if (Auth::login($email, $password)) {
            $user = Auth::user();
            if (function_exists('audit')) {
                audit('login', 'user', (int)$user['id'], ['email' => $email]);
            }
            flash('success', 'Welcome back, ' . htmlspecialchars((string)$user['name']) . '!');
            redirect(url('dashboard'));
            return;
        }

        flash('danger', 'Invalid email address or password.');
        redirect(url('login'));
    }

    /**
     * Destroy active session and redirect to the login portal (?page=logout).
     */
    public static function logout(): void
    {
        self::requireAuth();
        Auth::logout();
        redirect(url('login'));
    }
}
