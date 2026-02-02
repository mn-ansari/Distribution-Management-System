# Sales Records Creation & Workflow Analysis

## Executive Summary

**Current Status**: Sales records are NOT currently being created in the PHP application. The `sales` table exists in the database schema but has **NO INSERT operations** in any PHP function. Sales records only exist in sample data.

**What Needs to be Implemented**: 
1. Function to create sales records when a bill is created with items
2. Function to update sales records when stock is returned
3. Integration points in the bill creation and stock return workflows

---

## 1. CURRENT WORKFLOW: Bill Creation

### File: [includes/bill_to_loadsheet_functions.php](includes/bill_to_loadsheet_functions.php)

**Function**: `createBillWithAutoLoadSheet($conn, $bill_data, $delivery_date, $route, $created_by)`

**Location**: Lines 1-506

### Current Flow (When Bill is Created with 10 Items):

```
Step 1: Validate Stock Availability
  ↓
Step 2: Generate Bill Number
  ↓
Step 3: Create Order (Bills Archive)
  ↓
Step 4: Insert Order Items (10 items)
  ↓
Step 5: UPDATE INVENTORY (Deduct Stock)
        - Deducts 10 items from products table
        - Logs stock movements
        - Creates low stock alerts
  ↓
Step 5a: Archive Bill to bills_archive Table
  ↓
Step 6: Generate Load Sheet (Auto-create)
  ↓
Step 7-8: Add Items to Load Sheet
  ↓
✅ COMMIT Transaction
```

### What's MISSING:

**Step 5.5 should be: CREATE SALES RECORDS**

Currently, NO sales records are created. The system only:
- Deducts inventory
- Logs stock movements
- But does NOT record sales

### Code Snippet - Current Stock Deduction (Line 107-134):

```php
// Step 5: Update Inventory (Deduct stock)
foreach ($bill_data['items'] as $item) {
    $update_stock_query = "UPDATE products 
                          SET stock_quantity = stock_quantity - ? 
                          WHERE id = ?";
    $update_stmt = mysqli_prepare($conn, $update_stock_query);
    mysqli_stmt_bind_param($update_stmt, "di", $item['quantity'], $item['product_id']);
    
    if (!mysqli_stmt_execute($update_stmt)) {
        throw new Exception("Failed to update inventory: " . mysqli_error($conn));
    }
    
    // Log stock movement
    $movement_query = "INSERT INTO stock_movements 
                      (product_id, movement_type, quantity, reference_id, reference_type, created_by) 
                      VALUES (?, 'sale', ?, ?, 'bill', ?)";
    $movement_stmt = mysqli_prepare($conn, $movement_query);
    $negative_quantity = -$item['quantity'];
    mysqli_stmt_bind_param($movement_stmt, "idii", 
        $item['product_id'], 
        $negative_quantity, 
        $order_id, 
        $created_by
    );
    mysqli_stmt_execute($movement_stmt);
    
    // ⚠️ MISSING: Should create sales record here
    // For each item, should INSERT INTO sales table
    
    // Check for low stock and create alert if needed
    checkAndCreateLowStockAlert($conn, $item['product_id']);
}
```

---

## 2. CURRENT WORKFLOW: Stock Return

### File: [includes/stock_return_functions.php](includes/stock_return_functions.php)

**Function**: `processStockReturn($conn, $loadsheet_id, $return_items, $returned_by)`

**Location**: Lines 1-229

### Current Flow (When 5 Items are Returned):

```
Validate Load Sheet Exists
  ↓
For Each Return Item:
  - Validate return quantity doesn't exceed issued
  ↓
Step 1: ADD STOCK BACK to inventory
        - UPDATE products SET stock_quantity = stock_quantity + 5
  ↓
Step 2: Log Stock Movement (Type: 'return')
  ↓
Step 3: Record Stock Return in stock_returns table
  ↓
✅ COMMIT Transaction
```

### What's MISSING:

**Step 3.5 should be: UPDATE SALES RECORDS**

Currently, when 5 items are returned:
- Stock is added back (inventory increases)
- Returns are logged in `stock_returns` table
- But the original sales record is NOT updated

