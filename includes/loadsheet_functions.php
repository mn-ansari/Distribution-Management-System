<?php
/**
 * Load Sheet Helper Functions
 * Distribution Management System
 */

require_once __DIR__ . '/../config/config.php';

/**
 * Generate unique load sheet number
 */
function generateLoadSheetNumber($conn) {
    $prefix = 'LS';
    $year = date('Y');
    $month = date('m');
    
    // Get last load sheet number for this month
    $query = "SELECT load_sheet_number FROM load_sheets 
              WHERE load_sheet_number LIKE ? 
              ORDER BY id DESC LIMIT 1";
    $pattern = $prefix . $year . $month . '%';
    $stmt = mysqli_prepare($conn, $query);
    mysqli_stmt_bind_param($stmt, "s", $pattern);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    
    if ($row = mysqli_fetch_assoc($result)) {
        $lastNumber = intval(substr($row['load_sheet_number'], -4));
        $newNumber = $lastNumber + 1;
    } else {
        $newNumber = 1;
    }
    
    return $prefix . $year . $month . str_pad($newNumber, 4, '0', STR_PAD_LEFT);
}

/**
 * Generate unique batch ID
 */
function generateBatchId($conn) {
    $prefix = 'BATCH';
    $date = date('Ymd');
    
    $query = "SELECT batch_id FROM load_sheets 
              WHERE batch_id LIKE ? 
              ORDER BY id DESC LIMIT 1";
    $pattern = $prefix . $date . '%';
    $stmt = mysqli_prepare($conn, $query);
    mysqli_stmt_bind_param($stmt, "s", $pattern);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    
    if ($row = mysqli_fetch_assoc($result)) {
        $lastNumber = intval(substr($row['batch_id'], -3));
        $newNumber = $lastNumber + 1;
    } else {
        $newNumber = 1;
    }
    
    return $prefix . $date . str_pad($newNumber, 3, '0', STR_PAD_LEFT);
}

/**
 * Calculate required quantities for a distribution area and date
 */
function calculateRequiredQuantities($conn, $area_id, $distribution_date) {
    $quantities = [];
    
    // Get all active beneficiaries in the area
    $query = "SELECT b.id as beneficiary_id, pa.product_id, pa.quantity_per_cycle, pa.unit
              FROM beneficiaries b
              INNER JOIN product_allocations pa ON b.id = pa.beneficiary_id
              WHERE b.area_id = ? 
              AND b.status = 'active'
              AND pa.status = 'active'
              AND (pa.effective_from IS NULL OR pa.effective_from <= ?)
              AND (pa.effective_to IS NULL OR pa.effective_to >= ?)";
    
    $stmt = mysqli_prepare($conn, $query);
    mysqli_stmt_bind_param($stmt, "iss", $area_id, $distribution_date, $distribution_date);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    
    while ($row = mysqli_fetch_assoc($result)) {
        $product_id = $row['product_id'];
        
        if (!isset($quantities[$product_id])) {
            $quantities[$product_id] = [
                'quantity' => 0,
                'unit' => $row['unit'],
                'beneficiary_count' => 0
            ];
        }
        
        $quantities[$product_id]['quantity'] += floatval($row['quantity_per_cycle']);
        $quantities[$product_id]['beneficiary_count']++;
    }
    
    mysqli_stmt_close($stmt);
    
    return $quantities;
}

/**
 * Check stock availability for required quantities
 */
