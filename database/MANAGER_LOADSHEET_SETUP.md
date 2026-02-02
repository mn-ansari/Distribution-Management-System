# Manager Load Sheet System - Setup Guide

Yeh guide aapko manager approval-based load sheet system setup karne mein help karega.

## System Overview

Yeh system do options provide karta hai:

### Option 1: Auto-Generate from Approved Orders
- Manager pending orders dekhta hai
- Select karta hai kaun se orders deliver honge
- System automatically load sheet generate karta hai
- Items automatically aggregate hote hain

### Option 2: Manual Load Sheet Creation
- Manager manually load sheet create karta hai
- Existing orders add kar sakta hai ya custom items add kar sakta hai
- Urgent deliveries ke liye useful

## Database Setup

1. **Pehle main schema run karein** (agar nahi kiya hai):
   ```sql
   mysql -u root -p dms_db < database/schema.sql
   ```

2. **Load sheet schema run karein**:
   ```sql
   mysql -u root -p dms_db < database/loadsheet_simple_schema.sql
   ```

3. **Sample data** (optional):
   ```sql
   mysql -u root -p dms_db < database/sample_data.sql
   ```

## Database Tables

### 1. `load_sheets`
Main load sheet table:
- `loadsheet_no` - Unique load sheet number (LSYYYYMM####)
- `delivery_date` - Delivery date
- `route` - Route/area name
- `vehicle_number` - Vehicle number
- `type` - 'Auto' ya 'Manual'
- `status` - Generated, Finalized, Dispatched, Delivered, Cancelled
- `created_by` - Manager who created it

### 2. `loadsheet_orders`
Orders ko load sheet se link karta hai:
- `loadsheet_id` - Load sheet reference
- `order_id` - Order reference (NULL for custom items)
- Unique constraint ensure karta hai ek order sirf ek active load sheet mein ho

### 3. `loadsheet_items`
Items in load sheet:
- Products from orders ya custom items
- `is_custom` flag - True for manual custom items

## Important Rules

1. **Ek order sirf ek active load sheet mein**:
   - System check karta hai order already kisi active load sheet mein to nahi hai
   - Agar hai, to error show karta hai

2. **Stock deduction**:
   - Load sheet "Generated" status mein hoti hai
   - Jab manager "Finalize" button press karta hai, tab stock deduct hota hai
   - Finalize se pehle stock check hota hai

3. **Load Sheet Status Flow**:
   - `Generated` - Load sheet created, stock not deducted
   - `Finalized` - Stock deducted, ready to dispatch
   - `Dispatched` - Goods dispatched
   - `Delivered` - Delivery completed
   - `Cancelled` - Load sheet cancelled

## Usage Guide

### Option 1: Auto-Generate Load Sheet

1. **Load Sheet page** par jayein
2. **"Option 1: Approve Orders & Auto-Generate"** tab select karein
3. Delivery date select karein
4. Pending orders list mein se orders select karein (checkbox se)
5. Delivery details fill karein:
   - Route/Area
   - Vehicle Number
   - Distributor/Delivery Person
6. **"Generate Load Sheet from Selected Orders"** button click karein
7. System automatically:
   - Load sheet number generate karega
   - Selected orders ko group karega
   - Items aggregate karega
   - Load sheet create karega (status: Generated)

### Option 2: Manual Load Sheet

1. **"Option 2: Manual Load Sheet"** tab select karein
2. Delivery details fill karein
3. **Existing Orders** (optional):
   - Pending orders list se orders select karein
4. **Custom Items** (optional):
   - Item name, quantity, unit, reason fill karein
   - Multiple custom items add kar sakte hain
5. **"Create Manual Load Sheet"** button click karein

### Finalize Load Sheet (Deduct Stock)

1. **"View Load Sheets"** tab par jayein
2. Load sheet details dekhain
3. Agar status "Generated" hai, to **"Finalize & Deduct Stock"** button available hoga
4. Button click karne par:
   - System stock availability check karega
   - Agar stock sufficient hai, to stock deduct hoga
   - Status "Finalized" ho jayegi
   - Agar stock insufficient hai, to error show hoga

## Features

✅ Manager approval workflow
✅ Auto-generate from orders
✅ Manual load sheet creation
✅ Custom items support
✅ Order duplicate prevention
✅ Stock checking before finalization
✅ Automatic stock deduction
✅ Route and vehicle tracking
✅ Load sheet status tracking
✅ Print/Export functionality

## API Functions

All functions in `includes/loadsheet_manager_functions.php`:

- `autoGenerateLoadSheet()` - Auto-generate from selected orders
- `createManualLoadSheet()` - Create manual load sheet
- `finalizeLoadSheet()` - Finalize and deduct stock
- `isOrderInActiveLoadSheet()` - Check if order already in load sheet
- `getPendingOrdersForLoadSheet()` - Get available orders
- `generateLoadSheetNumber()` - Generate unique load sheet number

## Example Workflow

### Scenario 1: Daily Distribution
1. Manager opens Load Sheet page
2. Selects today's date
3. Sees 10 pending orders
4. Selects 8 orders for delivery today
5. Fills route and vehicle details
6. Generates load sheet
7. Reviews load sheet
8. Finalizes load sheet (stock deducted)
9. Load sheet ready for dispatch

### Scenario 2: Urgent Custom Delivery
1. Manager needs to send urgent items
2. Selects Manual Load Sheet option
3. Adds custom items:
   - Special Package, 5 pcs, reason: "Urgent customer request"
4. Creates manual load sheet
5. Finalizes load sheet
6. Dispatches immediately

## Troubleshooting

**Problem**: "Order already in active load sheet"
- **Solution**: Order already assigned hai. Pehle us load sheet ko cancel ya deliver karein.

**Problem**: "Insufficient stock" while finalizing
- **Solution**: Warehouse mein stock add karein ya load sheet items reduce karein.

**Problem**: No pending orders showing
- **Solution**: Check karein orders "pending" status mein hain. Agar orders already load sheet mein assigned hain, to wo show nahi honge.

## Next Steps

To enhance the system:
1. **Email Notifications**: Load sheet generated/finalized par email
2. **QR Code Scanning**: Load sheet QR code scan karke track karna
3. **Mobile App**: Field mein load sheet tracking
4. **Reports**: Load sheet performance reports
5. **Bulk Operations**: Multiple load sheets ek saath generate karna


