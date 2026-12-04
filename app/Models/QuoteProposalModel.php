<?php

declare(strict_types=1);

namespace App\Models;

use App\Controllers\SettingsController;
use App\Services\QuoteProposalService;
use App\Services\RequisitionExpenseService;
use App\Services\WorkOrderService;
use PDO;
use RuntimeException;
use Throwable;

final class QuoteProposalModel
{
    /**
     * Gather workspace data for Vendor Quote Comparisons.
     * Only loads $activeProposal when explicitly requested via ?id=X so the directory stays compact.
     *
     * @return array<string, mixed>
     */
    public static function getWorkspaceData(PDO $pdo, int $currentUserId, ?int $activeId = null, ?int $editId = null): array
    {
        $targetCurrency = SettingsController::getRequisitionReportingCurrency();
        $ratesPerTarget = RequisitionExpenseService::getRatesPerTarget($targetCurrency);

        $proposals = $pdo->query('
            SELECT p.*, b.code AS branch_code, b.name AS branch_name, b.currency_code AS branch_currency,
                   u.name AS creator_name,
                   r.req_number AS generated_req_number,
                   (SELECT COUNT(*) FROM quote_proposal_items i WHERE i.proposal_id = p.id) AS total_options,
                   (SELECT COUNT(*) FROM quote_proposal_items i WHERE i.proposal_id = p.id AND i.is_approved = 1) AS approved_options,
                   (SELECT COALESCE(SUM(i.total_local), 0) FROM quote_proposal_items i WHERE i.proposal_id = p.id AND i.is_approved = 1) AS approved_total_local,
                   (SELECT COALESCE(SUM(i.total_hq), 0) FROM quote_proposal_items i WHERE i.proposal_id = p.id AND i.is_approved = 1) AS approved_total_hq
            FROM quote_proposals p
            LEFT JOIN branches b ON b.id = p.branch_id
            LEFT JOIN users u ON u.id = p.created_by
            LEFT JOIN requisitions r ON r.id = p.generated_requisition_id
            ORDER BY p.id DESC
        ')->fetchAll(PDO::FETCH_ASSOC);

        $branches    = $pdo->query('SELECT id, code, name, currency_code FROM branches WHERE is_active = 1 ORDER BY name ASC')->fetchAll(PDO::FETCH_ASSOC);
        $departments = $pdo->query('SELECT id, name FROM departments WHERE is_active = 1 ORDER BY name ASC')->fetchAll(PDO::FETCH_ASSOC);
        $vendors     = $pdo->query('SELECT id, name, contact_name, email, phone, address, branch_id FROM vendors WHERE is_active = 1 ORDER BY name ASC')->fetchAll(PDO::FETCH_ASSOC);
        $cats        = $pdo->query('SELECT name FROM asset_categories WHERE is_active = 1 ORDER BY code ASC')->fetchAll(PDO::FETCH_COLUMN);
        $employees   = $pdo->query("
            SELECT e.id, e.name, e.email, e.branch_id, d.name AS department_name
            FROM employees e
            LEFT JOIN departments d ON d.id = e.department_id
            WHERE e.status = 'active'
            ORDER BY e.name ASC
        ")->fetchAll(PDO::FETCH_ASSOC);

        $uStmt = $pdo->prepare('SELECT name, email FROM users WHERE id = ? LIMIT 1');
        $uStmt->execute([$currentUserId]);
        $userRow  = $uStmt->fetch(PDO::FETCH_ASSOC) ?: ['name' => 'IT Administrator', 'email' => ''];
        $userName = (string)($userRow['name'] ?: 'IT Administrator');

        $defaultBranchId = !empty($branches) ? (int)$branches[0]['id'] : 0;
        $defaultDept     = !empty($departments) ? (string)$departments[0]['name'] : 'IT Operations';
        foreach ($employees as $emp) {
            if (!empty($userRow['email']) && strcasecmp((string)$emp['email'], (string)$userRow['email']) === 0) {
                if (!empty($emp['branch_id'])) {
                    $defaultBranchId = (int)$emp['branch_id'];
                }
                if (!empty($emp['department_name'])) {
                    $defaultDept = (string)$emp['department_name'];
                }
                break;
            }
        }

        $selectedId      = ($activeId !== null && $activeId > 0) ? $activeId : 0;
        $activeProposal  = $selectedId > 0 ? self::findProposalWithItems($pdo, $selectedId) : null;
        $editingProposal = ($editId !== null && $editId > 0) ? self::findProposalWithItems($pdo, $editId) : null;

        return [
            'proposals'         => $proposals,
            'activeProposal'    => $activeProposal,
            'editingProposal'   => $editingProposal,
            'branches'          => $branches,
            'departments'       => $departments,
            'vendors'           => $vendors,
            'employees'         => $employees,
            'categories'        => $cats,
            'targetCurrency'    => $targetCurrency,
            'ratesPerTarget'    => $ratesPerTarget,
            'defaultUserName'   => $userName,
            'defaultBranchId'   => $defaultBranchId,
            'defaultDepartment' => $defaultDept,
            'nextProposalNo'    => QuoteProposalService::nextProposalNumber($pdo, date('Y-m-d')),
        ];
    }

    /**
     * Load a single Quote Proposal with items grouped by Category and lowest-price flags computed per group.
     *
     * @return array<string, mixed>|null
     */
    public static function findProposalWithItems(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare('
            SELECT p.*, b.code AS branch_code, b.name AS branch_name,
                   r.req_number AS generated_req_number
            FROM quote_proposals p
            LEFT JOIN branches b ON b.id = p.branch_id
            LEFT JOIN requisitions r ON r.id = p.generated_requisition_id
            WHERE p.id = ? LIMIT 1
        ');
        $stmt->execute([$id]);
        $prop = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$prop) {
            return null;
        }

        $iStmt = $pdo->prepare('
            SELECT i.*, w.wo_number AS generated_wo_number
            FROM quote_proposal_items i
            LEFT JOIN work_orders w ON w.id = i.generated_wo_id
            WHERE i.proposal_id = ?
            ORDER BY i.sort_order ASC, i.id ASC
        ');
        $iStmt->execute([$id]);
        $items = $iStmt->fetchAll(PDO::FETCH_ASSOC);

        $groupMinPrice = [];
        foreach ($items as $it) {
            $grp    = trim((string)($it['item_group'] ?? 'Hardware')) ?: 'Hardware';
            $uPrice = (float)$it['unit_price_local'];
            if ($uPrice > 0) {
                if (!isset($groupMinPrice[$grp]) || $uPrice < $groupMinPrice[$grp]) {
                    $groupMinPrice[$grp] = $uPrice;
                }
            }
        }

        $grouped      = [];
        $approvedList = [];
        $approvedLoc  = 0.0;
        $approvedHq   = 0.0;
        $customCols   = [];

        foreach ($items as &$it) {
            $grp    = trim((string)($it['item_group'] ?? 'Hardware')) ?: 'Hardware';
            $uPrice = (float)$it['unit_price_local'];
            $it['is_lowest'] = ($uPrice > 0 && isset($groupMinPrice[$grp]) && abs($uPrice - $groupMinPrice[$grp]) < 0.01);

            $details = [];
            if (!empty($it['spec_details_json'])) {
                $decoded = json_decode((string)$it['spec_details_json'], true);
                if (is_array($decoded)) {
                    $details = $decoded;
                }
            }
            $it['spec_details'] = $details;
            if (!empty($details['extra']) && is_array($details['extra'])) {
                foreach (array_keys($details['extra']) as $colName) {
                    if ($colName !== '' && !in_array($colName, $customCols, true)) {
                        $customCols[] = $colName;
                    }
                }
            }

            $grouped[$grp][] = $it;

            if ((int)$it['is_approved'] === 1) {
                $approvedList[] = $it;
                $approvedLoc   += (float)$it['total_local'];
                $approvedHq    += (float)$it['total_hq'];
            }
        }
        unset($it);

        $history = [];
        if (!empty($prop['approval_history_json'])) {
            $decHist = json_decode((string)$prop['approval_history_json'], true);
            if (is_array($decHist)) {
                $history = $decHist;
            }
        }

        $prop['items']                = $items;
        $prop['grouped_items']        = $grouped;
        $prop['approved_items']       = $approvedList;
        $prop['approved_total_local'] = round($approvedLoc, 2);
        $prop['approved_total_hq']    = round($approvedHq, 2);
        $prop['custom_spec_columns']  = $customCols;
        $prop['approval_history']     = $history;

        return $prop;
    }

    /**
     * Find a Quote Proposal by its public approval token.
     *
     * @return array<string, mixed>|null
     */
    public static function findByToken(PDO $pdo, string $token): ?array
    {
        if ($token === '') {
            return null;
        }
        $stmt = $pdo->prepare('SELECT id FROM quote_proposals WHERE approval_token = ? LIMIT 1');
        $stmt->execute([$token]);
        $id = (int)$stmt->fetchColumn();
        return $id > 0 ? self::findProposalWithItems($pdo, $id) : null;
    }

    /**
     * Create or update a Vendor Quote Comparison Proposal and its vendor option rows.
     * When updating an existing proposal, automatically synchronizes any already-generated
     * Vendor Work Orders, Purchase Orders, Accounts Requisitions, and Expense Claims.
     *
     * @param array<string, mixed> $post
     */
    public static function saveProposal(PDO $pdo, array $post, int $userId): int
    {
        $id             = (int)($post['id'] ?? 0);
        $title          = trim((string)($post['title'] ?? ''));
        $branchId       = (int)($post['branch_id'] ?? 0) ?: null;
        $targetCurrency = SettingsController::getRequisitionReportingCurrency();
        $localCurrency  = RequisitionExpenseModel::resolveBranchCurrency($pdo, $branchId);
        $requestedBy    = trim((string)($post['requested_by'] ?? ''));
        $department     = trim((string)($post['department_name'] ?? ''));
        $notes          = trim((string)($post['notes'] ?? ''));
        $proposalNo     = trim((string)($post['proposal_number'] ?? ''));
        if ($proposalNo === '') {
            $proposalNo = QuoteProposalService::nextProposalNumber($pdo, date('Y-m-d'));
        }

        if ($title === '' || $requestedBy === '') {
            throw new RuntimeException('Proposal Title and Requested By are required.');
        }

        $vendorMap = [];
        foreach ($pdo->query('SELECT id, name FROM vendors')->fetchAll(PDO::FETCH_ASSOC) as $vr) {
            $vendorMap[(int)$vr['id']] = (string)$vr['name'];
        }

        $ratesMap    = RequisitionExpenseService::getRatesPerTarget($targetCurrency);
        $defaultRate = (float)($ratesMap[$localCurrency] ?? 1.0);
        $isSameCurr  = ($localCurrency === $targetCurrency);
        $rate        = $isSameCurr ? 1.0 : max(0.0001, (float)($post['conversion_rate'] ?? $defaultRate));

        $groups    = is_array($post['item_group'] ?? null) ? $post['item_group'] : [];
        $vIds      = is_array($post['item_vendor_id'] ?? null) ? $post['item_vendor_id'] : [];
        $vNames    = is_array($post['item_vendor_name'] ?? null) ? $post['item_vendor_name'] : [];
        $models    = is_array($post['item_model'] ?? null) ? $post['item_model'] : [];
        $urls      = is_array($post['item_url'] ?? null) ? $post['item_url'] : [];
        $specsGen  = is_array($post['item_specs'] ?? null) ? $post['item_specs'] : [];
        $cpus      = is_array($post['item_cpu'] ?? null) ? $post['item_cpu'] : [];
        $rams      = is_array($post['item_ram'] ?? null) ? $post['item_ram'] : [];
        $storages  = is_array($post['item_storage'] ?? null) ? $post['item_storage'] : [];
        $displays  = is_array($post['item_display'] ?? null) ? $post['item_display'] : [];
        $lanPorts  = is_array($post['item_lan'] ?? null) ? $post['item_lan'] : [];
        $extraCols = is_array($post['custom_spec_col'] ?? null) ? $post['custom_spec_col'] : [];
        $extraVals = is_array($post['item_extra_spec'] ?? null) ? $post['item_extra_spec'] : [];
        $qtys      = is_array($post['item_qty'] ?? null) ? $post['item_qty'] : [];
        $prices    = is_array($post['item_price'] ?? null) ? $post['item_price'] : [];
        $recs      = is_array($post['item_recommended'] ?? null) ? $post['item_recommended'] : [];
        $apps      = is_array($post['item_approved'] ?? null) ? $post['item_approved'] : [];

        $cleanExtraHeaders = [];
        foreach ($extraCols as $cIdx => $cRaw) {
            $cClean = trim((string)$cRaw);
            if ($cClean !== '') {
                $cleanExtraHeaders[$cIdx] = $cClean;
            }
        }

        $cleanItems = [];
        foreach ($models as $idx => $rawModel) {
            $model  = trim((string)$rawModel);
            $vidRaw = (int)($vIds[$idx] ?? 0);
            $vid    = $vidRaw > 0 ? $vidRaw : null;
            $vName  = $vid !== null && isset($vendorMap[$vid])
                ? $vendorMap[$vid]
                : trim((string)($vNames[$idx] ?? ''));

            if ($model === '' && $vName === '') {
                continue;
            }
            $grp      = trim((string)($groups[$idx] ?? 'Laptop')) ?: 'Laptop';
            $isLaptop = (stripos($grp, 'laptop') !== false);
            $url      = trim((string)($urls[$idx] ?? ''));
            $cpu      = trim((string)($cpus[$idx] ?? ''));
            $ram      = trim((string)($rams[$idx] ?? ''));
            $storage  = trim((string)($storages[$idx] ?? ''));
            $display  = trim((string)($displays[$idx] ?? ''));
            $lan      = trim((string)($lanPorts[$idx] ?? ''));
            $genSpec  = trim((string)($specsGen[$idx] ?? ''));

            $rowExtras = [];
            foreach ($cleanExtraHeaders as $cIdx => $colTitle) {
                $val = trim((string)($extraVals[$cIdx][$idx] ?? ''));
                if ($val !== '') {
                    $rowExtras[$colTitle] = $val;
                }
            }

            $summaryParts = [];
            if ($isLaptop) {
                if ($cpu !== '') $summaryParts[] = 'CPU: ' . $cpu;
                if ($ram !== '') $summaryParts[] = 'RAM: ' . $ram;
                if ($storage !== '') $summaryParts[] = 'Storage: ' . $storage;
                if ($display !== '') $summaryParts[] = 'Display: ' . $display;
                if ($lan !== '') $summaryParts[] = 'LAN: ' . $lan;
            } elseif ($genSpec !== '') {
                $summaryParts[] = $genSpec;
            }
            foreach ($rowExtras as $k => $v) {
                $summaryParts[] = "{$k}: {$v}";
            }
            $specSummary = implode(' | ', $summaryParts);

            $specDetails = [
                'cpu'     => $isLaptop ? $cpu : '',
                'ram'     => $isLaptop ? $ram : '',
                'storage' => $isLaptop ? $storage : '',
                'display' => $isLaptop ? $display : '',
                'lan'     => $isLaptop ? $lan : '',
                'general' => !$isLaptop ? $genSpec : '',
                'extra'   => $rowExtras,
            ];

            $qty        = max(0.01, (float)($qtys[$idx] ?? 1));
            $unitLocal  = max(0.0, (float)($prices[$idx] ?? 0));
            $unitHq     = $isSameCurr ? $unitLocal : round($unitLocal / $rate, 2);
            $totalLocal = round($qty * $unitLocal, 2);
            $totalHq    = $isSameCurr ? $totalLocal : round($totalLocal / $rate, 2);

            $cleanItems[] = [
                'item_group'        => $grp,
                'vendor_id'         => $vid,
                'vendor_name'       => $vName !== '' ? $vName : 'Vendor',
                'model_name'        => $model !== '' ? $model : 'Item Option',
                'product_url'       => $url !== '' ? $url : null,
                'specs_summary'     => $specSummary !== '' ? $specSummary : null,
                'spec_details_json' => json_encode($specDetails, JSON_UNESCAPED_UNICODE),
                'quantity'          => $qty,
                'unit_price_local'  => $unitLocal,
                'unit_price_hq'     => $unitHq,
                'total_local'       => $totalLocal,
                'total_hq'          => $totalHq,
                'is_recommended'    => !empty($recs[$idx]) ? 1 : 0,
                'is_approved'       => !empty($apps[$idx]) ? 1 : 0,
            ];
        }

        if (empty($cleanItems)) {
            throw new RuntimeException('Please add at least one vendor quote option.');
        }

        $pdo->beginTransaction();
        try {
            $oldProposalNo  = $proposalNo;
            $existingWoIds  = [];

            if ($id > 0) {
                $prevStmt = $pdo->prepare('SELECT proposal_number FROM quote_proposals WHERE id = ? LIMIT 1');
                $prevStmt->execute([$id]);
                $prevNo = (string)$prevStmt->fetchColumn();
                if ($prevNo !== '') {
                    $oldProposalNo = $prevNo;
                }

                $woIdStmt = $pdo->prepare('SELECT DISTINCT generated_wo_id FROM quote_proposal_items WHERE proposal_id = ? AND generated_wo_id IS NOT NULL');
                $woIdStmt->execute([$id]);
                $existingWoIds = array_map('intval', $woIdStmt->fetchAll(PDO::FETCH_COLUMN));

                $upd = $pdo->prepare('
                    UPDATE quote_proposals SET
                        proposal_number = ?, title = ?, branch_id = ?, local_currency = ?, target_currency = ?,
                        conversion_rate = ?, requested_by = ?, department_name = ?, notes = ?
                    WHERE id = ?
                ');
                $upd->execute([
                    $proposalNo,
                    $title,
                    $branchId,
                    $localCurrency,
                    $targetCurrency,
                    $rate,
                    $requestedBy,
                    $department ?: null,
                    $notes ?: null,
                    $id,
                ]);
                $pdo->prepare('DELETE FROM quote_proposal_items WHERE proposal_id = ?')->execute([$id]);
                $propId = $id;
            } else {
                $token = bin2hex(random_bytes(24));
                $ins = $pdo->prepare('
                    INSERT INTO quote_proposals (
                        proposal_number, title, branch_id, local_currency, target_currency,
                        conversion_rate, requested_by, department_name, notes, approval_token,
                        status, approval_locked, created_by, created_at
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "draft", 0, ?, NOW())
                ');
                $ins->execute([
                    $proposalNo,
                    $title,
                    $branchId,
                    $localCurrency,
                    $targetCurrency,
                    $rate,
                    $requestedBy,
                    $department ?: null,
                    $notes ?: null,
                    $token,
                    $userId,
                ]);
                $propId = (int)$pdo->lastInsertId();
            }

            $itemIns = $pdo->prepare('
                INSERT INTO quote_proposal_items (
                    proposal_id, sort_order, item_group, vendor_id, vendor_name, model_name,
                    product_url, specs_summary, spec_details_json, quantity, unit_price_local, unit_price_hq,
                    total_local, total_hq, is_recommended, is_approved
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ');
            foreach ($cleanItems as $i => $it) {
                $itemIns->execute([
                    $propId,
                    $i + 1,
                    $it['item_group'],
                    $it['vendor_id'],
                    $it['vendor_name'],
                    $it['model_name'],
                    $it['product_url'],
                    $it['specs_summary'],
                    $it['spec_details_json'],
                    $it['quantity'],
                    $it['unit_price_local'],
                    $it['unit_price_hq'],
                    $it['total_local'],
                    $it['total_hq'],
                    $it['is_recommended'],
                    $it['is_approved'],
                ]);
            }

            if ($id > 0) {
                self::syncDownstreamDocuments($pdo, $propId, $oldProposalNo, $existingWoIds);
            }

            $pdo->commit();
            return $propId;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Automatically propagate updated Quote Proposal quantities, prices, specs, and totals
     * to any already-generated Vendor Work Orders, Purchase Orders, Accounts Requisitions,
     * and Expense Claims linked to this proposal.
     *
     * @param array<int, int> $priorWoIds
     */
    private static function syncDownstreamDocuments(PDO $pdo, int $proposalId, string $oldProposalNo, array $priorWoIds = []): void
    {
        $prop = self::findProposalWithItems($pdo, $proposalId);
        if (!$prop) {
            return;
        }

        $proposalNo    = (string)$prop['proposal_number'];
        $branchId      = !empty($prop['branch_id']) ? (int)$prop['branch_id'] : null;
        $localCurr     = strtoupper((string)($prop['local_currency'] ?? 'BDT')) ?: 'BDT';
        $targetCurr    = strtoupper((string)($prop['target_currency'] ?? 'USD')) ?: 'USD';
        $rate          = max(0.0001, (float)($prop['conversion_rate'] ?? 1.0));
        $approvedItems = $prop['approved_items'] ?? [];
        $subLocal      = round((float)($prop['approved_total_local'] ?? 0), 2);
        $subHq         = round((float)($prop['approved_total_hq'] ?? 0), 2);

        // 1. Sync Linked Vendor Work Orders & their Linked Purchase Orders
        $woRows = [];
        $seenWo = [];

        $refNumbers = array_values(array_unique(array_filter([$proposalNo, $oldProposalNo], static fn(string $v): bool => $v !== '')));
        if (!empty($refNumbers)) {
            $ph     = implode(',', array_fill(0, count($refNumbers), '?'));
            $woStmt = $pdo->prepare("SELECT * FROM work_orders WHERE reference_proposal IN ({$ph}) ORDER BY id ASC");
            $woStmt->execute($refNumbers);
            foreach ($woStmt->fetchAll(PDO::FETCH_ASSOC) as $wr) {
                $wid = (int)$wr['id'];
                if (!isset($seenWo[$wid])) {
                    $seenWo[$wid] = true;
                    $woRows[]     = $wr;
                }
            }
        }

        if (!empty($priorWoIds)) {
            $ph     = implode(',', array_fill(0, count($priorWoIds), '?'));
            $woStmt = $pdo->prepare("SELECT * FROM work_orders WHERE id IN ({$ph}) ORDER BY id ASC");
            $woStmt->execute($priorWoIds);
            foreach ($woStmt->fetchAll(PDO::FETCH_ASSOC) as $wr) {
                $wid = (int)$wr['id'];
                if (!isset($seenWo[$wid])) {
                    $seenWo[$wid] = true;
                    $woRows[]     = $wr;
                }
            }
        }

        if (!empty($woRows)) {
            $byVendor = [];
            foreach ($approvedItems as $ait) {
                $vKey = !empty($ait['vendor_id'])
                    ? ('id_' . (int)$ait['vendor_id'])
                    : ('name_' . strtolower(trim((string)$ait['vendor_name'])));
                $byVendor[$vKey]['vendor_id']   = !empty($ait['vendor_id']) ? (int)$ait['vendor_id'] : null;
                $byVendor[$vKey]['vendor_name'] = trim((string)$ait['vendor_name']);
                $byVendor[$vKey]['items'][]     = $ait;
            }

            $delWoItems  = $pdo->prepare('DELETE FROM work_order_items WHERE work_order_id = ?');
            $insWoItem   = $pdo->prepare('
                INSERT INTO work_order_items (work_order_id, sort_order, description, quantity, unit_label, unit_price, line_total)
                VALUES (?, ?, ?, ?, "Unit", ?, ?)
            ');
            $updWo       = $pdo->prepare('
                UPDATE work_orders
                SET branch_id = ?, reference_proposal = ?, subject = ?, currency = ?,
                    total_amount = ?, amount_in_words = ?, updated_at = NOW()
                WHERE id = ?
            ');
            $updPo       = $pdo->prepare('
                UPDATE purchases
                SET branch_id = ?, vendor_id = COALESCE(?, vendor_id), total_amount = ?, currency = ?
                WHERE id = ?
            ');
            $markItemWo  = $pdo->prepare('UPDATE quote_proposal_items SET generated_wo_id = ? WHERE id = ?');

            foreach ($woRows as $wr) {
                $woId    = (int)$wr['id'];
                $woVid   = !empty($wr['vendor_id']) ? (int)$wr['vendor_id'] : null;
                $woVname = strtolower(trim((string)($wr['vendor_company'] ?? '')));

                $matchedBundle = null;
                foreach ($byVendor as $bKey => $bundle) {
                    $bVid   = $bundle['vendor_id'];
                    $bVname = strtolower(trim((string)$bundle['vendor_name']));
                    if (($woVid !== null && $bVid === $woVid) || ($woVname !== '' && $bVname === $woVname)) {
                        $matchedBundle = $bundle;
                        unset($byVendor[$bKey]);
                        break;
                    }
                }

                $delWoItems->execute([$woId]);
                $woTotal = 0.0;

                if ($matchedBundle !== null) {
                    foreach ($matchedBundle['items'] as $idx => $vit) {
                        $lineTotal = round((float)$vit['total_local'], 2);
                        $woTotal  += $lineTotal;
                        $descFull  = $vit['model_name'] . (!empty($vit['specs_summary']) ? ("\n" . $vit['specs_summary']) : '');
                        $insWoItem->execute([
                            $woId,
                            $idx + 1,
                            $descFull,
                            (float)$vit['quantity'],
                            (float)$vit['unit_price_local'],
                            $lineTotal,
                        ]);
                        $markItemWo->execute([$woId, (int)$vit['id']]);
                    }
                }

                $woTotal = round($woTotal, 2);
                $words   = WorkOrderService::amountToWords($woTotal, $localCurr);
                $updWo->execute([
                    $branchId,
                    $proposalNo,
                    'Work Order — ' . $prop['title'],
                    $localCurr,
                    $woTotal,
                    $words,
                    $woId,
                ]);

                // Sync linked Purchase Order (PO) if this Work Order already generated a PO
                $poId = (int)($wr['purchase_id'] ?? 0);
                if ($poId > 0) {
                    $updPo->execute([
                        $branchId,
                        $woVid,
                        $woTotal,
                        $localCurr,
                        $poId,
                    ]);
                }
            }
        }

        // 2. Sync Linked Accounts Requisition Form
        $reqId = (int)($prop['generated_requisition_id'] ?? 0);
        if ($reqId > 0) {
            $reqStmt = $pdo->prepare('SELECT id, cash_advance_bdt, cash_advance_usd FROM requisitions WHERE id = ? LIMIT 1');
            $reqStmt->execute([$reqId]);
            $reqRow = $reqStmt->fetch(PDO::FETCH_ASSOC);

            if ($reqRow) {
                $advLocal = round((float)($reqRow['cash_advance_bdt'] ?? 0), 2);
                $advHq    = $localCurr === $targetCurr
                    ? $advLocal
                    : round($advLocal / $rate, 2);
                $totLocal = round(max(0.0, $subLocal - $advLocal), 2);
                $totHq    = round(max(0.0, $subHq - $advHq), 2);

                $updReq = $pdo->prepare('
                    UPDATE requisitions
                    SET branch_id = ?, local_currency = ?, target_currency = ?,
                        requestor_name = ?, department_name = ?, business_purpose = ?,
                        conversion_rate = ?, subtotal_bdt = ?, subtotal_usd = ?,
                        cash_advance_usd = ?, total_bdt = ?, total_usd = ?, updated_at = NOW()
                    WHERE id = ?
                ');
                $updReq->execute([
                    $branchId,
                    $localCurr,
                    $targetCurr,
                    $prop['requested_by'],
                    $prop['department_name'] ?? null,
                    $prop['title'] . ' (' . $proposalNo . ')',
                    $rate,
                    $subLocal,
                    $subHq,
                    $advHq,
                    $totLocal,
                    $totHq,
                    $reqId,
                ]);

                $pdo->prepare('DELETE FROM requisition_items WHERE requisition_id = ?')->execute([$reqId]);
                $reqItemIns = $pdo->prepare('
                    INSERT INTO requisition_items (requisition_id, sort_order, description, vendor_name, quantity, unit_price, currency, total_bdt, total_usd)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ');
                foreach ($approvedItems as $idx => $ait) {
                    $label = '[' . $ait['item_group'] . '] ' . $ait['model_name'];
                    $reqItemIns->execute([
                        $reqId,
                        $idx + 1,
                        $label,
                        $ait['vendor_name'],
                        (float)$ait['quantity'],
                        (float)$ait['unit_price_local'],
                        $localCurr,
                        (float)$ait['total_local'],
                        (float)$ait['total_hq'],
                    ]);
                }
            }
        }

        // 3. Sync Any Linked Expense Claims referencing this Proposal Number
        if (!empty($refNumbers)) {
            $expWhere  = [];
            $expParams = [];
            foreach ($refNumbers as $rn) {
                $expWhere[]  = 'business_purpose LIKE ?';
                $expParams[] = '%(' . $rn . ')%';
            }
            $expStmt = $pdo->prepare('SELECT id, cash_advance_bdt FROM expense_claims WHERE ' . implode(' OR ', $expWhere));
            $expStmt->execute($expParams);
            $expClaims = $expStmt->fetchAll(PDO::FETCH_ASSOC);

            if (!empty($expClaims)) {
                $updExp = $pdo->prepare('
                    UPDATE expense_claims
                    SET branch_id = ?, local_currency = ?, target_currency = ?,
                        employee_name = ?, department_name = ?, business_purpose = ?,
                        conversion_rate = ?, subtotal_bdt = ?, subtotal_usd = ?,
                        cash_advance_usd = ?, total_due_bdt = ?, total_due_usd = ?, updated_at = NOW()
                    WHERE id = ?
                ');
                $delExpItems = $pdo->prepare('DELETE FROM expense_items WHERE expense_claim_id = ?');
                $insExpItem  = $pdo->prepare('
                    INSERT INTO expense_items (expense_claim_id, sort_order, expense_date, description, category, quantity, unit_price, currency, total_bdt, total_usd)
                    VALUES (?, ?, ?, ?, "IT Equipment & Supplies", ?, ?, ?, ?, ?)
                ');
                $today = date('Y-m-d');

                foreach ($expClaims as $ec) {
                    $claimId  = (int)$ec['id'];
                    $advLocal = round((float)($ec['cash_advance_bdt'] ?? 0), 2);
                    $advHq    = $localCurr === $targetCurr ? $advLocal : round($advLocal / $rate, 2);
                    $dueLocal = round(max(0.0, $subLocal - $advLocal), 2);
                    $dueHq    = round(max(0.0, $subHq - $advHq), 2);

                    $updExp->execute([
                        $branchId,
                        $localCurr,
                        $targetCurr,
                        $prop['requested_by'],
                        $prop['department_name'] ?? null,
                        $prop['title'] . ' (' . $proposalNo . ')',
                        $rate,
                        $subLocal,
                        $subHq,
                        $advHq,
                        $dueLocal,
                        $dueHq,
                        $claimId,
                    ]);

                    $delExpItems->execute([$claimId]);
                    foreach ($approvedItems as $idx => $ait) {
                        $label = '[' . $ait['item_group'] . '] ' . $ait['model_name'] . ' (' . $ait['vendor_name'] . ')';
                        $insExpItem->execute([
                            $claimId,
                            $idx + 1,
                            $today,
                            $label,
                            (float)$ait['quantity'],
                            (float)$ait['unit_price_local'],
                            $localCurr,
                            (float)$ait['total_local'],
                            (float)$ait['total_hq'],
                        ]);
                    }
                }
            }
        }
    }

    /**
     * Save Manager/Boss selection of approved items, lock the public link, and append to the approval audit log.
     *
     * @param array<int, int|string> $approvedItemIds
     */
    public static function recordApprovalSelection(
        PDO $pdo,
        int $proposalId,
        array $approvedItemIds,
        string $approverName,
        string $remarks,
        string $ipAddress,
        string $channel = 'Public Approval Link'
    ): void {
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $approvedItemIds), static fn($v) => $v > 0)));
        if (empty($cleanIds)) {
            throw new RuntimeException('Please select at least one vendor item option to approve.');
        }

        $prop = self::findProposalWithItems($pdo, $proposalId);
        if (!$prop) {
            throw new RuntimeException('Quote proposal not found.');
        }

        if ($channel === 'Public Approval Link' && (int)($prop['approval_locked'] ?? 0) === 1) {
            throw new RuntimeException('This approval link has already been submitted and locked. Request IT Procurement to regenerate and resend a new link if changes are needed.');
        }

        $selectedLabels = [];
        foreach (($prop['items'] ?? []) as $it) {
            if (in_array((int)$it['id'], $cleanIds, true)) {
                $selectedLabels[] = $it['vendor_name'] . ': ' . $it['model_name'];
            }
        }

        $history   = $prop['approval_history'] ?? [];
        $actor     = trim($approverName) !== '' ? trim($approverName) : 'Management';
        $history[] = [
            'action'    => 'Approved & Locked',
            'actor'     => $actor,
            'channel'   => $channel,
            'ip'        => $ipAddress,
            'timestamp' => gmdate('Y-m-d H:i:s') . ' UTC',
            'items'     => $selectedLabels,
            'remarks'   => trim($remarks),
        ];

        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE quote_proposal_items SET is_approved = 0 WHERE proposal_id = ?')->execute([$proposalId]);

            $placeholders = implode(',', array_fill(0, count($cleanIds), '?'));
            $params       = array_merge([$proposalId], $cleanIds);
            $updItems     = $pdo->prepare("UPDATE quote_proposal_items SET is_approved = 1 WHERE proposal_id = ? AND id IN ({$placeholders})");
            $updItems->execute($params);

            $updProp = $pdo->prepare('
                UPDATE quote_proposals
                SET status = "approved",
                    approval_locked = 1,
                    approved_by_name = ?,
                    approved_at = NOW(),
                    approval_ip = ?,
                    approval_remarks = ?,
                    approval_history_json = ?
                WHERE id = ?
            ');
            $updProp->execute([
                $actor,
                $ipAddress,
                trim($remarks) !== '' ? trim($remarks) : null,
                json_encode($history, JSON_UNESCAPED_UNICODE),
                $proposalId,
            ]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Unlock a previously approved proposal, rotate its security token so old links cannot be reused,
     * and log the reopen action in approval_history_json.
     */
    public static function reopenForReapproval(PDO $pdo, int $proposalId, string $adminName, string $reason, string $ipAddress): string
    {
        $prop = self::findProposalWithItems($pdo, $proposalId);
        if (!$prop) {
            throw new RuntimeException('Quote proposal not found.');
        }

        $newToken  = bin2hex(random_bytes(24));
        $history   = $prop['approval_history'] ?? [];
        $history[] = [
            'action'    => 'Re-opened & New Link Generated',
            'actor'     => $adminName !== '' ? $adminName : 'IT Administrator',
            'channel'   => 'Internal Portal',
            'ip'        => $ipAddress,
            'timestamp' => gmdate('Y-m-d H:i:s') . ' UTC',
            'items'     => [],
            'remarks'   => trim($reason) !== '' ? trim($reason) : 'Unlocked for revised vendor selection',
        ];

        $upd = $pdo->prepare('
            UPDATE quote_proposals
            SET approval_token = ?,
                approval_locked = 0,
                status = "sent",
                approval_history_json = ?
            WHERE id = ?
        ');
        $upd->execute([
            $newToken,
            json_encode($history, JSON_UNESCAPED_UNICODE),
            $proposalId,
        ]);

        return $newToken;
    }

    /**
     * Automatically convert all approved items in a Quote Proposal into:
     * 1) Separate Vendor Work Orders (grouped 1 per winning vendor), AND/OR
     * 2) An Accounts Requisition Form, AND/OR
     * 3) An Expense Reimbursement Claim for Accounts.
     *
     * @return array{work_orders: array<int, string>, req_number: ?string, claim_number: ?string}
     */
    public static function convertApprovedItems(
        PDO $pdo,
        int $proposalId,
        bool $createWorkOrders,
        bool $createRequisition,
        bool $createExpenseClaim,
        int $userId
    ): array {
        $prop = self::findProposalWithItems($pdo, $proposalId);
        if (!$prop) {
            throw new RuntimeException('Quote proposal not found.');
        }
        $approvedItems = $prop['approved_items'] ?? [];
        if (empty($approvedItems)) {
            throw new RuntimeException('No approved items found. Approve at least one vendor option first.');
        }

        $today      = date('Y-m-d');
        $branchId   = !empty($prop['branch_id']) ? (int)$prop['branch_id'] : null;
        $localCurr  = strtoupper((string)($prop['local_currency'] ?? 'BDT')) ?: 'BDT';
        $targetCurr = strtoupper((string)($prop['target_currency'] ?? 'USD')) ?: 'USD';
        $rate       = max(0.0001, (float)($prop['conversion_rate'] ?? 1.0));
        $createdWos = [];
        $reqNumber  = null;
        $claimNo    = null;

        $pdo->beginTransaction();
        try {
            if ($createWorkOrders) {
                $byVendor = [];
                foreach ($approvedItems as $it) {
                    if (!empty($it['generated_wo_id'])) {
                        continue;
                    }
                    $vKey = !empty($it['vendor_id'])
                        ? ('id_' . (int)$it['vendor_id'])
                        : ('name_' . strtolower(trim((string)$it['vendor_name'])));
                    $byVendor[$vKey]['vendor_id']   = !empty($it['vendor_id']) ? (int)$it['vendor_id'] : null;
                    $byVendor[$vKey]['vendor_name'] = trim((string)$it['vendor_name']);
                    $byVendor[$vKey]['items'][]     = $it;
                }

                $sigName  = (string)setting('wo_default_sig_name', '');
                $sigTitle = (string)setting('wo_default_sig_title', '');
                $sigPhone = (string)setting('wo_default_sig_phone', '');
                $sigEmail = (string)setting('wo_default_sig_email', '');
                $intro    = (string)setting('wo_preset_priced_intro', WorkOrderService::DEFAULT_INTRO_PRICED);
                $terms    = (string)setting('wo_preset_priced_terms', WorkOrderService::DEFAULT_TERMS_PRICED);

                foreach ($byVendor as $vBundle) {
                    $vName    = $vBundle['vendor_name'];
                    $vId      = $vBundle['vendor_id'];
                    $vContact = '';
                    $vEmail   = '';
                    $vPhone   = '';
                    $vAddr    = '';

                    if ($vId !== null) {
                        $vLookup = $pdo->prepare('SELECT * FROM vendors WHERE id = ? LIMIT 1');
                        $vLookup->execute([$vId]);
                        $vRow = $vLookup->fetch(PDO::FETCH_ASSOC);
                        if ($vRow) {
                            $vName    = (string)$vRow['name'];
                            $vContact = (string)($vRow['contact_name'] ?? '');
                            $vEmail   = (string)($vRow['email'] ?? '');
                            $vPhone   = (string)($vRow['phone'] ?? '');
                            $vAddr    = (string)($vRow['address'] ?? '');
                        }
                    } elseif ($vName !== '') {
                        $vLookup = $pdo->prepare('SELECT * FROM vendors WHERE LOWER(name) = LOWER(?) LIMIT 1');
                        $vLookup->execute([$vName]);
                        $vRow = $vLookup->fetch(PDO::FETCH_ASSOC);
                        if ($vRow) {
                            $vId      = (int)$vRow['id'];
                            $vContact = (string)($vRow['contact_name'] ?? '');
                            $vEmail   = (string)($vRow['email'] ?? '');
                            $vPhone   = (string)($vRow['phone'] ?? '');
                            $vAddr    = (string)($vRow['address'] ?? '');
                        }
                    }

                    $woNum   = WorkOrderService::nextWorkOrderNumber($pdo, $today);
                    $woTotal = 0.0;
                    foreach ($vBundle['items'] as $vit) {
                        $woTotal += (float)$vit['total_local'];
                    }
                    $words = WorkOrderService::amountToWords($woTotal, $localCurr);

                    $woIns = $pdo->prepare('
                        INSERT INTO work_orders (
                            wo_number, branch_id, wo_date, wo_mode, status, vendor_id, vendor_company,
                            recipient_name, vendor_address, vendor_email, vendor_phone,
                            reference_proposal, subject, salutation, intro_text, item_col_label,
                            currency, total_amount, amount_in_words, terms_text,
                            signatory_name, signatory_title, signatory_phone, signatory_email,
                            created_by, created_at
                        ) VALUES (?, ?, ?, "priced", "issued", ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "Descriptions Of Items", ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                    ');
                    $salut = $vContact !== '' ? ('Dear ' . $vContact . ',') : 'Dear Sir/Madam,';
                    $woIns->execute([
                        $woNum,
                        $branchId,
                        $today,
                        $vId,
                        $vName,
                        $vContact !== '' ? $vContact : null,
                        $vAddr !== '' ? $vAddr : null,
                        $vEmail !== '' ? $vEmail : null,
                        $vPhone !== '' ? $vPhone : null,
                        $prop['proposal_number'],
                        'Work Order — ' . $prop['title'],
                        $salut,
                        $intro,
                        $localCurr,
                        round($woTotal, 2),
                        $words,
                        $terms,
                        $sigName ?: null,
                        $sigTitle ?: null,
                        $sigPhone ?: null,
                        $sigEmail ?: null,
                        $userId,
                    ]);
                    $woId = (int)$pdo->lastInsertId();

                    $woItemIns = $pdo->prepare('
                        INSERT INTO work_order_items (work_order_id, sort_order, description, quantity, unit_label, unit_price, line_total)
                        VALUES (?, ?, ?, ?, "Unit", ?, ?)
                    ');
                    $markItemWo = $pdo->prepare('UPDATE quote_proposal_items SET generated_wo_id = ? WHERE id = ?');

                    foreach ($vBundle['items'] as $idx => $vit) {
                        $descFull = $vit['model_name'] . (!empty($vit['specs_summary']) ? ("\n" . $vit['specs_summary']) : '');
                        $woItemIns->execute([
                            $woId,
                            $idx + 1,
                            $descFull,
                            (float)$vit['quantity'],
                            (float)$vit['unit_price_local'],
                            (float)$vit['total_local'],
                        ]);
                        $markItemWo->execute([$woId, (int)$vit['id']]);
                    }

                    $createdWos[] = $woNum;
                }
            }

            if ($createRequisition && empty($prop['generated_requisition_id'])) {
                $reqNumber = RequisitionExpenseService::nextRequisitionNumber($pdo, $today);
                $subLocal  = (float)$prop['approved_total_local'];
                $subHq     = (float)$prop['approved_total_hq'];

                $reqIns = $pdo->prepare('
                    INSERT INTO requisitions (
                        req_number, branch_id, local_currency, target_currency,
                        requestor_name, manager_name, department_name,
                        business_purpose, period_from, period_to, submitted_date,
                        conversion_rate, subtotal_bdt, subtotal_usd,
                        cash_advance_bdt, cash_advance_usd, total_bdt, total_usd, status, created_by, created_at
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 0, ?, ?, "approved", ?, NOW())
                ');
                $reqIns->execute([
                    $reqNumber,
                    $branchId,
                    $localCurr,
                    $targetCurr,
                    $prop['requested_by'],
                    $prop['approved_by_name'] ?? null,
                    $prop['department_name'] ?? null,
                    $prop['title'] . ' (' . $prop['proposal_number'] . ')',
                    $today,
                    $today,
                    $today,
                    $rate,
                    round($subLocal, 2),
                    round($subHq, 2),
                    round($subLocal, 2),
                    round($subHq, 2),
                    $userId,
                ]);
                $reqId = (int)$pdo->lastInsertId();

                $reqItemIns = $pdo->prepare('
                    INSERT INTO requisition_items (requisition_id, sort_order, description, vendor_name, quantity, unit_price, currency, total_bdt, total_usd)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ');
                foreach ($approvedItems as $idx => $ait) {
                    $label = '[' . $ait['item_group'] . '] ' . $ait['model_name'];
                    $reqItemIns->execute([
                        $reqId,
                        $idx + 1,
                        $label,
                        $ait['vendor_name'],
                        (float)$ait['quantity'],
                        (float)$ait['unit_price_local'],
                        $localCurr,
                        (float)$ait['total_local'],
                        (float)$ait['total_hq'],
                    ]);
                }

                $pdo->prepare('UPDATE quote_proposals SET generated_requisition_id = ? WHERE id = ?')
                    ->execute([$reqId, $proposalId]);
            }

            if ($createExpenseClaim) {
                $claimNo  = RequisitionExpenseService::nextExpenseNumber($pdo, $today);
                $subLocal = (float)$prop['approved_total_local'];
                $subHq    = (float)$prop['approved_total_hq'];

                $expIns = $pdo->prepare('
                    INSERT INTO expense_claims (
                        claim_number, branch_id, local_currency, target_currency,
                        employee_name, manager_name, department_name,
                        business_purpose, period_from, period_to, submitted_date,
                        conversion_rate, subtotal_bdt, subtotal_usd,
                        cash_advance_bdt, cash_advance_usd, total_due_bdt, total_due_usd, status, created_by, created_at
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 0, ?, ?, "approved", ?, NOW())
                ');
                $expIns->execute([
                    $claimNo,
                    $branchId,
                    $localCurr,
                    $targetCurr,
                    $prop['requested_by'],
                    $prop['approved_by_name'] ?? null,
                    $prop['department_name'] ?? null,
                    $prop['title'] . ' (' . $prop['proposal_number'] . ')',
                    $today,
                    $today,
                    $today,
                    $rate,
                    round($subLocal, 2),
                    round($subHq, 2),
                    round($subLocal, 2),
                    round($subHq, 2),
                    $userId,
                ]);
                $claimId = (int)$pdo->lastInsertId();

                $expItemIns = $pdo->prepare('
                    INSERT INTO expense_items (expense_claim_id, sort_order, expense_date, description, category, quantity, unit_price, currency, total_bdt, total_usd)
                    VALUES (?, ?, ?, ?, "IT Equipment & Supplies", ?, ?, ?, ?, ?)
                ');
                foreach ($approvedItems as $idx => $ait) {
                    $label = '[' . $ait['item_group'] . '] ' . $ait['model_name'] . ' (' . $ait['vendor_name'] . ')';
                    $expItemIns->execute([
                        $claimId,
                        $idx + 1,
                        $today,
                        $label,
                        (float)$ait['quantity'],
                        (float)$ait['unit_price_local'],
                        $localCurr,
                        (float)$ait['total_local'],
                        (float)$ait['total_hq'],
                    ]);
                }
            }

            $pdo->prepare('UPDATE quote_proposals SET status = "converted" WHERE id = ?')->execute([$proposalId]);
            $pdo->commit();

            return [
                'work_orders'  => $createdWos,
                'req_number'   => $reqNumber,
                'claim_number' => $claimNo,
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