function checkStockAvailability($conn, $required_quantities) {
    $stock_status = [];
    $all_available = true;
    
    foreach ($required_quantities as $product_id => $data) {
        $query = "SELECT stock_quantity FROM products WHERE id = ?";
        $stmt = mysqli_prepare($conn, $query);
        mysqli_stmt_bind_param($stmt, "i", $product_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        
        if ($row = mysqli_fetch_assoc($result)) {
            $available_stock = floatval($row['stock_quantity']);
            $required = floatval($data['quantity']);
            $is_available = $available_stock >= $required;
            
            if (!$is_available) {
                $all_available = false;
            }
            
            $stock_status[$product_id] = [
                'required' => $required,
                'available' => $available_stock,
                'shortage' => max(0, $required - $available_stock),
                'is_available' => $is_available,
                'unit' => $data['unit']
            ];
        }
        
        mysqli_stmt_close($stmt);
    }
    
    return [
        'all_available' => $all_available,
        'status' => $stock_status
    ];
}

/**
 * Generate load sheet automatically
 */
function generateLoadSheet($conn, $area_id, $distribution_date, $driver_name = null, $vehicle_number = null, $distributor_id = null, $created_by = null) {
    mysqli_begin_transaction($conn);
    
    try {
        // Get area details
        $area_query = "SELECT * FROM distribution_areas WHERE id = ?";
        $stmt = mysqli_prepare($conn, $area_query);
        mysqli_stmt_bind_param($stmt, "i", $area_id);
        mysqli_stmt_execute($stmt);
        $area_result = mysqli_stmt_get_result($stmt);
        $area = mysqli_fetch_assoc($area_result);
        
        if (!$area) {
            throw new Exception("Distribution area not found");
        }
        
        // Check if load sheet already exists for this area and date
        $check_query = "SELECT id FROM load_sheets WHERE area_id = ? AND distribution_date = ? AND status != 'cancelled'";
        $stmt = mysqli_prepare($conn, $check_query);
        mysqli_stmt_bind_param($stmt, "is", $area_id, $distribution_date);
        mysqli_stmt_execute($stmt);
        $check_result = mysqli_stmt_get_result($stmt);
        
        if (mysqli_num_rows($check_result) > 0) {
            throw new Exception("Load sheet already exists for this area and date");
        }
        
        // Calculate required quantities
        $required_quantities = calculateRequiredQuantities($conn, $area_id, $distribution_date);
        
        if (empty($required_quantities)) {
            throw new Exception("No active beneficiaries or allocations found for this area");
        }
        
        // Check stock availability
        $stock_check = checkStockAvailability($conn, $required_quantities);
        
        if (!$stock_check['all_available']) {
            $shortages = [];
            foreach ($stock_check['status'] as $pid => $status) {
                if (!$status['is_available']) {
                    $product_query = "SELECT name FROM products WHERE id = ?";
                    $pstmt = mysqli_prepare($conn, $product_query);
                    mysqli_stmt_bind_param($pstmt, "i", $pid);
                    mysqli_stmt_execute($pstmt);
                    $presult = mysqli_stmt_get_result($pstmt);
                    $product = mysqli_fetch_assoc($presult);
                    $shortages[] = $product['name'] . " - Shortage: " . $status['shortage'] . " " . $status['unit'];
                }
            }
            throw new Exception("Insufficient stock. " . implode(", ", $shortages));
        }
        
        // Generate load sheet number and batch ID
        $load_sheet_number = generateLoadSheetNumber($conn);
        $batch_id = generateBatchId($conn);
        
        // Count beneficiaries
        $beneficiary_query = "SELECT COUNT(DISTINCT b.id) as count
                              FROM beneficiaries b
                              INNER JOIN product_allocations pa ON b.id = pa.beneficiary_id
                              WHERE b.area_id = ? 
                              AND b.status = 'active'
                              AND pa.status = 'active'
                              AND (pa.effective_from IS NULL OR pa.effective_from <= ?)
                              AND (pa.effective_to IS NULL OR pa.effective_to >= ?)";
        $stmt = mysqli_prepare($conn, $beneficiary_query);
        mysqli_stmt_bind_param($stmt, "iss", $area_id, $distribution_date, $distribution_date);
        mysqli_stmt_execute($stmt);
        $beneficiary_result = mysqli_stmt_get_result($stmt);
        $beneficiary_data = mysqli_fetch_assoc($beneficiary_result);
        $total_beneficiaries = $beneficiary_data['count'];
        
        // Generate QR code (simple hash-based)
        $qr_code = 'QR' . strtoupper(md5($load_sheet_number . $batch_id . time()));
        
        // Create load sheet
        $insert_query = "INSERT INTO load_sheets 
                         (load_sheet_number, distribution_date, area_id, vehicle_number, driver_name, 
                          distributor_id, batch_id, qr_code, status, total_beneficiaries, created_by) 
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'draft', ?, ?)";
        $stmt = mysqli_prepare($conn, $insert_query);
        mysqli_stmt_bind_param($stmt, "ssisssissi", 
            $load_sheet_number, $distribution_date, $area_id, $vehicle_number, $driver_name,
            $distributor_id, $batch_id, $qr_code, $total_beneficiaries, $created_by);
        mysqli_stmt_execute($stmt);
        $load_sheet_id = mysqli_insert_id($conn);
        
        // Add load sheet items
        foreach ($required_quantities as $product_id => $data) {
            $item_query = "INSERT INTO load_sheet_items 
                           (load_sheet_id, product_id, required_quantity, issued_quantity, unit, stock_checked, stock_available) 
                           VALUES (?, ?, ?, ?, ?, 1, 1)";
            $item_stmt = mysqli_prepare($conn, $item_query);
            $quantity = $data['quantity'];
            mysqli_stmt_bind_param($item_stmt, "iidds", $load_sheet_id, $product_id, $quantity, $quantity, $data['unit']);
            mysqli_stmt_execute($item_stmt);
            mysqli_stmt_close($item_stmt);
        }
        
        // Add beneficiaries to load sheet
        $beneficiary_list_query = "SELECT DISTINCT b.id 
                                   FROM beneficiaries b
                                   INNER JOIN product_allocations pa ON b.id = pa.beneficiary_id
                                   WHERE b.area_id = ? 
                                   AND b.status = 'active'
                                   AND pa.status = 'active'
                                   AND (pa.effective_from IS NULL OR pa.effective_from <= ?)
                                   AND (pa.effective_to IS NULL OR pa.effective_to >= ?)";
        $stmt = mysqli_prepare($conn, $beneficiary_list_query);
        mysqli_stmt_bind_param($stmt, "iss", $area_id, $distribution_date, $distribution_date);
        mysqli_stmt_execute($stmt);
        $beneficiary_list_result = mysqli_stmt_get_result($stmt);
        
        while ($beneficiary = mysqli_fetch_assoc($beneficiary_list_result)) {
            $lsb_query = "INSERT INTO load_sheet_beneficiaries (load_sheet_id, beneficiary_id) VALUES (?, ?)";
            $lsb_stmt = mysqli_prepare($conn, $lsb_query);
            mysqli_stmt_bind_param($lsb_stmt, "ii", $load_sheet_id, $beneficiary['id']);
            mysqli_stmt_execute($lsb_stmt);
            mysqli_stmt_close($lsb_stmt);
        }
        
        mysqli_commit($conn);
        
        return [
            'success' => true,
            'load_sheet_id' => $load_sheet_id,
            'load_sheet_number' => $load_sheet_number,
            'batch_id' => $batch_id,
            'qr_code' => $qr_code
        ];
        
    } catch (Exception $e) {
        mysqli_rollback($conn);
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}

/**
 * Issue load sheet (deduct stock and update status)
 */
function issueLoadSheet($conn, $load_sheet_id, $issued_by) {
    mysqli_begin_transaction($conn);
    
    try {
        // Get load sheet items
        $query = "SELECT lsi.*, p.name as product_name 
                  FROM load_sheet_items lsi
                  INNER JOIN products p ON lsi.product_id = p.id
                  WHERE lsi.load_sheet_id = ?";
        $stmt = mysqli_prepare($conn, $query);
        mysqli_stmt_bind_param($stmt, "i", $load_sheet_id);
        mysqli_stmt_execute($stmt);
        $items_result = mysqli_stmt_get_result($stmt);
        
        // Deduct stock for each item
        while ($item = mysqli_fetch_assoc($items_result)) {
            $deduct_query = "UPDATE products SET stock_quantity = stock_quantity - ? WHERE id = ?";
            $deduct_stmt = mysqli_prepare($conn, $deduct_query);
            $quantity = floatval($item['issued_quantity']);
            mysqli_stmt_bind_param($deduct_stmt, "di", $quantity, $item['product_id']);
            mysqli_stmt_execute($deduct_stmt);
            
            // Log stock movement
            $movement_query = "INSERT INTO stock_movements 
                               (product_id, movement_type, quantity, reference_id, reference_type, created_by) 
                               VALUES (?, 'sale', ?, ?, 'load_sheet', ?)";
            $movement_stmt = mysqli_prepare($conn, $movement_query);
            $negative_quantity = -$quantity;
            mysqli_stmt_bind_param($movement_stmt, "idii", 
                $item['product_id'], $negative_quantity, $load_sheet_id, $issued_by);
            mysqli_stmt_execute($movement_stmt);
            
            mysqli_stmt_close($deduct_stmt);
            mysqli_stmt_close($movement_stmt);
        }
        
        // Update load sheet status
        $update_query = "UPDATE load_sheets SET status = 'issued', issued_by = ?, issued_at = NOW() WHERE id = ?";
        $update_stmt = mysqli_prepare($conn, $update_query);
        mysqli_stmt_bind_param($update_stmt, "ii", $issued_by, $load_sheet_id);
        mysqli_stmt_execute($update_stmt);
        mysqli_stmt_close($update_stmt);
        
        mysqli_commit($conn);
        
        return ['success' => true];
        
    } catch (Exception $e) {
        mysqli_rollback($conn);
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}

/**
 * Get load sheet details
 */
function getLoadSheetDetails($conn, $load_sheet_id) {
    $query = "SELECT ls.*, da.area_name, da.area_code, u.full_name as distributor_name
              FROM load_sheets ls
              LEFT JOIN distribution_areas da ON ls.area_id = da.id
              LEFT JOIN users u ON ls.distributor_id = u.id
              WHERE ls.id = ?";
    $stmt = mysqli_prepare($conn, $query);
    mysqli_stmt_bind_param($stmt, "i", $load_sheet_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    
    return mysqli_fetch_assoc($result);
}


