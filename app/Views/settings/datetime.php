<?php
$curTz       = $settings['app_timezone'] ?? 'UTC';
$curDateFmt  = $settings['app_date_format'] ?? 'Y-m-d';
$curTimeFmt  = $settings['app_time_format'] ?? 'H:i:s';
$commonZones = [
    'UTC'                 => 'UTC (Coordinated Universal Time)',
    'Asia/Dhaka'          => 'Asia/Dhaka (Bangladesh, UTC+06:00)',
    'America/New_York'    => 'America/New_York (Eastern Time)',
    'America/Chicago'     => 'America/Chicago (Central Time)',
    'America/Los_Angeles' => 'America/Los_Angeles (Pacific Time)',
    'Asia/Manila'         => 'Asia/Manila (Philippines, UTC+08:00)',
    'Asia/Kolkata'        => 'Asia/Kolkata (India, UTC+05:30)',
    'Asia/Dubai'          => 'Asia/Dubai (UAE, UTC+04:00)',
    'Europe/London'       => 'Europe/London (UK)',
    'Europe/Berlin'       => 'Europe/Berlin (Central Europe)',
    'Asia/Singapore'      => 'Asia/Singapore (UTC+08:00)',
    'Australia/Sydney'    => 'Australia/Sydney',
];
?>
<div class="row g-4">
    <div class="col-12 col-lg-8">
        <form method="post" action="<?= url('settings-save') ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="section" value="datetime">
            <input type="hidden" name="return_tab" value="datetime">
            <div class="card shadow-sm">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <h6 class="mb-0 fw-bold">Date, Time &amp; Timezone</h6>
                        <small class="text-secondary">Configure the display timezone and date/time formatting used across logs, reports, and certificates.</small>
                    </div>
                    <button type="submit" class="btn btn-sm btn-primary px-3">
                        <i class="bi bi-check2 me-1"></i> Save Date &amp; Timezone
                    </button>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">System Timezone</label>
                        <select class="form-select" name="app_timezone">
                            <optgroup label="Common Regional Timezones">
                                <?php foreach ($commonZones as $tzId => $tzDesc): ?>
                                    <option value="<?= e($tzId) ?>" <?= $curTz === $tzId ? 'selected' : '' ?>><?= e($tzDesc) ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                            <optgroup label="All IANA Timezones">
                                <?php foreach (timezone_identifiers_list() as $tzId): ?>
                                    <?php if (!isset($commonZones[$tzId])): ?>
                                        <option value="<?= e($tzId) ?>" <?= $curTz === $tzId ? 'selected' : '' ?>><?= e($tzId) ?></option>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </optgroup>
                        </select>
                    </div>

                    <div class="row g-3 mb-2">
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-semibold">Date Format</label>
                            <select class="form-select" name="app_date_format">
                                <option value="Y-m-d" <?= $curDateFmt === 'Y-m-d' ? 'selected' : '' ?>>YYYY-MM-DD (e.g. <?= date('Y-m-d') ?>)</option>
                                <option value="d M Y" <?= $curDateFmt === 'd M Y' ? 'selected' : '' ?>>DD Mon YYYY (e.g. <?= date('d M Y') ?>)</option>
                                <option value="M d, Y" <?= $curDateFmt === 'M d, Y' ? 'selected' : '' ?>>Mon DD, YYYY (e.g. <?= date('M d, Y') ?>)</option>
                                <option value="d/m/Y" <?= $curDateFmt === 'd/m/Y' ? 'selected' : '' ?>>DD/MM/YYYY (e.g. <?= date('d/m/Y') ?>)</option>
                                <option value="m/d/Y" <?= $curDateFmt === 'm/d/Y' ? 'selected' : '' ?>>MM/DD/YYYY (e.g. <?= date('m/d/Y') ?>)</option>
                            </select>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-semibold">Time Format</label>
                            <select class="form-select" name="app_time_format">
                                <option value="H:i:s" <?= $curTimeFmt === 'H:i:s' ? 'selected' : '' ?>>24-Hour with Seconds (<?= date('H:i:s') ?>)</option>
                                <option value="H:i" <?= $curTimeFmt === 'H:i' ? 'selected' : '' ?>>24-Hour Short (<?= date('H:i') ?>)</option>
                                <option value="h:i:s A" <?= $curTimeFmt === 'h:i:s A' ? 'selected' : '' ?>>12-Hour AM/PM with Seconds (<?= date('h:i:s A') ?>)</option>
                                <option value="h:i A" <?= $curTimeFmt === 'h:i A' ? 'selected' : '' ?>>12-Hour AM/PM Short (<?= date('h:i A') ?>)</option>
                            </select>
                        </div>
                    </div>

                    <div class="alert alert-light border small mb-0 mt-3">
                        <i class="bi bi-clock me-1 text-primary"></i>
                        <strong>Current Active Preview:</strong> <?= e(format_dt(gmdate('Y-m-d H:i:s'))) ?> (<?= e(app_timezone()) ?>)
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>