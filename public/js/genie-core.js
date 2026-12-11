// Safe HTML Escaper for Dynamic DOM Interpolation
window.escapeHtml = function(val) {
    if (val === null || val === undefined) return '';
    return String(val)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
};

// Currency Formatter with Tabular Numbers
window.formatCurrency = function(amount, currency = 'IDR') {
    const num = Number(amount) || 0;
    return (currency === 'IDR' ? 'Rp ' : (currency + ' ')) + num.toLocaleString('id-ID');
};

// Universal Client-Side Table Sorting Helper (Alpine.js DOM In-Place, Zero-Reload)
function coocaTableSort(defaultCol = null, defaultAsc = true) {
    return {
        sortCol: defaultCol,
        sortAsc: defaultAsc,
        sortBy(colIndex, type = 'string', event = null) {
            if (this.sortCol === colIndex) {
                this.sortAsc = !this.sortAsc;
            } else {
                this.sortCol = colIndex;
                this.sortAsc = true;
            }

            const el = (event && (event.currentTarget || event.target)) || this.$el;
            const table = (el && el.closest ? el.closest('table') : null)
                || (this.$root && (this.$root.tagName === 'TABLE' ? this.$root : this.$root.querySelector('table')))
                || (this.$el && (this.$el.tagName === 'TABLE' ? this.$el : this.$el.querySelector('table')));
            if (!table) return;
            const tbody = table.querySelector('tbody');
            if (!tbody) return;

            const rows = Array.from(tbody.children).filter(r =>
                r.tagName === 'TR' &&
                !r.hasAttribute('data-empty-row') &&
                !r.classList.contains('no-sort')
            );
            if (rows.length <= 1) return;

            const multiplier = this.sortAsc ? 1 : -1;

            const parseSortNumber = (val) => {
                if (typeof val === 'number') return val;
                let s = String(val).trim().replace(/[^0-9.,-]/g, '');
                if (!s || s === '-') return 0;
                if (s.indexOf('.') !== -1 && s.indexOf(',') !== -1) {
                    s = s.replace(/\./g, '').replace(',', '.');
                } else if (s.indexOf('.') !== -1 && s.indexOf(',') === -1) {
                    if ((s.match(/\./g) || []).length > 1 || /\.\d{3}$/.test(s)) {
                        s = s.replace(/\./g, '');
                    }
                }
                const num = parseFloat(s);
                return isNaN(num) ? 0 : num;
            };

            const getCellVal = (row, idx) => {
                const cells = Array.from(row.children).filter(c => c.tagName === 'TD' || c.tagName === 'TH');
                const cell = cells[idx];
                if (!cell) return '';
                const attr = cell.getAttribute('data-sort-value');
                if (attr !== null && attr !== undefined) return attr.trim();
                return (cell.innerText || cell.textContent || '').trim();
            };

            rows.sort((a, b) => {
                const valA = getCellVal(a, colIndex);
                const valB = getCellVal(b, colIndex);

                if (type === 'number') {
                    return (parseSortNumber(valA) - parseSortNumber(valB)) * multiplier;
                }
                return String(valA).localeCompare(String(valB), undefined, { numeric: true, sensitivity: 'base' }) * multiplier;
            });

            rows.forEach(row => tbody.appendChild(row));
        }
    };
}
window.coocaTableSort = coocaTableSort;

document.addEventListener('alpine:init', () => {
    if (window.Alpine) {
        window.Alpine.data('coocaTableSort', coocaTableSort);
    }
});

// Initialize Lucide Icons on DOM & Alpine Ready
document.addEventListener('DOMContentLoaded', () => {
    if (window.lucide) {
        window.lucide.createIcons();
    }
});
document.addEventListener('alpine:initialized', () => {
    if (window.lucide) {
        window.lucide.createIcons();
    }
});

// ==============================================================
// SWEETALERT2 GLOBAL ENTERPRISE ENGINE (APPLE HIG THEMED)
// ==============================================================
const nativeAlert = typeof window.alert === 'function' ? window.alert.bind(window) : null;

function getSwal() {
    return typeof window.Swal !== 'undefined' ? window.Swal : null;
}

function getSwalToast() {
    const swal = getSwal();
    if (!swal) return null;
    if (!window.__genieSwalToast) {
        window.__genieSwalToast = swal.mixin({
            toast: true,
            position: 'top-end',
            showConfirmButton: false,
            timer: 3500,
            timerProgressBar: true,
            didOpen: (toast) => {
                toast.onmouseenter = swal.stopTimer;
                toast.onmouseleave = swal.resumeTimer;
            }
        });
    }
    return window.__genieSwalToast;
}

window.SwalToast = {
    fire: function(options) {
        const toast = getSwalToast();
        return toast ? toast.fire(options) : Promise.resolve();
    }
};

window.showToast = function(message, icon = 'success') {
    return window.SwalToast.fire({
        icon: icon,
        title: message
    });
};

window.showSuccess = function(message, title = 'Berhasil') {
    const swal = getSwal();
    if (!swal) return Promise.resolve();
    return swal.fire({
        icon: 'success',
        title: title,
        text: message,
        confirmButtonColor: '#0284c7',
        confirmButtonText: 'Tutup'
    });
};

