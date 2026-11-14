<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth;
use App\OAuthService;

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
?>
        <!DOCTYPE html>
        <html lang="en">

        <head>
            <meta charset="utf-8">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <title>Sign In &mdash; <?= e($appName) ?></title>
            <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
            <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
            <style>
                :root {
                    --brand-color: <?= e($sidebarBg) ?>;
                }

                body {
                    min-height: 100vh;
                    background-color: #f8fafc;
                    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
                    margin: 0;
                }

                .auth-wrapper {
                    min-height: 100vh;
                    display: flex;
                }

                .auth-brand-side {
                    background: radial-gradient(circle at 20% 20%, #1e293b, var(--brand-color));
                    color: #fff;
                    display: flex;
                    flex-direction: column;
                    justify-content: space-between;
                    padding: 4rem 3.5rem;
                    position: relative;
                    overflow: hidden;
                }

                .auth-brand-side::after {
                    content: "";
                    position: absolute;
                    width: 380px;
                    height: 380px;
                    background: rgba(2, 132, 199, 0.16);
                    filter: blur(120px);
                    border-radius: 50%;
                    bottom: -60px;
                    right: -60px;
                    pointer-events: none;
                }

                .auth-form-side {
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    padding: 2.5rem;
                    background: #ffffff;
                }

                .auth-box {
                    width: 100%;
                    max-width: 420px;
                }

                .feature-pill {
                    display: inline-flex;
                    align-items: center;
                    gap: 0.5rem;
                    background: rgba(255, 255, 255, 0.08);
                    border: 1px solid rgba(255, 255, 255, 0.15);
                    padding: 0.4rem 0.85rem;
                    border-radius: 50px;
                    font-size: 0.82rem;
                    color: #cbd5e1;
                }

                .sso-btn {
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    gap: 10px;
                    font-weight: 600;
                    font-size: 0.9rem;
                    border: 1px solid #cbd5e1;
                    background: #ffffff;
                    color: #1e293b;
                    padding: 0.55rem 1rem;
                    border-radius: 8px;
                    transition: all 0.15s ease;
                    text-decoration: none;
                }

                .sso-btn:hover {
                    background: #f8fafc;
                    border-color: #94a3b8;
                    color: #0f172a;
                }

                .divider-text {
                    display: flex;
                    align-items: center;
                    text-align: center;
                    color: #94a3b8;
                    font-size: 0.75rem;
                    text-transform: uppercase;
                    letter-spacing: 0.05em;
                    margin: 1.25rem 0;
                }

                .divider-text::before,
                .divider-text::after {
                    content: '';
                    flex: 1;
                    border-bottom: 1px solid #e2e8f0;
                }

                .divider-text:not(:empty)::before {
                    margin-right: .75em;
                }

                .divider-text:not(:empty)::after {
                    margin-left: .75em;
                }
            </style>
        </head>

        <body>
            <div class="auth-wrapper row g-0">
                <div class="col-lg-6 d-none d-lg-flex auth-brand-side">
                    <div>
                        <div class="d-flex align-items-center gap-3 mb-5">
                            <?php if ($hasLogo): ?>
                                <img src="<?= e(ltrim($appLogo, '/')) ?>" alt="Logo" style="max-height: 48px; max-width: 200px; object-fit: contain;">
                            <?php else: ?>
                                <i class="bi bi-cpu fs-2 text-primary"></i>
                                <span class="fs-4 fw-bold tracking-tight text-white"><?= e($appName) ?></span>
                            <?php endif; ?>
                        </div>

                        <div class="feature-pill mb-4">
                            <i class="bi bi-shield-check text-info"></i> Enterprise IT Asset Management
                        </div>

                        <h1 class="display-6 fw-bold text-white mb-3" style="line-height: 1.25;">
                            <?= e($headline) ?>
                        </h1>
                        <p class="lead text-light opacity-75 fs-6 mb-5" style="max-width: 460px; line-height: 1.6;">
                            <?= nl2br(e($subtitle)) ?>
                        </p>
                    </div>

                    <div class="pt-4 border-top border-secondary border-opacity-25 text-white-50 small d-flex gap-4">
                        <span><i class="bi bi-qr-code me-1 text-info"></i> Asset Barcoding</span>
                        <span><i class="bi bi-arrow-left-right me-1 text-info"></i> Custody Tracking</span>
                        <span><i class="bi bi-clock-history me-1 text-info"></i> Audit Trail</span>
                    </div>
                </div>

                <div class="col-12 col-lg-6 auth-form-side">
                    <div class="auth-box">
                        <div class="d-lg-none text-center mb-4">
                            <?php if ($hasLogo): ?>
                                <img src="<?= e(ltrim($appLogo, '/')) ?>" alt="Logo" style="max-height: 44px; max-width: 180px; object-fit: contain;">
                            <?php else: ?>
                                <h4 class="fw-bold text-dark"><?= e($appName) ?></h4>
                            <?php endif; ?>
                        </div>

                        <div class="mb-4">
                            <h3 class="fw-bold text-dark mb-1">Sign In</h3>
                            <p class="text-muted small">Sign in with your approved account to access the console</p>
                        </div>

                        <?php if (!empty($_SESSION['_flash'])): ?>
                            <?php foreach ($_SESSION['_flash'] as $type => $messages): ?>
                                <?php foreach ((array)$messages as $msg): ?>
                                    <div class="alert alert-<?= $type === 'error' ? 'danger' : e($type) ?> alert-dismissible fade show mb-3" role="alert">
                                        <?= e($msg) ?>
                                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                                    </div>
                                <?php endforeach; ?>
                            <?php endforeach; ?>
                            <?php unset($_SESSION['_flash']); ?>
                        <?php endif; ?>

                        <?php if (!empty($_SESSION['flash'])): ?>
                            <?php foreach ($_SESSION['flash'] as $type => $msg): ?>
                                <div class="alert alert-<?= $type === 'error' ? 'danger' : e($type) ?> alert-dismissible fade show mb-3" role="alert">
                                    <?= e((string)$msg) ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                                </div>
                            <?php endforeach; ?>
                            <?php unset($_SESSION['flash']); ?>
                        <?php endif; ?>

                        <?php if ($googleEnabled || $msEnabled): ?>
                            <div class="d-grid gap-2">
                                <?php if ($googleEnabled): ?>
                                    <a href="<?= url('oauth-login', ['provider' => 'google']) ?>" class="sso-btn shadow-sm">
                                        <svg width="18" height="18" viewBox="0 0 48 48" aria-hidden="true">
                                            <path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z" />
                                            <path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z" />
                                            <path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z" />
                                            <path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z" />
                                        </svg>
                                        <span>Continue with Google</span>
                                    </a>
                                <?php endif; ?>

                                <?php if ($msEnabled): ?>
                                    <a href="<?= url('oauth-login', ['provider' => 'microsoft']) ?>" class="sso-btn shadow-sm">
                                        <svg width="18" height="18" viewBox="0 0 21 21" aria-hidden="true">
                                            <rect x="1" y="1" width="9" height="9" fill="#f25022" />
                                            <rect x="1" y="11" width="9" height="9" fill="#00a4ef" />
                                            <rect x="11" y="1" width="9" height="9" fill="#7fba00" />
                                            <rect x="11" y="11" width="9" height="9" fill="#ffb900" />
                                        </svg>
                                        <span>Continue with Microsoft</span>
                                    </a>
                                <?php endif; ?>
                            </div>

                            <div class="divider-text">or sign in with password</div>
                        <?php endif; ?>

                        <form method="post" action="<?= url('login') ?>">
                            <?= csrf_field() ?>

                            <div class="mb-3">
                                <label class="form-label small fw-semibold text-secondary">Email Address</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light border-end-0 text-muted"><i class="bi bi-envelope"></i></span>
                                    <input type="email" name="email" class="form-control border-start-0 ps-1" placeholder="name@domain.com" required autofocus autocomplete="username">
                                </div>
                            </div>

                            <div class="mb-4">
                                <label class="form-label small fw-semibold text-secondary">Password</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light border-end-0 text-muted"><i class="bi bi-lock"></i></span>
                                    <input type="password" name="password" class="form-control border-start-0 ps-1" placeholder="••••••••••••" required autocomplete="current-password">
                                </div>
                            </div>

                            <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold shadow-sm">
                                <i class="bi bi-box-arrow-in-right me-1"></i> Sign In to Portal
                            </button>
                        </form>

                        <?php if (!empty($footerNote)): ?>
                            <div class="mt-4 pt-3 border-top text-center text-muted" style="font-size: 0.76rem;">
                                <i class="bi bi-shield-lock me-1"></i> <?= e($footerNote) ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
        </body>

        </html>
<?php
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
            $user    = Auth::loginByVerifiedEmail($email);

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
