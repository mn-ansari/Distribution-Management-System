# Bill to Load Sheet Automatic Flow - Complete Documentation

## Overview

This system implements a **fully automated** flow where bill creation triggers automatic load sheet generation and inventory updates in a single transaction. All operations are atomic - either everything succeeds or everything rolls back.

## System Flow

```
┌─────────────┐
│ Create Bill │
└──────┬──────┘
       │
       ▼
┌─────────────────────┐
│ Validate Stock      │ ← Check if sufficient stock available
└──────┬──────────────┘
       │
       ▼
┌─────────────────────┐
│ Create Order/Bill   │ ← Save bill with confirmed status
└──────┬──────────────┘
       │
       ▼
┌─────────────────────┐
│ Insert Order Items  │ ← Save bill items
└──────┬──────────────┘
       │
       ▼
┌─────────────────────┐
│ Update Inventory    │ ← Deduct stock quantities
└──────┬──────────────┘
       │
       ▼
┌─────────────────────┐
│ Check Low Stock     │ ← Create alerts if stock is low
└──────┬──────────────┘
       │
       ▼
┌─────────────────────┐
│ Generate Load Sheet │ ← Auto-create load sheet
└──────┬──────────────┘
       │
       ▼
┌─────────────────────┐
│ Add Items to LS     │ ← Add items to load sheet
└──────┬──────────────┘
       │
       ▼
┌─────────────────────┐
│ ✅ COMMIT           │ ← All operations complete
└─────────────────────┘

If ANY step fails:
┌─────────────────────┐
│ ❌ ROLLBACK         │ ← Everything undone
└─────────────────────┘
```

## Database Changes

### 1. Orders Table Updates
- `confirmed` (BOOLEAN) - Bill confirmed flag
- `confirmed_at` (TIMESTAMP) - When bill was confirmed

### 2. Load Sheets Table Updates
- `order_id` (INT UNIQUE) - Links load sheet to bill/order (one-to-one)

### 3. Low Stock Alerts Table
- `id` - Alert ID
- `product_id` - Product reference
- `current_stock` - Current stock level
- `threshold` - Low stock threshold
- `alert_type` - 'low_stock' or 'out_of_stock'
- `is_resolved` - Whether alert is resolved
- `resolved_at` - When alert was resolved
- `resolved_by` - User who resolved it

## Key Features

### 1. Transactional Integrity
- All operations wrapped in database transaction
- If any step fails, entire operation rolls back
- No partial updates possible

### 2. Stock Validation
- Stock checked BEFORE bill creation
- Prevents creating bills with insufficient stock
- Clear error messages showing shortages

### 3. Automatic Inventory Update
- Stock deducted immediately when bill is created
- Stock movements logged in `stock_movements` table
- Real-time inventory tracking

### 4. Low Stock Alerts
- Automatically triggered when stock falls below threshold
- Alerts created for:
  - Low stock (stock <= threshold)
  - Out of stock (stock = 0)
- Prevents duplicate alerts

### 5. Automatic Load Sheet Generation
- Load sheet created immediately after bill creation
- Linked to bill via `order_id`
- Status automatically set to "Finalized"
- Stock already deducted, so no separate finalization needed

### 6. Duplicate Prevention
- One bill = one load sheet (enforced by UNIQUE constraint)
- Function `billHasLoadSheet()` checks before creation
- Prevents duplicate load sheets for same bill

## API Functions

### Main Function
```php
createBillWithAutoLoadSheet($conn, $bill_data, $delivery_date, $route, $created_by)
```

**Parameters:**
- `$conn` - Database connection
- `$bill_data` - Array containing:
  - `customer_name` - Customer name
  - `customer_phone` - Customer phone (optional)
  - `customer_address` - Customer address (optional)
  - `total_amount` - Total bill amount
  - `items` - Array of items:
    - `product_id` - Product ID
    - `quantity` - Quantity
    - `unit_price` - Unit price
- `$delivery_date` - Delivery date (YYYY-MM-DD)
- `$route` - Route/area name (optional)
- `$created_by` - User ID who created the bill

**Returns:**
```php
[
    'success' => true/false,
    'order_id' => order ID,
    'bill_number' => bill number,
    'loadsheet_id' => load sheet ID,
    'loadsheet_no' => load sheet number,
    'message' => success message,
    'error' => error message (if failed)
]
```

### Helper Functions

1. **validateStockAvailability($conn, $items)**
   - Validates stock for all items before bill creation
   - Returns success/error with detailed shortage info

2. **checkAndCreateLowStockAlert($conn, $product_id)**
   - Checks if stock is low or out
   - Creates alert if needed (only if no unresolved alert exists)

3. **generateBillNumber($conn)**
   - Generates unique bill number: BILLYYYYMMDD####

4. **billHasLoadSheet($conn, $order_id)**
   - Checks if bill already has a load sheet
   - Prevents duplicates

5. **getLoadSheetByBillId($conn, $order_id)**
   - Gets load sheet details by bill ID

6. **getLowStockAlerts($conn, $resolved_only)**
   - Gets active or resolved low stock alerts

7. **resolveLowStockAlert($conn, $alert_id, $resolved_by)**
   - Marks alert as resolved

## Usage Example

### Creating a Bill

