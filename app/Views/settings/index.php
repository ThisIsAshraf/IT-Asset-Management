<?php

/** @var array $settings */
/** @var string $baseCurrency */
/** @var array $currencyRates */
/** @var string $activeTab */
/** @var array $tabs */
?>
<div class="card shadow-sm mb-4">
    <div class="card-body py-2 px-3">
        <ul class="nav nav-pills flex-wrap gap-1">
            <?php foreach ($tabs as $tabKey => $meta): ?>
                <li class="nav-item">
                    <a class="nav-link py-1 px-3 small fw-semibold <?= $activeTab === $tabKey ? 'active' : 'text-dark' ?>"
                        href="<?= url('settings', ['tab' => $tabKey]) ?>">
                        <i class="bi <?= e($meta['icon']) ?> me-1"></i> <?= e($meta['label']) ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
</div>

<?php
$partialFile = __DIR__ . '/' . $activeTab . '.php';
if (is_file($partialFile)) {
    require $partialFile;
}
?>