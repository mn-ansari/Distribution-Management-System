# 🏢 Distribution Management System (HAN Enterprises)

A comprehensive **web-based distribution and inventory management platform** designed for wholesale/retail distribution operations. Built with PHP, MySQL, and modern frontend technologies featuring a dark glassmorphism UI theme.

## Features

### 1. Authentication Module
- Secure admin/employee login system
- PHP session-based authentication
- Role-based access control (Admin, Employee)
- Password hashing for security

### 2. Product Management
- Add, edit, and delete products
- Product details: name, category, SKU, purchase price, sale price
- Search and filter products
- Automatic stock tracking

### 3. Inventory Management
- Real-time stock tracking
- Low stock threshold per product
- Low stock alerts on dashboard
- Stock movement history
- Manual stock adjustments

### 4. Employee Management
- Add, update, and delete employees
- Assign roles and status
- Track employee deliveries and sales
- Employee performance reports

### 5. Order Management
- Create new orders manually
- Order status tracking (Pending, Delivered, Cancelled)
- View all orders with filters
- Update order status
- Order details view

### 6. Delivery Management
- Assign orders to delivery staff
- Track delivery status (Assigned, In Transit, Delivered, Failed)
- Delivery history per employee
- Route management

### 7. Automatic Load Sheet Generation
- Generate daily load sheets automatically
- Group by route and delivery person
- Product summary per route
- Print/Export functionality

### 8. Sales Management
- Automatic sales recording when order is delivered
- Daily, weekly, monthly sales reports
- Product-wise and employee-wise sales summary
- Sales trend charts

### 9. Reports Module
- Sales reports with date range
- Inventory reports
- Employee performance reports
- Export all reports to PDF (using browser print-to-PDF)

### 10. Dashboard
- Total products count
- Total employees count
- Today's sales
- Pending orders count
- Low stock alerts
- Sales trend charts (last 7 days)
- Recent orders list

## Technology Stack

- **Backend:** PHP (Procedural)
- **Database:** MySQL
- **Frontend:** HTML5, CSS3, Vanilla JavaScript
- **Charts:** Chart.js (CDN)
- **No Frameworks:** Pure vanilla implementation

## Installation Instructions

### Prerequisites
- XAMPP, WAMP, or any PHP/MySQL server
- PHP 7.4 or higher
- MySQL 5.7 or higher
- Web browser (Chrome, Firefox, Edge, etc.)

### Step 1: Setup Server
1. Install XAMPP or WAMP
2. Start Apache and MySQL services