```php
require_once 'includes/bill_to_loadsheet_functions.php';

$bill_data = [
    'customer_name' => 'John Doe',
    'customer_phone' => '1234567890',
    'customer_address' => '123 Main St',
    'total_amount' => 1500.00,
    'items' => [
        [
            'product_id' => 1,
            'quantity' => 10,
            'unit_price' => 100.00
        ],
        [
            'product_id' => 2,
            'quantity' => 5,
            'unit_price' => 100.00
        ]
    ]
];

$result = createBillWithAutoLoadSheet(
    $conn,
    $bill_data,
    date('Y-m-d'), // delivery date
    'Route A - Downtown', // route
    $_SESSION['user_id'] // created by
);

if ($result['success']) {
    echo "Bill created: " . $result['bill_number'];
    echo "Load Sheet: " . $result['loadsheet_no'];
} else {
    echo "Error: " . $result['error'];
}
```

## Process Steps (Detailed)

### Step 1: Stock Validation
- Checks all items for sufficient stock
- Compares required quantity vs available stock
- Returns detailed error if any item has insufficient stock
- **Failure Point**: If stock insufficient, transaction aborts

### Step 2: Create Bill
- Generates unique bill number (BILLYYYYMMDD####)
- Creates order with `confirmed = TRUE`
- Sets `confirmed_at` timestamp
- **Failure Point**: If order creation fails, transaction aborts

### Step 3: Insert Order Items
- Saves all bill items to `order_items` table
- Calculates subtotals automatically
- **Failure Point**: If any item fails to insert, transaction aborts

### Step 4: Update Inventory
- Deducts quantities from product stock
- Updates `stock_quantity` in `products` table
- Logs movement in `stock_movements` table
- **Failure Point**: If stock update fails, transaction aborts

### Step 5: Check Low Stock
- After stock deduction, checks if stock is low
- Creates alert if:
  - Stock <= 0 (out of stock)
  - Stock <= threshold (low stock)
- Only creates alert if no unresolved alert exists
- **Non-Critical**: Alert creation failure doesn't abort transaction

### Step 6: Generate Load Sheet
- Generates unique load sheet number (LSYYYYMM####)
- Creates load sheet linked to bill via `order_id`
- Sets type as 'Auto'
- Sets status as 'Finalized' (stock already deducted)
- **Failure Point**: If load sheet creation fails, transaction aborts

### Step 7: Link Order to Load Sheet
- Adds entry to `loadsheet_orders` table
- Links bill to load sheet
- **Failure Point**: If linking fails, transaction aborts

### Step 8: Add Items to Load Sheet
- Adds all bill items to `loadsheet_items` table
- Items marked as `is_custom = FALSE`
- **Failure Point**: If item addition fails, transaction aborts

### Step 9: Commit Transaction
- All steps successful
- Commits all database changes
- Bill created, load sheet generated, inventory updated

### Rollback Scenario
- If ANY step fails, `mysqli_rollback()` is called
- All changes undone
- Database returns to previous state
- Error message returned to user

## Error Handling

### Common Errors

1. **Insufficient Stock**
   ```
   Error: Stock validation failed: Product A - Required: 10, Available: 5, Shortage: 5
   ```
   - Solution: Reduce quantity or add stock to warehouse

2. **Bill Already Has Load Sheet**
   ```
   Error: Bill already has a load sheet
   ```
   - Solution: Load sheet already exists for this bill

3. **Database Constraint Violation**
   ```
   Error: Failed to create load sheet: Duplicate entry
   ```
   - Solution: Check for duplicate bill numbers or load sheet numbers

## Security Considerations

1. **Transaction Isolation**: All operations in single transaction
2. **Stock Validation**: Prevents overselling
3. **Unique Constraints**: Database-level duplicate prevention
4. **Input Validation**: All inputs sanitized and validated
5. **Error Handling**: No sensitive information in error messages

## Performance Considerations

1. **Single Transaction**: Minimizes database round trips
2. **Indexed Queries**: All foreign keys indexed
3. **Batch Operations**: Items processed in loops efficiently
4. **Alert Deduplication**: Prevents duplicate alerts

## Testing Checklist

- [ ] Create bill with sufficient stock - should succeed
- [ ] Create bill with insufficient stock - should fail with error
- [ ] Create bill - verify load sheet created automatically
- [ ] Create bill - verify inventory updated
- [ ] Create bill - verify low stock alert created (if applicable)
- [ ] Create duplicate bill - should fail (if constraints prevent)
- [ ] Create bill with database error - should rollback completely
- [ ] Verify stock movements logged correctly
- [ ] Verify load sheet items match bill items

## Maintenance

### Resolving Low Stock Alerts
1. Add stock to warehouse
2. Use `resolveLowStockAlert()` function
3. Alert marked as resolved

### Viewing Bills with Load Sheets
```php
$loadsheet = getLoadSheetByBillId($conn, $order_id);
// Returns load sheet with items array
```

### Manual Stock Adjustments
- Use inventory management to add/remove stock
- System will recalculate alerts on next bill creation

## Future Enhancements

1. **Email Notifications**: Send alerts when stock is low
2. **SMS Alerts**: Critical out-of-stock alerts
3. **Auto Reorder**: Automatic purchase orders when stock low
4. **Batch Processing**: Process multiple bills at once
5. **Analytics**: Track bill-to-loadsheet conversion rates
6. **API Endpoints**: REST API for external integrations

