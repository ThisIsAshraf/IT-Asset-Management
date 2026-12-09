<?php

/** @var array $settings */
/** @var string $baseCurrency */
/** @var array $currencyRates */
/** @var string $activeTab */
/** @var array $tabs */

$partialFile = __DIR__ . '/' . $activeTab . '.php';
if (is_file($partialFile)) {
    require $partialFile;
}
