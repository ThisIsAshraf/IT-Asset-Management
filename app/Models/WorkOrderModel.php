<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\WorkOrderService;
use PDO;
use RuntimeException;
use Throwable;

final class WorkOrderModel
{
    /**
     * Fetch all Work Orders with item counts, branch info, and linked PO numbers, plus active vendors & branches.
     *
     * @return array<string, mixed>
     */
    public static function getIndexData(PDO $pdo, ?int $editId = null, ?int $cloneId = null): array
    {
        $workOrders = $pdo->query('
            SELECT w.*, u.name AS creator_name, p.po_number AS linked_po_number,
                   b.code AS branch_code, b.name AS branch_name,
                   (SELECT COUNT(*) FROM work_order_items i WHERE i.work_order_id = w.id) AS item_count
            FROM work_orders w
            LEFT JOIN users u ON u.id = w.created_by
            LEFT JOIN purchases p ON p.id = w.purchase_id
            LEFT JOIN branches b ON b.id = w.branch_id
            ORDER BY w.wo_date DESC, w.id DESC
        ')->fetchAll(PDO::FETCH_ASSOC);

        $vendors = $pdo->query('SELECT id, name, branch_id, contact_name, email, phone, address FROM vendors ORDER BY name ASC')
            ->fetchAll(PDO::FETCH_ASSOC);

        $branches = $pdo->query('SELECT id, code, name, currency_code FROM branches WHERE is_active = 1 ORDER BY name ASC')
            ->fetchAll(PDO::FETCH_ASSOC);

        $editing = null;
        if ($editId !== null && $editId > 0) {
            $editing = self::findWithItems($pdo, $editId);
        } elseif ($cloneId !== null && $cloneId > 0) {
            $cloned = self::findWithItems($pdo, $cloneId);
            if ($cloned !== null) {
                $cloned['id']        = 0;
                $cloned['wo_date']   = date('Y-m-d');
                $cloned['wo_number'] = WorkOrderService::nextWorkOrderNumber($pdo, date('Y-m-d'));
                $cloned['status']    = 'issued';
                $editing             = $cloned;
            }
        }

        return [
            'workOrders'   => $workOrders,
            'vendors'      => $vendors,
            'branches'     => $branches,
            'editing'      => $editing,
            'nextWoNumber' => WorkOrderService::nextWorkOrderNumber($pdo, date('Y-m-d')),
            'presets'      => WorkOrderService::getPresets(),
        ];
    }

    /**
     * Fetch a single Work Order along with its branch info and ordered line items.
     *
     * @return array<string, mixed>|null
     */
    public static function findWithItems(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare('
            SELECT w.*, u.name AS creator_name, p.po_number AS linked_po_number,
                   b.code AS branch_code, b.name AS branch_name
            FROM work_orders w
            LEFT JOIN users u ON u.id = w.created_by
            LEFT JOIN purchases p ON p.id = w.purchase_id
            LEFT JOIN branches b ON b.id = w.branch_id
            WHERE w.id = ?
            LIMIT 1
        ');
        $stmt->execute([$id]);
        $wo = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$wo) {
            return null;
        }

        $iStmt = $pdo->prepare('SELECT * FROM work_order_items WHERE work_order_id = ? ORDER BY sort_order ASC, id ASC');
        $iStmt->execute([$id]);
        $wo['items'] = $iStmt->fetchAll(PDO::FETCH_ASSOC);

        return $wo;
    }

    /**
     * Create or update a Work Order and its line items inside an atomic transaction.
     *
     * @param array<string, mixed> $post
     */
    public static function saveWorkOrder(PDO $pdo, array $post, int $userId): int
    {
        $id       = (int)($post['id'] ?? 0);
        $branchId = (int)($post['branch_id'] ?? 0) ?: null;
        $woDate   = trim((string)($post['wo_date'] ?? date('Y-m-d'))) ?: date('Y-m-d');
        $woNumber = trim((string)($post['wo_number'] ?? ''));
        if ($woNumber === '') {
            $woNumber = WorkOrderService::nextWorkOrderNumber($pdo, $woDate);
        }

        $woMode = ($post['wo_mode'] ?? 'priced') === 'unpriced' ? 'unpriced' : 'priced';
        $status = in_array($post['status'] ?? 'issued', ['draft', 'issued', 'delivered', 'completed', 'cancelled'], true)
            ? (string)$post['status']
            : 'issued';

        $vendorId      = (int)($post['vendor_id'] ?? 0) ?: null;
        $recipientName = trim((string)($post['recipient_name'] ?? ''));
        $recipientTitl = trim((string)($post['recipient_title'] ?? ''));
        $vendorCompany = trim((string)($post['vendor_company'] ?? ''));
        $vendorAddress = trim((string)($post['vendor_address'] ?? ''));
        $vendorEmail   = trim((string)($post['vendor_email'] ?? ''));
        $vendorPhone   = trim((string)($post['vendor_phone'] ?? ''));
        $refProposal   = trim((string)($post['reference_proposal'] ?? ''));
        $proposalDate  = trim((string)($post['proposal_date'] ?? ''));
        $subject       = trim((string)($post['subject'] ?? ''));
        $salutation    = trim((string)($post['salutation'] ?? ''));
        $introText     = trim((string)($post['intro_text'] ?? ''));
        $secondaryNote = trim((string)($post['secondary_note'] ?? ''));
        $itemColLabel  = trim((string)($post['item_col_label'] ?? 'Descriptions Of Items')) ?: 'Descriptions Of Items';
        $currency      = strtoupper(trim((string)($post['currency'] ?? 'BDT'))) ?: 'BDT';
        $termsText     = trim((string)($post['terms_text'] ?? ''));
        $sigName       = trim((string)($post['signatory_name'] ?? ''));
        $sigTitle      = trim((string)($post['signatory_title'] ?? ''));
        $sigPhone      = trim((string)($post['signatory_phone'] ?? ''));
        $sigEmail      = trim((string)($post['signatory_email'] ?? ''));

        if ($vendorCompany === '' || $subject === '') {
            throw new RuntimeException('Vendor Company Name and Work Order Subject are required.');
        }

        $descs  = is_array($post['item_description'] ?? null) ? $post['item_description'] : [];
        $qtys   = is_array($post['item_quantity'] ?? null) ? $post['item_quantity'] : [];
        $units  = is_array($post['item_unit'] ?? null) ? $post['item_unit'] : [];
        $prices = is_array($post['item_unit_price'] ?? null) ? $post['item_unit_price'] : [];

        $cleanItems = [];
        $grandTotal = 0.0;

        foreach ($descs as $idx => $rawDesc) {
            $desc = trim((string)$rawDesc);
            if ($desc === '') {
                continue;
            }
            $qty  = isset($qtys[$idx]) && is_numeric($qtys[$idx]) ? max(0.01, (float)$qtys[$idx]) : 1.0;
            $unit = trim((string)($units[$idx] ?? 'Unit')) ?: 'Unit';

            $uPrice = null;
            $lTotal = null;
            if ($woMode === 'priced') {
                $uPrice = isset($prices[$idx]) && is_numeric($prices[$idx]) ? round((float)$prices[$idx], 2) : 0.0;
                $lTotal = round($qty * $uPrice, 2);
                $grandTotal += $lTotal;
            }

            $cleanItems[] = [
                'description' => $desc,
                'quantity'    => $qty,
                'unit_label'  => $unit,
                'unit_price'  => $uPrice,
                'line_total'  => $lTotal,
            ];
        }

        if (empty($cleanItems)) {
            throw new RuntimeException('Please add at least one line item description to the Work Order.');
        }

        $customWords = trim((string)($post['amount_in_words'] ?? ''));
        $amountWords = ($woMode === 'priced')
            ? ($customWords !== '' ? $customWords : WorkOrderService::amountToWords($grandTotal, $currency))
            : null;

        $pdo->beginTransaction();
        try {
            if ($vendorId === null && !empty($post['save_new_vendor'])) {
                $vIns = $pdo->prepare('
                    INSERT INTO vendors(name, branch_id, contact_name, email, phone, address, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, NOW())
                ');
                $vIns->execute([
                    $vendorCompany,
                    $branchId,
                    $recipientName !== '' ? $recipientName : null,
                    $vendorEmail !== '' ? $vendorEmail : null,
                    $vendorPhone !== '' ? $vendorPhone : null,
                    $vendorAddress !== '' ? $vendorAddress : null,
                ]);
                $vendorId = (int)$pdo->lastInsertId();
            }

            if ($id > 0) {
                $upd = $pdo->prepare('
                    UPDATE work_orders SET
                        wo_number = ?, branch_id = ?, wo_date = ?, wo_mode = ?, status = ?,
                        vendor_id = ?, recipient_name = ?, recipient_title = ?,
                        vendor_company = ?, vendor_address = ?, vendor_email = ?, vendor_phone = ?,
                        reference_proposal = ?, proposal_date = ?, subject = ?, salutation = ?,
                        intro_text = ?, secondary_note = ?, item_col_label = ?,
                        currency = ?, total_amount = ?, amount_in_words = ?, terms_text = ?,
                        signatory_name = ?, signatory_title = ?, signatory_phone = ?, signatory_email = ?
                    WHERE id = ?
                ');
                $upd->execute([
                    $woNumber,
                    $branchId,
                    $woDate,
                    $woMode,
                    $status,
                    $vendorId,
                    $recipientName ?: null,
                    $recipientTitl ?: null,
                    $vendorCompany,
                    $vendorAddress ?: null,
                    $vendorEmail ?: null,
                    $vendorPhone ?: null,
                    $refProposal ?: null,
                    $proposalDate ?: null,
                    $subject,
                    $salutation ?: null,
                    $introText ?: null,
                    $secondaryNote ?: null,
                    $itemColLabel,
                    $currency,
                    round($grandTotal, 2),
                    $amountWords,
                    $termsText ?: null,
                    $sigName ?: null,
                    $sigTitle ?: null,
                    $sigPhone ?: null,
                    $sigEmail ?: null,
                    $id,
                ]);

                $pdo->prepare('DELETE FROM work_order_items WHERE work_order_id = ?')->execute([$id]);
                $woId = $id;
            } else {
                $ins = $pdo->prepare('
                    INSERT INTO work_orders (
                        wo_number, branch_id, wo_date, wo_mode, status,
                        vendor_id, recipient_name, recipient_title,
                        vendor_company, vendor_address, vendor_email, vendor_phone,
                        reference_proposal, proposal_date, subject, salutation,
                        intro_text, secondary_note, item_col_label,
                        currency, total_amount, amount_in_words, terms_text,
                        signatory_name, signatory_title, signatory_phone, signatory_email,
                        created_by, created_at
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                ');
                $ins->execute([
                    $woNumber,
                    $branchId,
                    $woDate,
                    $woMode,
                    $status,
                    $vendorId,
                    $recipientName ?: null,
                    $recipientTitl ?: null,
                    $vendorCompany,
                    $vendorAddress ?: null,
                    $vendorEmail ?: null,
                    $vendorPhone ?: null,
                    $refProposal ?: null,
                    $proposalDate ?: null,
                    $subject,
                    $salutation ?: null,
                    $introText ?: null,
                    $secondaryNote ?: null,
                    $itemColLabel,
                    $currency,
                    round($grandTotal, 2),
                    $amountWords,
                    $termsText ?: null,
                    $sigName ?: null,
                    $sigTitle ?: null,
                    $sigPhone ?: null,
                    $sigEmail ?: null,
                    $userId,
                ]);
                $woId = (int)$pdo->lastInsertId();
            }

            $itemIns = $pdo->prepare('
                INSERT INTO work_order_items(work_order_id, sort_order, description, quantity, unit_label, unit_price, line_total)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ');
            foreach ($cleanItems as $i => $item) {
                $itemIns->execute([
                    $woId,
                    $i + 1,
                    $item['description'],
                    $item['quantity'],
                    $item['unit_label'],
                    $item['unit_price'],
                    $item['line_total'],
                ]);
            }

            $pdo->commit();
            return $woId;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Update Work Order lifecycle status.
     */
    public static function updateStatus(PDO $pdo, int $id, string $status): void
    {
        $allowed = ['draft', 'issued', 'delivered', 'completed', 'cancelled'];
        if (!in_array($status, $allowed, true)) {
            return;
        }
        $pdo->prepare('UPDATE work_orders SET status = ? WHERE id = ?')->execute([$status, $id]);
    }

    /**
     * Convert a Work Order into a formal Purchase Order record in `purchases` and link it,
     * preserving the Work Order's branch_id.
     */
    public static function convertToPurchaseOrder(PDO $pdo, int $woId, int $userId): int
    {
        $wo = self::findWithItems($pdo, $woId);
        if (!$wo) {
            throw new RuntimeException('Work Order not found.');
        }
        if (!empty($wo['purchase_id'])) {
            return (int)$wo['purchase_id'];
        }

        $pdo->beginTransaction();
        try {
            $summaryLines = [];
            foreach ($wo['items'] as $idx => $it) {
                $summaryLines[] = ($idx + 1) . '. ' . $it['description'] . ' x ' . rtrim(rtrim((string)$it['quantity'], '0'), '.') . ' ' . $it['unit_label'];
            }
            $notes = "Generated from Work Order {$wo['wo_number']} ({$wo['subject']})\n" . implode("\n", $summaryLines);

            $poStmt = $pdo->prepare('
                INSERT INTO purchases(po_number, branch_id, vendor_id, purchase_date, total_amount, currency, notes, created_by, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ');
            $poStmt->execute([
                $wo['wo_number'],
                !empty($wo['branch_id']) ? (int)$wo['branch_id'] : null,
                $wo['vendor_id'] ?: null,
                $wo['wo_date'],
                (float)$wo['total_amount'] > 0 ? (float)$wo['total_amount'] : null,
                $wo['currency'] ?: 'BDT',
                $notes,
                $userId,
            ]);
            $poId = (int)$pdo->lastInsertId();

            $pdo->prepare("UPDATE work_orders SET purchase_id = ?, status = 'completed' WHERE id = ?")
                ->execute([$poId, $woId]);

            $pdo->commit();
            return $poId;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Delete a Work Order by ID.
     */
    public static function deleteWorkOrder(PDO $pdo, int $id): void
    {
        $pdo->prepare('DELETE FROM work_orders WHERE id = ?')->execute([$id]);
    }
}
