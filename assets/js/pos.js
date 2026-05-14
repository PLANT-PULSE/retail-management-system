(function () {
    const config = window.POS_CONFIG || {};
    const state = {
        cart: []
    };

    const barcodeInput = document.getElementById('barcode-input');
    const searchInput = document.getElementById('product-search');
    const resultsEl = document.getElementById('search-results');
    const cartItemsEl = document.getElementById('cart-items');
    const cartEmptyEl = document.getElementById('cart-empty');
    const discountInput = document.getElementById('discount-input');
    const amountPaidInput = document.getElementById('amount-paid');
    const paymentMethodEl = document.getElementById('payment-method');
    const customerSelect = document.getElementById('customer-select');
    const subtotalValue = document.getElementById('subtotal-value');
    const discountValue = document.getElementById('discount-value');
    const totalValue = document.getElementById('total-value');
    const changeValue = document.getElementById('change-value');
    const checkoutButton = document.getElementById('checkout-button');
    const checkoutMessage = document.getElementById('checkout-message');

    const formatCurrency = (value) => `${config.currencySymbol || 'GHS '}${Number(value || 0).toFixed(2)}`;

    const calculateTotals = () => {
        const subtotal = state.cart.reduce((sum, item) => sum + (item.price * item.quantity), 0);
        const discount = Math.min(Number(discountInput.value || 0), subtotal);
        const total = subtotal - discount;
        const amountPaid = Number(amountPaidInput.value || 0);
        const change = Math.max(0, amountPaid - total);

        subtotalValue.textContent = formatCurrency(subtotal);
        discountValue.textContent = formatCurrency(discount);
        totalValue.textContent = formatCurrency(total);
        changeValue.textContent = formatCurrency(change);

        return { subtotal, discount, total, amountPaid, change };
    };

    const renderCart = () => {
        cartItemsEl.innerHTML = '';

        if (state.cart.length === 0) {
            cartEmptyEl.style.display = 'block';
            calculateTotals();
            return;
        }

        cartEmptyEl.style.display = 'none';

        state.cart.forEach((item) => {
            const row = document.createElement('tr');
            row.innerHTML = `
                <td>
                    <strong>${item.name}</strong><br>
                    <span class="muted">${item.barcode}</span>
                </td>
                <td>${formatCurrency(item.price)}</td>
                <td>
                    <input type="number" min="1" max="${item.available}" value="${item.quantity}" data-action="update-qty" data-id="${item.id}">
                </td>
                <td>${formatCurrency(item.price * item.quantity)}</td>
                <td>
                    <button class="button button-danger" type="button" data-action="remove-item" data-id="${item.id}">Remove</button>
                </td>
            `;
            cartItemsEl.appendChild(row);
        });

        calculateTotals();
    };

    const showMessage = (message, isError = false) => {
        checkoutMessage.textContent = message;
        checkoutMessage.style.color = isError ? '#c53030' : '#2f855a';
    };

    const addToCart = (product) => {
        const available = Number(product.quantity);
        const existing = state.cart.find((item) => item.id === Number(product.id));

        if (existing) {
            if (existing.quantity >= available) {
                showMessage('No more stock available for that product.', true);
                return;
            }

            existing.quantity += 1;
        } else {
            state.cart.push({
                id: Number(product.id),
                name: product.name,
                barcode: product.barcode,
                price: Number(product.selling_price),
                quantity: 1,
                available
            });
        }

        showMessage(`${product.name} added to cart.`);
        renderCart();
    };

    const renderSearchResults = (products) => {
        resultsEl.innerHTML = '';

        if (!products.length) {
            resultsEl.innerHTML = '<div class="empty-state">No matching products found.</div>';
            return;
        }

        products.forEach((product) => {
            const item = document.createElement('div');
            item.className = 'search-item';
            item.innerHTML = `
                <div>
                    <strong>${product.name}</strong>
                    <p class="muted">${product.category_name || 'Uncategorized'} | ${product.barcode}</p>
                    <p>Stock: ${product.quantity}</p>
                </div>
                <div class="text-right">
                    <p><strong>${formatCurrency(product.selling_price)}</strong></p>
                    <button class="button button-primary" type="button" data-action="add-product" data-id="${product.id}">Add</button>
                </div>
            `;
            item.dataset.product = JSON.stringify(product);
            resultsEl.appendChild(item);
        });
    };

    const fetchProducts = async (term, preferBarcode = false) => {
        if (!term.trim()) {
            resultsEl.innerHTML = '<div class="empty-state">Search results will appear here.</div>';
            return;
        }

        resultsEl.innerHTML = '<div class="empty-state">Searching...</div>';

        try {
            const response = await fetch(`${config.productsApi}?q=${encodeURIComponent(term)}`);
            const products = await response.json();

            if (!Array.isArray(products)) {
                throw new Error('Unexpected search response.');
            }

            if (preferBarcode) {
                const exactMatch = products.find((product) => product.barcode === term.trim());
                if (exactMatch) {
                    addToCart(exactMatch);
                    barcodeInput.value = '';
                    resultsEl.innerHTML = '<div class="empty-state">Product scanned and added to cart.</div>';
                    return;
                }
            }

            renderSearchResults(products);
        } catch (error) {
            resultsEl.innerHTML = '<div class="empty-state">Unable to load products.</div>';
        }
    };

    let searchTimer = null;
    let barcodeTimer = null;
    let barcodeRequestInFlight = false;
    const minimumBarcodeLength = 4;

    const resetBarcodeInput = () => {
        if (!barcodeInput) {
            return;
        }

        barcodeInput.value = '';
        if (barcodeTimer) {
            window.clearTimeout(barcodeTimer);
            barcodeTimer = null;
        }
    };

    const processBarcodeInput = async (barcode) => {
        const normalizedBarcode = barcode.trim();
        if (!normalizedBarcode || barcodeRequestInFlight) {
            return;
        }

        barcodeRequestInFlight = true;

        try {
            const response = await fetch(`${config.productsApi}?q=${encodeURIComponent(normalizedBarcode)}`);
            const products = await response.json();

            if (!Array.isArray(products)) {
                throw new Error('Unexpected barcode lookup response.');
            }

            const exactMatch = products.find((product) => product.barcode === normalizedBarcode);

            if (exactMatch) {
                addToCart(exactMatch);
                showMessage(`OK: ${exactMatch.name} added to cart.`);
                resetBarcodeInput();
                resultsEl.innerHTML = '<div class="empty-state">Ready to scan next product...</div>';
                barcodeInput.focus();
            } else {
                renderSearchResults(products);
                showMessage('No exact barcode match. Select from results or scan another product.', true);
            }
        } catch (error) {
            showMessage('Error processing barcode. Try again.', true);
        } finally {
            barcodeRequestInFlight = false;
        }
    };

    if (searchInput) {
        searchInput.addEventListener('input', () => {
            clearTimeout(searchTimer);
            const term = searchInput.value;
            searchTimer = window.setTimeout(() => {
                fetchProducts(term);
            }, 250);
        });
    }

    if (barcodeInput) {
        barcodeInput.focus();

        barcodeInput.addEventListener('input', () => {
            clearTimeout(barcodeTimer);
            const barcode = barcodeInput.value.trim();

            if (barcode.length >= minimumBarcodeLength) {
                barcodeTimer = window.setTimeout(() => {
                    processBarcodeInput(barcode);
                }, 250);
            }
        });

        barcodeInput.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') {
                event.preventDefault();
                clearTimeout(barcodeTimer);
                const barcode = barcodeInput.value.trim();
                if (barcode) {
                    processBarcodeInput(barcode);
                }
            }
        });
    }

    resultsEl.addEventListener('click', (event) => {
        const button = event.target.closest('[data-action="add-product"]');
        if (!button) {
            return;
        }

        const card = button.closest('.search-item');
        const product = JSON.parse(card.dataset.product || '{}');
        addToCart(product);
    });

    cartItemsEl.addEventListener('input', (event) => {
        const input = event.target.closest('[data-action="update-qty"]');
        if (!input) {
            return;
        }

        const item = state.cart.find((entry) => entry.id === Number(input.dataset.id));
        if (!item) {
            return;
        }

        const requested = Number(input.value || 1);
        item.quantity = Math.min(item.available, Math.max(1, requested));
        renderCart();
    });

    cartItemsEl.addEventListener('click', (event) => {
        const button = event.target.closest('[data-action="remove-item"]');
        if (!button) {
            return;
        }

        state.cart = state.cart.filter((item) => item.id !== Number(button.dataset.id));
        renderCart();
    });

    [discountInput, amountPaidInput].forEach((input) => {
        input.addEventListener('input', calculateTotals);
    });

    checkoutButton.addEventListener('click', async () => {
        if (!state.cart.length) {
            showMessage('Cart is empty.', true);
            return;
        }

        const totals = calculateTotals();
        if (totals.amountPaid < totals.total) {
            showMessage('Amount paid must be at least the cart total.', true);
            return;
        }

        checkoutButton.disabled = true;
        showMessage('Saving sale...');

        try {
            const response = await fetch(config.checkoutApi, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    customer_id: customerSelect.value || null,
                    discount: totals.discount,
                    amount_paid: totals.amountPaid,
                    payment_method: paymentMethodEl.value,
                    items: state.cart.map((item) => ({
                        id: item.id,
                        quantity: item.quantity
                    }))
                })
            });

            const data = await response.json();
            if (!response.ok || !data.success) {
                throw new Error(data.message || 'Unable to save sale.');
            }

            showMessage(`${data.message} Opened receipt in a new tab.`);
            state.cart = [];
            discountInput.value = '0';
            amountPaidInput.value = '0';
            renderCart();

            if (data.receipt_url) {
                window.open(data.receipt_url, '_blank');
            }
        } catch (error) {
            showMessage(error.message || 'Unable to complete sale.', true);
        } finally {
            checkoutButton.disabled = false;
        }
    });

    renderCart();
})();
