# Trade Offer Feature Implementation - Summary

## Overview
Completed implementation of Trade Offer feature across bill creation, archiving, history display, and print/export workflows.

## Changes Made

### 1. **Bill Form (`pages/bill_form.php`)**
   - **Server-side acceptance**: Modified POST handler to read `trade_offer` from form input
   - **Total calculation**: Adjusted `final_total = max(0, subtotal_amount - trade_offer)` server-side (not just client-side)
   - **Bill data**: Added `trade_offer` field to `$bill_data` array passed to `createBillWithAutoLoadSheet()`
   - **XLSX export**: Added Trade Offer row and adjusted Total Payable Amount in Excel export
   - **CSV export**: Added Trade Offer and adjusted Total Payable Amount rows to CSV fallback
   - **History display**: 
     - Detects `trade_offer` column presence in `bills_archive` table
     - Shows Trade Offer line in history view if value > 0
     - Computes final total as: `subtotal - trade_offer + gst + tax`

### 2. **Bill Archiving (`includes/bill_to_loadsheet_functions.php`)**
   - **Dynamic column detection**: Extended optional columns check to include `trade_offer`
   - **Type handling**: 
     - For `trade_offer`, uses numeric bind type `"d"` (DECIMAL)
     - For other optional columns (shop_address, employee_name, payment_mode), uses string `"s"`
   - **Archive insert**: Properly binds trade_offer value from `$bill_data['trade_offer']` with default of 0.0 if not provided

### 3. **Bill Print/Export (`pages/export_bill_pdf.php`)**
   - **Trade offer lookup**: Checks if `trade_offer` column exists in `bills_archive`, if so retrieves the value
   - **Print summary**: 
     - Shows Trade Offer line if value > 0 (with minus sign)
     - Computes final total as: `subtotal - trade_offer + gst + tax`
   - **Proper formatting**: Uses `number_format()` for consistent currency display

### 4. **Database Migration (`database/add_trade_offer_column.sql`)**
   - Created migration script to add `trade_offer DECIMAL(10,2) DEFAULT 0` to `bills_archive` table
   - Uses conditional column check (IF NOT EXISTS pattern) for safe execution
   - Placed after `payment_mode` column for logical grouping

## Workflow

### Bill Creation:
1. User enters trade offer amount in bill form (default 0)
2. Server subtracts from subtotal to compute `final_total`
3. `final_total` is stored as `total_amount` in `orders` table
4. Trade offer value is stored in `bills_archive.trade_offer` (if column exists)

### Bill History:
1. Page fetects if `trade_offer` column exists in `bills_archive`
2. If exists, retrieves value for each bill
3. Displays as a line item: "Trade Offer: - Rs {amount}"
4. Final total calculated as: `subtotal - trade_offer + gst + tax`

### Bill Print/Export:
1. Retrieves trade offer from `bills_archive` (if column exists, else 0.0)
2. Displays Trade Offer line in summary if > 0
3. Computes final total with trade offer deduction
4. Works for both XLSX and PDF/HTML exports

## Backward Compatibility
- All trade offer handling includes checks for column existence
- If `trade_offer` column doesn't exist in `bills_archive`, defaults to 0
- Existing bills without trade offer continue to work without modification
- Dynamic optional column detection in archive insert allows graceful column addition

## Testing Checklist
- [ ] Run migration: `database/add_trade_offer_column.sql` in MySQL
- [ ] Create bill with trade offer value (e.g., 50 Rs)
- [ ] Verify total_amount in orders table = subtotal - trade_offer
- [ ] Check bills_archive has trade_offer value stored
- [ ] View bill in history tab - verify Trade Offer line shows
- [ ] Export to XLSX - verify Trade Offer row appears
- [ ] Export to CSV - verify Trade Offer rows appear
- [ ] Print bill - verify Trade Offer and adjusted total display
- [ ] Create bill without trade offer - verify no Trade Offer line appears

## Files Modified
- `pages/bill_form.php`
- `includes/bill_to_loadsheet_functions.php`
- `pages/export_bill_pdf.php`
- `database/add_trade_offer_column.sql` (new)

## Notes
- Trade offer is subtracted from subtotal before applying GST/Tax
- Final total formula: `(subtotal - trade_offer) + gst_amount + tax_amount`
- All currency values use 2 decimal places
- Column detection allows for optional schema changes without code modification
