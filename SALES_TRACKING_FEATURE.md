# Sales Tracking Feature Implementation

## Summary
Sales records are now automatically created when a bill is issued and automatically updated when stock is returned from a loadsheet.

## How It Works

### 1. **Bill Creation → Sales Record Created**
When a bill is created with items:
- **10 pieces issued** at Rs. 100 each = **Sale of 1000 Rs**
- A sales record is created with:
  - `quantity = 10`
  - `total_amount = 1000 Rs`
  - `sold_by = [User ID]`
  - `sale_date = TODAY()`

**Location:** `includes/bill_to_loadsheet_functions.php` → Line ~255
```php
// Step 9: Create sales records for the bill
require_once __DIR__ . '/stock_return_functions.php';
$sales_result = createSalesRecordsFromBill($conn, $order_id, $created_by);
```

### 2. **Stock Return → Sales Record Updated**
When stock is returned from a loadsheet:
- **5 pieces returned** from the **10 pieces issued**
- The sales record is automatically updated:
  - `quantity = 10 - 5 = 5` 
  - `total_amount = 5 × 100 = 500 Rs`
- Only the actual sold quantity (5 pieces) is recorded

**Location:** `includes/stock_return_functions.php` → Line ~139
```php
// Update sales records to reflect returns
$sales_update_result = updateSalesRecordsForReturn($conn, $loadsheet_id, $return_items);
```

## Functions Added

### Function 1: `createSalesRecordsFromBill()`
**File:** `includes/stock_return_functions.php` (Lines 239-299)

Creates individual sales records for each item in a bill.

**Parameters:**
- `$conn` - Database connection
- `$order_id` - The order/bill ID
- `$sold_by_id` - User ID of the person creating the bill

**Returns:**
```php
[
    'success' => true,
    'message' => 'Sales records created'
]
```

### Function 2: `updateSalesRecordsForReturn()`
**File:** `includes/stock_return_functions.php` (Lines 306-365)

Updates sales records when stock is returned, reducing the quantity and total amount sold.

**Parameters:**
- `$conn` - Database connection
- `$loadsheet_id` - The loadsheet ID
- `$return_items` - Array of returned items with `product_id` and `quantity`

**Returns:**
```php
[
    'success' => true,
    'message' => 'Sales records updated'
]
```

## Example Workflow

### Step 1: Create Bill
```
User creates bill for Customer "ABC Store"
- Product A: 10 pcs @ Rs. 100 each
- Product B: 5 pcs @ Rs. 50 each

Sales Table After Bill Creation:
| order_id | product_id | quantity | unit_price | total_amount |
|----------|------------|----------|-----------|-------------|
| 1        | 1          | 10       | 100       | 1000        |
| 1        | 2          | 5        | 50        | 250         |
| Total Sale: Rs. 1250                            |
```

### Step 2: Stock Return
```
From loadsheet, 3 pcs of Product A are returned (unsold)

Sales Table After Return:
| order_id | product_id | quantity | unit_price | total_amount |
|----------|------------|----------|-----------|-------------|
| 1        | 1          | 7        | 100       | 700         |
| 1        | 2          | 5        | 50        | 250         |
| Total Sale: Rs. 950                             |
```

## Database Impact

### Sales Table Structure
```sql
CREATE TABLE sales (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    delivery_id INT,
    product_id INT NOT NULL,
    quantity INT NOT NULL,           -- ← UPDATED on return
    unit_price DECIMAL(10, 2) NOT NULL,
    total_amount DECIMAL(10, 2) NOT NULL,  -- ← UPDATED on return
    sold_by INT,
    sale_date DATE NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
```

## Error Handling

If sales record creation/update fails:
- **Bill Creation:** Error message displayed, transaction rolled back, bill NOT created
- **Stock Return:** Error message displayed, transaction rolled back, return NOT processed

## Testing

To test the feature:

1. **Create a Bill**
   - Go to Bills > New Bill
   - Add 2-3 products with quantities
   - Submit and confirm

2. **Check Sales**
   - Go to Sales page
   - Verify records appear with correct quantities and amounts

3. **Return Stock**
   - Go to Loadsheet
   - Click "Return Stock"
   - Return some items

4. **Verify Sales Updated**
   - Go back to Sales page
   - Check that total_amount and quantity have been reduced

## Files Modified

1. **includes/stock_return_functions.php**
   - Added `createSalesRecordsFromBill()` function
   - Added `updateSalesRecordsForReturn()` function
   - Modified `processStockReturn()` to call update function

2. **includes/bill_to_loadsheet_functions.php**
   - Modified `createBillWithAutoLoadSheet()` to call sales creation after bill confirmation

3. **pages/employee_form.php**
   - Cleaned up debug code from employee form fix
   - Kept duplicate entry error handling for better UX

## Notes

- Sales records are created **after** the stock is confirmed deducted from inventory
- Sales records are updated **immediately** when stock is returned
- If returns exceed original quantity, sales quantity is clamped to 0
- All operations use transactions to ensure data consistency
