<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\NotificationService;

final class NotificationController extends BaseController
{
    public static function index(): void
    {
        self::requireAuth();
        $userId = self::userId();

        $filter = trim((string)($_GET['filter'] ?? 'all'));
        if (!in_array($filter, ['all', 'unread', 'read'], true)) {
            $filter = 'all';
        }

        $perPage = max(10, min(100, (int)($_GET['per_page'] ?? 20)));
        $total   = NotificationService::countTotalForUser($userId, $filter);
        $pages   = max(1, (int)ceil($total / $perPage));
        $page    = max(1, min($pages, (int)($_GET['p'] ?? 1)));

        $items       = NotificationService::paginatedForUser($userId, $page, $perPage, $filter);
        $unreadCount = NotificationService::countUnreadForUser($userId);
        $liveAlerts  = NotificationService::getActiveAlerts();

        self::view('notifications/index', [
            'items'       => $items,
            'total'       => $total,
            'page'        => $page,
            'perPage'     => $perPage,
            'pages'       => $pages,
            'filter'      => $filter,
            'unreadCount' => $unreadCount,
            'liveAlerts'  => $liveAlerts,
            'orgPrefix'   => SettingsController::getIdPrefix(),
        ], 'Notification Center');
    }

    public static function markRead(): void
    {
        self::requireAuth();
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            NotificationService::markRead(self::userId(), $id);
        }
        redirect(url('notifications', [
            'filter'   => (string)($_POST['filter'] ?? 'all'),
            'per_page' => max(10, (int)($_POST['per_page'] ?? 20)),
            'p'        => max(1, (int)($_POST['p'] ?? 1)),
        ]));
    }

    public static function markAllRead(): void
    {
        self::requireAuth();
        NotificationService::markAllRead(self::userId());
        flash('success', 'All notifications marked as read.');
        redirect(url('notifications'));
    }

    public static function delete(): void
    {
        self::requireAuth();
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0 && NotificationService::deleteById(self::userId(), $id)) {
            flash('success', 'Notification deleted.');
        }
        redirect(url('notifications', [
            'filter'   => (string)($_POST['filter'] ?? 'all'),
            'per_page' => max(10, (int)($_POST['per_page'] ?? 20)),
            'p'        => max(1, (int)($_POST['p'] ?? 1)),
        ]));
    }

    public static function clearRead(): void
    {
        self::requireAuth();
        $deleted = NotificationService::clearRead(self::userId());
        flash('success', "Deleted {$deleted} read notification(s).");
        redirect(url('notifications'));
    }

    public static function clearAll(): void
    {
        self::requireAuth();
        $deleted = NotificationService::clearAll(self::userId());
        flash('success', "Deleted all {$deleted} notification(s) from your inbox.");
        redirect(url('notifications'));
    }

    public static function syncLiveAlerts(): void
    {
        self::requireAuth();
        $userId    = self::userId();
        $orgPrefix = SettingsController::getIdPrefix();
        $alerts    = NotificationService::getActiveAlerts();
        $inserted  = 0;

        foreach ($alerts as $al) {
            $title = '[' . $orgPrefix . ' ' . ($al['category'] ?? 'Alert') . '] ' . (string)($al['title'] ?? '');
            $msg   = strip_tags((string)($al['message'] ?? ''));
            if (NotificationService::pushToUser($userId, $title, $msg, true)) {
                $inserted++;
            }
        }

        if ($inserted > 0) {
            flash('success', "Added {$inserted} new watchlist alert(s) to your notification inbox.");
        } else {
            flash('info', 'All live watchlist alerts are already in your unread inbox.');
        }
        redirect(url('notifications'));
    }
}
