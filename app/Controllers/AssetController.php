<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\AssetModel;
use App\Router;
use App\Services\AssetService;
use Throwable;

/**
 * AssetController
 *
 * Thin HTTP controller for asset detail rendering, new asset registration,
 * inline metadata editing, and multi-currency display formatting.
 */
final class AssetController extends BaseController
{
    /**
     * Render the single Asset Overview & Lifecycle page (?page=asset&id=X).
     */
    public static function show(): void
    {
        self::requireAuth();
        $id   = (int)($_GET['id'] ?? 0);
        $data = AssetModel::getAssetDetailData(self::db(), $id);

        if ($data === null) {
            http_response_code(404);
            Router::layout('Asset Not Found', fn() => print('<div class="alert alert-danger">Asset not found.</div>'));
            return;
        }

        self::view('assets/detail', $data, (string)$data['a']['asset_tag']);
    }

    /**
     * Process POST request to register a new asset (?page=asset-create).
     */
    public static function store(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        try {
            $id = AssetService::create($_POST, self::userId());
            flash('success', 'Asset registered successfully.');
            redirect(url('asset', ['id' => $id]));
        } catch (Throwable $e) {
            flash('danger', 'Could not register asset: ' . $e->getMessage());
            redirect(url('asset-create'));
        }
    }

    /**
     * Process POST request to update an existing asset's details (?page=asset-update).
     */
    public static function update(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);
        $assetId = (int)($_POST['asset_id'] ?? 0);
        $isPoOnly = !empty($_POST['po_only']);

        try {
            AssetService::update($assetId, $_POST, self::userId());
            flash('success', $isPoOnly ? 'Linked Purchase Order updated successfully.' : 'Asset information updated successfully.');
        } catch (Throwable $e) {
            flash('danger', 'Could not update asset: ' . $e->getMessage());
        }

        redirect(url('asset', ['id' => $assetId]));
    }

    /**
     * Format an asset's unit cost along with automatic approximate conversions
     * using the configured Base Currency and exchange rate table in System Settings.
     */
    public static function formatCurrencyDisplay(?float $amount, string $currency, bool $inline = true): string
    {
        if ($amount === null || $amount <= 0) {
            return '—';
        }

        $base     = SettingsController::getBaseCurrency();
        $currency = strtoupper(trim($currency ?: $base));
        $rates    = SettingsController::getCurrencyRates();
        $primary  = e($currency . ' ' . number_format($amount, 2));

        if (!SettingsController::isMultiCurrencyEnabled()) {
            return $primary;
        }

        $amountInBase = null;
        if ($currency === $base) {
            $amountInBase = $amount;
        } elseif (isset($rates[$currency]) && $rates[$currency] > 0) {
            $amountInBase = $amount / $rates[$currency];
        }

        if ($amountInBase === null) {
            return $primary;
        }

        $conversions = [];
        foreach ($rates as $code => $rate) {
            if ($code !== $currency && $rate > 0) {
                $conversions[] = number_format($amountInBase * $rate, 2) . ' ' . e($code);
            }
        }

        if (empty($conversions)) {
            return $primary;
        }

        $joined = implode(' / ', $conversions);
        if ($inline) {
            return $primary . ' <span class="text-secondary small">(≈ ' . $joined . ')</span>';
        }
        return $primary . '<div class="text-secondary fw-normal" style="font-size: 0.75rem;">≈ ' . $joined . '</div>';
    }

    /**
     * Render the paginated Asset Register list view (?page=assets).
     */
    public static function index(): void
    {
        self::requireAuth();

        $data = AssetModel::getPaginatedRegister(self::db(), $_GET);

        self::view('assets/index', $data, 'Asset Register');
    }

    /**
     * Render the Register Asset form (?page=asset-create).
     */
    public static function createForm(): void
    {
        self::requireAuth();

        $data = AssetModel::getCreateFormLookups(self::db());

        self::view('assets/create', $data, 'Register Asset');
    }
}