The sales record should show:
- Originally: 10 items sold
- After return: 5 items sold (10 - 5 return)

### Code Snippet - Current Stock Return (Line 74-100):

```php
// Add stock back to inventory
$update_query = "UPDATE products SET stock_quantity = stock_quantity + ? WHERE id = ?";
$update_stmt = mysqli_prepare($conn, $update_query);
mysqli_stmt_bind_param($update_stmt, "di", $item['quantity'], $item['product_id']);
mysqli_stmt_execute($update_stmt);

// Log stock movement
$movement_query = "INSERT INTO stock_movements 
                  (product_id, movement_type, quantity, reference_id, reference_type, notes, created_by) 
                  VALUES (?, 'return', ?, ?, 'stock_return', ?, ?)";
$movement_stmt = mysqli_prepare($conn, $movement_query);
mysqli_stmt_bind_param($movement_stmt, "idiss", 
    $item['product_id'], 
    $item['quantity'], 
    $loadsheet_id, 
    $item['reason'], 
    $returned_by
);
mysqli_stmt_execute($movement_stmt);

// Record stock return
$return_query = "INSERT INTO stock_returns 
                (loadsheet_id, product_id, return_quantity, reason, returned_by) 
                VALUES (?, ?, ?, ?, ?)";
$return_stmt = mysqli_prepare($conn, $return_query);
mysqli_stmt_bind_param($return_stmt, "iidsi", 
    $loadsheet_id, 
    $item['product_id'], 
    $item['quantity'], 
    $item['reason'], 
    $returned_by
);
mysqli_stmt_execute($return_stmt);

// ⚠️ MISSING: Should update sales record quantity here
// Sales record should be updated to reflect reduced sold quantity
```

---

## 3. SALES TABLE SCHEMA

### File: [database/schema.sql](database/schema.sql)

**Location**: Lines 89-107

```sql
CREATE TABLE IF NOT EXISTS sales (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,              -- Links to orders/bills
    delivery_id INT,                    -- Links to deliveries (if used)
    product_id INT NOT NULL,            -- Which product was sold
    quantity INT NOT NULL,              -- ✅ QUANTITY FIELD (tracks sold qty)
    unit_price DECIMAL(10, 2) NOT NULL,
    total_amount DECIMAL(10, 2) NOT NULL,
    sold_by INT,                        -- Employee who sold it
    sale_date DATE NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    FOREIGN KEY (delivery_id) REFERENCES deliveries(id) ON DELETE SET NULL,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT,
    FOREIGN KEY (sold_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### Key Fields:
- **quantity**: Can be updated from 10 to 5 when returns happen
- **order_id**: Links back to the bill/order that created the sale
- **product_id**: Identifies which product
- **total_amount**: Can be recalculated based on final quantity

---

## 4. SALES PAGE (VIEWING SALES RECORDS)

### File: [pages/sales.php](pages/sales.php)

**Location**: Lines 1-249

### Current Implementation:

The sales page EXISTS and displays sales records:

```php
// Line 32-48
$query = "SELECT s.*, p.name as product_name, p.sku, u.full_name as sold_by_name, o.order_number 
          FROM sales s 
          LEFT JOIN products p ON s.product_id = p.id 
          LEFT JOIN users u ON s.sold_by = u.id 
          LEFT JOIN orders o ON s.order_id = o.id 
          WHERE $where_clause 
          ORDER BY s.sale_date DESC, s.created_at DESC";
