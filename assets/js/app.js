document.addEventListener('DOMContentLoaded', () => {
    const sidebarButton = document.querySelector('[data-toggle-sidebar]');
    const sidebar = document.getElementById('sidebar');

    if (sidebarButton && sidebar) {
        sidebarButton.addEventListener('click', () => {
            sidebar.classList.toggle('open');
        });
    }

    const flash = document.querySelector('[data-flash-message]');
    if (flash) {
        setTimeout(() => flash.remove(), 4500);
    }

    const barcodeButtons = document.querySelectorAll('[data-generate-barcode]');
    barcodeButtons.forEach((button) => {
        button.addEventListener('click', () => {
            const selector = button.dataset.target;
            const target = selector ? document.querySelector(selector) : null;
            if (!target) {
                return;
            }

            const stamp = `${Date.now()}`.slice(-8);
            const random = `${Math.floor(Math.random() * 10000)}`.padStart(4, '0');
            target.value = `${stamp}${random}`;
        });
    });
});
