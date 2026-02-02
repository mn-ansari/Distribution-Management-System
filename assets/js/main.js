/**
 * Main JavaScript File
 * Distribution Management System
 */

// Initialize on DOM load
document.addEventListener('DOMContentLoaded', function() {
    initModals();
    initConfirmDialogs();
    initSearch();
});

/**
 * Modal Functions
 */
function initModals() {
    // Close modal on outside click
    document.addEventListener('click', function(e) {
        if (e.target.classList.contains('modal')) {
            closeModal(e.target);
        }
    });
    
    // Close modal on ESC key
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            const modals = document.querySelectorAll('.modal.active');
            modals.forEach(modal => closeModal(modal));
        }
    });
}

function openModal(modalId) {
    const modal = document.getElementById(modalId);
    if (modal) {
        modal.classList.add('active');
        document.body.style.overflow = 'hidden';
    }
}

function closeModal(modal) {
    if (typeof modal === 'string') {
        modal = document.getElementById(modal);
    }
    if (modal) {
        modal.classList.remove('active');
        document.body.style.overflow = '';
    }
}

/**
 * Confirm Dialog
 */
function initConfirmDialogs() {
    window.confirmAction = function(message, url) {
        if (confirm(message)) {
            window.location.href = url;
        }
    };
}

/**
 * Search Functionality
 */
function initSearch() {
    const searchInputs = document.querySelectorAll('.search-input');
    searchInputs.forEach(input => {
        input.addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase();
            const table = this.closest('.card').querySelector('table');
            
            if (table) {
                const rows = table.querySelectorAll('tbody tr');
                rows.forEach(row => {
                    const text = row.textContent.toLowerCase();
                    row.style.display = text.includes(searchTerm) ? '' : 'none';
                });
            }
        });
    });
}

/**
 * Format Currency
 */
function formatCurrency(amount) {
    return 'Rs ' + parseFloat(amount).toLocaleString('en-IN', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

/**
 * Format Date
 */
function formatDate(dateString) {
    const date = new Date(dateString);
    return date.toLocaleDateString('en-IN', {
        day: '2-digit',
        month: 'short',
        year: 'numeric'
    });
}

/**
 * Show Alert
 */
function showAlert(message, type = 'info') {
    const alert = document.createElement('div');
    alert.className = `alert alert-${type}`;
    alert.textContent = message;
    
    const container = document.querySelector('.content-area');
    if (container) {
        container.insertBefore(alert, container.firstChild);
        
        setTimeout(() => {
            alert.remove();
        }, 5000);
    }
}

/**
 * Validate Form
 */
function validateForm(formId) {
    const form = document.getElementById(formId);
    if (!form) return false;
    
    const requiredFields = form.querySelectorAll('[required]');
    let isValid = true;
    
    requiredFields.forEach(field => {
        if (!field.value.trim()) {
            isValid = false;
            field.style.borderColor = '#ef4444';
        } else {
            field.style.borderColor = '';
        }
    });
    
    return isValid;
}

/**
 * Calculate Total
 */
function calculateTotal() {
    const rows = document.querySelectorAll('.order-item-row');
    let total = 0;
    
    rows.forEach(row => {
        const quantity = parseFloat(row.querySelector('.item-quantity').value) || 0;
        const price = parseFloat(row.querySelector('.item-price').value) || 0;
        const subtotal = quantity * price;
        
        row.querySelector('.item-subtotal').textContent = formatCurrency(subtotal);
        total += subtotal;
    });
    
    document.getElementById('order-total').textContent = formatCurrency(total);
    document.getElementById('order-total-input').value = total.toFixed(2);
}

/**
 * Add Order Item Row
 */
function addOrderItemRow() {
    const tbody = document.querySelector('#order-items-table tbody');
    const row = document.createElement('tr');
    row.className = 'order-item-row';
    
    row.innerHTML = `
        <td>
            <select name="product_id[]" class="item-product" required onchange="updateItemPrice(this)">
                <option value="">Select Product</option>
                ${getProductOptions()}
            </select>
        </td>
        <td>
            <input type="number" name="quantity[]" class="item-quantity" min="1" value="1" required onchange="calculateTotal()">
        </td>
        <td>
            <input type="number" name="unit_price[]" class="item-price" step="0.01" required onchange="calculateTotal()">
        </td>
        <td class="item-subtotal">Rs 0.00</td>
        <td>
            <button type="button" class="btn btn-sm btn-danger" onclick="removeOrderItemRow(this)">Remove</button>
        </td>
    `;
    
    tbody.appendChild(row);
}

function removeOrderItemRow(btn) {
    btn.closest('tr').remove();
    calculateTotal();
}

function updateItemPrice(select) {
    const row = select.closest('tr');
    const priceInput = row.querySelector('.item-price');
    const selectedOption = select.options[select.selectedIndex];
    
    if (selectedOption.dataset.price) {
        priceInput.value = selectedOption.dataset.price;
        calculateTotal();
    }
}

function getProductOptions() {
    // This would be populated from server-side data
    return '';
}

/**
 * Auto-fetch Product Details (including packing_details)
 * Called when user selects a product in the bill form
 */
function fetchProductDetails(productId, callback) {
    if (!productId) {
        if (callback) callback(null);
        return;
    }

    fetch('../api/get_product_details.php?product_id=' + productId)
        .then(response => response.json())
        .then(data => {
            if (data.success && data.data) {
                if (callback) callback(data.data);
            } else {
                console.error('Error fetching product details:', data.error);
                if (callback) callback(null);
            }
        })
        .catch(error => {
            console.error('Fetch error:', error);
            if (callback) callback(null);
        });
}

/**
 * Update packing field when product is selected
 */
function updatePackingField(selectElement) {
    const row = selectElement.closest('tr');
    if (!row) return;

    const packingField = row.querySelector('.item-packing');
    const productId = selectElement.value;

    if (!productId || !packingField) return;

    fetchProductDetails(productId, function(product) {
        if (product) {
            packingField.value = product.packing_details || '';
            packingField.placeholder = product.packing_details ? '' : 'No packing details available';
        } else {
            packingField.value = '';
            packingField.placeholder = 'Unable to fetch packing details';
        }
    });
}

