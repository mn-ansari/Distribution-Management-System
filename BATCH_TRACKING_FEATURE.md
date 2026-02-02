# Batch Number Tracking System

## Overview
A comprehensive batch tracking system for inventory management that helps you track:
- Cost price per batch
- Expiry dates and stock rotation (FIFO)
- Supplier tracking
- Profit analysis by batch

## Key Features

### 1. **Batch Management Page** (`pages/batch_management.php`)
- View all active batches for all products
- Add new batches with complete details
- Track batch numbers, suppliers, cost prices, and quantities
- Monitor expiry dates with warning indicators

### 2. **Batch Information Tracked**
Each batch stores:
- **Batch Number**: Unique identifier (e.g., BATCH-20260119-001)
- **Product**: Which product this batch contains
- **Supplier**: Which supplier the batch came from
- **Cost Price**: Purchase price per unit
- **Quantity Received**: Total units in batch
- **Quantity Available**: Current stock from this batch
- **Arrival Date**: When the batch was received
- **Expiry Date**: When products expire (optional)
- **Notes**: Any additional information

### 3. **FIFO Stock Rotation** 
When removing stock (sales/adjustments):
- Batches are shown in order (earliest first)
- Users select which batch to draw from
- Ensures oldest stock is used first
- Prevents expired products from being sold

### 4. **Expiry Date Warnings**
Batch list shows color-coded expiry status:
- 🔴 **Red**: Expired (alert: expired X days ago)
- 🟡 **Yellow**: Expiring soon (⏰ X days left)
- 🟢 **Green**: Safe (✅ X days left)
- ⚪ **Gray**: No expiry date

### 5. **Profit Tracking**
Each batch shows:
- **Profit per Unit** = Sale Price - Cost Price
- Color-coded green for profit, red for loss
- Helps identify which batches/suppliers are profitable

### 6. **Stock Update Workflow**

**When Adding Stock (Purchase/Return):**
1. Admin goes to **Batch Tracking** page
2. Clicks **➕ Add New Batch**
3. Fills in product, batch number, supplier, cost price
4. Enters arrival date and optional expiry date
5. Stock automatically updates in inventory

**When Removing Stock (Sales/Adjustments):**
1. Admin goes to **Inventory** → **Update Stock**
2. Selects "Sale" or "Adjustment" as movement type
3. **Batch Selection** dropdown appears showing available batches
4. Chooses batch to draw from (FIFO order)
5. Enters quantity
6. System updates both product stock AND batch quantity_available

## Database Schema

### `product_batches` Table
```
- id (Primary Key)
- product_id (Foreign Key → products)
- batch_number (Unique)
- supplier_id (Foreign Key → suppliers)
- cost_price (Decimal)
- quantity_received (Integer)
- quantity_available (Integer) ← Decreases as stock is sold
- arrival_date (Date)
- expiry_date (Date, nullable)
- notes (Text)
- status (active/expired/archived)
- created_by (User ID)
- created_at, updated_at (Timestamps)
```

### `batch_usage` Table
Tracks every batch usage for audit trail:
```
- id (Primary Key)
- batch_id (Foreign Key)
- quantity_used (Integer)
- sale_id, bill_id (Optional Foreign Keys)
- used_at (Timestamp)
```

### `suppliers` Table
Supplier information:
```
- id (Primary Key)
- name (Unique)
- contact_person, phone, email
- address, city
- status (active/inactive)
```

## Navigation

**Batch Tracking** link in sidebar provides quick access to:
1. View all active batches and their details
2. Add new batches when stock arrives
3. Monitor expiry dates
4. Check profit margins by batch

## Practical Examples

### Example 1: Cooking Oil Purchase
1. You receive 100 bottles from Supplier A at Rs 80/bottle
2. Create batch: BATCH-COOKING-OIL-001
3. Supplier: Supplier A | Cost: Rs 80 | Qty: 100 | Arrival: Today
4. System adds 100 to product stock

### Example 2: Selling from Batch
1. Customer buys 25 bottles
2. Go to Inventory → Update Stock
3. Movement Type: "Sale"
4. Batch Selection shows: "BATCH-COOKING-OIL-001 (Available: 100)"
5. Enter quantity: 25
6. Click "Update Stock"
7. Batch quantity reduces to 75, product stock reduces to 75

### Example 3: Monitoring Expiry
1. You receive 50 units with expiry date June 15
2. Batch list shows: "⏰ 147 days left" (in green)
3. As expiry approaches:
   - 🟡 Yellow warning when 7 days left
   - 🔴 Red alert when expired
4. Helps you sell before expiry!

### Example 4: Supplier Comparison
1. Compare profit per unit across suppliers
2. Supplier A items show Rs 15 profit/unit (green)
3. Supplier B items show Rs 5 profit/unit (less profitable)
4. Next time, consider ordering from Supplier A

## File Locations

- **Batch Management Page**: `pages/batch_management.php`
- **Database Schema**: `database/batch_tracking_schema.sql`
- **API Endpoint**: `api/get_product_batches.php`
- **Sidebar Link**: `includes/header.php` (Line 40)
- **Inventory Integration**: `pages/inventory.php` (Stock update form)

## Setup Instructions

1. Run the SQL schema to create tables:
   ```sql
   SOURCE database/batch_tracking_schema.sql;
   ```

2. Access **Batch Tracking** from sidebar
3. Add your first batch when receiving stock
4. Use batch selection when removing stock

## Tips for Best Use

✅ **Use consistent batch numbering** (e.g., BATCH-[DATE]-[SEQUENCE])
✅ **Always record supplier information** for returns/complaints
✅ **Set expiry dates** for perishable products
✅ **Check batch list weekly** to monitor expiry dates
✅ **Review profit margins** to identify best suppliers
✅ **Use FIFO rotation** to minimize waste
