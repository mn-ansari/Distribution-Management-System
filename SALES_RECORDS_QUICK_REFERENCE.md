# Sales Records Implementation - Quick Reference

## File Locations

| File Path | Function Name | Purpose | Status |
|-----------|---|---|---|
| [includes/bill_to_loadsheet_functions.php](includes/bill_to_loadsheet_functions.php#L1) | `createBillWithAutoLoadSheet()` | Creates bill, deducts stock | ✅ Working |
| [includes/stock_return_functions.php](includes/stock_return_functions.php#L1) | `processStockReturn()` | Processes returns, adds stock back | ✅ Working |
| [pages/sales.php](pages/sales.php#L1) | N/A - Display page | Shows sales records | ✅ Page ready |
| [pages/loadsheet.php](pages/loadsheet.php#L1) | N/A - Management page | Load sheet management | ✅ Working |

---

## Workflow Summary

### When Bill with 10 Items is Created:

| Step | Function | File | What Happens | Missing |
|------|----------|------|---|---|
| 1 | `createBillWithAutoLoadSheet()` | bill_to_loadsheet_functions.php | Validates stock | N/A |
| 2 | `createBillWithAutoLoadSheet()` | bill_to_loadsheet_functions.php | Creates order record | N/A |
| 3 | `createBillWithAutoLoadSheet()` | bill_to_loadsheet_functions.php | Inserts order items | N/A |
| 4 | `createBillWithAutoLoadSheet()` | bill_to_loadsheet_functions.php | **DEDUCTS STOCK** (10 items) | N/A |
| **5** | **`createSalesRecordsForBill()`** | **bill_to_loadsheet_functions.php** | **Should INSERT sales record** | ❌ **NOT IMPLEMENTED** |
| 6 | `createBillWithAutoLoadSheet()` | bill_to_loadsheet_functions.php | Archives bill | N/A |
| 7 | `createBillWithAutoLoadSheet()` | bill_to_loadsheet_functions.php | Generates load sheet | N/A |

### When 5 Items are Returned:

| Step | Function | File | What Happens | Missing |
|------|----------|------|---|---|
| 1 | `processStockReturn()` | stock_return_functions.php | Validates return qty | N/A |
| 2 | `processStockReturn()` | stock_return_functions.php | **ADDS STOCK BACK** (5 items) | N/A |
| 3 | `processStockReturn()` | stock_return_functions.php | Logs movement | N/A |
| 4 | `processStockReturn()` | stock_return_functions.php | Records return | N/A |
| **5** | **`updateSalesRecordsForReturn()`** | **stock_return_functions.php** | **Should UPDATE sales** (10 → 5) | ❌ **NOT IMPLEMENTED** |

---

## Sales Table Key Info

**Table**: `sales`

**Fields Relevant to Tracking**:
```
order_id     → Links to bill/order
product_id   → Which product
quantity     → ✅ This is updated on returns
unit_price   → Product price
total_amount → quantity × unit_price (should recalculate on return)
sold_by      → Employee who created the bill
sale_date    → Date of sale
```

---

## Code Locations - Exact Line Numbers

### In bill_to_loadsheet_functions.php:

- **Function `createBillWithAutoLoadSheet()`**: Lines 1-506
- **Step 5 - Stock Deduction Loop**: Lines 107-134
  - ⚠️ **INSERT SALES CALL NEEDED HERE** (after line 134)

### In stock_return_functions.php:

- **Function `processStockReturn()`**: Lines 1-164
- **Stock Return Processing Loop**: Lines 32-103
  - ⚠️ **UPDATE SALES CALL NEEDED HERE** (after line 103)

---

## Quick Implementation Checklist

- [ ] Create `createSalesRecordsForBill()` function in bill_to_loadsheet_functions.php
- [ ] Call it from `createBillWithAutoLoadSheet()` after line 134
- [ ] Create `updateSalesRecordsForReturn()` function in stock_return_functions.php
- [ ] Call it from `processStockReturn()` after line 103
- [ ] Test: Create bill with 10 items → Check sales table
- [ ] Test: Return 5 items → Check sales quantity updated to 5
- [ ] Test: View sales.php page → Should show correct sales data

