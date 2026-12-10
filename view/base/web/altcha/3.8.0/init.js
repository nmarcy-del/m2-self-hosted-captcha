import './altcha.js';
globalThis.$altcha.algorithms.set('PBKDF2/SHA-256', () =>
    new Worker(new URL('./pbkdf2.js', import.meta.url), { type: 'module' }));

const magentoWidget = 'altcha-widget[id^="del001-altcha-"][auto="onsubmit"]';

document.addEventListener('expired', (event) => {
    const widget = event.target;
    if (widget.matches?.(magentoWidget) && widget.getState() === 'expired') {
        // Clear the form payload while retaining the widget's expiry message.
        widget.reset('expired');
    }
}, true);

document.addEventListener('submit', (event) => {
    const widget = event.target.querySelector(magentoWidget);
    if (widget?.getState() === 'expired') {
        // Let ALTCHA's form listener start verification before Magento submits.
        widget.reset();
    }
}, true);