### Step 2: Database Setup
1. Open phpMyAdmin (http://localhost/phpmyadmin)
2. Create a new database named `dms_db`
3. Import the database schema:
   - Go to the `database` folder
   - Open `schema.sql` in phpMyAdmin
   - Click "Import" or execute the SQL file
4. Import sample data (optional):
   - Open `sample_data.sql` in phpMyAdmin
   - Click "Import" or execute the SQL file
5. **Important:** Update password hashes:
   - Run `php setup_passwords.php` from command line (optional)
   - Or manually update passwords after first login
   - Default passwords are: `admin123` (admin) and `employee123` (employees)

### Step 3: Configure Database
1. Open `config/config.php`
2. Update database credentials if needed:
   ```php
   define('DB_HOST', 'localhost');
   define('DB_USER', 'root');
   define('DB_PASS', '');
   define('DB_NAME', 'dms_db');
   ```

### Step 4: Deploy Files
1. Copy the entire project folder to your web server directory:
   - **XAMPP:** `C:\xampp\htdocs\`
   - **WAMP:** `C:\wamp64\www\`
2. Rename the folder to `dms` (or keep as is)

### Step 5: Access the System
1. Open your web browser
2. Navigate to:
   - **XAMPP:** `http://localhost/dms/`
   - **WAMP:** `http://localhost/dms/`
3. Login with default credentials:
   - **Username:** `admin`
   - **Password:** `admin123`

## Default Login Credentials

### Admin
- **Username:** admin
- **Password:** admin123

### Employees (Sample Data)
- **Username:** emp1, emp2, emp3
- **Password:** employee123

**Note:** Change default passwords after first login for security.

## Project Structure

```
distributed-management-system/
├── assets/
│   ├── css/
│   │   └── style.css          # Main stylesheet
│   ├── js/
│   │   └── main.js            # Main JavaScript file
│   └── images/                # Image assets
├── config/
│   └── config.php             # Configuration and database connection
├── database/
│   ├── schema.sql             # Database schema
│   └── sample_data.sql        # Sample data
├── includes/
│   ├── header.php             # Header/navigation
│   ├── footer.php             # Footer
│   └── logout.php             # Logout handler
├── pages/
│   ├── dashboard.php          # Dashboard
│   ├── products.php           # Products listing
│   ├── product_form.php       # Add/Edit product
│   ├── inventory.php          # Inventory management
│   ├── orders.php             # Orders listing
│   ├── order_form.php         # Create order
│   ├── order_view.php         # View order details
│   ├── deliveries.php         # Deliveries management
│   ├── loadsheet.php          # Load sheet generation
│   ├── sales.php              # Sales records
│   ├── reports.php            # Reports
│   ├── employees.php          # Employees listing
│   └── employee_form.php      # Add/Edit employee
├── reports/
│   └── export_pdf.php         # PDF export handler
├── index.php                  # Login page
└── README.md                  # This file
```

## Database Schema

The system uses the following main tables:
- `users` - Admin and employee accounts
- `categories` - Product categories
- `products` - Product information
- `orders` - Customer orders
- `order_items` - Order line items
- `deliveries` - Delivery assignments
- `sales` - Sales records (auto-generated)
- `stock_movements` - Inventory movement history

## Key Features Explained

### Automatic Sales Recording
When a delivery is marked as "Delivered":
1. Order status is updated to "Delivered"
2. Sales records are automatically created
3. Product stock is automatically reduced
4. Stock movements are recorded

### Low Stock Alerts
Products with stock quantity ≤ low stock threshold are:
- Highlighted on the dashboard
- Shown in the inventory page
- Listed in reports

### Load Sheet Generation
- Automatically groups pending deliveries by date
- Organizes by route and delivery person
- Shows product summary per route
- Includes all delivery details

## Security Features

- Password hashing using PHP `password_hash()`
- SQL injection prevention using prepared statements
- XSS prevention using `htmlspecialchars()`
- Session-based authentication
- Role-based access control

## Browser Compatibility

- Chrome (recommended)
- Firefox
- Edge
- Safari
- Opera

## Troubleshooting

### Database Connection Error
- Check if MySQL service is running
- Verify database credentials in `config/config.php`
- Ensure database `dms_db` exists

### Login Not Working
- Check if sample data is imported
- Verify password: `admin123` (for admin)
- Check PHP session settings

### Pages Not Loading
- Check Apache service is running
- Verify file permissions
- Check PHP error logs

### Charts Not Displaying
- Ensure internet connection (Chart.js from CDN)
- Check browser console for errors

## Customization

### Change Site Name
Edit `config/config.php`:
```php
define('SITE_NAME', 'Your Company Name');
```

### Change Timezone
Edit `config/config.php`:
```php
date_default_timezone_set('Your/Timezone');
```

### Modify Low Stock Threshold
Edit product settings in the product form or inventory page.

## Future Enhancements (Optional)

- Email notifications for low stock
- Barcode scanning support
- Mobile app integration
- Advanced analytics
- Multi-warehouse support
- Customer management module

## Support

For issues or questions:
1. Check the troubleshooting section
2. Review PHP error logs
3. Verify database connection
4. Check file permissions

## License

This project is provided as-is for educational and commercial use.

## Version

**Version:** 1.0.0  
**Last Updated:** 2024

---

**Note:** This system uses browser print-to-PDF functionality. For production environments requiring server-side PDF generation, consider integrating libraries like TCPDF or FPDF.

