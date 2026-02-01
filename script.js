const menuOpenButton = document.querySelector("#menu-open-button");
const menuCloseButton = document.querySelector("#menu-close-button");
const navMenu = document.querySelector(".nav-menu");

// Logika Navbar Mobile
if (menuOpenButton && menuCloseButton) {
    menuOpenButton.addEventListener("click", () => {
        document.body.classList.add("show-mobile-menu");
    });

    menuCloseButton.addEventListener("click", () => {
        document.body.classList.remove("show-mobile-menu");
    });
}

// Logika Modal Kontak
const contactModal = document.getElementById("contact-modal");
const contactLinkNavbar = document.getElementById("contact-link");
const contactBtnHero = document.getElementById("contact-btn-hero");
const modalCloseBtn = document.querySelector(".modal-close-btn");

function openContactModal(e) {
    if (e) e.preventDefault();
    if (contactModal) {
        contactModal.style.display = "block";
        document.body.style.overflow = "hidden";
    }
}

function closeContactModal() {
    if (contactModal) {
        contactModal.style.display = "none";
        document.body.style.overflow = "auto";
    }
}

if (contactLinkNavbar) {
    contactLinkNavbar.addEventListener("click", openContactModal);
}
if (contactBtnHero) {
    contactBtnHero.addEventListener("click", openContactModal);
}

if (modalCloseBtn) {
    modalCloseBtn.addEventListener("click", closeContactModal);
}

window.addEventListener("click", function(event) {
    if (event.target == contactModal) {
        closeContactModal();
    }
});

document.querySelectorAll('.nav-menu a[href^="#"]').forEach(anchor => {
    anchor.addEventListener('click', function (e) {
        if (navMenu && (navMenu.classList.contains('active') || document.body.classList.contains('show-mobile-menu'))) {
            document.body.classList.remove("show-mobile-menu");
        }
    });
});


// ====================================
// LOGIKA ORDER QUANTITY (DASHBOARD PELANGGAN)
// ====================================

function formatRupiah(number) {
    return number.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ".");
}

function updateOrderSummary() {
    let grandTotal = 0;
    let totalItems = 0;
    let itemDetailsHTML = '';
    let itemsFound = false;

    document.querySelectorAll('.menu-item-customer').forEach(item => {
        const menuId = item.dataset.id;
        const menuName = item.dataset.name;
        const inputHidden = document.getElementById(`input-qty-${menuId}`);
        
        if (!inputHidden) return; 

        const quantity = parseInt(inputHidden.value);
        const price = parseInt(item.dataset.price);

        if (quantity > 0) {
            itemsFound = true;
            const subtotal = quantity * price;
            grandTotal += subtotal;
            totalItems += quantity;

            itemDetailsHTML += `
                <div class="summary-item-detail">
                    <span>${quantity}x ${menuName}</span>
                    <span class="item-subtotal">Rp ${formatRupiah(subtotal)}</span>
                </div>
            `;
        }
    });

    const totalItemDisplay = document.getElementById('total-item');
    const grandTotalDisplay = document.getElementById('grand-total');
    const hiddenTotalHarga = document.getElementById('hidden-total-harga');
    const itemDetailsList = document.getElementById('item-details-list');
    const confirmOrderBtn = document.getElementById('confirm-order-btn');
    
    if (itemDetailsList) {
        if (itemsFound) {
            itemDetailsList.innerHTML = itemDetailsHTML;
            if (confirmOrderBtn) confirmOrderBtn.disabled = false;
        } else {
            itemDetailsList.innerHTML = '<p class="placeholder-text">Belum ada item dipilih.</p>';
            if (confirmOrderBtn) confirmOrderBtn.disabled = true;
        }
    }

    if (totalItemDisplay) totalItemDisplay.textContent = totalItems;
    if (grandTotalDisplay) grandTotalDisplay.textContent = 'Rp ' + formatRupiah(grandTotal);
    if (hiddenTotalHarga) hiddenTotalHarga.value = grandTotal;
}