window.showError = function(message, title = 'Terjadi Kesalahan') {
    const swal = getSwal();
    if (!swal) return Promise.resolve();
    return swal.fire({
        icon: 'error',
        title: title,
        text: message,
        confirmButtonColor: '#0284c7',
        confirmButtonText: 'Tutup'
    });
};

window.showWarning = function(message, title = 'Perhatian') {
    const swal = getSwal();
    if (!swal) return Promise.resolve();
    return swal.fire({
        icon: 'warning',
        title: title,
        text: message,
        confirmButtonColor: '#0284c7',
        confirmButtonText: 'Mengerti'
    });
};

window.showInfo = function(message, title = 'Informasi') {
    const swal = getSwal();
    if (!swal) return Promise.resolve();
    return swal.fire({
        icon: 'info',
        title: title,
        text: message,
        confirmButtonColor: '#0284c7',
        confirmButtonText: 'Tutup'
    });
};

// Universal Confirm Handler with SweetAlert2
window.confirmSweetAlert = function(event, message, options = {}) {
    if (event && typeof event.preventDefault === 'function') {
        event.preventDefault();
        if (typeof event.stopPropagation === 'function') {
            event.stopPropagation();
        }
    }
    const rawCurrent = event && event.currentTarget && typeof event.currentTarget.closest === 'function' ? event.currentTarget : null;
    const rawTarget = event && event.target && typeof event.target.closest === 'function'
        ? event.target
        : (event && typeof event.closest === 'function' ? event : null);
    const elementTarget = rawCurrent || rawTarget;
    const form = (event && event.target && event.target.tagName === 'FORM')
        ? event.target
        : (elementTarget ? (elementTarget.tagName === 'FORM' ? elementTarget : elementTarget.closest('form')) : null);
    const target = elementTarget || form;
    const formAction = form && typeof form.getAttribute === 'function' ? String(form.getAttribute('action') || '') : '';
    const isDanger = options.isDanger || (form && (form.querySelector('input[name="_method"][value="DELETE"]') || formAction.includes('destroy') || formAction.includes('delete') || formAction.includes('revoke') || formAction.includes('reset')));

    function executeConfirm() {
        if (typeof options.onConfirm === 'function') {
            options.onConfirm();
        } else if (form) {
            form.dataset.swalBypass = 'true';
            form.dataset.submitting = 'true';
            form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach((b) => {
                b.disabled = true;
                b.classList.add('opacity-60', 'cursor-wait');
            });
            form.submit();
        } else if (target && target.tagName === 'A' && target.href) {
            window.location.href = target.href;
        }
    }

    const swal = getSwal();
    if (!swal) {
        if (typeof window.confirm === 'function' && window.confirm(message)) {
            executeConfirm();
        }
        return false;
    }

    swal.fire({
        title: options.title || (isDanger ? 'Konfirmasi Hapus' : 'Konfirmasi Tindakan'),
        text: message,
        icon: isDanger ? 'warning' : (options.icon || 'question'),
        showCancelButton: true,
        confirmButtonColor: isDanger ? '#FF3B30' : '#0284c7',
        cancelButtonColor: '#8E8E93',
        confirmButtonText: options.confirmText || (isDanger ? 'Ya, Hapus' : 'Ya, Lanjutkan'),
        cancelButtonText: options.cancelText || 'Batal',
        reverseButtons: true
    }).then((result) => {
        if (result.isConfirmed) {
            executeConfirm();
        }
    });
    return false;
};

// Universal Form Submitter Interceptor (data-confirm + Anti-Double-Submit Guard)
document.addEventListener('submit', function(e) {
    const form = e.target;
    if (!form || form.tagName !== 'FORM') return;
    const confirmMsg = form.getAttribute('data-confirm');
    if (confirmMsg && form.dataset.swalBypass !== 'true') {
        e.preventDefault();
        window.confirmSweetAlert(e, confirmMsg);
        return;
    }
    const inlineOnsubmit = form.getAttribute('onsubmit') || '';
    if (inlineOnsubmit.includes('confirmSweetAlert') && form.dataset.swalBypass !== 'true') {
        return;
    }
    const method = (form.getAttribute('method') || 'GET').toUpperCase();
    if (method !== 'GET' && !form.hasAttribute('data-allow-resubmit')) {
        if (form.dataset.submitting === 'true') {
            e.preventDefault();
            return;
        }
        form.dataset.submitting = 'true';
        const btns = form.querySelectorAll('button[type="submit"], input[type="submit"]');
        btns.forEach((b) => { b.disabled = true; b.classList.add('opacity-60', 'cursor-wait'); });
        setTimeout(() => {
            form.dataset.submitting = 'false';
            btns.forEach((b) => { b.disabled = false; b.classList.remove('opacity-60', 'cursor-wait'); });
        }, 8000);
    }
}, true);

// Native Alert Override: Automatically route any legacy window.alert calls to SweetAlert2!
window.alert = function(message) {
    const text = typeof message === 'object' ? JSON.stringify(message) : String(message ?? '');
    const swal = getSwal();
    if (!swal) {
        if (nativeAlert) {
            nativeAlert(text);
        }
        return;
    }
    swal.fire({
        title: 'Informasi',
        text: text,
        icon: 'info',
        confirmButtonColor: '#0284c7',
        confirmButtonText: 'Mengerti'
    });
};