```

**Status**: Page is fully functional for VIEWING sales records, but there's nothing to view because records are never created!

---

## 5. IMPLEMENTATION REQUIREMENTS

### What Needs to be Created:

#### Function 1: Create Sales Records (When Bill is Created)

**Location to add**: In [includes/bill_to_loadsheet_functions.php](includes/bill_to_loadsheet_functions.php)

**Function name**: `createSalesRecordsForBill()`

**What it should do**:
1. Take order_id, order_items, and created_by user
2. For each item in the bill:
   - INSERT INTO sales (order_id, product_id, quantity, unit_price, total_amount, sold_by, sale_date)
   - quantity = item['quantity'] (10 items)
   - sold_by = created_by user (who created the bill)
   - sale_date = TODAY()
   - unit_price = item['unit_price']
   - total_amount = item['quantity'] * item['unit_price']

**Called from**: `createBillWithAutoLoadSheet()` at Step 5.5 (after deducting stock)

#### Function 2: Update Sales Records (When Stock is Returned)

**Location to add**: In [includes/stock_return_functions.php](includes/stock_return_functions.php)

**Function name**: `updateSalesRecordsForReturn()`

**What it should do**:
1. Take loadsheet_id and return_items
2. Find which orders/bills are in this loadsheet
3. For each returned item:
   - Find the corresponding sales record (WHERE order_id = ? AND product_id = ?)
   - UPDATE sales SET quantity = quantity - return_quantity
   - Recalculate total_amount if needed
4. Subtract the return quantity from the original sales

**Example**:
- Original sales record: quantity = 10, total_amount = 1000
- Return 5 items
- Updated sales record: quantity = 5, total_amount = 500

**Called from**: `processStockReturn()` at Step 3.5 (after recording returns)

---

## 6. DATA FLOW DIAGRAM

### Complete End-to-End Workflow:

```
SCENARIO: Create Bill with 10 items, then return 5 items

┌─────────────────────────────────────────────────────────────────┐
│ BILL CREATION (10 Items)                                       │
└─────────────────────────────────────────────────────────────────┘
                    ↓
1. Validate Stock (10 available? ✓)
                    ↓
2. Create Order: order_id = 1
                    ↓
3. Insert Order Items: oi.quantity = 10
                    ↓
4. DEDUCT INVENTORY: products.stock_quantity -= 10
   Log: stock_movements INSERT (type='sale', qty=-10)
                    ↓
5. ✅ CREATE SALES RECORD (MISSING)
   INSERT INTO sales (order_id=1, product_id=X, quantity=10, ...)
   Status: 10 items SOLD
                    ↓
6. Generate Load Sheet
                    ↓
✅ BILL CREATED
   - Stock: 90 (100-10)
   - Sales: 10 items recorded


┌─────────────────────────────────────────────────────────────────┐
│ STOCK RETURN (5 Items)                                          │
└─────────────────────────────────────────────────────────────────┘
                    ↓
1. Validate return qty <= issued qty (5 <= 10? ✓)
                    ↓
2. ADD STOCK BACK: products.stock_quantity += 5
   Log: stock_movements INSERT (type='return', qty=5)
                    ↓
3. Record in stock_returns table
                    ↓
4. ✅ UPDATE SALES RECORD (MISSING)
   UPDATE sales SET quantity = quantity - 5 WHERE order_id=1
   Status: 5 items SOLD (10-5 returned)
                    ↓
✅ RETURN PROCESSED
   - Stock: 95 (90+5)
   - Sales: 5 items recorded (10-5 returned)
```

---

## 7. SUMMARY TABLE

| Step | Current Status | What Happens | What's Missing |
|------|---|---|---|
| Bill Created (10 items) | ✅ Working | Stock deducted, load sheet created | Sales record NOT created |
| Stock Return (5 items) | ✅ Working | Stock added back, returns logged | Sales record NOT updated |
| Sales Page View | ✅ Working | Displays sales records | No data to display (records never created) |
| Sales Reporting | ❌ Broken | No sales data available | Depends on sales record creation |

---

## 8. FILES NEEDING MODIFICATION

### Must Create/Modify:

1. **[includes/bill_to_loadsheet_functions.php](includes/bill_to_loadsheet_functions.php)**
   - Add function: `createSalesRecordsForBill($conn, $order_id, $bill_data, $created_by)`
   - Call this function after line 134 (after stock deduction)

2. **[includes/stock_return_functions.php](includes/stock_return_functions.php)**
   - Add function: `updateSalesRecordsForReturn($conn, $loadsheet_id, $return_items)`
   - Call this function after line 103 (after recording returns)

---

## 9. SAMPLE CODE TO IMPLEMENT

### Create Sales Records Function:

```php
/**
 * Create sales records when a bill/order is created
 * Called from: createBillWithAutoLoadSheet() after inventory update
 */