document.querySelectorAll('.quantity-control').forEach(control => {
    const minusBtn = control.querySelector('.minus-btn');
    const plusBtn = control.querySelector('.plus-btn');
    
    if (!plusBtn) return; 
    
    const menuId = plusBtn.dataset.id;
    const display = document.getElementById(`qty-display-${menuId}`);
    const inputHidden = document.getElementById(`input-qty-${menuId}`);
    
    if (!minusBtn || !plusBtn) return; 

    minusBtn.addEventListener('click', () => {
        let currentQuantity = parseInt(inputHidden.value);
        if (currentQuantity > 0) {
            currentQuantity--;
            inputHidden.value = currentQuantity;
            display.textContent = currentQuantity;
            updateOrderSummary();
        }
    });

    plusBtn.addEventListener('click', () => {
        let currentQuantity = parseInt(inputHidden.value);
        currentQuantity++;
        inputHidden.value = currentQuantity;
        display.textContent = currentQuantity;
        updateOrderSummary();
    });
});

// ====================================
// LOGIKA SUBMIT DAN MODAL PELANGGAN
// ====================================
const confirmOrderBtn = document.getElementById('confirm-order-btn');
const submitOrderForm = document.getElementById('submit-order-form');
const qrisModal = document.getElementById("qris-modal");
const tunaiModal = document.getElementById("tunai-modal");

if (confirmOrderBtn) {
    confirmOrderBtn.addEventListener('click', function() {
        const grandTotal = document.getElementById('grand-total').textContent;
        const totalItems = document.getElementById('total-item').textContent;

        if (parseInt(totalItems) === 0) {
            alert("Mohon pilih minimal 1 item pesanan.");
            return;
        }

        const confirmation = confirm(`Apakah pesanan sudah sesuai? Total ${totalItems} item (${grandTotal}).`);

        if (confirmation) {
            submitOrderForm.click();
        }
    });
}


// Panggil sekali saat load untuk inisialisasi
if (document.getElementById('order-form')) {
    updateOrderSummary();
    
    // Logika Modal QRIS
    if (qrisModal && typeof showQrisModal !== 'undefined' && showQrisModal === true) {
        qrisModal.style.display = "block";
        document.body.style.overflow = "hidden";
    }

    // Logika Modal Tunai
    if (tunaiModal && typeof showTunaiModal !== 'undefined' && showTunaiModal === true) {
        tunaiModal.style.display = "block";
        document.body.style.overflow = "hidden";
    }
}

// ====================================
// LOGIKA MASS ACTION (DASHBOARD KASIR)
// ====================================

const selectAll = document.getElementById('select-all');
const checkboxes = document.querySelectorAll('.order-checkbox');
const kasirForm = document.getElementById('kasir-form');
const actionTypeSelect = document.getElementById('action-type-select');
const massActionSubmit = document.getElementById('mass-action-submit');

if (selectAll) {
    selectAll.addEventListener('change', function() {
        checkboxes.forEach(checkbox => {
            checkbox.checked = this.checked;
        });
    });
}

// Single Action Confirmation
document.querySelectorAll('.action-btn').forEach(button => {
    button.addEventListener('click', function() {
        const action = this.dataset.action;
        const orderId = this.dataset.id;
        let actionText = action === 'pay' ? 'DIBAYAR' : 'DIBATALKAN';
        
        const confirmMsg = `Apakah Anda yakin ingin menandai pesanan ORD-${orderId} sebagai ${actionText}?`;
        
        if (confirm(confirmMsg)) {
            // Redirect ke PHP untuk eksekusi
            window.location.href = `kasir.php?action=${action}&order_id=${orderId}`;
        }
    });
});

// Mass Action Confirmation
if (massActionSubmit) {
    massActionSubmit.addEventListener('click', function() {
        const action = actionTypeSelect.value;
        const selectedCount = document.querySelectorAll('.order-checkbox:checked').length;
        
        if (selectedCount === 0) {
            alert("Mohon pilih minimal satu pesanan.");
            return;
        }
        
        if (action === "") {
            alert("Mohon pilih jenis aksi massal (Dibayar/Batalkan).");
            return;
        }

        const actionText = action === 'pay' ? 'DIBAYAR' : 'DIBATALKAN';
        const confirmMsg = `Apakah Anda yakin ingin menandai ${selectedCount} pesanan sebagai ${actionText}?`;

        if (confirm(confirmMsg)) {
            // Submit form untuk mass action
            kasirForm.submit();
        }
    });
}