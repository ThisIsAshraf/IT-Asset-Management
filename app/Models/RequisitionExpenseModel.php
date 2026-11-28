<?php

declare(strict_types=1);

namespace App\Models;

use App\Controllers\SettingsController;
use App\Services\RequisitionExpenseService;
use PDO;
use RuntimeException;
use Throwable;

final class RequisitionExpenseModel
{
    /**
     * Resolve the local currency code for a given branch ID (defaults to active HQ reporting currency).
     */
    public static function resolveBranchCurrency(PDO $pdo, ?int $branchId): string
    {
        $targetCurr = SettingsController::getRequisitionReportingCurrency();
        if ($branchId === null || $branchId <= 0) {
            return $targetCurr;
        }
        $stmt = $pdo->prepare('SELECT currency_code FROM branches WHERE id = ? LIMIT 1');
        $stmt->execute([$branchId]);
        $code = strtoupper(trim((string)$stmt->fetchColumn()));
        return $code !== '' ? $code : $targetCurr;
    }

    /**
     * Gather all Requisitions, Expense Claims, Branches (with currencies), Employee/Manager lookups,
     * Vendors, Purchase Orders, and Work Orders for searchable multi-select import.
     *
     * @return array<string, mixed>
     */
    public static function getWorkspaceData(
        PDO $pdo,
        int $currentUserId,
        ?int $editReqId = null,
        ?int $editExpId = null
    ): array {
        $targetCurrency = SettingsController::getRequisitionReportingCurrency();
        $ratesPerTarget = RequisitionExpenseService::getRatesPerTarget($targetCurrency);

        $requisitions = $pdo->query('
            SELECT r.*, u.name AS creator_name, b.code AS branch_code, b.name AS branch_name, b.currency_code AS branch_currency,
                   (SELECT COUNT(*) FROM requisition_items ri WHERE ri.requisition_id = r.id) AS item_count,
                   (SELECT COUNT(*) FROM attachments att WHERE att.entity_type = "requisition" AND att.entity_id = r.id) AS file_count
            FROM requisitions r
            LEFT JOIN users u ON u.id = r.created_by
            LEFT JOIN branches b ON b.id = r.branch_id
            ORDER BY r.submitted_date DESC, r.id DESC
        ')->fetchAll(PDO::FETCH_ASSOC);

        $expenses = $pdo->query('
            SELECT c.*, u.name AS creator_name, b.code AS branch_code, b.name AS branch_name, b.currency_code AS branch_currency,
                   (SELECT COUNT(*) FROM expense_items ei WHERE ei.expense_claim_id = c.id) AS item_count,
                   (SELECT COUNT(*) FROM attachments att WHERE att.entity_type = "expense_claim" AND att.entity_id = c.id) AS file_count
            FROM expense_claims c
            LEFT JOIN users u ON u.id = c.created_by
            LEFT JOIN branches b ON b.id = c.branch_id
            ORDER BY c.submitted_date DESC, c.id DESC
        ')->fetchAll(PDO::FETCH_ASSOC);

        $branches = $pdo->query('SELECT id, code, name, country, currency_code FROM branches WHERE is_active = 1 ORDER BY name ASC')->fetchAll(PDO::FETCH_ASSOC);

        $employees = $pdo->query("
            SELECT e.id, e.name, e.email, e.employee_code, e.branch_id, d.name AS department_name, m.name AS manager_name
            FROM employees e
            LEFT JOIN departments d ON d.id = e.department_id
            LEFT JOIN employees m ON m.id = e.manager_id
            WHERE e.status = 'active'
            ORDER BY e.name ASC
        ")->fetchAll(PDO::FETCH_ASSOC);

        $departments = $pdo->query('SELECT id, name FROM departments WHERE is_active = 1 ORDER BY name ASC')->fetchAll(PDO::FETCH_ASSOC);
        $vendors     = $pdo->query('SELECT id, name, branch_id FROM vendors ORDER BY name ASC')->fetchAll(PDO::FETCH_ASSOC);

        $purchaseOrders = $pdo->query('
            SELECT p.id, p.po_number, p.purchase_date, p.total_amount, p.currency, p.notes,
                   v.name AS vendor_name, b.code AS branch_code
            FROM purchases p
            LEFT JOIN vendors v ON v.id = p.vendor_id
            LEFT JOIN branches b ON b.id = p.branch_id
            ORDER BY p.purchase_date DESC, p.id DESC
        ')->fetchAll(PDO::FETCH_ASSOC);

        $workOrders = $pdo->query('
            SELECT w.id, w.wo_number, w.wo_date, w.vendor_company, w.subject, w.wo_mode, w.total_amount, w.currency,
                   b.code AS branch_code
            FROM work_orders w
            LEFT JOIN branches b ON b.id = w.branch_id
            ORDER BY w.wo_date DESC, w.id DESC
        ')->fetchAll(PDO::FETCH_ASSOC);

        $uStmt = $pdo->prepare('SELECT name, email FROM users WHERE id = ? LIMIT 1');
        $uStmt->execute([$currentUserId]);
        $userRow = $uStmt->fetch(PDO::FETCH_ASSOC) ?: ['name' => '', 'email' => ''];

        $defaultBranchId = !empty($branches) ? (int)$branches[0]['id'] : 0;
        $defaultProfile  = [
            'name'       => (string)($userRow['name'] ?? ''),
            'manager'    => '',
            'department' => 'IT Operations',
            'branch_id'  => $defaultBranchId,
        ];
        foreach ($employees as $emp) {
            if (!empty($userRow['email']) && strcasecmp((string)$emp['email'], (string)$userRow['email']) === 0) {
                $defaultProfile = [
                    'name'       => (string)$emp['name'],
                    'manager'    => (string)($emp['manager_name'] ?? ''),
                    'department' => (string)($emp['department_name'] ?? 'IT Operations'),
                    'branch_id'  => !empty($emp['branch_id']) ? (int)$emp['branch_id'] : $defaultBranchId,
                ];
                break;
            }
        }

        $editingReq = ($editReqId !== null && $editReqId > 0) ? self::findRequisition($pdo, $editReqId) : null;
        $editingExp = ($editExpId !== null && $editExpId > 0) ? self::findExpenseClaim($pdo, $editExpId) : null;

        return [
            'requisitions'   => $requisitions,
            'expenses'       => $expenses,
            'branches'       => $branches,
            'employees'      => $employees,
            'departments'    => $departments,
            'vendors'        => $vendors,
            'purchaseOrders' => $purchaseOrders,
            'workOrders'     => $workOrders,
            'defaultProfile' => $defaultProfile,
            'targetCurrency' => $targetCurrency,
            'ratesPerTarget' => $ratesPerTarget,
            'nextReqNumber'  => RequisitionExpenseService::nextRequisitionNumber($pdo, date('Y-m-d')),
            'nextExpNumber'  => RequisitionExpenseService::nextExpenseNumber($pdo, date('Y-m-d')),
            'editingReq'     => $editingReq,
            'editingExp'     => $editingExp,
        ];
    }

    /**
     * Fetch a single Requisition with Branch info, line items, Vendor summary, and attachments.
     *
     * @return array<string, mixed>|null
     */
    public static function findRequisition(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare('
            SELECT r.*, u.name AS creator_name, b.code AS branch_code, b.name AS branch_name, b.currency_code AS branch_currency
            FROM requisitions r
            LEFT JOIN users u ON u.id = r.created_by
            LEFT JOIN branches b ON b.id = r.branch_id
            WHERE r.id = ? LIMIT 1
        ');
        $stmt->execute([$id]);
        $req = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$req) {
            return null;
        }

        $iStmt = $pdo->prepare('SELECT * FROM requisition_items WHERE requisition_id = ? ORDER BY sort_order ASC, id ASC');
        $iStmt->execute([$id]);
        $items = $iStmt->fetchAll(PDO::FETCH_ASSOC);

        $vendorTotals = [];
        foreach ($items as $it) {
            $vName = trim((string)($it['vendor_name'] ?? ''));
            $key   = $vName !== '' ? $vName : 'Other / No Vendor';
            $vendorTotals[$key] = ($vendorTotals[$key] ?? 0.0) + (float)($it['total_usd'] ?? 0);
        }

        $attStmt = $pdo->prepare('SELECT * FROM attachments WHERE entity_type = "requisition" AND entity_id = ? ORDER BY id DESC');
        $attStmt->execute([$id]);

        $req['items']         = $items;
        $req['vendor_totals'] = $vendorTotals;
        $req['attachments']   = $attStmt->fetchAll(PDO::FETCH_ASSOC);

        return $req;
    }

    /**
     * Fetch a single Expense Claim with Branch info, line items, Category summary, and receipts.
     *
     * @return array<string, mixed>|null
     */
    public static function findExpenseClaim(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare('
            SELECT c.*, u.name AS creator_name, b.code AS branch_code, b.name AS branch_name, b.currency_code AS branch_currency
            FROM expense_claims c
            LEFT JOIN users u ON u.id = c.created_by
            LEFT JOIN branches b ON b.id = c.branch_id
            WHERE c.id = ? LIMIT 1
        ');
        $stmt->execute([$id]);
        $claim = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$claim) {
            return null;
        }

        $iStmt = $pdo->prepare('SELECT * FROM expense_items WHERE expense_claim_id = ? ORDER BY sort_order ASC, id ASC');
        $iStmt->execute([$id]);
        $items = $iStmt->fetchAll(PDO::FETCH_ASSOC);

        $catTotals = [];
        foreach (RequisitionExpenseService::EXPENSE_CATEGORIES as $cat) {
            $catTotals[$cat] = 0.0;
        }
        foreach ($items as $it) {
            $cat = trim((string)($it['category'] ?? 'Transportation')) ?: 'Transportation';
            $catTotals[$cat] = ($catTotals[$cat] ?? 0.0) + (float)($it['total_usd'] ?? 0);
        }

        $attStmt = $pdo->prepare('SELECT * FROM attachments WHERE entity_type = "expense_claim" AND entity_id = ? ORDER BY id DESC');
        $attStmt->execute([$id]);

        $claim['items']           = $items;
        $claim['category_totals'] = $catTotals;
        $claim['attachments']     = $attStmt->fetchAll(PDO::FETCH_ASSOC);

        return $claim;
    }

    /**
     * Save or update a Requisition Form using the selected branch's currency and Admin HQ Reporting Currency.
     *
     * @param array<string, mixed> $post
     */
    public static function saveRequisition(PDO $pdo, array $post, int $userId): int
    {
        $id             = (int)($post['id'] ?? 0);
        $branchId       = (int)($post['branch_id'] ?? 0) ?: null;
        $targetCurrency = SettingsController::getRequisitionReportingCurrency();
        $localCurrency  = self::resolveBranchCurrency($pdo, $branchId);
        $submittedDate  = trim((string)($post['submitted_date'] ?? date('Y-m-d'))) ?: date('Y-m-d');
        $reqNumber      = trim((string)($post['req_number'] ?? ''));
        if ($reqNumber === '') {
            $reqNumber = RequisitionExpenseService::nextRequisitionNumber($pdo, $submittedDate);
        }

        $requestor  = trim((string)($post['requestor_name'] ?? ''));
        $manager    = trim((string)($post['manager_name'] ?? ''));
        $department = trim((string)($post['department_name'] ?? ''));
        $purpose    = trim((string)($post['business_purpose'] ?? ''));
        $periodFrom = trim((string)($post['period_from'] ?? '')) ?: null;
        $periodTo   = trim((string)($post['period_to'] ?? '')) ?: null;

        $ratesMap    = RequisitionExpenseService::getRatesPerTarget($targetCurrency);
        $defaultRate = (float)($ratesMap[$localCurrency] ?? 1.0);
        $isSameCurr  = ($localCurrency === $targetCurrency);
        $rate        = $isSameCurr
            ? 1.0
            : max(0.0001, (float)($post['conversion_rate'] ?? $defaultRate));

        $status = in_array($post['status'] ?? 'submitted', ['draft', 'submitted', 'approved', 'paid', 'rejected'], true)
            ? (string)$post['status']
            : 'submitted';

        if ($requestor === '') {
            throw new RuntimeException('Requestor Name is required.');
        }

        $descs   = is_array($post['item_description'] ?? null) ? $post['item_description'] : [];
        $vendors = is_array($post['item_vendor'] ?? null) ? $post['item_vendor'] : [];
        $qtys    = is_array($post['item_quantity'] ?? null) ? $post['item_quantity'] : [];
        $prices  = is_array($post['item_price'] ?? null) ? $post['item_price'] : [];
        $currs   = is_array($post['item_currency'] ?? null) ? $post['item_currency'] : [];

        $cleanItems     = [];
        $subtotalLocal  = 0.0;
        $subtotalTarget = 0.0;

        foreach ($descs as $idx => $rawDesc) {
            $desc = trim((string)$rawDesc);
            if ($desc === '') {
                continue;
            }
            $vendor = trim((string)($vendors[$idx] ?? ''));
            $qty    = max(0.01, (float)($qtys[$idx] ?? 1));
            $price  = max(0.0, (float)($prices[$idx] ?? 0));
            $curr   = strtoupper(trim((string)($currs[$idx] ?? $localCurrency))) ?: $localCurrency;

            $lineRaw = round($qty * $price, 2);
            if ($isSameCurr) {
                $lineTarget = $lineRaw;
                $lineLocal  = $lineRaw;
            } elseif ($curr === $targetCurrency) {
                $lineTarget = $lineRaw;
                $lineLocal  = round($lineRaw * $rate, 2);
            } else {
                $lineLocal  = $lineRaw;
                $lineTarget = round($lineRaw / $rate, 2);
            }

            $subtotalLocal  += $lineLocal;
            $subtotalTarget += $lineTarget;

            $cleanItems[] = [
                'description' => $desc,
                'vendor_name' => $vendor !== '' ? $vendor : null,
                'quantity'    => $qty,
                'unit_price'  => $price,
                'currency'    => $curr,
                'total_bdt'   => $lineLocal,
                'total_usd'   => $lineTarget,
            ];
        }

        if (empty($cleanItems)) {
            throw new RuntimeException('Please add at least one requisition item.');
        }

        $advLocal = max(0.0, (float)($post['cash_advance_bdt'] ?? 0));
        if ($isSameCurr) {
            $advTarget = $advLocal > 0 ? $advLocal : max(0.0, (float)($post['cash_advance_usd'] ?? 0));
            $advLocal  = $advTarget;
        } else {
            $advTarget = $advLocal > 0 ? round($advLocal / $rate, 2) : max(0.0, (float)($post['cash_advance_usd'] ?? 0));
            if ($advLocal === 0.0 && $advTarget > 0) {
                $advLocal = round($advTarget * $rate, 2);
            }
        }

        $totalLocal  = round($subtotalLocal - $advLocal, 2);
        $totalTarget = round($subtotalTarget - $advTarget, 2);

        $pdo->beginTransaction();
        try {
            if ($id > 0) {
                $upd = $pdo->prepare('
                    UPDATE requisitions SET
                        req_number = ?, branch_id = ?, local_currency = ?, target_currency = ?,
                        requestor_name = ?, manager_name = ?, department_name = ?,
                        business_purpose = ?, period_from = ?, period_to = ?, submitted_date = ?,
                        conversion_rate = ?, subtotal_bdt = ?, subtotal_usd = ?,
                        cash_advance_bdt = ?, cash_advance_usd = ?, total_bdt = ?, total_usd = ?, status = ?
                    WHERE id = ?
                ');
                $upd->execute([
                    $reqNumber,
                    $branchId,
                    $localCurrency,
                    $targetCurrency,
                    $requestor,
                    $manager ?: null,
                    $department ?: null,
                    $purpose ?: null,
                    $periodFrom,
                    $periodTo,
                    $submittedDate,
                    $rate,
                    round($subtotalLocal, 2),
                    round($subtotalTarget, 2),
                    round($advLocal, 2),
                    round($advTarget, 2),
                    $totalLocal,
                    $totalTarget,
                    $status,
                    $id,
                ]);
                $pdo->prepare('DELETE FROM requisition_items WHERE requisition_id = ?')->execute([$id]);
                $reqId = $id;
            } else {
                $ins = $pdo->prepare('
                    INSERT INTO requisitions (
                        req_number, branch_id, local_currency, target_currency,
                        requestor_name, manager_name, department_name,
                        business_purpose, period_from, period_to, submitted_date,
                        conversion_rate, subtotal_bdt, subtotal_usd,
                        cash_advance_bdt, cash_advance_usd, total_bdt, total_usd, status, created_by, created_at
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                ');
                $ins->execute([
                    $reqNumber,
                    $branchId,
                    $localCurrency,
                    $targetCurrency,
                    $requestor,
                    $manager ?: null,
                    $department ?: null,
                    $purpose ?: null,
                    $periodFrom,
                    $periodTo,
                    $submittedDate,
                    $rate,
                    round($subtotalLocal, 2),
                    round($subtotalTarget, 2),
                    round($advLocal, 2),
                    round($advTarget, 2),
                    $totalLocal,
                    $totalTarget,
                    $status,
                    $userId,
                ]);
                $reqId = (int)$pdo->lastInsertId();
            }

            $itemIns = $pdo->prepare('
                INSERT INTO requisition_items(requisition_id, sort_order, description, vendor_name, quantity, unit_price, currency, total_bdt, total_usd)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ');
            foreach ($cleanItems as $i => $item) {
                $itemIns->execute([
                    $reqId,
                    $i + 1,
                    $item['description'],
                    $item['vendor_name'],
                    $item['quantity'],
                    $item['unit_price'],
                    $item['currency'],
                    $item['total_bdt'],
                    $item['total_usd'],
                ]);
            }

            $pdo->commit();
            return $reqId;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Save or update an Expense Reimbursement Form using the selected branch's currency and Admin HQ Reporting Currency.
     *
     * @param array<string, mixed> $post
     */
    public static function saveExpenseClaim(PDO $pdo, array $post, int $userId): int
    {
        $id             = (int)($post['id'] ?? 0);
        $branchId       = (int)($post['branch_id'] ?? 0) ?: null;
        $targetCurrency = SettingsController::getRequisitionReportingCurrency();
        $localCurrency  = self::resolveBranchCurrency($pdo, $branchId);
        $submittedDate  = trim((string)($post['submitted_date'] ?? date('Y-m-d'))) ?: date('Y-m-d');
        $claimNumber    = trim((string)($post['claim_number'] ?? ''));
        if ($claimNumber === '') {
            $claimNumber = RequisitionExpenseService::nextExpenseNumber($pdo, $submittedDate);
        }

        $employee   = trim((string)($post['employee_name'] ?? ''));
        $manager    = trim((string)($post['manager_name'] ?? ''));
        $department = trim((string)($post['department_name'] ?? ''));
        $purpose    = trim((string)($post['business_purpose'] ?? ''));
        $periodFrom = trim((string)($post['period_from'] ?? '')) ?: null;
        $periodTo   = trim((string)($post['period_to'] ?? '')) ?: null;

        $ratesMap    = RequisitionExpenseService::getRatesPerTarget($targetCurrency);
        $defaultRate = (float)($ratesMap[$localCurrency] ?? 1.0);
        $isSameCurr  = ($localCurrency === $targetCurrency);
        $rate        = $isSameCurr
            ? 1.0
            : max(0.0001, (float)($post['conversion_rate'] ?? $defaultRate));

        $status = in_array($post['status'] ?? 'submitted', ['draft', 'submitted', 'approved', 'reimbursed', 'rejected'], true)
            ? (string)$post['status']
            : 'submitted';

        if ($employee === '') {
            throw new RuntimeException('Employee Name is required.');
        }

        $dates  = is_array($post['item_date'] ?? null) ? $post['item_date'] : [];
        $descs  = is_array($post['item_description'] ?? null) ? $post['item_description'] : [];
        $cats   = is_array($post['item_category'] ?? null) ? $post['item_category'] : [];
        $qtys   = is_array($post['item_quantity'] ?? null) ? $post['item_quantity'] : [];
        $prices = is_array($post['item_price'] ?? null) ? $post['item_price'] : [];
        $currs  = is_array($post['item_currency'] ?? null) ? $post['item_currency'] : [];

        $cleanItems     = [];
        $subtotalLocal  = 0.0;
        $subtotalTarget = 0.0;

        foreach ($descs as $idx => $rawDesc) {
            $desc = trim((string)$rawDesc);
            if ($desc === '') {
                continue;
            }
            $dt    = trim((string)($dates[$idx] ?? $submittedDate)) ?: $submittedDate;
            $cat   = trim((string)($cats[$idx] ?? 'Transportation')) ?: 'Transportation';
            $qty   = max(0.01, (float)($qtys[$idx] ?? 1));
            $price = max(0.0, (float)($prices[$idx] ?? 0));
            $curr  = strtoupper(trim((string)($currs[$idx] ?? $localCurrency))) ?: $localCurrency;

            $lineRaw = round($qty * $price, 2);
            if ($isSameCurr) {
                $lineTarget = $lineRaw;
                $lineLocal  = $lineRaw;
            } elseif ($curr === $targetCurrency) {
                $lineTarget = $lineRaw;
                $lineLocal  = round($lineRaw * $rate, 2);
            } else {
                $lineLocal  = $lineRaw;
                $lineTarget = round($lineRaw / $rate, 2);
            }

            $subtotalLocal  += $lineLocal;
            $subtotalTarget += $lineTarget;

            $cleanItems[] = [
                'expense_date' => $dt,
                'description'  => $desc,
                'category'     => $cat,
                'quantity'     => $qty,
                'unit_price'   => $price,
                'currency'     => $curr,
                'total_bdt'    => $lineLocal,
                'total_usd'    => $lineTarget,
            ];
        }

        if (empty($cleanItems)) {
            throw new RuntimeException('Please add at least one expense item.');
        }

        $advLocal = max(0.0, (float)($post['cash_advance_bdt'] ?? 0));
        if ($isSameCurr) {
            $advTarget = $advLocal > 0 ? $advLocal : max(0.0, (float)($post['cash_advance_usd'] ?? 0));
            $advLocal  = $advTarget;
        } else {
            $advTarget = $advLocal > 0 ? round($advLocal / $rate, 2) : max(0.0, (float)($post['cash_advance_usd'] ?? 0));
            if ($advLocal === 0.0 && $advTarget > 0) {
                $advLocal = round($advTarget * $rate, 2);
            }
        }

        $dueLocal  = round($subtotalLocal - $advLocal, 2);
        $dueTarget = round($subtotalTarget - $advTarget, 2);

        $pdo->beginTransaction();
        try {
            if ($id > 0) {
                $upd = $pdo->prepare('
                    UPDATE expense_claims SET
                        claim_number = ?, branch_id = ?, local_currency = ?, target_currency = ?,
                        employee_name = ?, manager_name = ?, department_name = ?,
                        business_purpose = ?, period_from = ?, period_to = ?, submitted_date = ?,
                        conversion_rate = ?, subtotal_bdt = ?, subtotal_usd = ?,
                        cash_advance_bdt = ?, cash_advance_usd = ?, total_due_bdt = ?, total_due_usd = ?, status = ?
                    WHERE id = ?
                ');
                $upd->execute([
                    $claimNumber,
                    $branchId,
                    $localCurrency,
                    $targetCurrency,
                    $employee,
                    $manager ?: null,
                    $department ?: null,
                    $purpose ?: null,
                    $periodFrom,
                    $periodTo,
                    $submittedDate,
                    $rate,
                    round($subtotalLocal, 2),
                    round($subtotalTarget, 2),
                    round($advLocal, 2),
                    round($advTarget, 2),
                    $dueLocal,
                    $dueTarget,
                    $status,
                    $id,
                ]);
                $pdo->prepare('DELETE FROM expense_items WHERE expense_claim_id = ?')->execute([$id]);
                $claimId = $id;
            } else {
                $ins = $pdo->prepare('
                    INSERT INTO expense_claims (
                        claim_number, branch_id, local_currency, target_currency,
                        employee_name, manager_name, department_name,
                        business_purpose, period_from, period_to, submitted_date,
                        conversion_rate, subtotal_bdt, subtotal_usd,
                        cash_advance_bdt, cash_advance_usd, total_due_bdt, total_due_usd, status, created_by, created_at
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                ');
                $ins->execute([
                    $claimNumber,
                    $branchId,
                    $localCurrency,
                    $targetCurrency,
                    $employee,
                    $manager ?: null,
                    $department ?: null,
                    $purpose ?: null,
                    $periodFrom,
                    $periodTo,
                    $submittedDate,
                    $rate,
                    round($subtotalLocal, 2),
                    round($subtotalTarget, 2),
                    round($advLocal, 2),
                    round($advTarget, 2),
                    $dueLocal,
                    $dueTarget,
                    $status,
                    $userId,
                ]);
                $claimId = (int)$pdo->lastInsertId();
            }

            $itemIns = $pdo->prepare('
                INSERT INTO expense_items(expense_claim_id, sort_order, expense_date, description, category, quantity, unit_price, currency, total_bdt, total_usd)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ');
            foreach ($cleanItems as $i => $item) {
                $itemIns->execute([
                    $claimId,
                    $i + 1,
                    $item['expense_date'],
                    $item['description'],
                    $item['category'],
                    $item['quantity'],
                    $item['unit_price'],
                    $item['currency'],
                    $item['total_bdt'],
                    $item['total_usd'],
                ]);
            }

            $pdo->commit();
            return $claimId;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Extract structured line items from a Purchase Order or Work Order for multi-select Requisition import.
     *
     * @return array{ref_code: string, purpose: string, period_date: string, items: array<int, array<string, mixed>>}
     */
    public static function getImportItemsFromSource(PDO $pdo, string $sourceType, int $sourceId): array
    {
        if ($sourceType === 'wo') {
            $wo = WorkOrderModel::findWithItems($pdo, $sourceId);
            if (!$wo) {
                throw new RuntimeException('Work Order not found.');
            }
            $items = [];
            foreach ($wo['items'] as $it) {
                $items[] = [
                    'description' => trim(preg_replace('/\s+/', ' ', (string)$it['description']) ?? ''),
                    'vendor_name' => (string)$wo['vendor_company'],
                    'quantity'    => (float)$it['quantity'],
                    'unit_price'  => (float)($it['unit_price'] ?? 0),
                    'currency'    => strtoupper((string)($wo['currency'] ?? 'BDT')) ?: 'BDT',
                ];
            }
            return [
                'ref_code'    => (string)$wo['wo_number'],
                'purpose'     => 'Procurement per ' . $wo['wo_number'] . ' — ' . $wo['subject'],
                'period_date' => (string)$wo['wo_date'],
                'items'       => $items,
            ];
        }

        // Purchase Order ('po')
        $pStmt = $pdo->prepare('
            SELECT p.*, v.name AS vendor_name
            FROM purchases p
            LEFT JOIN vendors v ON v.id = p.vendor_id
            WHERE p.id = ? LIMIT 1
        ');
        $pStmt->execute([$sourceId]);
        $po = $pStmt->fetch(PDO::FETCH_ASSOC);
        if (!$po) {
            throw new RuntimeException('Purchase Order not found.');
        }

        $woStmt = $pdo->prepare('SELECT id FROM work_orders WHERE purchase_id = ? LIMIT 1');
        $woStmt->execute([$sourceId]);
        $linkedWoId = (int)$woStmt->fetchColumn();
        if ($linkedWoId > 0) {
            $imported             = self::getImportItemsFromSource($pdo, 'wo', $linkedWoId);
            $imported['ref_code'] = (string)$po['po_number'];
            $imported['purpose']  = 'PO ' . $po['po_number'] . ' (' . ($po['vendor_name'] ?? 'Vendor') . ')';
            return $imported;
        }

        $aStmt = $pdo->prepare('SELECT name, manufacturer, model, unit_cost, currency FROM assets WHERE purchase_id = ? ORDER BY id ASC');
        $aStmt->execute([$sourceId]);
        $assets = $aStmt->fetchAll(PDO::FETCH_ASSOC);

        $items = [];
        $curr  = strtoupper((string)($po['currency'] ?? 'BDT')) ?: 'BDT';
        if (!empty($assets)) {
            foreach ($assets as $a) {
                $label = trim(($a['manufacturer'] ?? '') . ' ' . ($a['model'] ?? '') . ' ' . $a['name']);
                $items[] = [
                    'description' => $label,
                    'vendor_name' => (string)($po['vendor_name'] ?? ''),
                    'quantity'    => 1,
                    'unit_price'  => (float)($a['unit_cost'] ?? 0),
                    'currency'    => strtoupper((string)($a['currency'] ?? $curr)) ?: $curr,
                ];
            }
        } else {
            $items[] = [
                'description' => 'Purchase Order ' . $po['po_number'] . (!empty($po['notes']) ? ' — ' . strtok((string)$po['notes'], "\n") : ''),
                'vendor_name' => (string)($po['vendor_name'] ?? ''),
                'quantity'    => 1,
                'unit_price'  => (float)($po['total_amount'] ?? 0),
                'currency'    => $curr,
            ];
        }

        return [
            'ref_code'    => (string)$po['po_number'],
            'purpose'     => 'Procurement Approval — PO ' . $po['po_number'],
            'period_date' => (string)$po['purchase_date'],
            'items'       => $items,
        ];
    }
}
