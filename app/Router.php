<?php

namespace App;

use PDO;

final class Router
{
    public static function dispatch(): void
    {
        verify_csrf();
        $page = $_GET['page'] ?? 'dashboard';

        // 1. Process all form submissions first
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            self::handlePost($page);
            return;
        }

        // 2. Public / Guest GET Routes
        if ($page === 'login') {
            self::login();
            return;
        }

        // 3. User Session Actions
        if ($page === 'logout') {
            Auth::requireLogin();
            Auth::logout();
            redirect(url('login'));
        }

        // 4. APIs & Downloads
        if ($page === 'api-category-specs') {
            Auth::requireLogin();
            self::apiCategorySpecs();
            return;
        }

        if ($page === 'export-csv') {
            Auth::requireLogin();
            require_once ROOT_PATH . '/app/Exports.php';
            Exports::csv();
        }

        if ($page === 'export-pdf') {
            Auth::requireLogin();
            require_once ROOT_PATH . '/app/Exports.php';
            Exports::pdf();
        }

        if ($page === 'import-template') {
            Auth::requireLogin();
            ImportService::downloadTemplate();
        }

        if ($page === 'label') {
            Auth::requireLogin();
            self::label();
            return;
        }

        if ($page === 'label-sheet') {
            Auth::requireLogin();
            self::labelSheet();
            return;
        }

        if ($page === 'clearance-print') {
            Auth::requireLogin();
            self::clearancePrint();
            return;
        }

        if ($page === 'scan') {
            Auth::requireLogin();
            self::scanner();
            return;
        }

        if ($page === 'api-lookup-tag') {
            Auth::requireLogin();
            self::apiLookupTag();
            return;
        }

        if ($page === 'api-alerts') {
            Auth::requireLogin();
            header('Content-Type: application/json');
            echo json_encode([
                'count'  => NotificationService::countPendingAlerts(),
                'alerts' => NotificationService::getActiveAlerts()
            ]);
            exit;
        }

        if ($page === 'audit-logs') {
            Auth::requireRole(['Super Admin', 'IT Administrator']);
            self::auditLogsView();
            return;
        }

        if ($page === 'attachment') {
            Auth::requireLogin();
            $attId = (int)($_GET['id'] ?? 0);
            UploadService::serve($attId);
        }

        if ($page === 'settings') {
            \App\Controllers\SettingsController::index();
            return;
        }

        // 5. Catch-all guard for internal views
        Auth::requireLogin();

