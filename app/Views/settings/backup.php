<?php

/** @var array $settings */
/** @var array<int, array<string, mixed>> $backups */

$backups      = $backups ?? [];
$freq         = (string)($settings['backup_schedule_freq'] ?? 'daily');
$hour         = (int)($settings['backup_schedule_hour'] ?? 2);
$dow          = (int)($settings['backup_schedule_dow'] ?? 0);
$dom          = (int)($settings['backup_schedule_dom'] ?? 1);
$retention    = (int)($settings['backup_retention_days'] ?? 30);
$incUploads   = ($settings['backup_include_uploads'] ?? '1') === '1';
$lastStatus   = trim((string)($settings['backup_last_status'] ?? ''));
$totalSize    = array_sum(array_column($backups, 'size_bytes'));
?>
<div class="row g-4">
    <!-- Left Column: On-Demand Snapshot, Upload & Restore, and Schedule -->
    <div class="col-lg-5">
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-bold"><i class="bi bi-lightning-charge text-primary me-1"></i> On-Demand Snapshot</h6>
                <span class="badge bg-light text-dark border"><?= e(tz_label()) ?></span>
            </div>
            <div class="card-body">
                <p class="small text-secondary mb-3">
                    Generates a complete compressed <code>.tar.gz</code> archive containing all MariaDB tables, views, triggers, and routines<?= $incUploads ? ' plus uploaded asset photos, invoices, and company branding' : '' ?> inside <code>storage/backups/</code>.
                </p>

                <?php if ($lastStatus !== ''): ?>
                    <div class="alert alert-light border small py-2 px-3 mb-3">
                        <i class="bi bi-info-circle text-primary me-1"></i> <?= e($lastStatus) ?>
                    </div>
                <?php endif; ?>

                <form method="post" action="<?= e(url('settings-backup-now')) ?>" onsubmit="this.querySelector('button').disabled=true; this.querySelector('button').innerHTML='<span class=\'spinner-border spinner-border-sm me-1\'></span> Creating Archive...';">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-cloud-arrow-up me-1"></i> Create Backup Now
                    </button>
                </form>
            </div>
        </div>

        <div class="card shadow-sm mb-4 border-warning-subtle">
            <div class="card-header bg-white py-3">
                <h6 class="mb-0 fw-bold"><i class="bi bi-arrow-counterclockwise text-warning me-1"></i> Upload &amp; Restore Snapshot</h6>
            </div>
            <div class="card-body">
                <p class="small text-secondary mb-3">
                    Restore from a downloaded <code>nsg_backup_*.tar.gz</code> archive or a raw <code>.sql</code> dump. Existing tables are cleanly replaced and an automatic safety backup is created first.
                </p>
                <form method="post" action="<?= e(url('settings-backup-restore')) ?>" enctype="multipart/form-data"
                    onsubmit="if(!confirm('This will overwrite the current database with the uploaded backup (a pre-restore safety snapshot will be saved first). Continue?')) return false; const b=this.querySelector('button[type=submit]'); b.disabled=true; b.innerHTML='<span class=\'spinner-border spinner-border-sm me-1\'></span> Restoring...';">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Select Backup File (<code>.tar.gz</code>, <code>.zip</code>, <code>.tar</code>, or <code>.sql</code>)</label>
                        <input type="file" class="form-control" name="backup_file" accept=".gz,.tgz,.tar,.zip,.sql" required>
                    </div>
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" role="switch" id="restoreUploadMediaSwitch" name="restore_uploads" value="1" checked>
                        <label class="form-check-label small fw-semibold" for="restoreUploadMediaSwitch">Also restore uploaded attachments &amp; logos (if in archive)</label>
                    </div>
                    <button type="submit" class="btn btn-warning w-100 fw-semibold">
                        <i class="bi bi-upload me-1"></i> Upload &amp; Restore Database
                    </button>
                </form>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-header bg-white py-3">
                <h6 class="mb-0 fw-bold"><i class="bi bi-calendar-check text-primary me-1"></i> Automated Schedule &amp; Retention</h6>
            </div>
            <div class="card-body">
                <form method="post" action="<?= e(url('settings-save')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="section" value="backup">
                    <input type="hidden" name="return_tab" value="backup">

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Auto-Backup Frequency</label>
                        <select class="form-select" name="backup_schedule_freq" id="backupFreqSelect">
                            <option value="disabled" <?= $freq === 'disabled' ? 'selected' : '' ?>>Disabled (Manual Backups Only)</option>
                            <option value="daily" <?= $freq === 'daily' ? 'selected' : '' ?>>Daily</option>
                            <option value="weekly" <?= $freq === 'weekly' ? 'selected' : '' ?>>Weekly</option>
                            <option value="monthly" <?= $freq === 'monthly' ? 'selected' : '' ?>>Monthly</option>
                        </select>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-sm-6">
                            <label class="form-label small fw-semibold">Preferred Hour (<?= e(tz_label()) ?>)</label>
                            <select class="form-select" name="backup_schedule_hour">
                                <?php for ($h = 0; $h <= 23; $h++): ?>
                                    <option value="<?= $h ?>" <?= $hour === $h ? 'selected' : '' ?>>
                                        <?= sprintf('%02d:00 (%s)', $h, date('g A', strtotime("{$h}:00"))) ?>
                                    </option>
                                <?php endfor; ?>
                            </select>
                        </div>

                        <div class="col-sm-6" id="backupDowGroup" style="<?= $freq === 'weekly' ? '' : 'display:none;' ?>">
                            <label class="form-label small fw-semibold">Day of Week</label>
                            <select class="form-select" name="backup_schedule_dow">
                                <?php foreach (['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'] as $idx => $dayName): ?>
                                    <option value="<?= $idx ?>" <?= $dow === $idx ? 'selected' : '' ?>><?= $dayName ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-sm-6" id="backupDomGroup" style="<?= $freq === 'monthly' ? '' : 'display:none;' ?>">
                            <label class="form-label small fw-semibold">Day of Month</label>
                            <select class="form-select" name="backup_schedule_dom">
                                <?php for ($d = 1; $d <= 28; $d++): ?>
                                    <option value="<?= $d ?>" <?= $dom === $d ? 'selected' : '' ?>>Day <?= $d ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Retention Policy (Days to Keep)</label>
                        <input type="number" class="form-control" name="backup_retention_days" min="0" max="3650" value="<?= $retention ?>">
                        <div class="form-text">Archives older than this are automatically purged after each backup. Set <code>0</code> to keep indefinitely.</div>
                    </div>

                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" role="switch" id="incUploadsSwitch" name="backup_include_uploads" value="1" <?= $incUploads ? 'checked' : '' ?>>
                        <label class="form-check-label small fw-semibold" for="incUploadsSwitch">Include uploaded attachments &amp; logos</label>
                    </div>

                    <button type="submit" class="btn btn-dark w-100">
                        <i class="bi bi-check2-circle me-1"></i> Save Backup Policy
                    </button>
                </form>

                <hr class="my-3">
                <div class="small text-secondary">
                    <div class="fw-semibold text-dark mb-1"><i class="bi bi-terminal me-1"></i> Server Cron Trigger (One-Time Setup)</div>
                    Point a single hourly cron job to <code>scripts/backup.php</code> so this schedule runs automatically:
                    <pre class="bg-light border rounded p-2 mt-1 mb-0 small"><code>0 * * * * /usr/bin/php /var/www/nsg_asset/scripts/backup.php >> /var/www/nsg_asset/storage/logs/backup.log 2>&1</code></pre>
                </div>
            </div>
        </div>
    </div>

    <!-- Right Column: Stored Archives Inventory -->
    <div class="col-lg-7">
        <div class="card shadow-sm">
            <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h6 class="mb-0 fw-bold"><i class="bi bi-archive text-primary me-1"></i> Stored Backup Archives</h6>
                <span class="badge bg-light text-dark border">
                    <?= count($backups) ?> Archive<?= count($backups) === 1 ? '' : 's' ?> &bull; <?= e(\App\Services\BackupService::formatBytes((int)$totalSize)) ?>
                </span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Archive Filename</th>
                            <th>Created (<?= e(tz_label()) ?>)</th>
                            <th>Size</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($backups)): ?>
                            <tr>
                                <td colspan="4" class="text-center text-secondary py-5">
                                    <i class="bi bi-inbox fs-3 d-block mb-2"></i>
                                    No backup archives found yet. Click <strong>Create Backup Now</strong> to generate your first snapshot.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($backups as $b): ?>
                                <tr>
                                    <td class="font-monospace small fw-semibold">
                                        <?= e($b['filename']) ?>
                                        <?php if (!empty($b['is_pre_restore'])): ?>
                                            <span class="badge bg-warning-subtle text-dark border ms-1">Safety Snapshot</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="small text-secondary text-nowrap"><?= e($b['created_at']) ?></td>
                                    <td class="small text-nowrap"><span class="badge bg-secondary-subtle text-dark"><?= e($b['size_human']) ?></span></td>
                                    <td class="text-end text-nowrap">
                                        <form method="post" action="<?= e(url('settings-backup-restore')) ?>" class="d-inline"
                                            onsubmit="return confirm('Restore database and files from <?= e($b['filename']) ?>? A safety backup of your current state will be taken first.');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="file" value="<?= e($b['filename']) ?>">
                                            <input type="hidden" name="restore_uploads" value="1">
                                            <button type="submit" class="btn btn-sm btn-outline-warning text-dark" title="Restore Archive">
                                                <i class="bi bi-arrow-counterclockwise"></i> Restore
                                            </button>
                                        </form>
                                        <a href="<?= e(url('settings-backup-download', ['file' => $b['filename']])) ?>"
                                            class="btn btn-sm btn-outline-primary" title="Download Archive">
                                            <i class="bi bi-download"></i>
                                        </a>
                                        <form method="post" action="<?= e(url('settings-backup-delete')) ?>" class="d-inline"
                                            onsubmit="return confirm('Permanently delete backup archive <?= e($b['filename']) ?>?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="file" value="<?= e($b['filename']) ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete Archive">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
    document.getElementById('backupFreqSelect')?.addEventListener('change', function() {
        const dow = document.getElementById('backupDowGroup');
        const dom = document.getElementById('backupDomGroup');
        if (dow) dow.style.display = this.value === 'weekly' ? '' : 'none';
        if (dom) dom.style.display = this.value === 'monthly' ? '' : 'none';
    });
</script>