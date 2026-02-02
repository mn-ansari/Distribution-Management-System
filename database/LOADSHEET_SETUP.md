# Load Sheet System Setup Guide

This guide explains how to set up and use the beneficiary-based load sheet system in your DMS.

## Database Setup

Follow these steps in order:

1. **Run the main schema** (if not already done):
   ```sql
   mysql -u root -p dms_db < database/schema.sql
   ```

2. **Run the load sheet schema extension**:
   ```sql
   mysql -u root -p dms_db < database/loadsheet_schema.sql
   ```

3. **Run sample data** (optional, for testing):
   ```sql
   mysql -u root -p dms_db < database/sample_data.sql
   mysql -u root -p dms_db < database/loadsheet_sample_data.sql
   ```

## System Overview

The load sheet system works in 6 steps as described:

### Step 1: Data Collection
- Beneficiaries are registered with their area assignments
- Product allocations are set per beneficiary
- Distribution areas/centers are created

### Step 2: Quantity Calculation
- System automatically counts beneficiaries in an area
- Multiplies per-person allocation to get total quantities

### Step 3: Stock Availability Check
- System checks warehouse stock before generation
- Blocks generation if stock is insufficient

### Step 4: Load Sheet Creation
- Generates unique load sheet number (format: LSYYYYMM####)
- Creates batch ID (format: BATCHYYYYMMDD###)
- Generates QR code for tracking

### Step 5: QR Code/Reference Linking
- Each load sheet gets a unique QR code
- Linked with batch ID and distribution center ID

### Step 6: Database Update
- When issued, stock is deducted from inventory
- Load sheet status changes to "Issued"
- Activity is logged for tracking

## Usage

### 1. Create Distribution Areas

Go to your database or create a simple management page:

```sql
INSERT INTO distribution_areas (area_code, area_name, address, contact_person, contact_phone, status) 
VALUES ('AREA001', 'Downtown Center', '123 Main St', 'John Doe', '1234567890', 'active');
```

### 2. Register Beneficiaries

```sql
INSERT INTO beneficiaries (beneficiary_code, full_name, phone, address, area_id, family_size, qr_code, token, status) 
VALUES ('BEN001', 'Jane Smith', '9876543210', '456 Oak Ave', 1, 4, 'QR_BEN001', 'TOK001', 'active');
```

### 3. Set Product Allocations

```sql
INSERT INTO product_allocations (beneficiary_id, product_id, quantity_per_cycle, unit, effective_from, status) 
VALUES (1, 1, 20.00, 'kg', CURDATE(), 'active');
```

### 4. Generate Load Sheet

1. Go to **Load Sheet** page in the system
2. Click on **Beneficiary-Based Load Sheets** tab
3. Fill in the form:
   - Select Distribution Area
   - Select Distribution Date
   - (Optional) Enter Driver Name, Vehicle Number, Distributor
4. Click **Generate Load Sheet**

The system will:
- Calculate required quantities automatically
- Check stock availability
- Generate load sheet with unique number
- Create QR code and batch ID

### 5. Issue Load Sheet

1. Find the generated load sheet (status: "draft")
2. Review the products and quantities
3. Click **Issue Load Sheet** button

This will:
- Deduct stock from inventory
- Change status to "issued"
- Log stock movements

### 6. View Load Sheets

- View by date using the date picker
- Switch between "Beneficiary-Based" and "Order-Based" views
- Print/Export PDF using the Print button

## Status Flow

1. **draft** - Load sheet generated but not issued
2. **issued** - Stock deducted, ready for distribution
3. **in_transit** - Goods are in transit to distribution center
4. **distributed** - Distribution completed
5. **cancelled** - Load sheet cancelled

## Database Tables

- `distribution_areas` - Distribution centers/areas
- `beneficiaries` - People receiving rations
- `product_allocations` - What each beneficiary gets
- `load_sheets` - Generated load sheets
- `load_sheet_items` - Products in each load sheet
- `load_sheet_beneficiaries` - Beneficiaries in each load sheet
- `distribution_log` - Audit trail of distributions

## Features

- ✅ Automatic quantity calculation
- ✅ Stock availability checking
- ✅ Automatic stock deduction on issue
- ✅ Unique load sheet numbers
- ✅ QR code generation
- ✅ Batch ID tracking
- ✅ Multiple products per load sheet
- ✅ Multiple beneficiaries per load sheet
- ✅ Print/Export functionality
- ✅ Status tracking
- ✅ Audit logging

## API Functions

All helper functions are in `includes/loadsheet_functions.php`:

- `generateLoadSheet()` - Create a new load sheet
- `issueLoadSheet()` - Issue load sheet and deduct stock
- `calculateRequiredQuantities()` - Calculate needed quantities
- `checkStockAvailability()` - Check if stock is sufficient
- `generateLoadSheetNumber()` - Generate unique load sheet number
- `generateBatchId()` - Generate unique batch ID
- `getLoadSheetDetails()` - Get load sheet information

## Next Steps

To enhance the system, consider:

1. **QR Code Scanning**: Integrate QR code library for scanning during distribution
2. **Mobile App**: Create mobile app for field distribution tracking
3. **Reports**: Add load sheet reports and analytics
4. **Notifications**: Add email/SMS notifications when load sheets are issued
5. **Validation**: Add more validation rules and business logic
6. **Distribution Tracking**: Track actual distribution vs. issued quantities


