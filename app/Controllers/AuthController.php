<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth;

/**
 * AuthController
 * 
 * Manages user authentication, white-label login screen rendering,
 * session establishment with audit trail logging, and secure logout.
 */
final class AuthController extends BaseController
{
    /**
     * Render the corporate sign-in portal (?page=login via GET).
     * Automatically redirects already-authenticated users to the dashboard.
     */
    public static function showLogin(): void
    {
        if (Auth::check()) {
            redirect(url('dashboard'));
        }

        // Load dynamic white-label branding from system_settings
        $appName    = setting('app_name', 'NSG IT Assets');
        $appLogo    = setting('app_logo', '');
        $sidebarBg  = setting('sidebar_bg', '#0f172a');
        $headline   = setting('login_headline', 'Enterprise Asset Intelligence');
        $subtitle   = setting('login_subtitle', 'Secure lifecycle tracking, hardware custody, and audit compliance for Noor Staffing Group.');
        $footerNote = setting('login_footer', 'Authorized Personnel Only. All activities are monitored and logged.');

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
            </style>
        </head>

        <body>
            <div class="auth-wrapper row g-0">
                <!-- Left Hero Showcase -->
                <div class="col-lg-6 d-none d-lg-flex auth-brand-side">
                    <div>
                        <div class="d-flex align-items-center gap-3 mb-5">
                            <?php if ($hasLogo): ?>
                                <img src="/nsg_asset/public/<?= e(ltrim($appLogo, '/')) ?>" alt="Logo" style="max-height: 48px; max-width: 200px; object-fit: contain;">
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

                <!-- Right Login Form -->
                <div class="col-12 col-lg-6 auth-form-side">
                    <div class="auth-box">
                        <div class="d-lg-none text-center mb-4">
                            <?php if ($hasLogo): ?>
                                <img src="/nsg_asset/public/<?= e(ltrim($appLogo, '/')) ?>" alt="Logo" style="max-height: 44px; max-width: 180px; object-fit: contain;">
                            <?php else: ?>
                                <h4 class="fw-bold text-dark"><?= e($appName) ?></h4>
                            <?php endif; ?>
                        </div>

                        <div class="mb-4">
                            <h3 class="fw-bold text-dark mb-1">Sign In</h3>
                            <p class="text-muted small">Enter your corporate credentials to access the console</p>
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

                        <form method="post" action="<?= url('login') ?>">
                            <?= csrf_field() ?>

                            <div class="mb-3">
                                <label class="form-label small fw-semibold text-secondary">Work Email Address</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light border-end-0 text-muted"><i class="bi bi-envelope"></i></span>
                                    <input type="email" name="email" class="form-control border-start-0 ps-1" placeholder="name@noorstaffing.com" required autofocus autocomplete="username">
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
        </body>

        </html>
<?php
    }

    /**
     * Process sign-in form submission (?page=login via POST).
     * Validates credentials, records login audit event, and redirects to dashboard.
     */
    public static function login(): void
    {
        $email    = trim((string)($_POST['email'] ?? ''));
        $password = (string)($_POST['password'] ?? '');

        if ($email === '' || $password === '') {
            flash('danger', 'Please enter both your work email and password.');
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

        flash('danger', 'Invalid work email address or password.');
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