function createSalesRecordsForBill($conn, $order_id, $bill_items, $created_by) {
    try {
        $sale_date = date('Y-m-d');
        
        foreach ($bill_items as $item) {
            $product_id = $item['product_id'];
            $quantity = floatval($item['quantity']);
            $unit_price = floatval($item['unit_price']);
            $total_amount = $quantity * $unit_price;
            
            $sales_query = "INSERT INTO sales 
                           (order_id, product_id, quantity, unit_price, total_amount, sold_by, sale_date) 
                           VALUES (?, ?, ?, ?, ?, ?, ?)";
            $sales_stmt = mysqli_prepare($conn, $sales_query);
            mysqli_stmt_bind_param($sales_stmt, "iiddis", 
                $order_id, 
                $product_id, 
                $quantity, 
                $unit_price, 
                $total_amount, 
                $created_by, 
                $sale_date
            );
            
            if (!mysqli_stmt_execute($sales_stmt)) {
                throw new Exception("Failed to create sales record: " . mysqli_error($conn));
            }
            mysqli_stmt_close($sales_stmt);
        }
        
        return ['success' => true];
        
    } catch (Exception $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}
```

### Update Sales Records Function:

```php
/**
 * Update sales records when stock is returned
 * Called from: processStockReturn() after recording returns
 */
function updateSalesRecordsForReturn($conn, $loadsheet_id, $return_items) {
    try {
        foreach ($return_items as $item) {
            $product_id = intval($item['product_id']);
            $return_qty = floatval($item['quantity']);
            
            // Find order associated with this loadsheet
            $order_query = "SELECT DISTINCT lo.order_id 
                           FROM loadsheet_orders lo 
                           WHERE lo.loadsheet_id = ?";
            $order_stmt = mysqli_prepare($conn, $order_query);
            mysqli_stmt_bind_param($order_stmt, "i", $loadsheet_id);
            mysqli_stmt_execute($order_stmt);
            $order_result = mysqli_stmt_get_result($order_stmt);
            
            while ($order_row = mysqli_fetch_assoc($order_result)) {
                $order_id = $order_row['order_id'];
                
                // Get current sales record
                $sales_query = "SELECT id, quantity, unit_price, total_amount FROM sales 
                               WHERE order_id = ? AND product_id = ?";
                $sales_stmt = mysqli_prepare($conn, $sales_query);
                mysqli_stmt_bind_param($sales_stmt, "ii", $order_id, $product_id);
                mysqli_stmt_execute($sales_stmt);
                $sales_result = mysqli_stmt_get_result($sales_stmt);
                
                if ($sales_row = mysqli_fetch_assoc($sales_result)) {
                    $new_quantity = $sales_row['quantity'] - $return_qty;
                    $new_total = $new_quantity * $sales_row['unit_price'];
                    
                    // Update sales record
                    $update_query = "UPDATE sales 
                                    SET quantity = ?, total_amount = ? 
                                    WHERE id = ?";
                    $update_stmt = mysqli_prepare($conn, $update_query);
                    mysqli_stmt_bind_param($update_stmt, "ddi", 
                        $new_quantity, 
                        $new_total, 
                        $sales_row['id']
                    );
                    mysqli_stmt_execute($update_stmt);
                    mysqli_stmt_close($update_stmt);
                }
                mysqli_stmt_close($sales_stmt);
            }
            mysqli_stmt_close($order_stmt);
        }
        
        return ['success' => true];
        
    } catch (Exception $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}
```

---

## 10. CONCLUSION

**Current System Status**: 
- ✅ Bills/Orders creation works
- ✅ Inventory tracking works  
- ✅ Stock returns work
- ❌ **Sales records are NOT created**
- ❌ **Sales records are NOT updated on returns**

**Impact**: The sales page exists but shows no data. Sales reporting and analytics are broken.

**Solution Required**: Implement the two functions above and integrate them into the existing workflow.

