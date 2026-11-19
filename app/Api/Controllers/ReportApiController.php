<?php

declare(strict_types=1);

namespace App\Api\Controllers;

use App\Models\DashboardReportModel;

final class ReportApiController extends BaseApiController
{
    public static function summary(): never
    {
        self::requireAccess('reports:read');
        $data = DashboardReportModel::getDashboardData(self::db());

        self::ok([
            'counts'             => $data['counts'] ?? [],
            'damaged_count'      => $data['damagedCount'] ?? 0,
            'base_currency'      => $data['baseCurrency'] ?? 'USD',
            'total_initial_cost' => round((float)($data['totalInitialCost'] ?? 0), 2),
            'total_fleet_value'  => round((float)($data['totalFleetValue'] ?? 0), 2),
        ]);
    }
}