        self::render($page);
    }

    private static function handlePost(string $page): void
    {
        $pdo = Database::pdo();
        $currentUser = Auth::user();
        $uid = $currentUser ? (int)($currentUser['id'] ?? 0) : 0;

        // --- AUTHENTICATION (GUEST ACTION) ---
        if ($page === 'login') {
            $email = trim($_POST['email'] ?? '');
            $password = $_POST['password'] ?? '';

            if ($email === '' || $password === '') {
                flash('danger', 'Please enter both your work email and password.');
                redirect(url('login'));
                return;
            }

            if (\App\Auth::login($email, $password)) {
                $user = \App\Auth::user();
                if (function_exists('audit')) {
                    audit('login', 'user', (int)$user['id'], ['email' => $email]);
                }
                flash('success', 'Welcome back, ' . htmlspecialchars($user['name']) . '!');
                redirect(url('dashboard'));
                return;
            }

            flash('danger', 'Invalid work email address or password.');
            redirect(url('login'));
            return;
        }

        // --- USER & RBAC ACTIONS ---
        if ($page === 'user-create') {
            Auth::requireRole(['Super Admin']);
            $name = trim($_POST['name'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $password = $_POST['password'] ?? '';
            $roleId = (int)($_POST['role_id'] ?? 0);
            $branchId = (int)($_POST['branch_id'] ?? 0) ?: null;

            if ($name === '' || $email === '' || $password === '' || $roleId <= 0) {
                flash('danger', 'Name, email, password, and role are required.');
                redirect(url('users'));
            }

            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                flash('danger', 'Please enter a valid email address.');
                redirect(url('users'));
            }

            try {
                $check = $pdo->prepare('SELECT id FROM users WHERE email = ?');
                $check->execute([$email]);
                if ($check->fetch()) {
                    throw new \RuntimeException("A user with email [{$email}] already exists.");
                }

                $hash = password_hash($password, PASSWORD_BCRYPT);
                $stmt = $pdo->prepare('INSERT INTO users(name, email, password_hash, role_id, branch_id, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, ?, 1, NOW(), NOW())');
                $stmt->execute([$name, $email, $hash, $roleId, $branchId]);
                $newId = (int)$pdo->lastInsertId();

                audit('create', 'user', $newId, ['email' => $email, 'role_id' => $roleId]);
                flash('success', "User account [{$name}] created successfully.");
            } catch (\Throwable $e) {
                flash('danger', 'Failed to create user: ' . $e->getMessage());
            }
            redirect(url('users'));
        }

        if ($page === 'user-toggle') {
            Auth::requireRole(['Super Admin']);
            $targetId = (int)($_POST['user_id'] ?? 0);

            if ($targetId === $uid) {
                flash('danger', 'You cannot disable your own active account.');
                redirect(url('users'));
            }

            $stmt = $pdo->prepare('UPDATE users SET is_active = IF(is_active = 1, 0, 1), updated_at = NOW() WHERE id = ?');
            $stmt->execute([$targetId]);

            audit('toggle_status', 'user', $targetId);
            flash('success', 'User account status updated.');
            redirect(url('users'));
        }

        if ($page === 'user-reset-password') {
            Auth::requireRole(['Super Admin']);
            $targetId = (int)($_POST['user_id'] ?? 0);
            $newPassword = $_POST['new_password'] ?? '';

            if ($targetId <= 0 || strlen($newPassword) < 6) {
                flash('danger', 'New password must be at least 6 characters.');
                redirect(url('users'));
            }

            $hash = password_hash($newPassword, PASSWORD_BCRYPT);
            $stmt = $pdo->prepare('UPDATE users SET password_hash = ?, updated_at = NOW() WHERE id = ?');
            $stmt->execute([$hash, $targetId]);

            audit('password_reset', 'user', $targetId);
            flash('success', 'User password has been updated.');
            redirect(url('users'));
        }

        // --- ASSET DISPOSAL / DECOMMISSION ACTION ---
        if ($page === 'asset-dispose') {
            Auth::requireRole(['Super Admin', 'IT Administrator']);
            $assetId = (int)($_POST['asset_id'] ?? 0);
            $method = $_POST['disposal_method'] ?? 'scrapped';
            $salvage = is_numeric($_POST['salvage_value'] ?? null) ? (float)$_POST['salvage_value'] : 0.00;
            $currency = strtoupper(trim($_POST['currency'] ?? 'USD')) ?: 'USD';
            $reason = trim($_POST['reason'] ?? '');
            $newStatus = ($method === 'lost_stolen') ? 'missing' : 'retired';

            if ($assetId <= 0 || $reason === '') {
                flash('danger', 'Valid asset and disposal justification reason are required.');
                redirect(url('asset', ['id' => $assetId]));
            }

            $pdo->beginTransaction();
            try {
                $curAsn = $pdo->prepare('UPDATE asset_assignments SET returned_at = NOW(), condition_in = "damaged", return_notes = CONCAT("Decommissioned/Disposed: ", ?), received_by = ? WHERE asset_id = ? AND returned_at IS NULL');
                $curAsn->execute([$reason, $uid, $assetId]);

                $upAst = $pdo->prepare('UPDATE assets SET status = ?, retired_at = NOW(), updated_at = NOW() WHERE id = ?');
                $upAst->execute([$newStatus, $assetId]);

                $insDisp = $pdo->prepare('INSERT INTO asset_disposals(asset_id, disposal_date, disposal_method, salvage_value, currency, reason, authorized_by, created_at) VALUES (?, CURDATE(), ?, ?, ?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE disposal_date = VALUES(disposal_date), disposal_method = VALUES(disposal_method), salvage_value = VALUES(salvage_value), reason = VALUES(reason), authorized_by = VALUES(authorized_by)');
                $insDisp->execute([$assetId, $method, $salvage, $currency, $reason, $uid]);

                $pdo->commit();
                audit('dispose_asset', 'asset', $assetId, ['method' => $method, 'salvage' => $salvage]);
                flash('success', "Asset successfully marked as {$newStatus}.");
            } catch (\Throwable $e) {
                $pdo->rollBack();
                flash('danger', 'Disposal failed: ' . $e->getMessage());
            }
            redirect(url('asset', ['id' => $assetId]));
        }

        // --- VENDOR ACTIONS ---
        if ($page === 'vendor-create') {
            Auth::requireRole(['Super Admin', 'IT Administrator']);
            $name = trim($_POST['name'] ?? '');
            $contact = trim($_POST['contact_name'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $address = trim($_POST['address'] ?? '');

            if ($name === '') {
                flash('danger', 'Vendor company name is required.');
                redirect(url('vendors'));
            }

            try {
                $stmt = $pdo->prepare('INSERT INTO vendors(name, contact_name, email, phone, address, created_at) VALUES (?, ?, ?, ?, ?, NOW())');
                $stmt->execute([$name, $contact ?: null, $email ?: null, $phone ?: null, $address ?: null]);
                $id = (int)$pdo->lastInsertId();
                audit('create', 'vendor', $id, ['name' => $name]);
                flash('success', "Vendor [{$name}] created successfully.");
            } catch (\Throwable $e) {
                flash('danger', 'Failed to create vendor: ' . $e->getMessage());
            }
            redirect(url('vendors'));
        }

        // --- PURCHASE ORDER ACTIONS ---
        if ($page === 'purchase-create') {
            Auth::requireRole(['Super Admin', 'IT Administrator']);
            $poNumber = trim($_POST['po_number'] ?? '');
            $vendorId = (int)($_POST['vendor_id'] ?? 0) ?: null;
            $purchaseDate = $_POST['purchase_date'] ?: date('Y-m-d');
            $totalAmount = is_numeric($_POST['total_amount'] ?? null) ? (float)$_POST['total_amount'] : null;
            $currency = strtoupper(trim($_POST['currency'] ?? 'USD')) ?: 'USD';
            $notes = trim($_POST['notes'] ?? '');

            try {
                $stmt = $pdo->prepare('INSERT INTO purchases(po_number, vendor_id, purchase_date, total_amount, currency, notes, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())');
                $stmt->execute([$poNumber ?: null, $vendorId, $purchaseDate, $totalAmount, $currency, $notes ?: null, $uid]);
                $id = (int)$pdo->lastInsertId();

                if (isset($_FILES['invoice']) && $_FILES['invoice']['error'] === UPLOAD_ERR_OK) {
                    UploadService::store($_FILES['invoice'], 'purchase', $id, 'invoice', $uid);
                }

                audit('create', 'purchase', $id, ['po_number' => $poNumber]);
                flash('success', 'Purchase order created successfully.');
            } catch (\Throwable $e) {
                flash('danger', 'Failed to create purchase: ' . $e->getMessage());
            }
            redirect(url('purchases'));
        }

        // --- WARRANTY ACTIONS ---
        if ($page === 'warranty-create') {
            Auth::requireRole(['Super Admin', 'IT Administrator']);
            $assetId = (int)($_POST['asset_id'] ?? 0);
            $provider = trim($_POST['provider'] ?? '');
            $policyNumber = trim($_POST['policy_number'] ?? '');
            $startDate = $_POST['start_date'] ?: null;
            $expiryDate = $_POST['expiry_date'] ?? '';
            $notes = trim($_POST['notes'] ?? '');

            if ($assetId <= 0 || $expiryDate === '') {
                flash('danger', 'Valid asset and warranty expiry date are required.');
                redirect(url('warranties'));
            }

            try {
                $stmt = $pdo->prepare('INSERT INTO warranties(asset_id, provider, policy_number, start_date, expiry_date, notes) VALUES (?, ?, ?, ?, ?, ?)');
                $stmt->execute([$assetId, $provider ?: null, $policyNumber ?: null, $startDate, $expiryDate, $notes ?: null]);
                $wId = (int)$pdo->lastInsertId();
                audit('create', 'warranty', $wId, ['asset_id' => $assetId, 'expiry_date' => $expiryDate]);
                flash('success', 'Warranty policy added successfully.');
            } catch (\Throwable $e) {
                flash('danger', 'Failed to add warranty: ' . $e->getMessage());
            }

            if (isset($_POST['redirect_to_asset'])) {
                redirect(url('asset', ['id' => $assetId]));
            }
            redirect(url('warranties'));
        }

        // --- SPECIFICATION DEFINITION ACTIONS ---
        if ($page === 'spec-def-create') {
            Auth::requireRole(['Super Admin']);
            $catId = (int)($_POST['category_id'] ?? 0);
            $fieldLabel = trim($_POST['field_label'] ?? '');
            $fieldType = $_POST['field_type'] ?? 'text';
            $optionsRaw = trim($_POST['field_options'] ?? '');

            if ($catId <= 0 || $fieldLabel === '') {
                flash('danger', 'Category and Field Label are required.');
                redirect(url('category-fields', ['id' => $catId]));
            }

            $fieldName = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '_', trim($fieldLabel)));

            $optionsJson = null;
            if ($fieldType === 'select' && $optionsRaw !== '') {
                $opts = array_map('trim', explode(',', $optionsRaw));
                $opts = array_values(array_filter($opts, fn($v) => $v !== ''));
                $optionsJson = !empty($opts) ? json_encode($opts) : null;
            }

            try {
                $stmt = $pdo->prepare('INSERT INTO category_spec_definitions(category_id, field_name, field_label, field_type, field_options, sort_order) VALUES (?, ?, ?, ?, ?, 0)');
                $stmt->execute([$catId, $fieldName, $fieldLabel, $fieldType, $optionsJson]);
                flash('success', "Custom field [{$fieldLabel}] added to category.");
            } catch (\Throwable $e) {
                flash('danger', 'Could not add field: ' . $e->getMessage());
            }
            redirect(url('category-fields', ['id' => $catId]));
        }

        if ($page === 'spec-def-delete') {
            Auth::requireRole(['Super Admin']);
            $defId = (int)($_POST['spec_def_id'] ?? 0);
            $catId = (int)($_POST['category_id'] ?? 0);
            $pdo->prepare('DELETE FROM category_spec_definitions WHERE id = ?')->execute([$defId]);
            flash('success', 'Custom specification field removed.');
            redirect(url('category-fields', ['id' => $catId]));
        }

        // --- EMPLOYEE CLEARANCE BATCH RETURN ---
        if ($page === 'clearance-batch-return') {
            Auth::requireRole(['Super Admin', 'IT Administrator']);
            $empId = (int)($_POST['employee_id'] ?? 0);
            $notes = trim($_POST['clearance_notes'] ?? '');

            if ($empId <= 0) {
                flash('danger', 'Invalid employee specified for clearance.');
                redirect(url('employees'));
            }

            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare('SELECT id, asset_id FROM asset_assignments WHERE employee_id = ? AND returned_at IS NULL FOR UPDATE');
                $stmt->execute([$empId]);
                $assignments = $stmt->fetchAll();

                foreach ($assignments as $asn) {
                    $upAsn = $pdo->prepare('UPDATE asset_assignments SET returned_at = NOW(), condition_in = "good", return_notes = CONCAT("Employee clearance: ", ?), received_by = ? WHERE id = ?');
                    $upAsn->execute([$notes ?: 'Offboarding', $uid, $asn['id']]);

                    $upAst = $pdo->prepare('UPDATE assets SET status = "available", updated_at = NOW() WHERE id = ?');
                    $upAst->execute([$asn['asset_id']]);

                    audit('clearance_return', 'asset', (int)$asn['asset_id'], ['employee_id' => $empId]);
                }

                $upEmp = $pdo->prepare('UPDATE employees SET status = "inactive", updated_at = NOW() WHERE id = ?');
                $upEmp->execute([$empId]);

                $pdo->commit();
                audit('employee_clearance_completed', 'employee', $empId, ['returned_count' => count($assignments)]);
                flash('success', 'Clearance complete: ' . count($assignments) . ' devices returned to stock pool.');
            } catch (\Throwable $e) {
                $pdo->rollBack();
                flash('danger', 'Clearance failed: ' . $e->getMessage());
            }
            redirect(url('clearance', ['id' => $empId]));
        }

        // --- BULK IMPORT ACTION ---
        if ($page === 'bulk-import') {
            Auth::requireRole(['Super Admin', 'IT Administrator']);
            try {
                if (!isset($_FILES['spreadsheet']) || $_FILES['spreadsheet']['error'] !== UPLOAD_ERR_OK) {
                    throw new \RuntimeException('Please choose a valid spreadsheet file to upload.');
                }
                $result = ImportService::import($_FILES['spreadsheet'], $uid);
                $_SESSION['_import_result'] = $result;
                flash('success', "Import finished: {$result['imported']} assets created successfully.");
            } catch (\Throwable $e) {
                flash('danger', 'Import failed: ' . $e->getMessage());
            }
            redirect(url('import'));
        }

        // --- ASSET TRANSFER ACTION ---
        if ($page === 'transfer-asset') {
            Auth::requireRole(['Super Admin', 'IT Administrator']);
            $assetId = (int)($_POST['asset_id'] ?? 0);
            $toBranchId = (int)($_POST['to_branch_id'] ?? 0);
            $toEmployeeId = (int)($_POST['to_employee_id'] ?? 0) ?: null;
            $reason = trim($_POST['reason'] ?? '');

            if ($assetId <= 0 || $toBranchId <= 0) {
                flash('danger', 'Valid asset and destination branch are required.');
                redirect(url('asset', ['id' => $assetId]));
            }

            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare('SELECT id, branch_id, status FROM assets WHERE id = ? FOR UPDATE');
                $stmt->execute([$assetId]);
                $asset = $stmt->fetch();

                if (!$asset) {
                    throw new \RuntimeException('Asset not found.');
                }
                if ($asset['status'] === 'retired') {
                    throw new \RuntimeException('Cannot transfer retired assets.');
                }

                $fromBranchId = (int)$asset['branch_id'];

                $curAssignStmt = $pdo->prepare('SELECT id, employee_id FROM asset_assignments WHERE asset_id = ? AND returned_at IS NULL LIMIT 1 FOR UPDATE');
                $curAssignStmt->execute([$assetId]);
                $activeAssignment = $curAssignStmt->fetch();
                $fromEmployeeId = $activeAssignment ? (int)$activeAssignment['employee_id'] : null;

                if ($activeAssignment && $fromEmployeeId !== $toEmployeeId) {
                    $closeStmt = $pdo->prepare('UPDATE asset_assignments SET returned_at = NOW(), condition_in = "good", return_notes = CONCAT("Transferred: ", ?), received_by = ? WHERE id = ?');
                    $closeStmt->execute([$reason ?: 'Asset transfer', $uid, $activeAssignment['id']]);
                }

                $newStatus = 'available';
                if ($toEmployeeId !== null) {
                    if (!$activeAssignment || $fromEmployeeId !== $toEmployeeId) {
                        $newAssign = $pdo->prepare('INSERT INTO asset_assignments(asset_id, employee_id, assigned_by, assigned_at, condition_out, notes) VALUES (?, ?, ?, CURDATE(), "good", ?)');
                        $newAssign->execute([$assetId, $toEmployeeId, $uid, 'Assigned via transfer: ' . $reason]);
                    }
                    $newStatus = 'assigned';
                }

                $updateAsset = $pdo->prepare('UPDATE assets SET branch_id = ?, status = ?, updated_at = NOW() WHERE id = ?');
                $updateAsset->execute([$toBranchId, $newStatus, $assetId]);

                $transStmt = $pdo->prepare('INSERT INTO asset_transfers(asset_id, from_branch_id, to_branch_id, from_employee_id, to_employee_id, transferred_by, transfer_date, reason) VALUES (?, ?, ?, ?, ?, ?, NOW(), ?)');
                $transStmt->execute([$assetId, $fromBranchId, $toBranchId, $fromEmployeeId, $toEmployeeId, $uid, $reason ?: null]);

                $pdo->commit();
                audit('transfer', 'asset', $assetId, [
                    'from_branch' => $fromBranchId,
                    'to_branch'   => $toBranchId,
                    'from_emp'    => $fromEmployeeId,
                    'to_emp'      => $toEmployeeId,
                    'reason'      => $reason
                ]);

                flash('success', 'Asset transferred successfully.');
            } catch (\Throwable $e) {
                $pdo->rollBack();
                flash('danger', 'Transfer failed: ' . $e->getMessage());
            }
            redirect(url('asset', ['id' => $assetId]));
        }

        // --- ATTACHMENT ACTIONS ---
        if ($page === 'attachment-upload') {
            $entityType = $_POST['entity_type'] ?? '';
            $entityId = (int)($_POST['entity_id'] ?? 0);
            $role = $_POST['file_role'] ?? 'document';

            if (!in_array($entityType, ['asset', 'purchase', 'maintenance'], true) || $entityId <= 0) {
                flash('danger', 'Invalid target entity for attachment.');
                redirect(url('dashboard'));
            }

            try {
                if (!isset($_FILES['attachment']) || $_FILES['attachment']['error'] !== UPLOAD_ERR_OK) {
                    throw new \RuntimeException('Please choose a valid file to upload.');
                }
                UploadService::store($_FILES['attachment'], $entityType, $entityId, $role, $uid);
                flash('success', 'File attached successfully.');
            } catch (\Throwable $e) {
                flash('danger', 'Upload failed: ' . $e->getMessage());
            }

            if ($entityType === 'asset') {
                redirect(url('asset', ['id' => $entityId]));
            }
            if ($entityType === 'purchase') {
                redirect(url('purchases'));
            }
            redirect(url('dashboard'));
        }

        if ($page === 'attachment-delete') {
            $attId = (int)($_POST['attachment_id'] ?? 0);
            $assetId = (int)($_POST['asset_id'] ?? 0);
            try {
                UploadService::delete($attId, $uid);
                flash('success', 'Attachment removed.');
            } catch (\Throwable $e) {
                flash('danger', 'Could not delete attachment.');
            }
            redirect(url('asset', ['id' => $assetId]));
        }

        // --- BRANCH ACTIONS ---
        if ($page === 'branch-create') {
            Auth::requireRole(['Super Admin', 'IT Administrator']);
            $code = strtoupper(trim($_POST['code'] ?? ''));
            $name = trim($_POST['name'] ?? '');
            $country = trim($_POST['country'] ?? '');
            $city = trim($_POST['city'] ?? '');
            $address = trim($_POST['address'] ?? '');

            if ($code === '' || $name === '' || $country === '' || $city === '') {
                flash('danger', 'Branch code, name, country, and city are required.');
                redirect(url('branches'));
            }

            try {
                $stmt = $pdo->prepare('INSERT INTO branches(code, name, country, city, address, is_active) VALUES (?, ?, ?, ?, ?, 1)');
                $stmt->execute([$code, $name, $country, $city, $address ?: null]);
                $id = (int)$pdo->lastInsertId();
                audit('create', 'branch', $id, ['code' => $code, 'name' => $name]);
                flash('success', "Branch [{$code}] created successfully.");
            } catch (\Throwable $e) {
                flash('danger', 'Failed to create branch: ' . $e->getMessage());
            }
            redirect(url('branches'));
        }

        if ($page === 'branch-toggle') {
            Auth::requireRole(['Super Admin']);
            $id = (int)($_POST['id'] ?? 0);
            $stmt = $pdo->prepare('UPDATE branches SET is_active = IF(is_active=1, 0, 1) WHERE id = ?');
            $stmt->execute([$id]);
            audit('toggle_status', 'branch', $id);
            flash('success', 'Branch status updated.');
            redirect(url('branches'));
        }

        // --- DEPARTMENT ACTIONS ---
        if ($page === 'department-create') {
            Auth::requireRole(['Super Admin', 'IT Administrator']);
            $name = trim($_POST['name'] ?? '');
            if ($name === '') {
                flash('danger', 'Department name is required.');
                redirect(url('departments'));
            }

            try {
                $stmt = $pdo->prepare('INSERT INTO departments(name, is_active) VALUES (?, 1)');
                $stmt->execute([$name]);
                $id = (int)$pdo->lastInsertId();
                audit('create', 'department', $id, ['name' => $name]);
                flash('success', "Department [{$name}] added.");
            } catch (\Throwable $e) {
                flash('danger', 'Failed to add department: ' . $e->getMessage());
            }
            redirect(url('departments'));
        }

        if ($page === 'department-toggle') {
            Auth::requireRole(['Super Admin']);
            $id = (int)($_POST['id'] ?? 0);
            $stmt = $pdo->prepare('UPDATE departments SET is_active = IF(is_active=1, 0, 1) WHERE id = ?');
            $stmt->execute([$id]);
            audit('toggle_status', 'department', $id);
            flash('success', 'Department status updated.');
            redirect(url('departments'));
        }

        // --- CATEGORY ACTIONS ---
        if ($page === 'category-create') {
            Auth::requireRole(['Super Admin']);
            $code = (int)($_POST['code'] ?? -1);
            $name = trim($_POST['name'] ?? '');
            $desc = trim($_POST['description'] ?? '');

            if ($code < 0 || $code > 9 || $name === '') {
                flash('danger', 'Category code must be a digit between 0 and 9, and name is required.');
                redirect(url('categories'));
            }

            try {
                $stmt = $pdo->prepare('INSERT INTO asset_categories(code, name, description, is_active) VALUES (?, ?, ?, 1)');
                $stmt->execute([$code, $name, $desc ?: null]);
                $id = (int)$pdo->lastInsertId();
                audit('create', 'category', $id, ['code' => $code, 'name' => $name]);
                flash('success', "Category [{$code} - {$name}] created.");
            } catch (\Throwable $e) {
                flash('danger', 'Failed to create category: ' . $e->getMessage());
            }
            redirect(url('categories'));
        }

        if ($page === 'category-toggle') {
            Auth::requireRole(['Super Admin']);
            $id = (int)($_POST['id'] ?? 0);
            $stmt = $pdo->prepare('UPDATE asset_categories SET is_active = IF(is_active=1, 0, 1) WHERE id = ?');
            $stmt->execute([$id]);
            audit('toggle_status', 'category', $id);
            flash('success', 'Category status updated.');
            redirect(url('categories'));
        }

        // --- EMPLOYEE ACTIONS ---
        if ($page === 'employee-create') {
            Auth::requireRole(['Super Admin', 'IT Administrator']);
            $code = trim($_POST['employee_code'] ?? '');
            $name = trim($_POST['name'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $deptId = (int)($_POST['department_id'] ?? 0) ?: null;
            $branchId = (int)($_POST['branch_id'] ?? 0) ?: null;
            $jobTitle = trim($_POST['job_title'] ?? '');

            if ($code === '' || $name === '') {
                flash('danger', 'Employee ID code and name are required.');
                redirect(url('employees'));
            }

            try {
                $stmt = $pdo->prepare('INSERT INTO employees(employee_code, name, email, phone, department_id, branch_id, job_title, status) VALUES (?, ?, ?, ?, ?, ?, ?, "active")');
                $stmt->execute([$code, $name, $email ?: null, $phone ?: null, $deptId, $branchId, $jobTitle ?: null]);
                $id = (int)$pdo->lastInsertId();
                audit('create', 'employee', $id, ['employee_code' => $code, 'name' => $name]);
                flash('success', "Employee [{$name}] registered.");
            } catch (\Throwable $e) {
                flash('danger', 'Failed to add employee: ' . $e->getMessage());
            }
            redirect(url('employees'));
        }

        if ($page === 'employee-status') {
            Auth::requireRole(['Super Admin', 'IT Administrator']);
            $id = (int)($_POST['id'] ?? 0);
            $status = $_POST['status'] ?? 'active';
            if (in_array($status, ['active', 'inactive', 'terminated'], true)) {
                $stmt = $pdo->prepare('UPDATE employees SET status = ? WHERE id = ?');
                $stmt->execute([$status, $id]);
                audit('status_change', 'employee', $id, ['status' => $status]);
                flash('success', 'Employee status updated.');
            }
            redirect(url('employees'));
        }

        // --- ASSET ACTIONS ---
        if ($page === 'asset-create') {
            try {
                $id = AssetService::create($_POST, $uid);
                flash('success', 'Asset registered successfully.');
                redirect(url('asset', ['id' => $id]));
            } catch (\Throwable $e) {
                flash('danger', 'Could not register asset: ' . $e->getMessage());
                redirect(url('asset-create'));
            }
        }

        if ($page === 'assign') {
            $pdo->beginTransaction();
            try {
                $a = $pdo->prepare('SELECT status FROM assets WHERE id=? FOR UPDATE');
                $a->execute([(int)$_POST['asset_id']]);
                $st = $a->fetchColumn();
                if (!$st || $st !== 'available') {
                    throw new \RuntimeException('Asset is not available.');
                }

                $s = $pdo->prepare('INSERT INTO asset_assignments(asset_id, employee_id, assigned_by, assigned_at, condition_out, notes) VALUES(?,?,?,?,?,?)');
                $s->execute([(int)$_POST['asset_id'], (int)$_POST['employee_id'], $uid, $_POST['assigned_at'] ?: date('Y-m-d'), $_POST['condition_out'] ?? 'good', $_POST['notes'] ?? null]);

                $pdo->prepare("UPDATE assets SET status='assigned', updated_at=NOW() WHERE id=?")->execute([(int)$_POST['asset_id']]);
                $pdo->commit();

                audit('assign', 'asset', (int)$_POST['asset_id'], ['employee_id' => (int)$_POST['employee_id']]);
                flash('success', 'Asset assigned successfully.');
            } catch (\Throwable $e) {
                $pdo->rollBack();
                flash('danger', $e->getMessage());
            }
            redirect(url('assignments'));
        }

        if ($page === 'return-asset') {
            $pdo->beginTransaction();
            try {
                $s = $pdo->prepare('UPDATE asset_assignments SET returned_at=?, condition_in=?, return_notes=?, received_by=? WHERE id=? AND returned_at IS NULL');
                $s->execute([date('Y-m-d H:i:s'), $_POST['condition_in'] ?? 'good', $_POST['return_notes'] ?? null, $uid, (int)$_POST['assignment_id']]);

                $pdo->prepare("UPDATE assets SET status='available', condition_status=?, updated_at=NOW() WHERE id=?")->execute([$_POST['condition_in'] ?? 'good', (int)$_POST['asset_id']]);
                $pdo->commit();

                audit('return', 'asset', (int)$_POST['asset_id']);
                flash('success', 'Asset returned to available pool.');
            } catch (\Throwable $e) {
                $pdo->rollBack();
                flash('danger', 'Return failed: ' . $e->getMessage());
            }
            redirect(url('assignments'));
        }

        if ($page === 'verify-asset') {
            $pdo->prepare('INSERT INTO inventory_verifications(session_id, asset_id, result, condition_found, notes, verified_by, verified_at) VALUES(?,?,?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE result=VALUES(result), condition_found=VALUES(condition_found), notes=VALUES(notes), verified_by=VALUES(verified_by), verified_at=NOW()')
                ->execute([(int)$_POST['session_id'], (int)$_POST['asset_id'], $_POST['result'] ?? 'verified', $_POST['condition_found'] ?? 'good', $_POST['notes'] ?? null, $uid]);
            flash('success', 'Verification record updated.');
            redirect(url('inventory', ['session_id' => (int)$_POST['session_id']]));
        }

        if ($page === 'maintenance-create') {
            $pdo->prepare('INSERT INTO maintenance_records(asset_id, issue, description, status, cost, currency, opened_at, created_by) VALUES(?,?,?,?,?,?,?,?)')
                ->execute([(int)$_POST['asset_id'], $_POST['issue'], $_POST['description'] ?? null, $_POST['status'] ?? 'open', $_POST['cost'] ?: null, $_POST['currency'] ?? 'USD', $_POST['opened_at'] ?: date('Y-m-d'), $uid]);
            $pdo->prepare("UPDATE assets SET status='maintenance', updated_at=NOW() WHERE id=?")->execute([(int)$_POST['asset_id']]);
            flash('success', 'Maintenance record created.');
            redirect(url('maintenance'));
        }

        // --- MAINTENANCE TICKET ACTIONS ---
        if ($page === 'maintenance-update') {
            Auth::requireRole(['Super Admin', 'IT Administrator']);
            $ticketId = (int)($_POST['ticket_id'] ?? 0);
            $status = $_POST['status'] ?? 'in_progress';
            $vendorId = (int)($_POST['vendor_id'] ?? 0) ?: null;
            $cost = is_numeric($_POST['cost'] ?? null) ? (float)$_POST['cost'] : null;
            $notes = trim($_POST['notes'] ?? '');

            if ($ticketId <= 0) {
                flash('danger', 'Invalid maintenance record.');
                redirect(url('maintenance'));
            }

            try {
                $stmt = $pdo->prepare('UPDATE maintenance_records SET status = ?, vendor_id = ?, cost = ?, notes = CONCAT(IFNULL(notes, ""), "\n", ?), updated_at = NOW() WHERE id = ?');
                $stmt->execute([$status, $vendorId, $cost, $notes ? date('Y-m-d H:i') . ": {$notes}" : '', $ticketId]);

                audit('update_maintenance', 'maintenance', $ticketId, ['status' => $status, 'cost' => $cost]);
                flash('success', 'Maintenance ticket updated.');
            } catch (\Throwable $e) {
                flash('danger', 'Failed to update ticket: ' . $e->getMessage());
            }
            redirect(url('maintenance'));
        }

        // --- SITE SETTINGS & BRANDING ---
        if ($page === 'settings-save') {
            Auth::requireRole(['Super Admin']);
            $pdo = Database::pdo();

            $keys = [
                'app_name',
                'sidebar_bg',
                'sidebar_text',
                'sidebar_active',
                'smtp_host',
                'smtp_port',
                'smtp_encryption',
                'smtp_username',
                'smtp_password',
                'smtp_from_email',
                'smtp_from_name',
                'login_headline',
                'login_subtitle',
                'login_footer',
            ];

            // Fetch current settings to compare and avoid wiping empty sensitive values
            $currentSettings = $pdo->query("SELECT `key`, `value` FROM system_settings")->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
            $existingLogo = (string)($currentSettings['app_logo'] ?? '');

            $stmt = $pdo->prepare("INSERT INTO system_settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)");

            foreach ($keys as $k) {
                $val = trim((string)($_POST[$k] ?? ''));

                // Safeguard: Never overwrite an existing password with an empty field
                if ($k === 'smtp_password' && $val === '') {
                    continue;
                }

                $stmt->execute([$k, $val]);
            }

            $hasUploadAttempt = isset($_FILES['app_logo']) && ($_FILES['app_logo']['error'] !== UPLOAD_ERR_NO_FILE);
            $logoHandled = false;

            // Handle Logo Upload
            if ($hasUploadAttempt) {
                $file = $_FILES['app_logo'];

                if ($file['error'] === UPLOAD_ERR_OK && is_uploaded_file($file['tmp_name'])) {
                    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                    $allowedExts = ['png', 'jpg', 'jpeg', 'svg', 'webp'];

                    if (in_array($ext, $allowedExts, true)) {
                        $uploadDir = rtrim(ROOT_PATH, '/\\') . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'uploads';

                        if (!is_dir($uploadDir)) {
                            mkdir($uploadDir, 0775, true);
                        }

                        $filename = 'logo_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                        $destPath = $uploadDir . DIRECTORY_SEPARATOR . $filename;

                        if (move_uploaded_file($file['tmp_name'], $destPath)) {
                            // Safely remove previous logo file from disk if present
                            if (!empty($existingLogo)) {
                                $oldFile = rtrim(ROOT_PATH, '/\\') . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . ltrim($existingLogo, '/\\');
                                if (file_exists($oldFile) && is_file($oldFile)) {
                                    @unlink($oldFile);
                                }
                            }

                            $relativeStoredPath = 'uploads/' . $filename;
                            $stmt->execute(['app_logo', $relativeStoredPath]);
                            flash('success', 'Logo uploaded and settings saved successfully.');
                            $logoHandled = true;
                        } else {
                            flash('danger', 'Failed to save uploaded file. Check write permissions on public/uploads.');
                            $logoHandled = true;
                        }
                    } else {
                        flash('danger', 'Invalid file type. Allowed formats: PNG, JPG, JPEG, SVG, WebP.');
                        $logoHandled = true;
                    }
                } else {
                    flash('danger', 'File upload error code: ' . $file['error']);
                    $logoHandled = true;
                }
            }

            // Handle Logo Removal (only if a new logo wasn't just uploaded)
            if (!$logoHandled && !empty($_POST['remove_logo'])) {
                if (!empty($existingLogo)) {
                    $oldFile = rtrim(ROOT_PATH, '/\\') . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . ltrim($existingLogo, '/\\');
                    if (file_exists($oldFile) && is_file($oldFile)) {
                        @unlink($oldFile);
                    }
                }
                $stmt->execute(['app_logo', '']);
                flash('success', 'Logo removed and settings updated.');
                $logoHandled = true;
            }

            if (!$logoHandled) {
                flash('success', 'System settings updated successfully.');
            }

            if (function_exists('audit')) {
                audit('update_settings', 'system', 1, ['updated_by' => $uid]);
            }

            redirect(url('settings'));
        }

        // --- SMTP TEST DISPATCH ACTION ---
        if ($page === 'settings-test-smtp') {
            \App\Controllers\SettingsController::sendTestMail();
            return;
        }

        if ($page === 'maintenance-resolve') {
            Auth::requireRole(['Super Admin', 'IT Administrator']);
            $ticketId = (int)($_POST['ticket_id'] ?? 0);
            $assetId = (int)($_POST['asset_id'] ?? 0);
            $resolution = $_POST['resolution'] ?? 'repaired'; // repaired, irreparable
            $finalCost = is_numeric($_POST['final_cost'] ?? null) ? (float)$_POST['final_cost'] : 0.00;
            $notes = trim($_POST['completion_notes'] ?? '');

            if ($ticketId <= 0 || $assetId <= 0) {
                flash('danger', 'Invalid ticket or asset ID.');
                redirect(url('maintenance'));
            }

            $pdo->beginTransaction();
            try {
                // Close ticket
                $closeTicket = $pdo->prepare('UPDATE maintenance_records SET status = "completed", cost = ?, closed_at = NOW(), notes = CONCAT(IFNULL(notes, ""), "\n[Closed ", CURDATE(), "]: ", ?), updated_at = NOW() WHERE id = ?');
                $closeTicket->execute([$finalCost, $notes ?: 'Service completed.', $ticketId]);

                // Update asset status
                if ($resolution === 'irreparable') {
                    $upAsset = $pdo->prepare('UPDATE assets SET status = "retired", condition_status = "damaged", retired_at = NOW(), updated_at = NOW() WHERE id = ?');
                    $upAsset->execute([$assetId]);

                    $insDisp = $pdo->prepare('INSERT INTO asset_disposals(asset_id, disposal_date, disposal_method, salvage_value, currency, reason, authorized_by, created_at) VALUES (?, CURDATE(), "scrapped", 0.00, "USD", ?, ?, NOW())');
                    $insDisp->execute([$assetId, 'Decommissioned following failed maintenance ticket #' . $ticketId, $uid]);
                } else {
                    $newCondition = $_POST['condition_status'] ?? 'good';
                    $upAsset = $pdo->prepare('UPDATE assets SET status = "available", condition_status = ?, updated_at = NOW() WHERE id = ?');
                    $upAsset->execute([$newCondition, $assetId]);
                }

                // Optional repair invoice upload
                if (isset($_FILES['invoice']) && $_FILES['invoice']['error'] === UPLOAD_ERR_OK) {
                    UploadService::store($_FILES['invoice'], 'maintenance', $ticketId, 'invoice', $uid);
                }

                $pdo->commit();
                audit('resolve_maintenance', 'maintenance', $ticketId, ['resolution' => $resolution, 'final_cost' => $finalCost]);
                flash('success', 'Ticket closed. Asset returned to ' . ($resolution === 'irreparable' ? 'retired' : 'available') . ' pool.');
            } catch (\Throwable $e) {
                $pdo->rollBack();
                flash('danger', 'Failed to close ticket: ' . $e->getMessage());
            }
            redirect(url('maintenance'));
        }

        if ($page === 'inventory-create') {
            $pdo->prepare("INSERT INTO inventory_sessions(name, branch_id, started_by, status, started_at) VALUES(?,?,?,'in_progress',NOW())")->execute([$_POST['name'], (int)$_POST['branch_id'], $uid]);
            $id = (int)$pdo->lastInsertId();
            flash('success', 'Inventory session initiated.');
            redirect(url('inventory', ['session_id' => $id]));
        }

        redirect(url('dashboard'));
    }

    private static function apiCategorySpecs(): never
    {
        header('Content-Type: application/json');
        $catId = (int)($_GET['category_id'] ?? 0);
        $defs = Database::pdo()->prepare('SELECT id, field_name, field_label, field_type, field_options FROM category_spec_definitions WHERE category_id = ? ORDER BY sort_order, id ASC');
        $defs->execute([$catId]);
        $rows = $defs->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$r) {
            $r['options'] = $r['field_options'] ? json_decode($r['field_options'], true) : [];
            unset($r['field_options']);
        }

        echo json_encode(['specs' => $rows]);
        exit;
    }

    private static function render(string $page): void
    {
        switch ($page) {
            case 'dashboard':
                self::dashboard();
                break;
            case 'assets':
                self::assets();
                break;
            case 'asset-create':
                self::assetForm();
                break;
            case 'asset':
                self::assetDetail();
                break;
            case 'import':
                self::importView();
                break;
            case 'transfers':
                self::transfersView();
                break;
            case 'employees':
                self::employeesView();
                break;
            case 'employee':
                self::employeeDetail();
                break;
            case 'clearance':
                self::clearanceView();
                break;
            case 'vendors':
                self::vendorsView();
                break;
            case 'purchases':
                self::purchasesView();
                break;
            case 'warranties':
                self::warrantiesView();
                break;
            case 'branches':
                self::branchesView();
                break;
            case 'departments':
                self::departmentsView();
                break;
            case 'categories':
                self::categoriesView();
                break;
            case 'category-fields':
                self::categoryFieldsView();
                break;
            case 'assignments':
                self::assignments();
                break;
            case 'inventory':
                self::inventory();
                break;
            case 'maintenance':
                self::maintenance();
                break;
            case 'reports':
                self::reports();
                break;
            case 'users':
                Auth::requireRole(['Super Admin']);
                self::usersView();
                break;
            default:
                http_response_code(404);
                self::layout('Not Found', fn() => print('<div class="alert alert-warning">The requested page does not exist.</div>'));
        }
    }

    private static function dashboard(): void
    {
        $pdo = Database::pdo();
        $counts = [];
        foreach (['all' => 'SELECT COUNT(*) FROM assets', 'available' => "SELECT COUNT(*) FROM assets WHERE status='available'", 'assigned' => "SELECT COUNT(*) FROM assets WHERE status='assigned'", 'maintenance' => "SELECT COUNT(*) FROM assets WHERE status='maintenance'", 'retired' => "SELECT COUNT(*) FROM assets WHERE status='retired'", 'missing' => "SELECT COUNT(*) FROM assets WHERE status='missing'"] as $k => $q) {
            $counts[$k] = (int)$pdo->query($q)->fetchColumn();
        }

        $alerts = NotificationService::getActiveAlerts();

        self::layout('Dashboard', function () use ($counts, $alerts, $pdo) { ?>
            <div class="row g-3 mb-4">
                <?php foreach (['all' => 'Total Assets', 'available' => 'Available', 'assigned' => 'Assigned', 'maintenance' => 'Maintenance', 'retired' => 'Retired', 'missing' => 'Missing'] as $k => $label): ?>
                    <div class="col-6 col-lg-2">
                        <div class="card metric shadow-sm">
                            <div class="card-body">
                                <div class="text-secondary small"><?= e($label) ?></div>
                                <div class="fs-2 fw-bold"><?= $counts[$k] ?></div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if (!empty($alerts)): ?>
                <div class="card shadow-sm mb-4 border-warning">
                    <div class="card-header bg-warning-subtle fw-bold d-flex justify-content-between align-items-center">
                        <span>System Alerts & Action Items</span>
                        <span class="badge bg-warning text-dark"><?= count($alerts) ?> Pending</span>
                    </div>
                    <div class="list-group list-group-flush">
                        <?php foreach (array_slice($alerts, 0, 5) as $alt): ?>
                            <div class="list-group-item d-flex justify-content-between align-items-center">
                                <div>
                                    <span class="badge text-bg-<?= $alt['type'] ?> me-2"><?= e($alt['category']) ?></span>
                                    <strong><?= e($alt['title']) ?></strong>
                                    <div class="small text-secondary"><?= e($alt['message']) ?></div>
                                </div>
                                <a href="<?= $alt['link'] ?>" class="btn btn-sm btn-outline-secondary">Review</a>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <div class="row g-3">
                <div class="col-lg-7">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Recently Registered Assets</div>
                        <div class="table-responsive">
                            <table class="table mb-0">
                                <thead>
                                    <tr>
                                        <th>Asset ID</th>
                                        <th>Device</th>
                                        <th>Branch</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($pdo->query("SELECT a.id, a.asset_tag, a.name, a.status, b.code FROM assets a JOIN branches b ON b.id=a.branch_id ORDER BY a.id DESC LIMIT 8") as $r): ?>
                                        <tr>
                                            <td><a href="<?= url('asset', ['id' => $r['id']]) ?>"><?= e($r['asset_tag']) ?></a></td>
                                            <td><?= e($r['name']) ?></td>
                                            <td><span class="badge text-bg-light border font-monospace"><?= e($r['code']) ?></span></td>
                                            <td><?= status_badge($r['status']) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <div class="col-lg-5">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Quick Actions</div>
                        <div class="card-body d-grid gap-2">
                            <a class="btn btn-primary" href="<?= url('asset-create') ?>">Register New Asset</a>
                            <a class="btn btn-outline-primary" href="<?= url('purchases') ?>">Procurement & POs</a>
                            <a class="btn btn-outline-primary" href="<?= url('warranties') ?>">Track Warranties</a>
                            <a class="btn btn-outline-primary" href="<?= url('import') ?>">Bulk Excel / CSV Import</a>
                            <a class="btn btn-outline-primary" href="<?= url('employees') ?>">Employee Offboarding</a>
                            <a class="btn btn-outline-secondary" href="<?= url('reports') ?>">Generate Reports</a>
                        </div>
                    </div>
                </div>
            </div>
        <?php });
    }

    private static function assets(): void
    {
        $pdo = Database::pdo();
        $where = '1=1';
        $args = [];
        $search = trim($_GET['q'] ?? '');
        if ($search !== '') {
            $where = '(a.asset_tag LIKE ? OR a.name LIKE ? OR a.serial_number LIKE ? OR e.name LIKE ?)';
            $args = ["%{$search}%", "%{$search}%", "%{$search}%", "%{$search}%"];
        }
        $s = $pdo->prepare("SELECT a.*, b.name as branch, b.code as branch_code, c.name as category, e.name as employee FROM assets a JOIN branches b ON b.id=a.branch_id JOIN asset_categories c ON c.id=a.category_id LEFT JOIN asset_assignments aa ON aa.asset_id=a.id AND aa.returned_at IS NULL LEFT JOIN employees e ON e.id=aa.employee_id WHERE {$where} ORDER BY a.id DESC");
        $s->execute($args);
        $rows = $s->fetchAll();

        self::layout('Asset Register', function () use ($rows, $search) { ?>
            <div class="d-flex justify-content-between mb-3">
                <form class="d-flex gap-2">
                    <input type="hidden" name="page" value="assets">
                    <input class="form-control" name="q" value="<?= e($search) ?>" placeholder="Search asset ID, serial, employee...">
                    <button class="btn btn-outline-secondary">Search</button>
                </form>
                <div class="d-flex gap-2">
                    <a class="btn btn-outline-primary" href="<?= url('import') ?>">Bulk Import</a>
                    <a class="btn btn-primary" href="<?= url('asset-create') ?>">Add Asset</a>
                </div>
            </div>
            <div class="card shadow-sm">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Asset ID</th>
                                <th>Name</th>
                                <th>Category</th>
                                <th>Branch</th>
                                <th>Assigned To</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rows as $r): ?>
                                <tr>
                                    <td><a href="<?= url('asset', ['id' => $r['id']]) ?>" class="fw-bold font-monospace"><?= e($r['asset_tag']) ?></a></td>
                                    <td><?= e($r['name']) ?></td>
                                    <td><?= e($r['category']) ?></td>
                                    <td><?= e($r['branch_code']) ?></td>
                                    <td><?= e($r['employee'] ?? '—') ?></td>
                                    <td><?= status_badge($r['status']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php });
    }

    private static function assetForm(): void
    {
        $pdo = Database::pdo();
        $branches = $pdo->query('SELECT id, name, code FROM branches WHERE is_active=1 ORDER BY name')->fetchAll();
        $cats = $pdo->query('SELECT id, name, code FROM asset_categories WHERE is_active=1 ORDER BY code')->fetchAll();
        $purchases = $pdo->query('SELECT p.id, p.po_number, p.purchase_date, v.name as vendor_name FROM purchases p LEFT JOIN vendors v ON v.id=p.vendor_id ORDER BY p.purchase_date DESC LIMIT 50')->fetchAll();

        self::layout('Register Asset', function () use ($branches, $cats, $purchases) { ?>
            <div class="card shadow-sm">
                <div class="card-body">
                    <form method="post" action="<?= url('asset-create') ?>">
                        <?= csrf_field() ?>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Asset Name</label>
                                <input class="form-control" name="name" placeholder="e.g. Dell Latitude 5450" required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Office / Branch</label>
                                <select class="form-select" name="branch_id" required>
                                    <option value="">Select Branch...</option>
                                    <?php foreach ($branches as $b): ?>
                                        <option value="<?= $b['id'] ?>"><?= e($b['name']) ?> (<?= e($b['code']) ?>)</option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Category</label>
                                <select class="form-select" name="category_id" id="assetCategorySelector" onchange="fetchCategorySpecs(this.value)" required>
                                    <option value="">Select Category...</option>
                                    <?php foreach ($cats as $c): ?>
                                        <option value="<?= $c['id'] ?>"><?= e($c['name']) ?> (Code: <?= $c['code'] ?>)</option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Manufacturer</label>
                                <input class="form-control" name="manufacturer" placeholder="e.g. Dell, HP, Apple">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Model</label>
                                <input class="form-control" name="model" placeholder="e.g. Latitude 5450">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Serial Number</label>
                                <input class="form-control font-monospace" name="serial_number" placeholder="e.g. 5CD2345XYZ">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Unit Cost</label>
                                <input class="form-control" type="number" step="0.01" name="unit_cost" placeholder="0.00">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Currency</label>
                                <input class="form-control text-uppercase" name="currency" value="USD" maxlength="3">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Initial Condition</label>
                                <select class="form-select" name="condition_status">
                                    <option value="new">New</option>
                                    <option value="good" selected>Good</option>
                                    <option value="fair">Fair</option>
                                    <option value="damaged">Damaged</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Linked Purchase Order (Optional)</label>
                                <select class="form-select" name="purchase_id">
                                    <option value="">None / Standalone Procurement</option>
                                    <?php foreach ($purchases as $p): ?>
                                        <option value="<?= $p['id'] ?>">
                                            <?= e($p['po_number'] ?? 'PO #' . $p['id']) ?> (<?= e($p['vendor_name'] ?? 'Vendor') ?> - <?= e($p['purchase_date']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-12 d-none" id="dynamicSpecsContainer">
                                <div class="card bg-light border-secondary-subtle">
                                    <div class="card-header bg-white fw-bold">Category-Specific Specifications</div>
                                    <div class="card-body">
                                        <div class="row g-3" id="dynamicSpecsFields"></div>
                                    </div>
                                </div>
                            </div>

                            <div class="col-12">
                                <label class="form-label">Notes</label>
                                <textarea class="form-control" name="notes" rows="2"></textarea>
                            </div>
                            <div class="col-12">
                                <button class="btn btn-primary">Register Asset & Generate Unique Tag</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <script>
                function fetchCategorySpecs(categoryId) {
                    const container = document.getElementById('dynamicSpecsContainer');
                    const fields = document.getElementById('dynamicSpecsFields');
                    fields.innerHTML = '';

                    if (!categoryId) {
                        container.classList.add('d-none');
                        return;
                    }

                    fetch('?page=api-category-specs&category_id=' + categoryId)
                        .then(res => res.json())
                        .then(data => {
                            if (!data.specs || data.specs.length === 0) {
                                container.classList.add('d-none');
                                return;
                            }
                            container.classList.remove('d-none');
                            data.specs.forEach(s => {
                                const col = document.createElement('div');
                                col.className = 'col-md-4';

                                let inputHtml = '';
                                if (s.field_type === 'select' && s.options && s.options.length > 0) {
                                    inputHtml = `<select class="form-select" name="specs[${s.id}]">
                                        <option value="">Select ${s.field_label}...</option>
                                        ${s.options.map(opt => `<option value="${opt}">${opt}</option>`).join('')}
                                    </select>`;
                                } else if (s.field_type === 'number') {
                                    inputHtml = `<input type="number" step="any" class="form-control" name="specs[${s.id}]" placeholder="${s.field_label}">`;
                                } else {
                                    inputHtml = `<input type="text" class="form-control" name="specs[${s.id}]" placeholder="${s.field_label}">`;
                                }

                                col.innerHTML = `<label class="form-label small fw-semibold">${s.field_label}</label>${inputHtml}`;
                                fields.appendChild(col);
                            });
                        })
                        .catch(() => container.classList.add('d-none'));
                }
            </script>
        <?php });
    }

    private static function assetDetail(): void
    {
        $id = (int)($_GET['id'] ?? 0);
        $pdo = Database::pdo();
        $s = $pdo->prepare('
            SELECT a.*, c.code as category_code, b.name as branch, b.code as branch_code, c.name as category, 
                   e.name as employee, e.id as employee_id, p.po_number, p.purchase_date, v.name as vendor_name
            FROM assets a 
            JOIN branches b ON b.id=a.branch_id 
            JOIN asset_categories c ON c.id=a.category_id 
            LEFT JOIN asset_assignments aa ON aa.asset_id=a.id AND aa.returned_at IS NULL 
            LEFT JOIN employees e ON e.id=aa.employee_id 
            LEFT JOIN purchases p ON p.id=a.purchase_id
            LEFT JOIN vendors v ON v.id=p.vendor_id
            WHERE a.id=?
        ');
        $s->execute([$id]);
        $a = $s->fetch();

        if (!$a) {
            http_response_code(404);
            self::layout('Asset Not Found', fn() => print('<div class="alert alert-danger">Asset not found.</div>'));
            return;
        }

        $cost = (float)($a['unit_cost'] ?? 0);
        $startDate = $a['purchase_date'] ?: $a['created_at'];
        $deprec = DepreciationService::calculate($cost, $startDate, (int)$a['category_code']);

        $dispStmt = $pdo->prepare('SELECT d.*, u.name as user_name FROM asset_disposals d JOIN users u ON u.id = d.authorized_by WHERE d.asset_id = ?');
        $dispStmt->execute([$id]);
        $disposal = $dispStmt->fetch();

        $specStmt = $pdo->prepare('SELECT d.field_label, d.field_type, v.field_value FROM category_spec_definitions d LEFT JOIN asset_spec_values v ON v.spec_def_id = d.id AND v.asset_id = ? WHERE d.category_id = ? ORDER BY d.sort_order, d.id ASC');
        $specStmt->execute([$id, $a['category_id']]);
        $specs = $specStmt->fetchAll();

        $wStmt = $pdo->prepare('SELECT * FROM warranties WHERE asset_id = ? ORDER BY expiry_date DESC');
        $wStmt->execute([$id]);
        $warranties = $wStmt->fetchAll();

        $attStmt = $pdo->prepare('SELECT at.*, u.name as uploader_name FROM attachments at JOIN users u ON u.id=at.uploaded_by WHERE at.entity_type="asset" AND at.entity_id=? ORDER BY at.id DESC');
        $attStmt->execute([$id]);
        $attachments = $attStmt->fetchAll();

        $tStmt = $pdo->prepare('SELECT t.*, fb.name as from_branch_name, fb.code as from_branch_code, tb.name as to_branch_name, tb.code as to_branch_code, fe.name as from_emp_name, te.name as to_emp_name, u.name as user_name FROM asset_transfers t JOIN branches fb ON fb.id=t.from_branch_id JOIN branches tb ON tb.id=t.to_branch_id LEFT JOIN employees fe ON fe.id=t.from_employee_id LEFT JOIN employees te ON te.id=t.to_employee_id JOIN users u ON u.id=t.transferred_by WHERE t.asset_id=? ORDER BY t.transfer_date DESC');
        $tStmt->execute([$id]);
        $transfers = $tStmt->fetchAll();

        try {
            // Check available columns in audit_logs
            $cols = $pdo->query("SHOW COLUMNS FROM audit_logs")->fetchAll(\PDO::FETCH_COLUMN);
            $typeCol = in_array('entity_type', $cols, true) ? 'entity_type' : (in_array('target_type', $cols, true) ? 'target_type' : (in_array('table_name', $cols, true) ? 'table_name' : null));
            $idCol = in_array('entity_id', $cols, true) ? 'entity_id' : (in_array('target_id', $cols, true) ? 'target_id' : (in_array('row_id', $cols, true) ? 'row_id' : null));

            if ($typeCol && $idCol) {
                $auditStmt = $pdo->prepare("SELECT al.*, u.name as user_name FROM audit_logs al LEFT JOIN users u ON u.id = al.user_id WHERE al.`{$typeCol}` = 'asset' AND al.`{$idCol}` = ? ORDER BY al.id DESC LIMIT 30");
                $auditStmt->execute([$id]);
                $assetAuditLogs = $auditStmt->fetchAll();
            } else {
                $auditStmt = $pdo->prepare("SELECT al.*, u.name as user_name FROM audit_logs al LEFT JOIN users u ON u.id = al.user_id WHERE al.details LIKE ? ORDER BY al.id DESC LIMIT 30");
                $auditStmt->execute(['%"asset_id":' . $id . '%']);
                $assetAuditLogs = $auditStmt->fetchAll();
            }
        } catch (\Throwable $e) {
            $assetAuditLogs = [];
        }


        $branches = $pdo->query('SELECT id, name, code FROM branches WHERE is_active=1 ORDER BY name')->fetchAll();
        $employees = $pdo->query('SELECT id, name, employee_code FROM employees WHERE status="active" ORDER BY name')->fetchAll();

        self::layout($a['asset_tag'], function () use ($a, $cost, $deprec, $disposal, $specs, $warranties, $attachments, $transfers, $branches, $employees, $assetAuditLogs) { ?>
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h3 class="fw-bold mb-0"><?= e($a['name']) ?></h3>
                    <div class="text-secondary"><?= e($a['asset_tag']) ?> · <?= e($a['category']) ?></div>
                </div>
                <div class="d-flex gap-2">
                    <?php if ($a['status'] !== 'retired' && $a['status'] !== 'missing'): ?>
                        <button class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#disposeModal">Decommission / Dispose</button>
                    <?php endif; ?>
                    <button class="btn btn-outline-success" data-bs-toggle="modal" data-bs-target="#warrantyModal">+ Add Warranty</button>
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#transferModal">Transfer Asset</button>
                    <a class="btn btn-outline-primary" href="<?= url('label', ['id' => $a['id']]) ?>">Print Asset Label</a>
                </div>
            </div>

            <div class="card shadow-sm mb-4">
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <div class="text-secondary small">Asset Tag (Permanent)</div>
                            <strong class="font-monospace fs-5"><?= e($a['asset_tag']) ?></strong>
                        </div>
                        <div class="col-md-4">
                            <div class="text-secondary small">Status</div>
                            <div><?= status_badge($a['status']) ?></div>
                        </div>
                        <div class="col-md-4">
                            <div class="text-secondary small">Current Custody</div>
                            <div>
                                <?php if (!empty($a['employee'])): ?>
                                    <a href="<?= url('employee', ['id' => $a['employee_id']]) ?>" class="fw-bold"><?= e($a['employee']) ?></a>
                                <?php else: ?>
                                    <span class="text-secondary">Unallocated (In Stock)</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="text-secondary small">Manufacturer / Model</div>
                            <div><?= e($a['manufacturer'] ?? '—') ?> <?= e($a['model'] ?? '') ?></div>
                        </div>
                        <div class="col-md-4">
                            <div class="text-secondary small">Serial Number</div>
                            <div class="font-monospace"><?= e($a['serial_number'] ?? 'N/A') ?></div>
                        </div>
                        <div class="col-md-4">
                            <div class="text-secondary small">Current Office / Branch</div>
                            <span class="badge text-bg-dark font-monospace"><?= e($a['branch_code']) ?></span> <?= e($a['branch']) ?>
                        </div>
                        <div class="col-md-4">
                            <div class="text-secondary small">Unit Cost</div>
                            <div><?= $a['unit_cost'] ? e($a['currency'] . ' ' . number_format((float)$a['unit_cost'], 2)) : '—' ?></div>
                        </div>
                        <div class="col-md-4">
                            <div class="text-secondary small">Procurement / PO</div>
                            <div>
                                <?php if (!empty($a['po_number'])): ?>
                                    <span class="font-monospace fw-semibold"><?= e($a['po_number']) ?></span> (<?= e($a['vendor_name'] ?? 'Vendor') ?>)
                                <?php else: ?>
                                    <span class="text-secondary">Direct Purchase</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="text-secondary small">Condition</div>
                            <div class="text-capitalize"><?= e($a['condition_status']) ?></div>
                        </div>
                        <?php if (!empty($a['notes'])): ?>
                            <div class="col-12">
                                <div class="text-secondary small">Notes</div>
                                <div><?= nl2br(e($a['notes'])) ?></div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <?php if ($cost > 0.0): ?>
                <div class="card shadow-sm mb-4">
                    <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                        <span>Straight-Line Depreciation & Valuation</span>
                        <span class="badge bg-secondary"><?= $deprec['useful_months'] ?> Months Lifespan</span>
                    </div>
                    <div class="card-body">
                        <div class="row g-3 mb-3">
                            <div class="col-md-3">
                                <div class="text-secondary small">Initial Asset Cost</div>
                                <div class="fs-5 fw-bold"><?= e($a['currency']) ?> <?= number_format($deprec['initial_cost'], 2) ?></div>
                            </div>
                            <div class="col-md-3">
                                <div class="text-secondary small">Current Book Value</div>
                                <div class="fs-5 fw-bold text-success"><?= e($a['currency']) ?> <?= number_format($deprec['current_value'], 2) ?></div>
                            </div>
                            <div class="col-md-3">
                                <div class="text-secondary small">Accumulated Depreciation</div>
                                <div class="fs-5 fw-bold text-danger"><?= e($a['currency']) ?> <?= number_format($deprec['accumulated'], 2) ?></div>
                            </div>
                            <div class="col-md-3">
                                <div class="text-secondary small">Monthly Depreciation Rate</div>
                                <div class="fs-5 fw-bold"><?= e($a['currency']) ?> <?= number_format($deprec['monthly_rate'], 2) ?>/mo</div>
                            </div>
                        </div>
                        <div class="text-secondary small mb-1">
                            Depreciation Progress: <?= $deprec['depreciated_pct'] ?>% (Asset Age: <?= $deprec['age_months'] ?> of <?= $deprec['useful_months'] ?> months)
                        </div>
                        <div class="progress" style="height: 10px;">
                            <div class="progress-bar bg-warning" role="progressbar" style="width: <?= $deprec['depreciated_pct'] ?>%;"></div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($disposal): ?>
                <div class="card shadow-sm mb-4 border-danger">
                    <div class="card-header bg-danger-subtle fw-bold text-danger">
                        Decommissioned / Disposed Asset Record
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-md-3">
                                <div class="text-secondary small">Disposal Date</div>
                                <div class="fw-semibold"><?= e($disposal['disposal_date']) ?></div>
                            </div>
                            <div class="col-md-3">
                                <div class="text-secondary small">Method</div>
                                <span class="badge text-bg-danger text-uppercase"><?= e(str_replace('_', ' ', $disposal['disposal_method'])) ?></span>
                            </div>
                            <div class="col-md-3">
                                <div class="text-secondary small">Salvage / Recovered Value</div>
                                <div class="fw-bold"><?= e($disposal['currency']) ?> <?= number_format((float)$disposal['salvage_value'], 2) ?></div>
                            </div>
                            <div class="col-md-3">
                                <div class="text-secondary small">Authorized By</div>
                                <div><?= e($disposal['user_name']) ?></div>
                            </div>
                            <div class="col-12">
                                <div class="text-secondary small">Reason / Authorization Notes</div>
                                <div class="p-2 border rounded bg-light"><?= nl2br(e($disposal['reason'])) ?></div>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (!empty($specs)): ?>
                <div class="card shadow-sm mb-4">
                    <div class="card-header bg-white fw-bold">Hardware Specifications (<?= e($a['category']) ?>)</div>
                    <div class="card-body">
                        <div class="row g-3">
                            <?php foreach ($specs as $sp): ?>
                                <div class="col-md-3">
                                    <div class="text-secondary small"><?= e($sp['field_label']) ?></div>
                                    <div class="fw-semibold"><?= e($sp['field_value'] ?? '—') ?></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <div class="card shadow-sm mb-4">
                <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                    <span>Warranty Coverage</span>
                    <button class="btn btn-sm btn-outline-success" data-bs-toggle="modal" data-bs-target="#warrantyModal">+ Add Warranty</button>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Provider</th>
                                <th>Policy #</th>
                                <th>Start Date</th>
                                <th>Expiry Date</th>
                                <th>Coverage Notes</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($warranties)): ?>
                                <tr>
                                    <td colspan="6" class="text-center text-secondary py-3">No warranty policies registered for this device.</td>
                                </tr>
                            <?php endif; ?>
                            <?php foreach ($warranties as $w): ?>
                                <tr>
                                    <td class="fw-semibold"><?= e($w['provider'] ?? 'OEM') ?></td>
                                    <td class="font-monospace small"><?= e($w['policy_number'] ?? '—') ?></td>
                                    <td><?= e($w['start_date'] ?? '—') ?></td>
                                    <td><?= e($w['expiry_date']) ?></td>
                                    <td class="small"><?= e($w['notes'] ?? '—') ?></td>
                                    <td>
                                        <?php
                                        $exp = strtotime($w['expiry_date']);
                                        $now = time();
                                        if ($exp < $now) {
                                            echo '<span class="badge text-bg-danger">Expired</span>';
                                        } elseif ($exp - $now <= 30 * 86400) {
                                            echo '<span class="badge text-bg-warning">Expiring Soon</span>';
                                        } else {
                                            echo '<span class="badge text-bg-success">Active</span>';
                                        }
                                        ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card shadow-sm mb-4">
                <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                    <span>Transfer & Relocation History</span>
                    <span class="badge bg-secondary"><?= count($transfers) ?> Moves</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Date & Time</th>
                                <th>Route (From → To)</th>
                                <th>Custody (From → To)</th>
                                <th>Reason / Notes</th>
                                <th>Authorized By</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($transfers)): ?>
                                <tr>
                                    <td colspan="5" class="text-center text-secondary py-3">No transfer history recorded for this asset.</td>
                                </tr>
                            <?php endif; ?>
                            <?php foreach ($transfers as $tr): ?>
                                <tr>
                                    <td><?= e($tr['transfer_date']) ?></td>
                                    <td>
                                        <span class="badge text-bg-light border font-monospace"><?= e($tr['from_branch_code']) ?></span>
                                        →
                                        <span class="badge text-bg-dark font-monospace"><?= e($tr['to_branch_code']) ?></span>
                                    </td>
                                    <td>
                                        <?= e($tr['from_emp_name'] ?? 'In Stock') ?>
                                        →
                                        <strong><?= e($tr['to_emp_name'] ?? 'In Stock') ?></strong>
                                    </td>
                                    <td><?= e($tr['reason'] ?? '—') ?></td>
                                    <td><?= e($tr['user_name']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Asset Audit Event History -->
            <div class="card shadow-sm mb-4">
                <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                    <span>Audit Trail Log</span>
                    <span class="badge bg-secondary"><?= count($assetAuditLogs) ?> Logged Events</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0" style="font-size: 0.85rem;">
                        <thead>
                            <tr>
                                <th>Timestamp</th>
                                <th>Action</th>
                                <th>Actor</th>
                                <th>IP</th>
                                <th>Snapshot Payload</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($assetAuditLogs)): ?>
                                <tr>
                                    <td colspan="5" class="text-center text-secondary py-3">No audit trail records for this asset.</td>
                                </tr>
                            <?php endif; ?>
                            <?php foreach ($assetAuditLogs as $log): ?>
                                <tr>
                                    <td class="font-monospace text-secondary small"><?= e($log['created_at']) ?></td>
                                    <td><span class="badge text-bg-light border text-capitalize"><?= e(str_replace('_', ' ', $log['action'])) ?></span></td>
                                    <td><?= e($log['user_name'] ?? 'System') ?></td>
                                    <td class="font-monospace small"><?= e($log['ip_address'] ?? '—') ?></td>
                                    <td><code><?= e($log['details'] ?? '—') ?></code></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Attach Photo or Invoice</div>
                        <div class="card-body">
                            <form method="post" action="<?= url('attachment-upload') ?>" enctype="multipart/form-data">
                                <?= csrf_field() ?>
                                <input type="hidden" name="entity_type" value="asset">
                                <input type="hidden" name="entity_id" value="<?= $a['id'] ?>">

                                <div class="mb-3">
                                    <label class="form-label">Attachment Type</label>
                                    <select class="form-select" name="file_role" required>
                                        <option value="photo">Device Photograph</option>
                                        <option value="invoice">Purchase Invoice</option>
                                        <option value="document">Warranty / Manual / Document</option>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Select File (JPG, PNG, WebP, PDF)</label>
                                    <input class="form-control" type="file" name="attachment" accept=".jpg,.jpeg,.png,.webp,.pdf" required>
                                    <div class="form-text">Max file size: <?= (int)($_ENV['UPLOAD_MAX_MB'] ?? 8) ?>MB</div>
                                </div>
                                <button class="btn btn-primary w-100">Upload Attachment</button>
                            </form>
                        </div>
                    </div>
                </div>
                <div class="col-lg-8">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                            <span>Uploaded Files & Photos</span>
                            <span class="badge bg-secondary"><?= count($attachments) ?> Files</span>
                        </div>
                        <div class="card-body">
                            <?php if (empty($attachments)): ?>
                                <div class="text-center text-secondary py-4">No attachments uploaded yet for this asset.</div>
                            <?php else: ?>
                                <div class="row g-3">
                                    <?php foreach ($attachments as $att): ?>
                                        <div class="col-md-6 col-xl-4">
                                            <div class="card h-100 border">
                                                <?php if (str_starts_with($att['mime_type'], 'image/')): ?>
                                                    <a href="<?= url('attachment', ['id' => $att['id']]) ?>" target="_blank">
                                                        <img src="<?= url('attachment', ['id' => $att['id']]) ?>" class="card-img-top" style="height: 140px; object-fit: cover;" alt="<?= e($att['original_name']) ?>">
                                                    </a>
                                                <?php else: ?>
                                                    <div class="d-flex align-items-center justify-content-center bg-light text-secondary" style="height: 140px;">
                                                        <span class="fs-1 font-monospace">PDF</span>
                                                    </div>
                                                <?php endif; ?>
                                                <div class="card-body p-2 d-flex flex-column justify-content-between">
                                                    <div>
                                                        <span class="badge text-bg-light border text-capitalize mb-1"><?= e($att['file_role']) ?></span>
                                                        <div class="small fw-bold text-truncate" title="<?= e($att['original_name']) ?>"><?= e($att['original_name']) ?></div>
                                                        <div class="text-secondary" style="font-size: 0.75rem;"><?= round($att['file_size'] / 1024, 1) ?> KB · <?= e($att['created_at']) ?></div>
                                                    </div>
                                                    <div class="d-flex justify-content-between align-items-center mt-2 pt-2 border-top">
                                                        <a href="<?= url('attachment', ['id' => $att['id']]) ?>" target="_blank" class="btn btn-sm btn-outline-primary">View</a>
                                                        <form method="post" action="<?= url('attachment-delete') ?>" onsubmit="return confirm('Delete this attachment permanently?');">
                                                            <?= csrf_field() ?>
                                                            <input type="hidden" name="attachment_id" value="<?= $att['id'] ?>">
                                                            <input type="hidden" name="asset_id" value="<?= $a['id'] ?>">
                                                            <button class="btn btn-sm btn-outline-danger">Delete</button>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal fade" id="disposeModal" tabindex="-1">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header bg-danger text-white">
                            <h5 class="modal-title fw-bold">Decommission / Dispose Asset</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                        </div>
                        <form method="post" action="<?= url('asset-dispose') ?>" onsubmit="return confirm('Retiring this asset will permanently release active assignments and seal its tag. Continue?');">
                            <div class="modal-body">
                                <?= csrf_field() ?>
                                <input type="hidden" name="asset_id" value="<?= $a['id'] ?>">

                                <div class="mb-3">
                                    <label class="form-label">Disposal Method</label>
                                    <select class="form-select" name="disposal_method" required>
                                        <option value="scrapped">Scrapped / Damaged Beyond Repair</option>
                                        <option value="recycled">E-Waste Recycled</option>
                                        <option value="sold">Sold / Salvaged</option>
                                        <option value="donated">Donated</option>
                                        <option value="lost_stolen">Lost or Stolen</option>
                                    </select>
                                </div>
                                <div class="row g-2 mb-3">
                                    <div class="col-8">
                                        <label class="form-label">Salvage / Sale Recovery</label>
                                        <input class="form-control" type="number" step="0.01" name="salvage_value" value="0.00">
                                    </div>
                                    <div class="col-4">
                                        <label class="form-label">Currency</label>
                                        <input class="form-control text-uppercase" name="currency" value="<?= e($a['currency'] ?: 'USD') ?>" maxlength="3">
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Reason & Authorization Notes</label>
                                    <textarea class="form-control" name="reason" rows="3" placeholder="Provide formal business justification and approval details..." required></textarea>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                <button class="btn btn-danger">Confirm Decommissioning</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="modal fade" id="warrantyModal" tabindex="-1">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title fw-bold">Add Warranty: <?= e($a['asset_tag']) ?></h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <form method="post" action="<?= url('warranty-create') ?>">
                            <div class="modal-body">
                                <?= csrf_field() ?>
                                <input type="hidden" name="asset_id" value="<?= $a['id'] ?>">
                                <input type="hidden" name="redirect_to_asset" value="1">

                                <div class="mb-3">
                                    <label class="form-label">Provider / OEM</label>
                                    <input class="form-control" name="provider" placeholder="e.g. Dell ProSupport, AppleCare">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Policy / Contract #</label>
                                    <input class="form-control font-monospace" name="policy_number">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Start Date</label>
                                    <input class="form-control" type="date" name="start_date">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Expiry Date</label>
                                    <input class="form-control" type="date" name="expiry_date" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Coverage Terms & Notes</label>
                                    <textarea class="form-control" name="notes" rows="2"></textarea>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                <button class="btn btn-success">Save Policy</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="modal fade" id="transferModal" tabindex="-1">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title fw-bold">Transfer Asset: <?= e($a['asset_tag']) ?></h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <form method="post" action="<?= url('transfer-asset') ?>">
                            <div class="modal-body">
                                <?= csrf_field() ?>
                                <input type="hidden" name="asset_id" value="<?= $a['id'] ?>">

                                <div class="mb-3">
                                    <label class="form-label">Destination Branch</label>
                                    <select class="form-select" name="to_branch_id" required>
                                        <?php foreach ($branches as $b): ?>
                                            <option value="<?= $b['id'] ?>" <?= $b['id'] == $a['branch_id'] ? 'selected' : '' ?>>
                                                <?= e($b['name']) ?> (<?= e($b['code']) ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <div class="form-text">The permanent Asset Tag will remain unchanged.</div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Assign to Employee (Optional)</label>
                                    <select class="form-select" name="to_employee_id">
                                        <option value="">Leave Unassigned (In Stock)</option>
                                        <?php foreach ($employees as $emp): ?>
                                            <option value="<?= $emp['id'] ?>" <?= ($a['employee_id'] == $emp['id']) ? 'selected' : '' ?>>
                                                <?= e($emp['name']) ?> (<?= e($emp['employee_code']) ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Transfer Reason / Authorization</label>
                                    <textarea class="form-control" name="reason" rows="2" placeholder="e.g. Relocated to Dhaka office; assigned to new recruitment lead." required></textarea>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                <button class="btn btn-primary">Confirm Transfer</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        <?php });
    }

    private static function importView(): void
    {
        Auth::requireRole(['Super Admin', 'IT Administrator']);
        $result = $_SESSION['_import_result'] ?? null;
        unset($_SESSION['_import_result']);

        self::layout('Bulk Excel & CSV Import', function () use ($result) { ?>
            <div class="row g-4">
                <div class="col-lg-5">
                    <div class="card shadow-sm mb-4">
                        <div class="card-header bg-white fw-bold">Upload Inventory Spreadsheet</div>
                        <div class="card-body">
                            <p class="text-secondary small">
                                Upload your existing Excel (.xlsx, .xls) or CSV sheet. Assets will be registered atomically, duplicate serial numbers skipped, and official Asset Tags generated automatically.
                            </p>
                            <form method="post" action="<?= url('bulk-import') ?>" enctype="multipart/form-data">
                                <?= csrf_field() ?>
                                <div class="mb-3">
                                    <label class="form-label">Spreadsheet File (.xlsx, .xls, .csv)</label>
                                    <input class="form-control" type="file" name="spreadsheet" accept=".xlsx,.xls,.csv" required>
                                </div>
                                <button class="btn btn-primary w-100">Upload & Import Records</button>
                            </form>
                            <hr>
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="small text-secondary">Need the column template?</span>
                                <a class="btn btn-sm btn-outline-secondary" href="<?= url('import-template') ?>">Download Sample Template</a>
                            </div>
                        </div>
                    </div>

                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Expected Column Structure</div>
                        <div class="card-body p-0">
                            <ul class="list-group list-group-flush small">
                                <li class="list-group-item d-flex justify-content-between">
                                    <strong>Column 1: Asset Name</strong> <span class="text-danger">Required</span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between">
                                    <strong>Column 2: Branch Code</strong> <span class="text-danger">e.g. DHK, NYC, MNL</span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between">
                                    <strong>Column 3: Category Code</strong> <span class="text-danger">0-9 (1=Laptop, 2=Monitor)</span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between">
                                    <strong>Column 4: Manufacturer</strong> <span class="text-secondary">Optional (Dell, Apple)</span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between">
                                    <strong>Column 5: Model</strong> <span class="text-secondary">Optional</span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between">
                                    <strong>Column 6: Serial Number</strong> <span class="text-secondary">Checked for duplicates</span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between">
                                    <strong>Column 7: Unit Cost</strong> <span class="text-secondary">e.g. 1200.00</span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between">
                                    <strong>Column 8: Currency</strong> <span class="text-secondary">Defaults to USD</span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between">
                                    <strong>Column 9: Condition</strong> <span class="text-secondary">new, good, fair, damaged</span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between">
                                    <strong>Column 10: Employee Code</strong> <span class="text-secondary">Optional (Auto-assigns)</span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between">
                                    <strong>Column 11: Notes</strong> <span class="text-secondary">Optional</span>
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>

                <div class="col-lg-7">
                    <?php if ($result): ?>
                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-white fw-bold">Import Summary</div>
                            <div class="card-body">
                                <div class="row g-3 text-center mb-3">
                                    <div class="col-6">
                                        <div class="p-3 border rounded bg-light">
                                            <div class="text-secondary small">Successfully Created</div>
                                            <div class="fs-2 fw-bold text-success"><?= $result['imported'] ?></div>
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <div class="p-3 border rounded bg-light">
                                            <div class="text-secondary small">Skipped / Failed</div>
                                            <div class="fs-2 fw-bold text-danger"><?= $result['skipped'] ?></div>
                                        </div>
                                    </div>
                                </div>

                                <?php if (!empty($result['errors'])): ?>
                                    <div class="alert alert-warning mb-0">
                                        <h6 class="fw-bold mb-2">Notice & Error Log:</h6>
                                        <ul class="mb-0 small" style="max-height: 240px; overflow-y: auto;">
                                            <?php foreach ($result['errors'] as $err): ?>
                                                <li><?= e($err) ?></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="card shadow-sm">
                            <div class="card-body text-center py-5">
                                <h5 class="fw-bold mb-2">Ready to Migrate Your Spreadsheets</h5>
                                <p class="text-secondary small mb-3">
                                    Click "Download Sample Template", populate your existing device inventory, and upload it on the left panel.
                                </p>
                                <a class="btn btn-outline-primary" href="<?= url('import-template') ?>">Download CSV Template</a>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php });
    }

    private static function transfersView(): void
    {
        $pdo = Database::pdo();
        $sql = 'SELECT t.*, a.asset_tag, a.name as asset_name, fb.code as from_code, tb.code as to_code, fe.name as from_emp, te.name as to_emp, u.name as user_name FROM asset_transfers t JOIN assets a ON a.id=t.asset_id JOIN branches fb ON fb.id=t.from_branch_id JOIN branches tb ON tb.id=t.to_branch_id LEFT JOIN employees fe ON fe.id=t.from_employee_id LEFT JOIN employees te ON te.id=t.to_employee_id JOIN users u ON u.id=t.transferred_by ORDER BY t.transfer_date DESC';
        $rows = $pdo->query($sql)->fetchAll();

        self::layout('Global Asset Transfers Log', function () use ($rows) { ?>
            <div class="card shadow-sm">
                <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                    <span>All Inter-Branch & Custody Transfers</span>
                    <span class="badge bg-secondary"><?= count($rows) ?> Transfers</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Asset Tag & Device</th>
                                <th>Branch Route</th>
                                <th>Custody Route</th>
                                <th>Reason</th>
                                <th>Transferred By</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($rows)): ?>
                                <tr>
                                    <td colspan="6" class="text-center text-secondary py-4">No transfer activity recorded yet.</td>
                                </tr>
                            <?php endif; ?>
                            <?php foreach ($rows as $r): ?>
                                <tr>
                                    <td><?= e($r['transfer_date']) ?></td>
                                    <td>
                                        <a href="<?= url('asset', ['id' => $r['asset_id']]) ?>" class="fw-bold font-monospace"><?= e($r['asset_tag']) ?></a>
                                        <div class="small text-secondary"><?= e($r['asset_name']) ?></div>
                                    </td>
                                    <td>
                                        <span class="badge text-bg-light border font-monospace"><?= e($r['from_code']) ?></span>
                                        →
                                        <span class="badge text-bg-dark font-monospace"><?= e($r['to_code']) ?></span>
                                    </td>
                                    <td>
                                        <?= e($r['from_emp'] ?? 'In Stock') ?>
                                        →
                                        <strong><?= e($r['to_emp'] ?? 'In Stock') ?></strong>
                                    </td>
                                    <td><?= e($r['reason'] ?? '—') ?></td>
                                    <td><?= e($r['user_name']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php });
    }

    private static function employeesView(): void
    {
        $pdo = Database::pdo();
        $branches = $pdo->query('SELECT id, name, code FROM branches WHERE is_active=1 ORDER BY name')->fetchAll();
        $departments = $pdo->query('SELECT id, name FROM departments WHERE is_active=1 ORDER BY name')->fetchAll();

        $search = trim($_GET['q'] ?? '');
        $where = '1=1';
        $params = [];
        if ($search !== '') {
            $where = '(e.name LIKE ? OR e.employee_code LIKE ? OR e.email LIKE ? OR e.job_title LIKE ?)';
            $params = ["%{$search}%", "%{$search}%", "%{$search}%", "%{$search}%"];
        }

        $stmt = $pdo->prepare("SELECT e.*, d.name as department_name, b.name as branch_name, b.code as branch_code, (SELECT COUNT(*) FROM asset_assignments WHERE employee_id=e.id AND returned_at IS NULL) as active_assets FROM employees e LEFT JOIN departments d ON d.id=e.department_id LEFT JOIN branches b ON b.id=e.branch_id WHERE {$where} ORDER BY e.id DESC");
        $stmt->execute($params);
        $employees = $stmt->fetchAll();

        self::layout('Employee Directory & Offboarding', function () use ($employees, $branches, $departments, $search) { ?>
            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Register New Employee</div>
                        <div class="card-body">
                            <form method="post" action="<?= url('employee-create') ?>">
                                <?= csrf_field() ?>
                                <div class="mb-3">
                                    <label class="form-label">Employee ID / Code</label>
                                    <input class="form-control" name="employee_code" placeholder="e.g. NSG-EMP-104" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Full Name</label>
                                    <input class="form-control" name="name" placeholder="e.g. John Doe" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Email Address</label>
                                    <input class="form-control" type="email" name="email" placeholder="john.doe@noorstaffing.com">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Phone Number</label>
                                    <input class="form-control" name="phone" placeholder="e.g. +1 555-0199">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Job Title / Designation</label>
                                    <input class="form-control" name="job_title" placeholder="e.g. Senior Recruiter">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Primary Office / Branch</label>
                                    <select class="form-select" name="branch_id">
                                        <option value="">Select Branch...</option>
                                        <?php foreach ($branches as $b): ?>
                                            <option value="<?= $b['id'] ?>"><?= e($b['name']) ?> (<?= e($b['code']) ?>)</option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Department</label>
                                    <select class="form-select" name="department_id">
                                        <option value="">Select Department...</option>
                                        <?php foreach ($departments as $d): ?>
                                            <option value="<?= $d['id'] ?>"><?= e($d['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <button class="btn btn-primary w-100">Add Employee</button>
                            </form>
                        </div>
                    </div>
                </div>
                <div class="col-lg-8">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                            <span class="fw-bold">Employee Roster (<?= count($employees) ?>)</span>
                            <form class="d-flex gap-2">
                                <input type="hidden" name="page" value="employees">
                                <input class="form-control form-control-sm" name="q" value="<?= e($search) ?>" placeholder="Search employee...">
                                <button class="btn btn-sm btn-outline-secondary">Search</button>
                            </form>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Code</th>
                                        <th>Name</th>
                                        <th>Department / Role</th>
                                        <th>Branch</th>
                                        <th>Assigned Devices</th>
                                        <th>Status</th>
                                        <th>Clearance</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($employees as $e): ?>
                                        <tr>
                                            <td><span class="badge text-bg-light border font-monospace"><?= e($e['employee_code']) ?></span></td>
                                            <td>
                                                <a href="<?= url('employee', ['id' => $e['id']]) ?>" class="fw-bold text-decoration-none"><?= e($e['name']) ?></a>
                                                <div class="small text-secondary"><?= e($e['email'] ?? 'No email') ?></div>
                                            </td>
                                            <td>
                                                <div><?= e($e['job_title'] ?? 'Staff') ?></div>
                                                <div class="small text-secondary"><?= e($e['department_name'] ?? 'Unassigned') ?></div>
                                            </td>
                                            <td><?= e($e['branch_code'] ?? '—') ?></td>
                                            <td>
                                                <?php if ($e['active_assets'] > 0): ?>
                                                    <a href="<?= url('employee', ['id' => $e['id']]) ?>" class="badge text-bg-primary text-decoration-none">
                                                        <?= $e['active_assets'] ?> Assigned
                                                    </a>
                                                <?php else: ?>
                                                    <span class="badge text-bg-light border text-secondary">0 Assets</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php
                                                $stMap = ['active' => 'success', 'inactive' => 'secondary', 'terminated' => 'danger'];
                                                ?>
                                                <span class="badge text-bg-<?= $stMap[$e['status']] ?? 'secondary' ?>"><?= ucfirst($e['status']) ?></span>
                                            </td>
                                            <td>
                                                <a class="btn btn-sm btn-outline-danger" href="<?= url('clearance', ['id' => $e['id']]) ?>">
                                                    Offboarding
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        <?php });
    }

    private static function employeeDetail(): void
    {
        $id = (int)($_GET['id'] ?? 0);
        $pdo = Database::pdo();

        $stmt = $pdo->prepare('SELECT e.*, d.name as department_name, b.name as branch_name, b.code as branch_code FROM employees e LEFT JOIN departments d ON d.id=e.department_id LEFT JOIN branches b ON b.id=e.branch_id WHERE e.id = ?');
        $stmt->execute([$id]);
        $emp = $stmt->fetch();

        if (!$emp) {
            http_response_code(404);
            self::layout('Employee Not Found', fn() => print('<div class="alert alert-danger">Employee profile not found.</div>'));
            return;
        }

        $curStmt = $pdo->prepare('SELECT aa.*, a.asset_tag, a.name as asset_name, a.status as asset_status, c.name as category_name FROM asset_assignments aa JOIN assets a ON a.id=aa.asset_id JOIN asset_categories c ON c.id=a.category_id WHERE aa.employee_id = ? AND aa.returned_at IS NULL ORDER BY aa.assigned_at DESC');
        $curStmt->execute([$id]);
        $activeAssets = $curStmt->fetchAll();

        $histStmt = $pdo->prepare('SELECT aa.*, a.asset_tag, a.name as asset_name, c.name as category_name FROM asset_assignments aa JOIN assets a ON a.id=aa.asset_id JOIN asset_categories c ON c.id=a.category_id WHERE aa.employee_id = ? AND aa.returned_at IS NOT NULL ORDER BY aa.returned_at DESC');
        $histStmt->execute([$id]);
        $historyAssets = $histStmt->fetchAll();

        self::layout('Profile: ' . $emp['name'], function () use ($emp, $activeAssets, $historyAssets) { ?>
            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="card shadow-sm mb-4">
                        <div class="card-body">
                            <h4 class="card-title fw-bold"><?= e($emp['name']) ?></h4>
                            <div class="text-secondary mb-3"><?= e($emp['job_title'] ?? 'Staff') ?></div>
                            <ul class="list-group list-group-flush">
                                <li class="list-group-item d-flex justify-content-between px-0">
                                    <span class="text-secondary">Employee Code</span>
                                    <span class="font-monospace fw-bold"><?= e($emp['employee_code']) ?></span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between px-0">
                                    <span class="text-secondary">Branch</span>
                                    <span><?= e($emp['branch_name'] ?? '—') ?> (<?= e($emp['branch_code'] ?? '—') ?>)</span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between px-0">
                                    <span class="text-secondary">Department</span>
                                    <span><?= e($emp['department_name'] ?? '—') ?></span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between px-0">
                                    <span class="text-secondary">Email</span>
                                    <span><?= e($emp['email'] ?? '—') ?></span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between px-0">
                                    <span class="text-secondary">Phone</span>
                                    <span><?= e($emp['phone'] ?? '—') ?></span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between px-0">
                                    <span class="text-secondary">Employment Status</span>
                                    <span class="badge text-bg-<?= $emp['status'] === 'active' ? 'success' : 'secondary' ?>"><?= ucfirst($emp['status']) ?></span>
                                </li>
                            </ul>
                            <div class="mt-3">
                                <a class="btn btn-outline-danger w-100" href="<?= url('clearance', ['id' => $emp['id']]) ?>">
                                    Employee Clearance / Offboarding
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-8">
                    <div class="card shadow-sm mb-4">
                        <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                            <span>Currently Assigned Devices (<?= count($activeAssets) ?>)</span>
                            <a class="btn btn-sm btn-primary" href="<?= url('assignments') ?>">Assign More</a>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Asset ID</th>
                                        <th>Device Name</th>
                                        <th>Category</th>
                                        <th>Assigned Date</th>
                                        <th>Condition Out</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($activeAssets)): ?>
                                        <tr>
                                            <td colspan="6" class="text-center text-secondary py-3">No devices currently in custody.</td>
                                        </tr>
                                    <?php endif; ?>
                                    <?php foreach ($activeAssets as $a): ?>
                                        <tr>
                                            <td><a href="<?= url('asset', ['id' => $a['asset_id']]) ?>" class="fw-bold font-monospace"><?= e($a['asset_tag']) ?></a></td>
                                            <td><?= e($a['asset_name']) ?></td>
                                            <td><?= e($a['category_name']) ?></td>
                                            <td><?= e($a['assigned_at']) ?></td>
                                            <td><span class="badge text-bg-light border"><?= e($a['condition_out']) ?></span></td>
                                            <td>
                                                <form method="post" action="<?= url('return-asset') ?>" class="d-flex gap-1">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="assignment_id" value="<?= $a['id'] ?>">
                                                    <input type="hidden" name="asset_id" value="<?= $a['asset_id'] ?>">
                                                    <select name="condition_in" class="form-select form-select-sm">
                                                        <option value="good">Good</option>
                                                        <option value="fair">Fair</option>
                                                        <option value="damaged">Damaged</option>
                                                    </select>
                                                    <button class="btn btn-sm btn-outline-danger">Return</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Device Custody History</div>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Asset ID</th>
                                        <th>Device</th>
                                        <th>Category</th>
                                        <th>Assigned</th>
                                        <th>Returned</th>
                                        <th>Return Condition</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($historyAssets)): ?>
                                        <tr>
                                            <td colspan="6" class="text-center text-secondary py-3">No historical records.</td>
                                        </tr>
                                    <?php endif; ?>
                                    <?php foreach ($historyAssets as $h): ?>
                                        <tr>
                                            <td><a href="<?= url('asset', ['id' => $h['asset_id']]) ?>" class="font-monospace"><?= e($h['asset_tag']) ?></a></td>
                                            <td><?= e($h['asset_name']) ?></td>
                                            <td><?= e($h['category_name']) ?></td>
                                            <td><?= e($h['assigned_at']) ?></td>
                                            <td><?= e($h['returned_at']) ?></td>
                                            <td><span class="badge text-bg-light border"><?= e($h['condition_in'] ?? '—') ?></span></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        <?php });
    }

    private static function clearanceView(): void
    {
        $id = (int)($_GET['id'] ?? 0);
        $pdo = Database::pdo();

        $stmt = $pdo->prepare('SELECT e.*, d.name as department_name, b.name as branch_name, b.code as branch_code FROM employees e LEFT JOIN departments d ON d.id=e.department_id LEFT JOIN branches b ON b.id=e.branch_id WHERE e.id = ?');
        $stmt->execute([$id]);
        $emp = $stmt->fetch();

        if (!$emp) {
            http_response_code(404);
            self::layout('Not Found', fn() => print('<div class="alert alert-danger">Employee profile not found.</div>'));
            return;
        }

        $aStmt = $pdo->prepare('SELECT aa.*, a.asset_tag, a.name as asset_name, c.name as category_name, a.serial_number FROM asset_assignments aa JOIN assets a ON a.id=aa.asset_id JOIN asset_categories c ON c.id=a.category_id WHERE aa.employee_id = ? AND aa.returned_at IS NULL');
        $aStmt->execute([$id]);
        $activeAssets = $aStmt->fetchAll();

        $hStmt = $pdo->prepare('SELECT aa.*, a.asset_tag, a.name as asset_name FROM asset_assignments aa JOIN assets a ON a.id=aa.asset_id WHERE aa.employee_id = ? AND aa.returned_at IS NOT NULL ORDER BY aa.returned_at DESC');
        $hStmt->execute([$id]);
        $historyAssets = $hStmt->fetchAll();

        $isCleared = empty($activeAssets);

        self::layout('IT Clearance: ' . $emp['name'], function () use ($emp, $activeAssets, $historyAssets, $isCleared) { ?>
            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="card shadow-sm mb-4">
                        <div class="card-body">
                            <span class="badge text-bg-<?= $isCleared ? 'success' : 'danger' ?> float-end fs-6">
                                <?= $isCleared ? 'CLEARED' : 'ASSETS OUTSTANDING' ?>
                            </span>
                            <h4 class="card-title fw-bold"><?= e($emp['name']) ?></h4>
                            <div class="text-secondary mb-3"><?= e($emp['job_title'] ?? 'Staff') ?></div>
                            <ul class="list-group list-group-flush small">
                                <li class="list-group-item d-flex justify-content-between px-0">
                                    <span>Employee Code</span>
                                    <strong class="font-monospace"><?= e($emp['employee_code']) ?></strong>
                                </li>
                                <li class="list-group-item d-flex justify-content-between px-0">
                                    <span>Branch</span>
                                    <span><?= e($emp['branch_name'] ?? '—') ?> (<?= e($emp['branch_code'] ?? '—') ?>)</span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between px-0">
                                    <span>Department</span>
                                    <span><?= e($emp['department_name'] ?? '—') ?></span>
                                </li>
                            </ul>

                            <hr>
                            <?php if ($isCleared): ?>
                                <a class="btn btn-outline-success w-100" href="<?= url('clearance-print', ['id' => $emp['id']]) ?>" target="_blank">
                                    Print Official Clearance Certificate
                                </a>
                            <?php else: ?>
                                <button class="btn btn-secondary w-100" disabled>Clear All Devices First</button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="col-lg-8">
                    <div class="card shadow-sm mb-4">
                        <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                            <span>Outstanding Devices In Custody (<?= count($activeAssets) ?>)</span>
                            <?php if (!$isCleared): ?>
                                <span class="badge text-bg-danger">Return Required</span>
                            <?php endif; ?>
                        </div>
                        <div class="card-body">
                            <?php if (empty($activeAssets)): ?>
                                <div class="alert alert-success mb-0">
                                    <strong>No outstanding assets!</strong> This employee has returned all company IT equipment and is cleared from an IT perspective.
                                </div>
                            <?php else: ?>
                                <div class="table-responsive mb-3">
                                    <table class="table table-hover align-middle mb-0">
                                        <thead>
                                            <tr>
                                                <th>Asset ID</th>
                                                <th>Device</th>
                                                <th>Category</th>
                                                <th>Serial Number</th>
                                                <th>Assigned On</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($activeAssets as $a): ?>
                                                <tr>
                                                    <td><span class="font-monospace fw-bold"><?= e($a['asset_tag']) ?></span></td>
                                                    <td><?= e($a['asset_name']) ?></td>
                                                    <td><?= e($a['category_name']) ?></td>
                                                    <td class="font-monospace small"><?= e($a['serial_number'] ?? 'N/A') ?></td>
                                                    <td><?= e($a['assigned_at']) ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>

                                <form method="post" action="<?= url('clearance-batch-return') ?>" onsubmit="return confirm('Confirm batch return of all remaining assets? This will mark the employee as offboarded.');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="employee_id" value="<?= $emp['id'] ?>">
                                    <div class="mb-3">
                                        <label class="form-label small fw-bold">Clearance Handover Notes</label>
                                        <textarea class="form-control form-control-sm" name="clearance_notes" rows="2" placeholder="e.g. Returned in good condition with charger and bag." required></textarea>
                                    </div>
                                    <button class="btn btn-danger w-100">Process Complete Equipment Handover</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Handover & Return History</div>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Asset Tag</th>
                                        <th>Device</th>
                                        <th>Returned Date</th>
                                        <th>Condition</th>
                                        <th>Notes</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($historyAssets)): ?>
                                        <tr>
                                            <td colspan="5" class="text-center text-secondary py-3">No historical returns.</td>
                                        </tr>
                                    <?php endif; ?>
                                    <?php foreach ($historyAssets as $h): ?>
                                        <tr>
                                            <td><span class="font-monospace"><?= e($h['asset_tag']) ?></span></td>
                                            <td><?= e($h['asset_name']) ?></td>
                                            <td><?= e($h['returned_at']) ?></td>
                                            <td><span class="badge text-bg-light border"><?= e($h['condition_in'] ?? '—') ?></span></td>
                                            <td class="small text-secondary"><?= e($h['return_notes'] ?? '—') ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        <?php });
    }

    private static function clearancePrint(): void
    {
        $id = (int)($_GET['id'] ?? 0);
        $pdo = Database::pdo();

        $stmt = $pdo->prepare('SELECT e.*, d.name as department_name, b.name as branch_name, b.code as branch_code FROM employees e LEFT JOIN departments d ON d.id=e.department_id LEFT JOIN branches b ON b.id=e.branch_id WHERE e.id = ?');
        $stmt->execute([$id]);
        $emp = $stmt->fetch();

        if (!$emp) {
            exit('Employee not found.');
        }

        $hStmt = $pdo->prepare('SELECT aa.*, a.asset_tag, a.name as asset_name, c.name as category_name, a.serial_number FROM asset_assignments aa JOIN assets a ON a.id=aa.asset_id JOIN asset_categories c ON c.id=a.category_id WHERE aa.employee_id = ? ORDER BY aa.returned_at DESC');
        $hStmt->execute([$id]);
        $returns = $hStmt->fetchAll();

        ?>
        <!doctype html>
        <html lang="en">

        <head>
            <meta charset="utf-8">
            <title>IT Clearance Certificate — <?= e($emp['name']) ?></title>
            <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
            <style>
                body {
                    background: #fff;
                    color: #111;
                    font-family: Helvetica, Arial, sans-serif;
                    padding: 40px;
                }

                .border-box {
                    border: 2px solid #222;
                    padding: 30px;
                }

                @media print {
                    .no-print {
                        display: none !important;
                    }

                    body {
                        padding: 0;
                    }
                }
            </style>
        </head>

        <body>
            <div class="no-print mb-4 d-flex justify-content-between">
                <button class="btn btn-primary" onclick="window.print()">Print Certificate</button>
                <button class="btn btn-outline-secondary" onclick="window.close()">Close</button>
            </div>

            <div class="border-box">
                <div class="text-center mb-4">
                    <h2 class="fw-bold mb-1">NOOR STAFFING GROUP</h2>
                    <h5 class="text-secondary text-uppercase tracking-wide">IT Asset Clearance & Handover Certificate</h5>
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-6">
                        <div><strong>Employee Name:</strong> <?= e($emp['name']) ?></div>
                        <div><strong>Employee Code:</strong> <span class="font-monospace"><?= e($emp['employee_code']) ?></span></div>
                        <div><strong>Designation:</strong> <?= e($emp['job_title'] ?? 'Staff') ?></div>
                    </div>
                    <div class="col-6 text-end">
                        <div><strong>Branch:</strong> <?= e($emp['branch_name']) ?> (<?= e($emp['branch_code']) ?>)</div>
                        <div><strong>Department:</strong> <?= e($emp['department_name'] ?? '—') ?></div>
                        <div><strong>Clearance Date:</strong> <?= date('F d, Y') ?></div>
                    </div>
                </div>

                <p>
                    This document certifies that the aforementioned employee has surrendered all assigned corporate IT equipment, mobile devices, computing hardware, and accessories listed below. The equipment has been physically verified and logged into company inventory.
                </p>

                <table class="table table-bordered mb-4">
                    <thead>
                        <tr class="table-light">
                            <th>Asset ID</th>
                            <th>Description</th>
                            <th>Serial Number</th>
                            <th>Return Date</th>
                            <th>Condition</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($returns)): ?>
                            <tr>
                                <td colspan="5" class="text-center text-secondary">No recorded company devices were assigned to this employee.</td>
                            </tr>
                        <?php endif; ?>
                        <?php foreach ($returns as $r): ?>
                            <tr>
                                <td class="font-monospace fw-bold"><?= e($r['asset_tag']) ?></td>
                                <td><?= e($r['asset_name']) ?> (<?= e($r['category_name']) ?>)</td>
                                <td class="font-monospace"><?= e($r['serial_number'] ?? '—') ?></td>
                                <td><?= e($r['returned_at'] ?? 'Handed over') ?></td>
                                <td><?= ucfirst(e($r['condition_in'] ?? 'Good')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <div class="row mt-5 pt-4">
                    <div class="col-6 text-center">
                        <div style="border-bottom: 1px solid #000; width: 80%; margin: 0 auto 8px auto;"></div>
                        <strong>IT Administrator Signature</strong>
                        <div class="small text-secondary"><?= e(Auth::user()['name']) ?></div>
                    </div>
                    <div class="col-6 text-center">
                        <div style="border-bottom: 1px solid #000; width: 80%; margin: 0 auto 8px auto;"></div>
                        <strong>Employee Signature</strong>
                        <div class="small text-secondary"><?= e($emp['name']) ?></div>
                    </div>
                </div>
            </div>
        </body>

        </html>
        <?php
        exit;
    }

    private static function vendorsView(): void
    {
        $pdo = Database::pdo();
        $vendors = $pdo->query('
            SELECT v.*, 
                   (SELECT COUNT(*) FROM purchases WHERE vendor_id = v.id) AS po_count,
                   (SELECT COUNT(*) FROM maintenance_records WHERE vendor_id = v.id) AS repair_count
            FROM vendors v
            ORDER BY v.name ASC
        ')->fetchAll();

        self::layout('Vendor Directory', function () use ($vendors) { ?>
            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Register Hardware Supplier</div>
                        <div class="card-body">
                            <form method="post" action="<?= url('vendor-create') ?>">
                                <?= csrf_field() ?>
                                <div class="mb-3">
                                    <label class="form-label">Vendor Company Name</label>
                                    <input class="form-control" name="name" placeholder="e.g. Dell Direct, CDW, Star Tech" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Account Representative / Contact</label>
                                    <input class="form-control" name="contact_name" placeholder="e.g. Jane Smith">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Email</label>
                                    <input class="form-control" type="email" name="email" placeholder="sales@vendor.com">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Phone</label>
                                    <input class="form-control" name="phone" placeholder="e.g. +1 800-555-0199">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Office Address</label>
                                    <textarea class="form-control" name="address" rows="2"></textarea>
                                </div>
                                <button class="btn btn-primary w-100">Save Vendor</button>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-lg-8">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                            <span>Approved Suppliers & Maintenance Vendors</span>
                            <span class="badge bg-secondary"><?= count($vendors) ?> Vendors</span>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Vendor Name</th>
                                        <th>Representative</th>
                                        <th>Contact Details</th>
                                        <th>Purchases</th>
                                        <th>Repairs</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($vendors)): ?>
                                        <tr>
                                            <td colspan="5" class="text-center text-secondary py-4">No vendors registered yet.</td>
                                        </tr>
                                    <?php endif; ?>
                                    <?php foreach ($vendors as $v): ?>
                                        <tr>
                                            <td class="fw-bold"><?= e($v['name']) ?></td>
                                            <td><?= e($v['contact_name'] ?? '—') ?></td>
                                            <td>
                                                <div class="small"><?= e($v['email'] ?? 'No email') ?></div>
                                                <div class="small text-secondary"><?= e($v['phone'] ?? '') ?></div>
                                            </td>
                                            <td><span class="badge bg-light text-dark border"><?= $v['po_count'] ?> POs</span></td>
                                            <td><span class="badge bg-light text-dark border"><?= $v['repair_count'] ?> Tickets</span></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        <?php });
    }

    private static function purchasesView(): void
    {
        $pdo = Database::pdo();
        $vendors = $pdo->query('SELECT id, name FROM vendors ORDER BY name ASC')->fetchAll();
        $purchases = $pdo->query('
            SELECT p.*, v.name AS vendor_name, u.name AS user_name,
                   (SELECT COUNT(*) FROM assets WHERE purchase_id = p.id) AS asset_count,
                   (SELECT id FROM attachments WHERE entity_type="purchase" AND entity_id=p.id LIMIT 1) AS invoice_att_id
            FROM purchases p
            LEFT JOIN vendors v ON v.id = p.vendor_id
            LEFT JOIN users u ON u.id = p.created_by
            ORDER BY p.purchase_date DESC, p.id DESC
        ')->fetchAll();

        self::layout('Procurement & Purchase Orders', function () use ($purchases, $vendors) { ?>
            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Log New Purchase Order</div>
                        <div class="card-body">
                            <form method="post" action="<?= url('purchase-create') ?>" enctype="multipart/form-data">
                                <?= csrf_field() ?>
                                <div class="mb-3">
                                    <label class="form-label">PO / Invoice Number</label>
                                    <input class="form-control font-monospace" name="po_number" placeholder="e.g. PO-2026-089">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Vendor</label>
                                    <select class="form-select" name="vendor_id">
                                        <option value="">Select Vendor...</option>
                                        <?php foreach ($vendors as $v): ?>
                                            <option value="<?= $v['id'] ?>"><?= e($v['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Purchase Date</label>
                                    <input class="form-control" type="date" name="purchase_date" value="<?= date('Y-m-d') ?>" required>
                                </div>
                                <div class="row g-2 mb-3">
                                    <div class="col-8">
                                        <label class="form-label">Total Amount</label>
                                        <input class="form-control" type="number" step="0.01" name="total_amount" placeholder="0.00">
                                    </div>
                                    <div class="col-4">
                                        <label class="form-label">Currency</label>
                                        <input class="form-control text-uppercase" name="currency" value="USD" maxlength="3">
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Upload Invoice (PDF / Photo)</label>
                                    <input class="form-control" type="file" name="invoice" accept=".pdf,.jpg,.jpeg,.png,.webp">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Notes</label>
                                    <textarea class="form-control" name="notes" rows="2"></textarea>
                                </div>
                                <button class="btn btn-primary w-100">Save Purchase Record</button>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-lg-8">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                            <span>Procurement History</span>
                            <span class="badge bg-secondary"><?= count($purchases) ?> Records</span>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>PO Number</th>
                                        <th>Vendor</th>
                                        <th>Purchase Date</th>
                                        <th>Total Amount</th>
                                        <th>Linked Assets</th>
                                        <th>Invoice</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($purchases)): ?>
                                        <tr>
                                            <td colspan="6" class="text-center text-secondary py-4">No purchase orders recorded yet.</td>
                                        </tr>
                                    <?php endif; ?>
                                    <?php foreach ($purchases as $p): ?>
                                        <tr>
                                            <td class="fw-bold font-monospace"><?= e($p['po_number'] ?? 'N/A') ?></td>
                                            <td><?= e($p['vendor_name'] ?? 'Direct / Unspecified') ?></td>
                                            <td><?= e($p['purchase_date']) ?></td>
                                            <td><?= $p['total_amount'] ? e($p['currency'] . ' ' . number_format((float)$p['total_amount'], 2)) : '—' ?></td>
                                            <td><span class="badge bg-light text-dark border"><?= $p['asset_count'] ?> Devices</span></td>
                                            <td>
                                                <?php if ($p['invoice_att_id']): ?>
                                                    <a href="<?= url('attachment', ['id' => $p['invoice_att_id']]) ?>" target="_blank" class="btn btn-sm btn-outline-primary">View</a>
                                                <?php else: ?>
                                                    <span class="text-secondary small">None</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        <?php });
    }

    private static function warrantiesView(): void
    {
        $pdo = Database::pdo();
        $assets = $pdo->query("SELECT id, asset_tag, name FROM assets WHERE status NOT IN ('retired') ORDER BY asset_tag ASC")->fetchAll();
        $warranties = $pdo->query('
            SELECT w.*, a.asset_tag, a.name AS asset_name, b.code AS branch_code,
                   DATEDIFF(w.expiry_date, CURDATE()) AS days_left
            FROM warranties w
            JOIN assets a ON a.id = w.asset_id
            JOIN branches b ON b.id = a.branch_id
            ORDER BY w.expiry_date ASC
        ')->fetchAll();

        self::layout('Warranty Policies & Expirations', function () use ($warranties, $assets) { ?>
            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Register Asset Warranty</div>
                        <div class="card-body">
                            <form method="post" action="<?= url('warranty-create') ?>">
                                <?= csrf_field() ?>
                                <div class="mb-3">
                                    <label class="form-label">Asset</label>
                                    <select class="form-select" name="asset_id" required>
                                        <option value="">Select Asset...</option>
                                        <?php foreach ($assets as $a): ?>
                                            <option value="<?= $a['id'] ?>"><?= e($a['asset_tag'] . ' — ' . $a['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Warranty Provider / OEM</label>
                                    <input class="form-control" name="provider" placeholder="e.g. Dell ProSupport, AppleCare">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Policy / Service Contract #</label>
                                    <input class="form-control font-monospace" name="policy_number" placeholder="e.g. DEL-PS-99214">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Start Date</label>
                                    <input class="form-control" type="date" name="start_date">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Expiry Date</label>
                                    <input class="form-control" type="date" name="expiry_date" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Coverage Terms & Notes</label>
                                    <textarea class="form-control" name="notes" rows="2" placeholder="e.g. Next business day on-site repair."></textarea>
                                </div>
                                <button class="btn btn-primary w-100">Save Warranty Policy</button>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-lg-8">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                            <span>Tracked Hardware Warranties</span>
                            <span class="badge bg-secondary"><?= count($warranties) ?> Policies</span>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Asset Tag</th>
                                        <th>Device</th>
                                        <th>Provider</th>
                                        <th>Policy #</th>
                                        <th>Expiry Date</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($warranties)): ?>
                                        <tr>
                                            <td colspan="6" class="text-center text-secondary py-4">No warranty contracts logged yet.</td>
                                        </tr>
                                    <?php endif; ?>
                                    <?php foreach ($warranties as $w): ?>
                                        <tr>
                                            <td><a href="<?= url('asset', ['id' => $w['asset_id']]) ?>" class="fw-bold font-monospace"><?= e($w['asset_tag']) ?></a></td>
                                            <td><?= e($w['asset_name']) ?> <span class="badge text-bg-light border font-monospace"><?= e($w['branch_code']) ?></span></td>
                                            <td><?= e($w['provider'] ?? 'OEM') ?></td>
                                            <td class="font-monospace small"><?= e($w['policy_number'] ?? '—') ?></td>
                                            <td><?= e($w['expiry_date']) ?></td>
                                            <td>
                                                <?php
                                                $days = (int)$w['days_left'];
                                                if ($days < 0) {
                                                    echo '<span class="badge text-bg-danger">Expired</span>';
                                                } elseif ($days <= 30) {
                                                    echo "<span class=\"badge text-bg-warning\">{$days}d Left</span>";
                                                } else {
                                                    echo '<span class="badge text-bg-success">Active</span>';
                                                }
                                                ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        <?php });
    }

    private static function branchesView(): void
    {
        $pdo = Database::pdo();
        $branches = $pdo->query('SELECT b.*, (SELECT COUNT(*) FROM assets WHERE branch_id=b.id) as asset_count, (SELECT COUNT(*) FROM employees WHERE branch_id=b.id) as employee_count FROM branches b ORDER BY b.country, b.name')->fetchAll();

        self::layout('Branch Management', function () use ($branches) { ?>
            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Add New Branch</div>
                        <div class="card-body">
                            <form method="post" action="<?= url('branch-create') ?>">
                                <?= csrf_field() ?>
                                <div class="mb-3">
                                    <label class="form-label">Branch Code (3-4 Letters)</label>
                                    <input class="form-control text-uppercase" name="code" placeholder="e.g. DHK, NYC, MNL" maxlength="8" required>
                                    <div class="form-text">Used for global Asset ID prefixes (e.g., NSG-DHK-...).</div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Branch Name</label>
                                    <input class="form-control" name="name" placeholder="e.g. Dhaka Office" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Country</label>
                                    <input class="form-control" name="country" placeholder="e.g. Bangladesh" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">City</label>
                                    <input class="form-control" name="city" placeholder="e.g. Dhaka" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Office Address (Optional)</label>
                                    <textarea class="form-control" name="address" rows="2"></textarea>
                                </div>
                                <button class="btn btn-primary w-100">Save Branch</button>
                            </form>
                        </div>
                    </div>
                </div>
                <div class="col-lg-8">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                            <span>Registered Office Locations</span>
                            <span class="badge bg-secondary"><?= count($branches) ?> Branches</span>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Code</th>
                                        <th>Name</th>
                                        <th>Location</th>
                                        <th>Assets</th>
                                        <th>Staff</th>
                                        <th>Status</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($branches as $b): ?>
                                        <tr>
                                            <td><span class="badge text-bg-dark font-monospace"><?= e($b['code']) ?></span></td>
                                            <td class="fw-semibold"><?= e($b['name']) ?></td>
                                            <td><?= e($b['city']) ?>, <?= e($b['country']) ?></td>
                                            <td><span class="badge bg-light text-dark border"><?= $b['asset_count'] ?></span></td>
                                            <td><span class="badge bg-light text-dark border"><?= $b['employee_count'] ?></span></td>
                                            <td>
                                                <?= $b['is_active'] ? '<span class="badge text-bg-success">Active</span>' : '<span class="badge text-bg-secondary">Disabled</span>' ?>
                                            </td>
                                            <td>
                                                <form method="post" action="<?= url('branch-toggle') ?>" onsubmit="return confirm('Change status for this branch?');">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="id" value="<?= $b['id'] ?>">
                                                    <button class="btn btn-sm btn-outline-secondary">
                                                        <?= $b['is_active'] ? 'Disable' : 'Enable' ?>
                                                    </button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        <?php });
    }

    private static function departmentsView(): void
    {
        $pdo = Database::pdo();
        $departments = $pdo->query('SELECT d.*, (SELECT COUNT(*) FROM employees WHERE department_id=d.id) as employee_count FROM departments d ORDER BY d.name')->fetchAll();

        self::layout('Department Management', function () use ($departments) { ?>
            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Add Department</div>
                        <div class="card-body">
                            <form method="post" action="<?= url('department-create') ?>">
                                <?= csrf_field() ?>
                                <div class="mb-3">
                                    <label class="form-label">Department Name</label>
                                    <input class="form-control" name="name" placeholder="e.g. Information Technology" required>
                                </div>
                                <button class="btn btn-primary w-100">Save Department</button>
                            </form>
                        </div>
                    </div>
                </div>
                <div class="col-lg-8">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Company Departments</div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Department</th>
                                        <th>Assigned Staff</th>
                                        <th>Status</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($departments as $d): ?>
                                        <tr>
                                            <td class="fw-semibold"><?= e($d['name']) ?></td>
                                            <td><span class="badge bg-light text-dark border"><?= $d['employee_count'] ?></span></td>
                                            <td>
                                                <?= $d['is_active'] ? '<span class="badge text-bg-success">Active</span>' : '<span class="badge text-bg-secondary">Disabled</span>' ?>
                                            </td>
                                            <td>
                                                <form method="post" action="<?= url('department-toggle') ?>">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="id" value="<?= $d['id'] ?>">
                                                    <button class="btn btn-sm btn-outline-secondary">
                                                        <?= $d['is_active'] ? 'Disable' : 'Enable' ?>
                                                    </button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        <?php });
    }

    private static function categoryFieldsView(): void
    {
        Auth::requireRole(['Super Admin']);
        $catId = (int)($_GET['id'] ?? 0);
        $pdo = Database::pdo();

        $stmt = $pdo->prepare('SELECT * FROM asset_categories WHERE id = ?');
        $stmt->execute([$catId]);
        $cat = $stmt->fetch();

        if (!$cat) {
            http_response_code(404);
            self::layout('Category Not Found', fn() => print('<div class="alert alert-danger">Category not found.</div>'));
            return;
        }

        $fStmt = $pdo->prepare('SELECT * FROM category_spec_definitions WHERE category_id = ? ORDER BY sort_order, id ASC');
        $fStmt->execute([$catId]);
        $fields = $fStmt->fetchAll();

        self::layout('Custom Fields: ' . $cat['name'], function () use ($cat, $fields) { ?>
            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Add Custom Specification Field</div>
                        <div class="card-body">
                            <form method="post" action="<?= url('spec-def-create') ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="category_id" value="<?= $cat['id'] ?>">

                                <div class="mb-3">
                                    <label class="form-label">Field Label</label>
                                    <input class="form-control" name="field_label" placeholder="e.g. RAM, Screen Size, Panel Type" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Input Type</label>
                                    <select class="form-select" name="field_type" id="fieldTypeSelect" onchange="toggleSelectOptions(this.value)">
                                        <option value="text">Text Field</option>
                                        <option value="number">Numeric Value</option>
                                        <option value="select">Dropdown Selection</option>
                                    </select>
                                </div>
                                <div class="mb-3 d-none" id="fieldOptionsBox">
                                    <label class="form-label">Dropdown Options (Comma separated)</label>
                                    <input class="form-control" name="field_options" placeholder="e.g. 8GB, 16GB, 32GB, 64GB">
                                    <div class="form-text">Separate allowable dropdown choices with commas.</div>
                                </div>
                                <button class="btn btn-primary w-100">Add Field</button>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-lg-8">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                            <span>Configured Specification Fields for <?= e($cat['name']) ?></span>
                            <a href="<?= url('categories') ?>" class="btn btn-sm btn-outline-secondary">Back to Categories</a>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Field Label</th>
                                        <th>Attribute Key</th>
                                        <th>Type</th>
                                        <th>Dropdown Options</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($fields)): ?>
                                        <tr>
                                            <td colspan="5" class="text-center text-secondary py-4">No custom specification fields configured for this category yet.</td>
                                        </tr>
                                    <?php endif; ?>
                                    <?php foreach ($fields as $f): ?>
                                        <tr>
                                            <td class="fw-bold"><?= e($f['field_label']) ?></td>
                                            <td><span class="font-monospace small text-secondary"><?= e($f['field_name']) ?></span></td>
                                            <td><span class="badge text-bg-light border text-capitalize"><?= e($f['field_type']) ?></span></td>
                                            <td class="small">
                                                <?php
                                                if ($f['field_options']) {
                                                    $opts = json_decode($f['field_options'], true);
                                                    echo e(implode(', ', $opts));
                                                } else {
                                                    echo '—';
                                                }
                                                ?>
                                            </td>
                                            <td>
                                                <form method="post" action="<?= url('spec-def-delete') ?>" onsubmit="return confirm('Delete this custom attribute field? Existing values will be deleted.');">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="spec_def_id" value="<?= $f['id'] ?>">
                                                    <input type="hidden" name="category_id" value="<?= $cat['id'] ?>">
                                                    <button class="btn btn-sm btn-outline-danger">Delete</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            <script>
                function toggleSelectOptions(type) {
                    const box = document.getElementById('fieldOptionsBox');
                    if (type === 'select') {
                        box.classList.remove('d-none');
                    } else {
                        box.classList.add('d-none');
                    }
                }
            </script>
        <?php });
    }

    private static function categoriesView(): void
    {
        $pdo = Database::pdo();
        $categories = $pdo->query('SELECT c.*, (SELECT COUNT(*) FROM assets WHERE category_id=c.id) as asset_count, (SELECT COUNT(*) FROM category_spec_definitions WHERE category_id=c.id) as spec_count FROM asset_categories c ORDER BY c.code')->fetchAll();

        self::layout('Device Categories', function () use ($categories) { ?>
            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">New Asset Category</div>
                        <div class="card-body">
                            <form method="post" action="<?= url('category-create') ?>">
                                <?= csrf_field() ?>
                                <div class="mb-3">
                                    <label class="form-label">Single-Digit Code (0-9)</label>
                                    <input class="form-control" type="number" min="0" max="9" name="code" placeholder="e.g. 5" required>
                                    <div class="form-text">Permanent identifier for Asset IDs (e.g., Code 1 = Laptops).</div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Category Name</label>
                                    <input class="form-control" name="name" placeholder="e.g. Tablet" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Description (Optional)</label>
                                    <textarea class="form-control" name="description" rows="2"></textarea>
                                </div>
                                <button class="btn btn-primary w-100">Create Category</button>
                            </form>
                        </div>
                    </div>
                </div>
                <div class="col-lg-8">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Registered Categories</div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Code</th>
                                        <th>Category Name</th>
                                        <th>Description</th>
                                        <th>Custom Specs</th>
                                        <th>Total Assets</th>
                                        <th>Status</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($categories as $c): ?>
                                        <tr>
                                            <td><span class="badge text-bg-primary fs-6"><?= $c['code'] ?></span></td>
                                            <td class="fw-semibold"><?= e($c['name']) ?></td>
                                            <td class="text-secondary small"><?= e($c['description'] ?? '—') ?></td>
                                            <td>
                                                <a href="<?= url('category-fields', ['id' => $c['id']]) ?>" class="btn btn-sm btn-outline-primary">
                                                    <?= $c['spec_count'] ?> Fields &raquo;
                                                </a>
                                            </td>
                                            <td><span class="badge bg-light text-dark border"><?= $c['asset_count'] ?></span></td>
                                            <td>
                                                <?= $c['is_active'] ? '<span class="badge text-bg-success">Active</span>' : '<span class="badge text-bg-secondary">Disabled</span>' ?>
                                            </td>
                                            <td>
                                                <form method="post" action="<?= url('category-toggle') ?>">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="id" value="<?= $c['id'] ?>">
                                                    <button class="btn btn-sm btn-outline-secondary" <?= $c['asset_count'] > 0 ? 'title="Assets exist under this category"' : '' ?>>
                                                        <?= $c['is_active'] ? 'Disable' : 'Enable' ?>
                                                    </button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        <?php });
    }

    private static function assignments(): void
    {
        $pdo = Database::pdo();
        $assets = $pdo->query("SELECT id, asset_tag, name FROM assets WHERE status='available' ORDER BY asset_tag")->fetchAll();
        $employees = $pdo->query("SELECT id, name, employee_code FROM employees WHERE status='active' ORDER BY name")->fetchAll();
        $rows = $pdo->query('SELECT aa.*, a.asset_tag, a.name as asset_name, e.name as employee, e.id as employee_id FROM asset_assignments aa JOIN assets a ON a.id=aa.asset_id JOIN employees e ON e.id=aa.employee_id WHERE aa.returned_at IS NULL ORDER BY aa.assigned_at DESC')->fetchAll();

        self::layout('Device Assignments', function () use ($assets, $employees, $rows) { ?>
            <div class="card shadow-sm mb-4">
                <div class="card-header bg-white fw-bold">Assign Asset to Employee</div>
                <div class="card-body">
                    <form method="post" action="<?= url('assign') ?>">
                        <?= csrf_field() ?>
                        <div class="row g-2">
                            <div class="col-md-5">
                                <select class="form-select" name="asset_id" required>
                                    <option value="">Select Available Asset...</option>
                                    <?php foreach ($assets as $a): ?>
                                        <option value="<?= $a['id'] ?>"><?= e($a['asset_tag'] . ' — ' . $a['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <select class="form-select" name="employee_id" required>
                                    <option value="">Select Employee...</option>
                                    <?php foreach ($employees as $e): ?>
                                        <option value="<?= $e['id'] ?>"><?= e($e['name'] . ' (' . $e['employee_code'] . ')') ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <button class="btn btn-primary w-100">Assign Device</button>
                            </div>
                        </div>
                        <input type="hidden" name="assigned_at" value="<?= date('Y-m-d') ?>">
                    </form>
                </div>
            </div>
            <div class="card shadow-sm">
                <div class="card-header bg-white fw-bold">Active Device Assignments</div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Asset</th>
                                <th>Employee</th>
                                <th>Assigned Date</th>
                                <th>Condition</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rows as $r): ?>
                                <tr>
                                    <td><a href="<?= url('asset', ['id' => $r['asset_id']]) ?>" class="fw-bold font-monospace"><?= e($r['asset_tag']) ?></a> — <?= e($r['asset_name']) ?></td>
                                    <td><a href="<?= url('employee', ['id' => $r['employee_id']]) ?>"><?= e($r['employee']) ?></a></td>
                                    <td><?= e($r['assigned_at']) ?></td>
                                    <td><span class="badge text-bg-light border"><?= e($r['condition_out']) ?></span></td>
                                    <td>
                                        <form method="post" action="<?= url('return-asset') ?>" class="d-flex gap-2">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="assignment_id" value="<?= $r['id'] ?>">
                                            <input type="hidden" name="asset_id" value="<?= $r['asset_id'] ?>">
                                            <select name="condition_in" class="form-select form-select-sm">
                                                <option value="good">Good</option>
                                                <option value="fair">Fair</option>
                                                <option value="damaged">Damaged</option>
                                            </select>
                                            <button class="btn btn-sm btn-outline-danger">Return</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php });
    }

    private static function inventory(): void
    {
        $pdo = Database::pdo();
        $branches = $pdo->query('SELECT id, name, code FROM branches WHERE is_active=1 ORDER BY name')->fetchAll();
        $sid = (int)($_GET['session_id'] ?? 0);

        self::layout('Daily Inventory Verification', function () use ($pdo, $branches, $sid) { ?>
            <div class="card shadow-sm mb-4">
                <div class="card-header bg-white fw-bold">Create Inventory Session</div>
                <div class="card-body">
                    <form method="post" action="<?= url('inventory-create') ?>" class="row g-2">
                        <?= csrf_field() ?>
                        <div class="col-md-5">
                            <input class="form-control" name="name" placeholder="e.g. Dhaka Office - Weekly Floor Audit" required>
                        </div>
                        <div class="col-md-4">
                            <select class="form-select" name="branch_id" required>
                                <option value="">Select Branch...</option>
                                <?php foreach ($branches as $b): ?>
                                    <option value="<?= $b['id'] ?>"><?= e($b['name']) ?> (<?= e($b['code']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <button class="btn btn-primary w-100">Start Session</button>
                        </div>
                    </form>
                </div>
            </div>
            <?php if ($sid):
                $q = $pdo->prepare('SELECT a.id, a.asset_tag, a.name, v.result, v.condition_found FROM assets a LEFT JOIN inventory_verifications v ON v.asset_id=a.id AND v.session_id=? WHERE a.branch_id=(SELECT branch_id FROM inventory_sessions WHERE id=?) ORDER BY a.asset_tag');
                $q->execute([$sid, $sid]);
            ?>
                <div class="card shadow-sm">
                    <div class="card-header bg-white fw-bold">Floor Devices Verification</div>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Asset Tag</th>
                                    <th>Device Name</th>
                                    <th>Current Result</th>
                                    <th>Verify Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($q as $r): ?>
                                    <tr>
                                        <td class="fw-bold font-monospace"><?= e($r['asset_tag']) ?></td>
                                        <td><?= e($r['name']) ?></td>
                                        <td>
                                            <?php if ($r['result']): ?>
                                                <span class="badge text-bg-success text-capitalize"><?= e($r['result']) ?></span>
                                            <?php else: ?>
                                                <span class="badge text-bg-secondary">Unchecked</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <form method="post" action="<?= url('verify-asset') ?>" class="d-flex gap-2">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="session_id" value="<?= $sid ?>">
                                                <input type="hidden" name="asset_id" value="<?= $r['id'] ?>">
                                                <select name="result" class="form-select form-select-sm">
                                                    <option value="verified">Verified</option>
                                                    <option value="missing">Missing</option>
                                                    <option value="damaged">Damaged</option>
                                                    <option value="location_mismatch">Location Mismatch</option>
                                                    <option value="assignment_mismatch">Assignment Mismatch</option>
                                                </select>
                                                <button class="btn btn-sm btn-primary">Save</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>
        <?php });
    }

    private static function maintenance(): void
    {
        $pdo = Database::pdo();
        $assets = $pdo->query("SELECT id, asset_tag, name FROM assets WHERE status NOT IN ('retired') ORDER BY asset_tag ASC")->fetchAll();
        $vendors = $pdo->query("SELECT id, name FROM vendors ORDER BY name ASC")->fetchAll();

        $tab = $_GET['tab'] ?? 'open';
        $statusWhere = ($tab === 'completed') ? "m.status IN ('completed', 'cancelled')" : "m.status IN ('open', 'in_progress')";

        $stmt = $pdo->prepare("
            SELECT m.*, a.asset_tag, a.name as asset_name, b.code as branch_code, v.name as vendor_name, u.name as opener_name,
                   (SELECT id FROM attachments WHERE entity_type = 'maintenance' AND entity_id = m.id LIMIT 1) as invoice_att_id
            FROM maintenance_records m
            JOIN assets a ON a.id = m.asset_id
            JOIN branches b ON b.id = a.branch_id
            LEFT JOIN vendors v ON v.id = m.vendor_id
            LEFT JOIN users u ON u.id = m.created_by
            WHERE {$statusWhere}
            ORDER BY m.id DESC
        ");
        $stmt->execute();
        $tickets = $stmt->fetchAll(PDO::FETCH_ASSOC);

        self::layout('Maintenance & Repair Operations', function () use ($assets, $vendors, $tickets, $tab) { ?>
            <div class="row g-4 mb-4">
                <div class="col-lg-4">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Open Repair Ticket</div>
                        <div class="card-body">
                            <form method="post" action="<?= url('maintenance-create') ?>">
                                <?= csrf_field() ?>
                                <div class="mb-3">
                                    <label class="form-label">Asset to Repair</label>
                                    <select class="form-select" name="asset_id" required>
                                        <option value="">Select Asset...</option>
                                        <?php foreach ($assets as $a): ?>
                                            <option value="<?= $a['id'] ?>"><?= e($a['asset_tag']) ?> — <?= e($a['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <div class="form-text">Asset status will switch to "maintenance".</div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Issue Summary</label>
                                    <input class="form-control" name="issue" placeholder="e.g. Broken screen hinge, fan noise" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Assign Repair Vendor (Optional)</label>
                                    <select class="form-select" name="vendor_id">
                                        <option value="">Internal / In-House Repair</option>
                                        <?php foreach ($vendors as $v): ?>
                                            <option value="<?= $v['id'] ?>"><?= e($v['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="row g-2 mb-3">
                                    <div class="col-8">
                                        <label class="form-label">Estimated Cost</label>
                                        <input class="form-control" type="number" step="0.01" name="cost" placeholder="0.00">
                                    </div>
                                    <div class="col-4">
                                        <label class="form-label">Currency</label>
                                        <input class="form-control text-uppercase" name="currency" value="USD" maxlength="3">
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Detailed Notes / Symptoms</label>
                                    <textarea class="form-control" name="description" rows="2"></textarea>
                                </div>
                                <button class="btn btn-primary w-100">Dispatch to Maintenance</button>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-lg-8">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                            <ul class="nav nav-pills card-header-pills">
                                <li class="nav-item">
                                    <a class="nav-link <?= $tab === 'open' ? 'active' : '' ?>" href="<?= url('maintenance', ['tab' => 'open']) ?>">Active Tickets</a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link <?= $tab === 'completed' ? 'active' : '' ?>" href="<?= url('maintenance', ['tab' => 'completed']) ?>">Resolved History</a>
                                </li>
                            </ul>
                            <span class="badge bg-secondary"><?= count($tickets) ?> Records</span>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Ticket #</th>
                                        <th>Asset</th>
                                        <th>Issue & Vendor</th>
                                        <th>Cost</th>
                                        <th>Status</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($tickets)): ?>
                                        <tr>
                                            <td colspan="6" class="text-center text-secondary py-4">No tickets in this view.</td>
                                        </tr>
                                    <?php endif; ?>
                                    <?php foreach ($tickets as $t): ?>
                                        <tr>
                                            <td class="font-monospace fw-bold">#<?= $t['id'] ?></td>
                                            <td>
                                                <a href="<?= url('asset', ['id' => $t['asset_id']]) ?>" class="fw-bold font-monospace"><?= e($t['asset_tag']) ?></a>
                                                <div class="small text-secondary"><?= e($t['asset_name']) ?> (<?= e($t['branch_code']) ?>)</div>
                                            </td>
                                            <td>
                                                <div class="fw-semibold"><?= e($t['issue']) ?></div>
                                                <div class="small text-secondary">
                                                    Vendor: <?= e($t['vendor_name'] ?? 'In-House') ?> · Opened <?= e($t['opened_at']) ?>
                                                </div>
                                            </td>
                                            <td>
                                                <?= $t['cost'] ? e($t['currency'] . ' ' . number_format((float)$t['cost'], 2)) : '—' ?>
                                            </td>
                                            <td>
                                                <?php
                                                $badgeClass = match ($t['status']) {
                                                    'open' => 'text-bg-warning',
                                                    'in_progress' => 'text-bg-info',
                                                    'completed' => 'text-bg-success',
                                                    'cancelled' => 'text-bg-secondary',
                                                    default => 'text-bg-light'
                                                };
                                                ?>
                                                <span class="badge <?= $badgeClass ?> text-capitalize"><?= e(str_replace('_', ' ', $t['status'])) ?></span>
                                            </td>
                                            <td>
                                                <?php if ($t['status'] !== 'completed' && $t['status'] !== 'cancelled'): ?>
                                                    <button class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#resolveModal<?= $t['id'] ?>">Resolve</button>
                                                <?php else: ?>
                                                    <?php if ($t['invoice_att_id']): ?>
                                                        <a href="<?= url('attachment', ['id' => $t['invoice_att_id']]) ?>" target="_blank" class="btn btn-sm btn-outline-primary">Invoice</a>
                                                    <?php else: ?>
                                                        <span class="text-secondary small">Closed <?= e($t['closed_at'] ?? '') ?></span>
                                                    <?php endif; ?>
                                                <?php endif; ?>

                                                <!-- Resolve Modal -->
                                                <div class="modal fade" id="resolveModal<?= $t['id'] ?>" tabindex="-1">
                                                    <div class="modal-dialog">
                                                        <div class="modal-content">
                                                            <div class="modal-header">
                                                                <h5 class="modal-title fw-bold">Close Ticket #<?= $t['id'] ?> (<?= e($t['asset_tag']) ?>)</h5>
                                                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                            </div>
                                                            <form method="post" action="<?= url('maintenance-resolve') ?>" enctype="multipart/form-data">
                                                                <div class="modal-body text-start">
                                                                    <?= csrf_field() ?>
                                                                    <input type="hidden" name="ticket_id" value="<?= $t['id'] ?>">
                                                                    <input type="hidden" name="asset_id" value="<?= $t['asset_id'] ?>">

                                                                    <div class="mb-3">
                                                                        <label class="form-label">Service Outcome</label>
                                                                        <select class="form-select" name="resolution" required>
                                                                            <option value="repaired">Repaired & Functional (Return to Available Pool)</option>
                                                                            <option value="irreparable">Irreparable (Mark as Retired / Scrapped)</option>
                                                                        </select>
                                                                    </div>
                                                                    <div class="mb-3">
                                                                        <label class="form-label">Post-Repair Condition</label>
                                                                        <select class="form-select" name="condition_status">
                                                                            <option value="good" selected>Good</option>
                                                                            <option value="fair">Fair</option>
                                                                            <option value="damaged">Damaged / Flawed</option>
                                                                        </select>
                                                                    </div>
                                                                    <div class="mb-3">
                                                                        <label class="form-label">Final Actual Cost (<?= e($t['currency'] ?? 'USD') ?>)</label>
                                                                        <input class="form-control" type="number" step="0.01" name="final_cost" value="<?= e($t['cost'] ?? '0.00') ?>" required>
                                                                    </div>
                                                                    <div class="mb-3">
                                                                        <label class="form-label">Attach Repair Invoice / Receipt (PDF or Image)</label>
                                                                        <input class="form-control" type="file" name="invoice" accept=".pdf,.jpg,.jpeg,.png,.webp">
                                                                    </div>
                                                                    <div class="mb-3">
                                                                        <label class="form-label">Completion / Work Notes</label>
                                                                        <textarea class="form-control" name="completion_notes" rows="2" placeholder="Summary of work performed..."></textarea>
                                                                    </div>
                                                                </div>
                                                                <div class="modal-footer">
                                                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                                    <button class="btn btn-success">Complete & Return Asset</button>
                                                                </div>
                                                            </form>
                                                        </div>
                                                    </div>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        <?php });
    }

    private static function reports(): void
    {
        require_once ROOT_PATH . '/app/Exports.php';
        $pdo = Database::pdo();

        $branches = $pdo->query('SELECT id, name, code FROM branches WHERE is_active=1 ORDER BY name')->fetchAll();
        $categories = $pdo->query('SELECT id, name, code FROM asset_categories WHERE is_active=1 ORDER BY code')->fetchAll();

        [$sql, $params] = Exports::buildFilterQuery();
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $totalCost = 0.0;
        $availCount = 0;
        $assignCount = 0;
        foreach ($rows as $r) {
            if ($r['unit_cost']) $totalCost += (float)$r['unit_cost'];
            if ($r['status'] === 'available') $availCount++;
            if ($r['status'] === 'assigned') $assignCount++;
        }

        $filterQuery = http_build_query([
            'branch_id'   => $_GET['branch_id'] ?? '',
            'category_id' => $_GET['category_id'] ?? '',
            'status'      => $_GET['status'] ?? '',
            'q'           => $_GET['q'] ?? ''
        ]);

        self::layout('Asset Reports & Analytics', function () use ($rows, $branches, $categories, $totalCost, $availCount, $assignCount, $filterQuery) { ?>
            <div class="card shadow-sm mb-4">
                <div class="card-body">
                    <form method="get" class="row g-2 align-items-end">
                        <input type="hidden" name="page" value="reports">

                        <div class="col-md-3">
                            <label class="form-label small">Search Keyword</label>
                            <input class="form-control form-control-sm" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Tag, name, serial, staff...">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small">Branch</label>
                            <select class="form-select form-select-sm" name="branch_id">
                                <option value="">All Branches</option>
                                <?php foreach ($branches as $b): ?>
                                    <option value="<?= $b['id'] ?>" <?= (($_GET['branch_id'] ?? '') == $b['id']) ? 'selected' : '' ?>>
                                        <?= e($b['code']) ?> — <?= e($b['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small">Category</label>
                            <select class="form-select form-select-sm" name="category_id">
                                <option value="">All Categories</option>
                                <?php foreach ($categories as $c): ?>
                                    <option value="<?= $c['id'] ?>" <?= (($_GET['category_id'] ?? '') == $c['id']) ? 'selected' : '' ?>>
                                        <?= e($c['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small">Status</label>
                            <select class="form-select form-select-sm" name="status">
                                <option value="">All Statuses</option>
                                <?php foreach (['available' => 'Available', 'assigned' => 'Assigned', 'maintenance' => 'Maintenance', 'retired' => 'Retired', 'missing' => 'Missing'] as $k => $label): ?>
                                    <option value="<?= $k ?>" <?= (($_GET['status'] ?? '') === $k) ? 'selected' : '' ?>><?= $label ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3 d-flex gap-2">
                            <button class="btn btn-sm btn-primary w-100">Filter</button>
                            <a class="btn btn-sm btn-outline-secondary" href="<?= url('reports') ?>">Reset</a>
                        </div>
                    </form>
                </div>
            </div>

            <div class="row g-3 mb-4">
                <div class="col-6 col-lg-3">
                    <div class="card metric shadow-sm">
                        <div class="card-body">
                            <div class="text-secondary small">Filtered Assets</div>
                            <div class="fs-4 fw-bold"><?= count($rows) ?></div>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="card metric shadow-sm">
                        <div class="card-body">
                            <div class="text-secondary small">Available in Stock</div>
                            <div class="fs-4 fw-bold text-success"><?= $availCount ?></div>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="card metric shadow-sm">
                        <div class="card-body">
                            <div class="text-secondary small">Assigned to Staff</div>
                            <div class="fs-4 fw-bold text-primary"><?= $assignCount ?></div>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="card metric shadow-sm">
                        <div class="card-body">
                            <div class="text-secondary small">Total Inventory Cost</div>
                            <div class="fs-4 fw-bold">$<?= number_format($totalCost, 2) ?></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="d-flex justify-content-between align-items-center mb-3">
                <span class="fw-bold">Report Results (<?= count($rows) ?> records)</span>
                <div class="d-flex gap-2">
                    <a class="btn btn-sm btn-outline-dark" href="<?= url('label-sheet') . '&' . $filterQuery ?>" target="_blank">Print Label Sheet</a>
                    <a class="btn btn-sm btn-outline-primary" href="<?= url('export-csv') . '&' . $filterQuery ?>">Download CSV</a>
                    <a class="btn btn-sm btn-primary" href="<?= url('export-pdf') . '&' . $filterQuery ?>">Download PDF Report</a>
                </div>
            </div>

            <div class="card shadow-sm">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Asset ID</th>
                                <th>Device Name</th>
                                <th>Category</th>
                                <th>Branch</th>
                                <th>Serial Number</th>
                                <th>Assigned To</th>
                                <th>Unit Cost</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($rows)): ?>
                                <tr>
                                    <td colspan="8" class="text-center text-secondary py-4">No assets match your search or filter criteria.</td>
                                </tr>
                            <?php endif; ?>
                            <?php foreach ($rows as $r): ?>
                                <tr>
                                    <td><span class="font-monospace fw-bold"><?= e($r['asset_tag']) ?></span></td>
                                    <td><?= e($r['name']) ?></td>
                                    <td><?= e($r['category']) ?></td>
                                    <td><span class="badge text-bg-light border font-monospace"><?= e($r['branch_code']) ?></span></td>
                                    <td class="font-monospace small"><?= e($r['serial_number'] ?? '—') ?></td>
                                    <td>
                                        <?php if (!empty($r['assigned_to'])): ?>
                                            <span class="fw-semibold"><?= e($r['assigned_to']) ?></span>
                                        <?php else: ?>
                                            <span class="text-secondary">In Stock</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= $r['unit_cost'] ? e($r['currency'] . ' ' . number_format((float)$r['unit_cost'], 2)) : '—' ?></td>
                                    <td><?= status_badge($r['status']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php });
    }

    private static function label(): void
    {
        $id = (int)($_GET['id'] ?? 0);
        $s = Database::pdo()->prepare('SELECT id, asset_tag, name, serial_number FROM assets WHERE id=?');
        $s->execute([$id]);
        $a = $s->fetch();

        if (!$a) {
            http_response_code(404);
            exit('Asset not found');
        }

        $payload = APP_URL . '/?page=asset&id=' . $a['id'];
        $qr = '';
        try {
            $result = \Endroid\QrCode\Builder\Builder::create()
                ->writer(new \Endroid\QrCode\Writer\PngWriter())
                ->data($payload)
                ->size(180)
                ->margin(8)
                ->build();
            $qr = 'data:image/png;base64,' . base64_encode($result->getString());
        } catch (\Throwable $e) {
        }

        self::layout('Print Asset Label', function () use ($a, $qr) { ?>
            <div class="label-sheet">
                <div class="asset-label">
                    <div class="fw-bold">NOOR STAFFING GROUP</div>
                    <div class="small text-secondary">GLOBAL IT ASSET</div>
                    <h3 class="my-2 font-monospace"><?= e($a['asset_tag']) ?></h3>
                    <div><?= e($a['name']) ?></div>
                    <div class="small text-secondary">S/N: <?= e($a['serial_number'] ?? 'N/A') ?></div>

                    <?php if ($qr): ?>
                        <img src="<?= e($qr) ?>" width="115" height="115" alt="Asset QR Code">
                    <?php endif; ?>

                    <div class="my-2">
                        <?= BarcodeService::svg($a['asset_tag'], 1, 38) ?>
                    </div>

                    <div class="small mt-1">Property of Noor Staffing Group</div>
                </div>
            </div>
            <div>
                <button class="btn btn-primary mt-3" onclick="window.print()">Print Label</button>
            </div>
        <?php });
    }

    private static function labelSheet(): void
    {
        require_once ROOT_PATH . '/app/Exports.php';
        $pdo = Database::pdo();

        [$sql, $params] = Exports::buildFilterQuery();
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $assets = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $items = [];
        foreach ($assets as $a) {
            $payload = APP_URL . '/?page=asset&id=' . ($a['id'] ?? 0);
            $qr = '';
            try {
                $result = \Endroid\QrCode\Builder\Builder::create()
                    ->writer(new \Endroid\QrCode\Writer\PngWriter())
                    ->data($payload)
                    ->size(130)
                    ->margin(4)
                    ->build();
                $qr = 'data:image/png;base64,' . base64_encode($result->getString());
            } catch (\Throwable $e) {
            }

            $items[] = [
                'tag'    => $a['asset_tag'],
                'name'   => $a['name'],
                'serial' => $a['serial_number'] ?? 'N/A',
                'branch' => $a['branch_code'],
                'qr'     => $qr
            ];
        }

        ?>
        <!doctype html>
        <html lang="en">

        <head>
            <meta charset="utf-8">
            <title>Multi-Label Print Sheet · Noor Staffing Group</title>
            <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
            <link href="assets/app.css" rel="stylesheet">
        </head>

        <body class="bg-light p-3">
            <div class="container-fluid mb-3 no-print d-flex justify-content-between align-items-center">
                <div>
                    <h4 class="fw-bold mb-0">Multi-Tag Sticker Sheet (<?= count($items) ?> Labels)</h4>
                    <span class="text-secondary small">Optimized for standard A4 / Avery sticker sheets.</span>
                </div>
                <div class="d-flex gap-2">
                    <button class="btn btn-primary" onclick="window.print()">Print Labels</button>
                    <button class="btn btn-outline-secondary" onclick="window.close()">Close Window</button>
                </div>
            </div>

            <div class="sticker-grid">
                <?php foreach ($items as $item): ?>
                    <div class="sticker-item">
                        <div style="font-size: 0.72rem; font-weight: bold; letter-spacing: 0.5px;">NOOR STAFFING GROUP</div>
                        <div style="font-size: 0.65rem; color: #666;">IT ASSET · <?= e($item['branch']) ?></div>
                        <div class="my-1 font-monospace fw-bold" style="font-size: 1.15rem;"><?= e($item['tag']) ?></div>
                        <div class="text-truncate fw-semibold" style="font-size: 0.78rem;" title="<?= e($item['name']) ?>"><?= e($item['name']) ?></div>
                        <div class="text-secondary font-monospace" style="font-size: 0.68rem;">S/N: <?= e($item['serial']) ?></div>
                        <?php if ($item['qr']): ?>
                            <img src="<?= e($item['qr']) ?>" width="85" height="85" alt="QR Code" class="mx-auto my-1">
                        <?php endif; ?>
                        <div style="font-size: 0.62rem; color: #555;">Property of Noor Staffing Group</div>
                    </div>
                <?php endforeach; ?>
            </div>
        </body>

        </html>
        <?php
        exit;
    }

    private static function simpleTable(string $title, string $sql): void
    {
        $rows = Database::pdo()->query($sql)->fetchAll();
        self::layout($title, function () use ($rows) {
            if (!$rows) {
                echo '<div class="alert alert-info">No records found.</div>';
                return;
            } ?>
            <div class="card shadow-sm">
                <div class="table-responsive">
                    <table class="table mb-0">
                        <thead>
                            <tr>
                                <?php foreach (array_keys($rows[0]) as $k): ?>
                                    <th><?= e(ucwords(str_replace('_', ' ', $k))) ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rows as $r): ?>
                                <tr>
                                    <?php foreach ($r as $v): ?>
                                        <td><?= e($v ?? '') ?></td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php });
    }

    private static function login(): void
    {
        if (Auth::check()) {
            redirect(url('dashboard'));
        }

        $appName       = setting('app_name', 'NSG IT Assets');
        $appLogo       = setting('app_logo', '');
        $sidebarBg     = setting('sidebar_bg', '#0f172a');
        $headline      = setting('login_headline', 'Enterprise Asset Intelligence');
        $subtitle      = setting('login_subtitle', 'Secure lifecycle tracking, hardware custody, and audit compliance for Noor Staffing Group.');
        $footerNote    = setting('login_footer', 'Authorized Personnel Only. All activities are monitored and logged.');

        $logoFsPath    = rtrim(ROOT_PATH, '/\\') . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . ltrim($appLogo ?? '', '/\\');
        $hasLogo       = (!empty($appLogo) && file_exists($logoFsPath));
        ?>
        <!DOCTYPE html>
        <html lang="en">

        <head>
            <meta charset="utf-8">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <title>Sign In &mdash; <?= e($appName) ?></title>
            <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
            <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
            <style>
                :root {
                    --brand-color: <?= e($sidebarBg) ?>;
                }

                body {
                    min-height: 100vh;
                    background-color: #f8fafc;
                    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
                    margin: 0;
                }

                .auth-wrapper {
                    min-height: 100vh;
                    display: flex;
                }

                .auth-brand-side {
                    background: radial-gradient(circle at 20% 20%, #1e293b, var(--brand-color));
                    color: #fff;
                    display: flex;
                    flex-direction: column;
                    justify-content: space-between;
                    padding: 4rem 3.5rem;
                    position: relative;
                    overflow: hidden;
                }

                .auth-brand-side::after {
                    content: "";
                    position: absolute;
                    width: 380px;
                    height: 380px;
                    background: rgba(2, 132, 199, 0.16);
                    filter: blur(120px);
                    border-radius: 50%;
                    bottom: -60px;
                    right: -60px;
                    pointer-events: none;
                }

                .auth-form-side {
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    padding: 2.5rem;
                    background: #ffffff;
                }

                .auth-box {
                    width: 100%;
                    max-width: 420px;
                }

                .feature-pill {
                    display: inline-flex;
                    align-items: center;
                    gap: 0.5rem;
                    background: rgba(255, 255, 255, 0.08);
                    border: 1px solid rgba(255, 255, 255, 0.15);
                    padding: 0.4rem 0.85rem;
                    border-radius: 50px;
                    font-size: 0.82rem;
                    color: #cbd5e1;
                }
            </style>
        </head>

        <body>
            <div class="auth-wrapper row g-0">
                <!-- Left Hero Showcase -->
                <div class="col-lg-6 d-none d-lg-flex auth-brand-side">
                    <div>
                        <div class="d-flex align-items-center gap-3 mb-5">
                            <?php if ($hasLogo): ?>
                                <img src="/nsg_asset/public/<?= e(ltrim($appLogo, '/')) ?>" alt="Logo" style="max-height: 48px; max-width: 200px; object-fit: contain;">
                            <?php else: ?>
                                <i class="bi bi-cpu fs-2 text-primary"></i>
                                <span class="fs-4 fw-bold tracking-tight text-white"><?= e($appName) ?></span>
                            <?php endif; ?>
                        </div>

                        <div class="feature-pill mb-4">
                            <i class="bi bi-shield-check text-info"></i> Enterprise IT Asset Management
                        </div>

                        <h1 class="display-6 fw-bold text-white mb-3" style="line-height: 1.25;">
                            <?= e($headline) ?>
                        </h1>
                        <p class="lead text-light opacity-75 fs-6 mb-5" style="max-width: 460px; line-height: 1.6;">
                            <?= nl2br(e($subtitle)) ?>
                        </p>
                    </div>

                    <div class="pt-4 border-top border-secondary border-opacity-25 text-white-50 small d-flex gap-4">
                        <span><i class="bi bi-qr-code me-1 text-info"></i> Asset Barcoding</span>
                        <span><i class="bi bi-arrow-left-right me-1 text-info"></i> Custody Tracking</span>
                        <span><i class="bi bi-clock-history me-1 text-info"></i> Audit Trail</span>
                    </div>
                </div>

                <!-- Right Login Form -->
                <div class="col-12 col-lg-6 auth-form-side">
                    <div class="auth-box">
                        <div class="d-lg-none text-center mb-4">
                            <?php if ($hasLogo): ?>
                                <img src="/nsg_asset/public/<?= e(ltrim($appLogo, '/')) ?>" alt="Logo" style="max-height: 44px; max-width: 180px; object-fit: contain;">
                            <?php else: ?>
                                <h4 class="fw-bold text-dark"><?= e($appName) ?></h4>
                            <?php endif; ?>
                        </div>

                        <div class="mb-4">
                            <h3 class="fw-bold text-dark mb-1">Sign In</h3>
                            <p class="text-muted small">Enter your corporate credentials to access the console</p>
                        </div>

                        <?php if (!empty($_SESSION['_flash'])): ?>
                            <?php foreach ($_SESSION['_flash'] as $type => $messages): ?>
                                <?php foreach ((array)$messages as $msg): ?>
                                    <div class="alert alert-<?= $type === 'error' ? 'danger' : e($type) ?> alert-dismissible fade show mb-3" role="alert">
                                        <?= e($msg) ?>
                                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                                    </div>
                                <?php endforeach; ?>
                            <?php endforeach; ?>
                            <?php unset($_SESSION['_flash']); ?>
                        <?php endif; ?>

                        <form method="post" action="<?= url('login') ?>">
                            <?= csrf_field() ?>

                            <div class="mb-3">
                                <label class="form-label small fw-semibold text-secondary">Work Email Address</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light border-end-0 text-muted"><i class="bi bi-envelope"></i></span>
                                    <input type="email" name="email" class="form-control border-start-0 ps-1" placeholder="name@noorstaffing.com" required autofocus autocomplete="username">
                                </div>
                            </div>

                            <div class="mb-4">
                                <label class="form-label small fw-semibold text-secondary">Password</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light border-end-0 text-muted"><i class="bi bi-lock"></i></span>
                                    <input type="password" name="password" class="form-control border-start-0 ps-1" placeholder="••••••••••••" required autocomplete="current-password">
                                </div>
                            </div>

                            <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold shadow-sm">
                                <i class="bi bi-box-arrow-in-right me-1"></i> Sign In to Portal
                            </button>
                        </form>

                        <?php if (!empty($footerNote)): ?>
                            <div class="mt-4 pt-3 border-top text-center text-muted" style="font-size: 0.76rem;">
                                <i class="bi bi-shield-lock me-1"></i> <?= e($footerNote) ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </body>

        </html>
    <?php
    }
    public static function layout(string $title, callable $contentRenderer): void
    {
        $user = Auth::user();
        $isLoggedIn = (bool)$user;
        $activePage = $_GET['page'] ?? 'dashboard';

        // Load custom appearance from database
        $appName = setting('app_name', 'NSG IT Assets');
        $appLogo = setting('app_logo', '');
        $sidebarBg = setting('sidebar_bg', '#1e293b');
        $sidebarText = setting('sidebar_text', '#e2e8f0');
        $sidebarActive = setting('sidebar_active', '#0284c7');
    ?>
        <!DOCTYPE html>
        <html lang="en">

        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title><?= e($title) ?> — <?= e($appName) ?></title>
            <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
            <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
            <style>
                :root {
                    --sb-bg: <?= e($sidebarBg) ?>;
                    --sb-text: <?= e($sidebarText) ?>;
                    --sb-active: <?= e($sidebarActive) ?>;
                }

                body {
                    background-color: #f8fafc;
                    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
                }

                .app-wrapper {
                    display: flex;
                    min-height: 100vh;
                }

                .app-sidebar {
                    width: 260px;
                    background-color: var(--sb-bg);
                    color: var(--sb-text);
                    display: flex;
                    flex-direction: column;
                    flex-shrink: 0;
                    border-right: 1px solid rgba(0, 0, 0, 0.1);
                }

                .sidebar-brand {
                    padding: 1.25rem 1.5rem;
                    border-bottom: 1px solid rgba(255, 255, 255, 0.08);
                    display: flex;
                    align-items: center;
                    gap: 0.75rem;
                    color: #fff;
                    text-decoration: none;
                }

                .sidebar-menu {
                    padding: 1rem 0;
                    overflow-y: auto;
                    flex-grow: 1;
                }

                .menu-header {
                    font-size: 0.7rem;
                    font-weight: 700;
                    text-transform: uppercase;
                    letter-spacing: 0.08em;
                    padding: 0.75rem 1.5rem 0.25rem;
                    color: rgba(255, 255, 255, 0.45);
                }

                .menu-item {
                    display: flex;
                    align-items: center;
                    padding: 0.55rem 1.5rem;
                    color: var(--sb-text);
                    text-decoration: none;
                    font-size: 0.88rem;
                    font-weight: 500;
                    transition: all 0.15s ease-in-out;
                }

                .menu-item i {
                    width: 22px;
                    font-size: 1.05rem;
                    margin-right: 0.75rem;
                    opacity: 0.8;
                }

                .menu-item:hover {
                    color: #ffffff;
                    background-color: rgba(255, 255, 255, 0.08);
                }

                .menu-item.active {
                    color: #ffffff;
                    background-color: var(--sb-active);
                    font-weight: 600;
                }

                .menu-item.active i {
                    opacity: 1;
                }

                .app-main {
                    flex-grow: 1;
                    display: flex;
                    flex-direction: column;
                    min-width: 0;
                }

                .top-navbar {
                    height: 64px;
                    background: #ffffff;
                    border-bottom: 1px solid #e2e8f0;
                    padding: 0 1.75rem;
                    display: flex;
                    align-items: center;
                    justify-content: space-between;
                }

                .app-content {
                    padding: 1.75rem;
                    flex-grow: 1;
                }
            </style>
        </head>

        <body>
            <?php if ($isLoggedIn): ?>
                <div class="app-wrapper">
                    <!-- Vertical Left Sidebar -->
                    <aside class="app-sidebar">
                        <a href="<?= url('dashboard') ?>" class="sidebar-brand">
                            <?php
                            $logoFsPath = ROOT_PATH . '/public/' . ltrim($appLogo ?? '', '/');
                            if (!empty($appLogo) && file_exists($logoFsPath)):
                            ?>
                                <img src="/nsg_asset/public/<?= e(ltrim($appLogo, '/')) ?>" alt="Logo" style="max-height: 38px; max-width: 170px; object-fit: contain;">
                            <?php else: ?>
                                <i class="bi bi-cpu fs-4 text-primary"></i>
                                <span class="fw-bold tracking-tight"><?= e($appName) ?></span>
                            <?php endif; ?>
                        </a>

                        <div class="sidebar-menu">
                            <div class="menu-header">Overview</div>
                            <a href="<?= url('dashboard') ?>" class="menu-item <?= $activePage === 'dashboard' ? 'active' : '' ?>">
                                <i class="bi bi-speedometer2"></i> Dashboard
                            </a>

                            <div class="menu-header">Asset Operations</div>
                            <a href="<?= url('assets') ?>" class="menu-item <?= $activePage === 'assets' ? 'active' : '' ?>">
                                <i class="bi bi-laptop"></i> All Assets
                            </a>
                            <a href="<?= url('asset-create') ?>" class="menu-item <?= $activePage === 'asset-create' ? 'active' : '' ?>">
                                <i class="bi bi-plus-circle"></i> Register Asset
                            </a>
                            <a href="<?= url('assignments') ?>" class="menu-item <?= $activePage === 'assignments' ? 'active' : '' ?>">
                                <i class="bi bi-arrow-left-right"></i> Custody / Assignments
                            </a>
                            <a href="<?= url('transfers') ?>" class="menu-item <?= $activePage === 'transfers' ? 'active' : '' ?>">
                                <i class="bi bi-truck"></i> Branch Transfers
                            </a>
                            <a href="<?= url('scan') ?>" class="menu-item <?= $activePage === 'scan' ? 'active' : '' ?>">
                                <i class="bi bi-upc-scan"></i> Scan Barcode
                            </a>

                            <div class="menu-header">Procurement & Care</div>
                            <a href="<?= url('purchases') ?>" class="menu-item <?= $activePage === 'purchases' ? 'active' : '' ?>">
                                <i class="bi bi-cart3"></i> Procurement & POs
                            </a>
                            <a href="<?= url('warranties') ?>" class="menu-item <?= $activePage === 'warranties' ? 'active' : '' ?>">
                                <i class="bi bi-shield-check"></i> Warranties
                            </a>
                            <a href="<?= url('maintenance') ?>" class="menu-item <?= $activePage === 'maintenance' ? 'active' : '' ?>">
                                <i class="bi bi-tools"></i> Maintenance & Repairs
                            </a>
                            <a href="<?= url('inventory') ?>" class="menu-item <?= $activePage === 'inventory' ? 'active' : '' ?>">
                                <i class="bi bi-clipboard-check"></i> Audit Sessions
                            </a>

                            <div class="menu-header">Directory & Fleet</div>
                            <a href="<?= url('employees') ?>" class="menu-item <?= $activePage === 'employees' ? 'active' : '' ?>">
                                <i class="bi bi-people"></i> Employees
                            </a>
                            <a href="<?= url('branches') ?>" class="menu-item <?= $activePage === 'branches' ? 'active' : '' ?>">
                                <i class="bi bi-building"></i> Branches
                            </a>
                            <a href="<?= url('departments') ?>" class="menu-item <?= $activePage === 'departments' ? 'active' : '' ?>">
                                <i class="bi bi-diagram-3"></i> Departments
                            </a>
                            <a href="<?= url('categories') ?>" class="menu-item <?= $activePage === 'categories' ? 'active' : '' ?>">
                                <i class="bi bi-tags"></i> Categories & Specs
                            </a>
                            <a href="<?= url('vendors') ?>" class="menu-item <?= $activePage === 'vendors' ? 'active' : '' ?>">
                                <i class="bi bi-shop"></i> Vendors
                            </a>

                            <div class="menu-header">Data & Admin</div>
                            <a href="<?= url('reports') ?>" class="menu-item <?= $activePage === 'reports' ? 'active' : '' ?>">
                                <i class="bi bi-file-earmark-bar-graph"></i> Reports & Labels
                            </a>
                            <a href="<?= url('import') ?>" class="menu-item <?= $activePage === 'import' ? 'active' : '' ?>">
                                <i class="bi bi-file-earmark-spreadsheet"></i> Bulk Excel Import
                            </a>
                            <a href="<?= url('audit-logs') ?>" class="menu-item <?= $activePage === 'audit-logs' ? 'active' : '' ?>">
                                <i class="bi bi-clock-history"></i> Audit Trail
                            </a>
                            <a href="<?= url('settings') ?>" class="menu-item <?= $activePage === 'settings' ? 'active' : '' ?>">
                                <i class="bi bi-clock-history"></i> Settings
                            </a>

                            <?php if (($user['role_name'] ?? '') === 'Super Admin'): ?>
                                <a href="<?= url('users') ?>" class="menu-item <?= $activePage === 'users' ? 'active' : '' ?>">
                                    <i class="bi bi-person-lock"></i> User Accounts
                                </a>
                                <a href="<?= url('settings') ?>" class="menu-item <?= $activePage === 'settings' ? 'active' : '' ?>">
                                    <i class="bi bi-gear"></i> Site Settings
                                </a>
                            <?php endif; ?>
                        </div>
                    </aside>

                    <!-- Main Content Area -->
                    <div class="app-main">
                        <header class="top-navbar">
                            <div class="d-flex align-items-center gap-2">
                                <h5 class="mb-0 fw-bold text-dark"><?= e($title) ?></h5>
                            </div>
                            <div class="d-flex align-items-center gap-3">
                                <span class="badge bg-light text-dark border px-2 py-1">
                                    <i class="bi bi-person-circle me-1"></i> <?= e($user['name']) ?> (<?= e($user['role_name'] ?? 'Admin') ?>)
                                </span>
                                <a href="<?= url('logout') ?>" class="btn btn-sm btn-outline-danger">
                                    <i class="bi bi-box-arrow-right"></i> Logout
                                </a>
                            </div>
                        </header>

                        <main class="app-content">
                            <?php if ($msg = flash('success')): ?>
                                <div class="alert alert-success alert-dismissible fade show" role="alert">
                                    <?= e($msg) ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                                </div>
                            <?php endif; ?>
                            <?php if ($msg = flash('danger')): ?>
                                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                    <?= e($msg) ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                                </div>
                            <?php endif; ?>

                            <?php $contentRenderer(); ?>
                        </main>
                    </div>
                </div>
            <?php else: ?>
                <div class="container py-5">
                    <?php $contentRenderer(); ?>
                </div>
            <?php endif; ?>

            <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
        </body>

        </html>
        <?php
    }


    private static function apiLookupTag(): never
    {
        header('Content-Type: application/json');
        $tag = trim($_GET['tag'] ?? '');
        $stmt = Database::pdo()->prepare("SELECT id, asset_tag, name, status FROM assets WHERE asset_tag = ? OR serial_number = ? LIMIT 1");
        $stmt->execute([$tag, $tag]);
        $asset = $stmt->fetch();

        echo json_encode([
            'found' => (bool)$asset,
            'asset' => $asset,
            'url'   => $asset ? url('asset', ['id' => $asset['id']]) : null
        ]);
        exit;
    }

    private static function scanner(): void
    {
        self::layout('Asset Barcode & QR Scanner', function () { ?>
            <div class="row justify-content-center">
                <div class="col-md-6 col-lg-5">
                    <div class="card shadow-sm mb-4">
                        <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                            <span>Live Camera Scanner</span>
                            <span class="badge bg-primary">QR & Code 128</span>
                        </div>
                        <div class="card-body text-center">
                            <div id="reader" style="width: 100%; min-height: 280px; border-radius: 8px; overflow: hidden; background: #000;"></div>
                            <div id="scanFeedback" class="alert alert-info mt-3 d-none">
                                Scanning active. Hold label in front of camera...
                            </div>
                        </div>
                    </div>

                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Manual Tag / Serial Lookup</div>
                        <div class="card-body">
                            <form onsubmit="handleManualLookup(event)" class="d-flex gap-2">
                                <input class="form-control font-monospace text-uppercase" id="manualTagInput" placeholder="e.g. NSG-DHK-100001" required>
                                <button class="btn btn-primary">Find</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            <script src="https://unpkg.com/html5-qrcode"></script>
            <script>
                function onScanSuccess(decodedText) {
                    let cleaned = decodedText.trim();
                    try {
                        let parsed = new URL(cleaned);
                        let id = parsed.searchParams.get('id');
                        if (id && parsed.searchParams.get('page') === 'asset') {
                            window.location.href = '?page=asset&id=' + id;
                            return;
                        }
                    } catch (e) {}

                    fetch('?page=api-lookup-tag&tag=' + encodeURIComponent(cleaned))
                        .then(r => r.json())
                        .then(res => {
                            if (res.found && res.url) {
                                window.location.href = res.url;
                            } else {
                                alert('Tag or serial not recognized: ' + cleaned);
                            }
                        });
                }

                function handleManualLookup(e) {
                    e.preventDefault();
                    let val = document.getElementById('manualTagInput').value.trim();
                    if (val) onScanSuccess(val);
                }

                let html5QrcodeScanner = new Html5QrcodeScanner(
                    "reader", {
                        fps: 10,
                        qrbox: {
                            width: 250,
                            height: 180
                        },
                        aspectRatio: 1.0
                    },
                    false
                );
                html5QrcodeScanner.render(onScanSuccess);
            </script>
        <?php });
    }

    private static function auditLogsView(): void
    {
        $pdo = Database::pdo();

        $cols = $pdo->query("SHOW COLUMNS FROM audit_logs")->fetchAll(\PDO::FETCH_COLUMN);
        $typeCol = in_array('entity_type', $cols, true) ? 'entity_type' : (in_array('target_type', $cols, true) ? 'target_type' : (in_array('table_name', $cols, true) ? 'table_name' : null));
        $idCol = in_array('entity_id', $cols, true) ? 'entity_id' : (in_array('target_id', $cols, true) ? 'target_id' : (in_array('row_id', $cols, true) ? 'row_id' : null));

        $where = ['1=1'];
        $params = [];

        $action = trim($_GET['action_filter'] ?? '');
        if ($action !== '' && in_array('action', $cols, true)) {
            $where[] = 'al.action = ?';
            $params[] = $action;
        }

        $entity = trim($_GET['entity_filter'] ?? '');
        if ($entity !== '' && $typeCol) {
            $where[] = "al.`{$typeCol}` = ?";
            $params[] = $entity;
        }

        $search = trim($_GET['q'] ?? '');
        if ($search !== '') {
            $where[] = '(u.name LIKE ? OR al.ip_address LIKE ? OR al.details LIKE ?)';
            $params = array_merge($params, ["%$search%", "%$search%", "%$search%"]);
        }

        $sql = "SELECT al.*, u.name as user_name, u.email as user_email
                FROM audit_logs al
                LEFT JOIN users u ON u.id = al.user_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY al.id DESC
                LIMIT 150";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $actions = in_array('action', $cols, true)
            ? $pdo->query('SELECT DISTINCT action FROM audit_logs ORDER BY action ASC')->fetchAll(PDO::FETCH_COLUMN)
            : [];

        $entities = $typeCol
            ? $pdo->query("SELECT DISTINCT `{$typeCol}` FROM audit_logs ORDER BY `{$typeCol}` ASC")->fetchAll(PDO::FETCH_COLUMN)
            : [];

        self::layout('System Audit Trail', function () use ($logs, $actions, $entities, $typeCol, $idCol) { ?>
            <div class="card shadow-sm mb-4">
                <div class="card-body">
                    <form method="get" class="row g-2 align-items-end">
                        <input type="hidden" name="page" value="audit-logs">

                        <div class="col-md-4">
                            <label class="form-label small">Search Keyword</label>
                            <input class="form-control form-control-sm" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="User name, IP, or details...">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small">Action Type</label>
                            <select class="form-select form-select-sm" name="action_filter">
                                <option value="">All Actions</option>
                                <?php foreach ($actions as $act): ?>
                                    <option value="<?= e($act) ?>" <?= (($_GET['action_filter'] ?? '') === $act) ? 'selected' : '' ?>>
                                        <?= e(ucwords(str_replace('_', ' ', $act))) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small">Target Entity</label>
                            <select class="form-select form-select-sm" name="entity_filter">
                                <option value="">All Entities</option>
                                <?php foreach ($entities as $ent): ?>
                                    <option value="<?= e($ent) ?>" <?= (($_GET['entity_filter'] ?? '') === $ent) ? 'selected' : '' ?>>
                                        <?= e(ucfirst($ent)) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2 d-flex gap-2">
                            <button class="btn btn-sm btn-primary w-100">Filter</button>
                            <a class="btn btn-sm btn-outline-secondary" href="<?= url('audit-logs') ?>">Reset</a>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card shadow-sm">
                <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                    <span>Audit Events (Showing Latest <?= count($logs) ?> Entries)</span>
                    <span class="badge bg-secondary font-monospace">Immutable Log</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" style="font-size: 0.88rem;">
                        <thead>
                            <tr>
                                <th style="width: 14%;">Timestamp (UTC)</th>
                                <th style="width: 16%;">Actor</th>
                                <th style="width: 12%;">Action</th>
                                <th style="width: 14%;">Target</th>
                                <th style="width: 32%;">Payload / Details</th>
                                <th style="width: 12%;">IP Address</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($logs)): ?>
                                <tr>
                                    <td colspan="6" class="text-center text-secondary py-4">No audit events found.</td>
                                </tr>
                            <?php endif; ?>
                            <?php foreach ($logs as $l): ?>
                                <tr>
                                    <td class="font-monospace text-secondary small"><?= e($l['created_at']) ?></td>
                                    <td>
                                        <strong><?= e($l['user_name'] ?? 'System') ?></strong>
                                        <div class="small text-secondary"><?= e($l['user_email'] ?? '') ?></div>
                                    </td>
                                    <td>
                                        <?php
                                        $actionName = $l['action'] ?? 'log';
                                        $badge = match ($actionName) {
                                            'create' => 'success',
                                            'transfer' => 'primary',
                                            'assign' => 'info',
                                            'return' => 'warning',
                                            'dispose_asset' => 'danger',
                                            default => 'secondary'
                                        };
                                        ?>
                                        <span class="badge text-bg-<?= $badge ?> text-capitalize"><?= e(str_replace('_', ' ', $actionName)) ?></span>
                                    </td>
                                    <td>
                                        <?php if ($typeCol && isset($l[$typeCol])): ?>
                                            <span class="fw-semibold text-uppercase font-monospace"><?= e($l[$typeCol]) ?></span>
                                            <?php if ($idCol && isset($l[$idCol])): ?>
                                                <span class="badge text-bg-light border font-monospace">#<?= (int)$l[$idCol] ?></span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="text-secondary">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (!empty($l['details'])): ?>
                                            <code class="text-break" style="font-size: 0.75rem;"><?= e($l['details']) ?></code>
                                        <?php else: ?>
                                            <span class="text-secondary">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="font-monospace small text-secondary"><?= e($l['ip_address'] ?? '127.0.0.1') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php });
    }

    private static function usersView(): void
    {
        Auth::requireRole(['Super Admin']);
        $pdo = Database::pdo();

        $users = $pdo->query('
            SELECT u.*, r.name as role_name
            FROM users u
            JOIN roles r ON r.id = u.role_id
            ORDER BY u.id ASC
        ')->fetchAll();

        $roles = $pdo->query('SELECT id, name FROM roles ORDER BY id ASC')->fetchAll();

        self::layout('User & Access Management', function () use ($users, $roles) { ?>
            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Create User Account</div>
                        <div class="card-body">
                            <form method="post" action="<?= url('user-create') ?>">
                                <?= csrf_field() ?>
                                <div class="mb-3">
                                    <label class="form-label">Full Name</label>
                                    <input class="form-control" name="name" placeholder="e.g. Alex Johnson" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Email Address (Login)</label>
                                    <input class="form-control" type="email" name="email" placeholder="alex@noorstaffing.com" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Password</label>
                                    <input class="form-control" type="password" name="password" minlength="6" placeholder="Min 6 characters" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Role Permission</label>
                                    <select class="form-select" name="role_id" required>
                                        <option value="">Select Role...</option>
                                        <?php foreach ($roles as $r): ?>
                                            <option value="<?= $r['id'] ?>"><?= e($r['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <button class="btn btn-primary w-100">Create Account</button>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-lg-8">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                            <span>System Operators & Administrators</span>
                            <span class="badge bg-secondary"><?= count($users) ?> Accounts</span>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Name & Email</th>
                                        <th>Role</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($users as $u): ?>
                                        <tr>
                                            <td>
                                                <div class="fw-bold"><?= e($u['name']) ?></div>
                                                <div class="small text-secondary"><?= e($u['email']) ?></div>
                                            </td>
                                            <td>
                                                <span class="badge <?= $u['role_name'] === 'Super Admin' ? 'text-bg-danger' : 'text-bg-primary' ?>">
                                                    <?= e($u['role_name']) ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?= $u['is_active']
                                                    ? '<span class="badge text-bg-success">Active</span>'
                                                    : '<span class="badge text-bg-secondary">Disabled</span>'
                                                ?>
                                            </td>
                                            <td>
                                                <div class="d-flex gap-1">
                                                    <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#pwModal<?= $u['id'] ?>">Password</button>
                                                    <?php if ((int)$u['id'] !== (int)Auth::user()['id']): ?>
                                                        <form method="post" action="<?= url('user-toggle') ?>" onsubmit="return confirm('Toggle status for this account?');">
                                                            <?= csrf_field() ?>
                                                            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                                            <button class="btn btn-sm <?= $u['is_active'] ? 'btn-outline-danger' : 'btn-outline-success' ?>">
                                                                <?= $u['is_active'] ? 'Disable' : 'Enable' ?>
                                                            </button>
                                                        </form>
                                                    <?php endif; ?>
                                                </div>

                                                <div class="modal fade" id="pwModal<?= $u['id'] ?>" tabindex="-1">
                                                    <div class="modal-dialog modal-sm">
                                                        <div class="modal-content">
                                                            <div class="modal-header">
                                                                <h6 class="modal-title fw-bold">Reset Password</h6>
                                                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                            </div>
                                                            <form method="post" action="<?= url('user-reset-password') ?>">
                                                                <div class="modal-body">
                                                                    <?= csrf_field() ?>
                                                                    <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                                                    <div class="mb-3">
                                                                        <label class="form-label small">New Password for <?= e($u['name']) ?></label>
                                                                        <input class="form-control form-control-sm" type="password" name="new_password" minlength="6" placeholder="Min 6 characters" required>
                                                                    </div>
                                                                </div>
                                                                <div class="modal-footer">
                                                                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                                    <button class="btn btn-sm btn-primary">Update</button>
                                                                </div>
                                                            </form>
                                                        </div>
                                                    </div>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        <?php });
    }

    private static function settingsView(): void
    {
        Auth::requireRole(['Super Admin']);
        $pdo = Database::pdo();

        // Auto-create table if not yet migrated
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS system_settings (
                `key` VARCHAR(100) PRIMARY KEY,
                `value` TEXT NULL,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");

        $defaults = [
            'app_name' => 'NSG IT Assets',
            'app_logo' => '',
            'sidebar_bg' => '#1e293b',
            'sidebar_text' => '#e2e8f0',
            'sidebar_active' => '#0284c7',
            'smtp_host' => 'smtp.gmail.com',
            'smtp_port' => '587',
            'smtp_encryption' => 'tls',
            'smtp_username' => '',
            'smtp_password' => '',
            'smtp_from_email' => 'it-alerts@noorstaffing.com',
            'smtp_from_name' => 'NSG Asset Desk',
        ];

        $ins = $pdo->prepare("INSERT IGNORE INTO system_settings (`key`, `value`) VALUES (?, ?)");
        foreach ($defaults as $k => $v) {
            $ins->execute([$k, $v]);
        }

        $settings = $pdo->query("SELECT `key`, `value` FROM system_settings")->fetchAll(PDO::FETCH_KEY_PAIR);

        self::layout('System & Appearance Settings', function () use ($settings) { ?>
            <div class="row g-4">
                <div class="col-lg-7">
                    <form method="post" action="<?= url('settings-save') ?>" enctype="multipart/form-data">
                        <?= csrf_field() ?>

                        <!-- Branding & Appearance -->
                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-white py-3">
                                <h6 class="mb-0 fw-bold">Branding & Sidebar Theme</h6>
                            </div>
                            <div class="card-body">
                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Application Title</label>
                                    <input class="form-control" name="app_name" value="<?= e($settings['app_name'] ?? 'NSG IT Assets') ?>" required>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Current Logo</label>
                                    <div class="d-flex align-items-center gap-3">
                                        <?php if (!empty($settings['app_logo']) && file_exists(ROOT_PATH . '/public/' . $settings['app_logo'])): ?>
                                            <div class="p-2 border rounded bg-light">
                                                <img src="<?= e(APP_URL . '/' . $settings['app_logo']) ?>" alt="Logo" style="max-height: 48px;">
                                            </div>
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" name="remove_logo" id="rmLogo" value="1">
                                                <label class="form-check-label text-danger" for="rmLogo">Remove logo and use text only</label>
                                            </div>
                                        <?php else: ?>
                                            <div class="text-secondary small">No custom logo uploaded. Defaulting to system text.</div>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Upload New Logo (PNG, SVG, JPG, WebP)</label>
                                    <input class="form-control" type="file" name="app_logo" accept="image/*">
                                </div>

                                <div class="row g-3 pt-2">
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold">Sidebar Background</label>
                                        <div class="input-group">
                                            <input type="color" class="form-control form-control-color" name="sidebar_bg" value="<?= e($settings['sidebar_bg'] ?? '#1e293b') ?>">
                                            <input type="text" class="form-control font-monospace" value="<?= e($settings['sidebar_bg'] ?? '#1e293b') ?>" readonly>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold">Text & Icon Color</label>
                                        <div class="input-group">
                                            <input type="color" class="form-control form-control-color" name="sidebar_text" value="<?= e($settings['sidebar_text'] ?? '#e2e8f0') ?>">
                                            <input type="text" class="form-control font-monospace" value="<?= e($settings['sidebar_text'] ?? '#e2e8f0') ?>" readonly>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold">Active Link Highlight</label>
                                        <div class="input-group">
                                            <input type="color" class="form-control form-control-color" name="sidebar_active" value="<?= e($settings['sidebar_active'] ?? '#0284c7') ?>">
                                            <input type="text" class="form-control font-monospace" value="<?= e($settings['sidebar_active'] ?? '#0284c7') ?>" readonly>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- SMTP Email Configuration -->
                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-white py-3">
                                <h6 class="mb-0 fw-bold">Outgoing SMTP Mail Configuration</h6>
                            </div>
                            <div class="card-body">
                                <div class="row g-3 mb-3">
                                    <div class="col-md-8">
                                        <label class="form-label fw-semibold">SMTP Host</label>
                                        <input class="form-control font-monospace" name="smtp_host" value="<?= e($settings['smtp_host'] ?? '') ?>" placeholder="e.g. smtp.gmail.com or mail.yourdomain.com">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold">Port</label>
                                        <input class="form-control font-monospace" type="number" name="smtp_port" value="<?= e($settings['smtp_port'] ?? '587') ?>" placeholder="587">
                                    </div>
                                </div>
                                <div class="row g-3 mb-3">
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold">SMTP Username</label>
                                        <input class="form-control" name="smtp_username" value="<?= e($settings['smtp_username'] ?? '') ?>" placeholder="user@yourdomain.com">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold">SMTP Password</label>
                                        <input class="form-control" type="password" name="smtp_password" value="<?= e($settings['smtp_password'] ?? '') ?>" placeholder="••••••••••••">
                                    </div>
                                </div>
                                <div class="row g-3 mb-3">
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold">Encryption</label>
                                        <select class="form-select" name="smtp_encryption">
                                            <option value="tls" <?= ($settings['smtp_encryption'] ?? '') === 'tls' ? 'selected' : '' ?>>TLS (Port 587)</option>
                                            <option value="ssl" <?= ($settings['smtp_encryption'] ?? '') === 'ssl' ? 'selected' : '' ?>>SSL (Port 465)</option>
                                            <option value="none" <?= ($settings['smtp_encryption'] ?? '') === 'none' ? 'selected' : '' ?>>None (Port 25)</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold">From Email Address</label>
                                        <input class="form-control" type="email" name="smtp_from_email" value="<?= e($settings['smtp_from_email'] ?? '') ?>" placeholder="alerts@noorstaffing.com">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold">From Display Name</label>
                                        <input class="form-control" name="smtp_from_name" value="<?= e($settings['smtp_from_name'] ?? '') ?>" placeholder="NSG Asset Management">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <button class="btn btn-primary px-4">Save All Settings</button>
                    </form>
                </div>

                <!-- Test Email Panel -->
                <div class="col-lg-5">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white py-3">
                            <h6 class="mb-0 fw-bold">Test SMTP Connection</h6>
                        </div>
                        <div class="card-body">
                            <p class="small text-secondary">Verify that your server can establish an active socket connection to the configured SMTP relay host.</p>
                            <form method="post" action="<?= url('settings-test-smtp') ?>">
                                <?= csrf_field() ?>
                                <div class="mb-3">
                                    <label class="form-label small fw-semibold">Recipient Email for Testing</label>
                                    <input class="form-control" type="email" name="test_recipient" placeholder="your-email@noorstaffing.com" required>
                                </div>
                                <button class="btn btn-outline-secondary w-100">Send Test Ping</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
<?php });
    }
}
