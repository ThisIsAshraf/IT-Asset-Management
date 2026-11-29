<?php

/** @var array<int, array<string, mixed>> $items */
/** @var int $total */
/** @var int $page */
/** @var int $perPage */
/** @var int $pages */
/** @var string $filter */
/** @var int $unreadCount */
/** @var array<int, array<string, mixed>> $liveAlerts */
/** @var string $orgPrefix */

$items       = $items ?? [];
$total       = (int)($total ?? 0);
$page        = max(1, (int)($page ?? 1));
$perPage     = max(10, (int)($perPage ?? 20));
$pages       = max(1, (int)($pages ?? 1));
$filter      = (string)($filter ?? 'all');
$unreadCount = (int)($unreadCount ?? 0);
$liveAlerts  = $liveAlerts ?? [];
$orgPrefix   = (string)($orgPrefix ?? 'NSG');
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h5 class="fw-bold mb-1"><i class="bi bi-bell text-primary me-1"></i> <?= e($orgPrefix) ?> Notification Center</h5>
        <div class="small text-secondary">
            <?= number_format($unreadCount) ?> unread message<?= $unreadCount === 1 ? '' : 's' ?> &bull;
            <?= count($liveAlerts) ?> live system watchlist alert<?= count($liveAlerts) === 1 ? '' : 's' ?>
        </div>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <form method="post" action="<?= e(url('notifications-sync-alerts')) ?>" class="d-inline">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-sm btn-outline-primary">
                <i class="bi bi-arrow-repeat me-1"></i> Sync Live Watchlist (<?= count($liveAlerts) ?>)
            </button>
        </form>
        <?php if ($unreadCount > 0): ?>
            <form method="post" action="<?= e(url('notifications-mark-all-read')) ?>" class="d-inline">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-sm btn-outline-success">
                    <i class="bi bi-check2-all me-1"></i> Mark All Read
                </button>
            </form>
        <?php endif; ?>
        <?php if ($total > 0): ?>
            <form method="post" action="<?= e(url('notifications-clear-read')) ?>" class="d-inline" onsubmit="return confirm('Delete all read notifications from your inbox?');">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-eraser me-1"></i> Clear Read
                </button>
            </form>
            <form method="post" action="<?= e(url('notifications-clear-all')) ?>" class="d-inline" onsubmit="return confirm('Permanently delete ALL notifications (both read and unread) from your inbox?');">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-sm btn-outline-danger">
                    <i class="bi bi-trash3 me-1"></i> Delete All
                </button>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="row g-4">
    <!-- Left Column: Paginated User Notification Inbox -->
    <div class="col-lg-8">
        <div class="card shadow-sm">
            <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <ul class="nav nav-pills nav-sm gap-1">
                    <li class="nav-item">
                        <a class="nav-link py-1 px-3 <?= $filter === 'all' ? 'active' : '' ?>" href="<?= e(url('notifications', ['filter' => 'all', 'per_page' => $perPage])) ?>">All</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link py-1 px-3 <?= $filter === 'unread' ? 'active' : '' ?>" href="<?= e(url('notifications', ['filter' => 'unread', 'per_page' => $perPage])) ?>">
                            Unread <?php if ($unreadCount > 0): ?><span class="badge bg-danger ms-1"><?= $unreadCount ?></span><?php endif; ?>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link py-1 px-3 <?= $filter === 'read' ? 'active' : '' ?>" href="<?= e(url('notifications', ['filter' => 'read', 'per_page' => $perPage])) ?>">Read</a>
                    </li>
                </ul>
                <span class="small text-secondary"><?= number_format($total) ?> total &bull; Page <?= $page ?> of <?= $pages ?></span>
            </div>

            <div class="list-group list-group-flush">
                <?php if (empty($items)): ?>
                    <div class="list-group-item text-center text-secondary py-5">
                        <i class="bi bi-inbox fs-2 d-block mb-2 opacity-50"></i>
                        No notifications found in this view. Click <strong>Sync Live Watchlist</strong> to pull active warranty, audit, or clearance alerts into your inbox.
                    </div>
                <?php else: ?>
                    <?php foreach ($items as $n): ?>
                        <?php
                        $nid      = (int)$n['id'];
                        $isUnread = (int)$n['is_read'] === 0;
                        ?>
                        <div class="list-group-item py-3 <?= $isUnread ? 'bg-primary-subtle bg-opacity-10' : '' ?>">
                            <div class="d-flex justify-content-between align-items-start gap-3">
                                <div>
                                    <div class="d-flex align-items-center gap-2 mb-1">
                                        <?php if ($isUnread): ?>
                                            <span class="badge bg-primary">New</span>
                                        <?php else: ?>
                                            <span class="badge bg-light text-secondary border">Read</span>
                                        <?php endif; ?>
                                        <span class="fw-bold text-dark"><?= e((string)$n['title']) ?></span>
                                    </div>
                                    <p class="small text-secondary mb-1"><?= e((string)$n['message']) ?></p>
                                    <div class="text-muted" style="font-size: 0.75rem;">
                                        <i class="bi bi-clock me-1"></i><?= e(format_dt((string)$n['created_at'])) ?>
                                    </div>
                                </div>
                                <div class="d-flex align-items-center gap-1 flex-shrink-0">
                                    <?php if ($isUnread): ?>
                                        <form method="post" action="<?= e(url('notifications-mark-read')) ?>" class="d-inline">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="id" value="<?= $nid ?>">
                                            <input type="hidden" name="filter" value="<?= e($filter) ?>">
                                            <input type="hidden" name="per_page" value="<?= $perPage ?>">
                                            <input type="hidden" name="p" value="<?= $page ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-success" title="Mark as Read">
                                                <i class="bi bi-check2"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    <form method="post" action="<?= e(url('notifications-delete')) ?>" class="d-inline" onsubmit="return confirm('Delete this notification?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id" value="<?= $nid ?>">
                                        <input type="hidden" name="filter" value="<?= e($filter) ?>">
                                        <input type="hidden" name="per_page" value="<?= $perPage ?>">
                                        <input type="hidden" name="p" value="<?= $page ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete Notification">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <?php if ($pages > 1): ?>
                <div class="card-footer bg-white py-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="small text-secondary">
                        Showing <?= (($page - 1) * $perPage) + 1 ?>–<?= min($total, $page * $perPage) ?> of <?= number_format($total) ?>
                    </div>
                    <nav aria-label="Notifications pagination">
                        <ul class="pagination pagination-sm mb-0">
                            <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                                <a class="page-link" href="<?= e(url('notifications', ['filter' => $filter, 'per_page' => $perPage, 'p' => max(1, $page - 1)])) ?>">&laquo; Prev</a>
                            </li>
                            <?php
                            $startP = max(1, $page - 2);
                            $endP   = min($pages, $page + 2);
                            for ($p = $startP; $p <= $endP; $p++):
                            ?>
                                <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                                    <a class="page-link" href="<?= e(url('notifications', ['filter' => $filter, 'per_page' => $perPage, 'p' => $p])) ?>"><?= $p ?></a>
                                </li>
                            <?php endfor; ?>
                            <li class="page-item <?= $page >= $pages ? 'disabled' : '' ?>">
                                <a class="page-link" href="<?= e(url('notifications', ['filter' => $filter, 'per_page' => $perPage, 'p' => min($pages, $page + 1)])) ?>">Next &raquo;</a>
                            </li>
                        </ul>
                    </nav>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Right Column: Real-Time System Watchlist Feed -->
    <div class="col-lg-4">
        <div class="card shadow-sm">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-bold"><i class="bi bi-broadcast text-warning me-1"></i> Live System Watchlist</h6>
                <span class="badge bg-warning text-dark"><?= count($liveAlerts) ?></span>
            </div>
            <div class="list-group list-group-flush small">
                <?php if (empty($liveAlerts)): ?>
                    <div class="list-group-item text-center text-secondary py-4">
                        All warranties, offboarding clearances, and floor audits are up to date.
                    </div>
                <?php else: ?>
                    <?php foreach ($liveAlerts as $al): ?>
                        <a href="<?= e((string)$al['link']) ?>" class="list-group-item list-group-item-action py-2">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="badge bg-<?= e((string)$al['type']) ?>"><?= e((string)$al['category']) ?></span>
                                <i class="bi bi-chevron-right text-secondary"></i>
                            </div>
                            <div class="fw-semibold text-dark"><?= e((string)$al['title']) ?></div>
                            <div class="text-secondary" style="font-size: 0.78rem;"><?= strip_tags((string)$al['message']) ?></div>
                        </a>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>