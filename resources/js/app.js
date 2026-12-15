import './bootstrap';

document.querySelectorAll('[data-password-toggle]').forEach((button) => {
    button.addEventListener('click', () => {
        const input = document.getElementById(button.dataset.passwordToggle);
        const visible = input.type === 'password';
        input.type = visible ? 'text' : 'password';
        button.textContent = visible ? 'Hide' : 'Show';
        button.setAttribute('aria-pressed', String(visible));
    });
});
document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') document.querySelectorAll('details[open]').forEach((menu) => menu.removeAttribute('open'));
});
document.addEventListener('click', (event) => {
    document.querySelectorAll('details[data-menu][open]').forEach((menu) => {
        if (!menu.contains(event.target)) menu.removeAttribute('open');
    });
});
document.querySelectorAll('[data-print]').forEach((button) => button.addEventListener('click', () => window.print()));
document.querySelectorAll('form[data-submit-once]').forEach((form) => {
    form.addEventListener('submit', () => {
        // Keep the clicked submit button's action value in the form payload.
        setTimeout(() => form.querySelectorAll('button[type="submit"]').forEach((button) => button.disabled = true), 0);
    });
});

document.querySelectorAll('[data-copy-value]').forEach((button) => {
    button.addEventListener('click', async () => {
        await navigator.clipboard.writeText(button.dataset.copyValue);
        const label = button.textContent;
        button.textContent = 'Link copied';
        setTimeout(() => button.textContent = label, 1800);
    });
});

document.querySelectorAll('[data-security-dashboard]').forEach((dashboard) => {
    const content = dashboard.querySelector('[data-security-dashboard-content]');
    const state = dashboard.querySelector('[data-security-dashboard-state]');
    const refreshedAt = dashboard.querySelector('[data-security-dashboard-time]');
    let loading = false;
    const refresh = async () => {
        if (loading || document.hidden) return;
        loading = true;
        try {
            const response = await fetch(dashboard.dataset.url, { headers: { Accept: 'application/json' }, cache: 'no-store', credentials: 'same-origin' });
            if (!response.ok) throw new Error('Dashboard refresh failed');
            const data = await response.json();
            const pendingOpen = content.querySelector('[data-security-pending]')?.open;
            content.innerHTML = data.html;
            const pendingPanel = content.querySelector('[data-security-pending]');
            if (pendingPanel && pendingOpen) pendingPanel.open = true;
            refreshedAt.textContent = data.refreshed_at;
            state.textContent = 'Aktif';
            state.classList.remove('bg-amber-400/30');
        } catch {
            state.textContent = 'Tidak terhubung';
            state.classList.add('bg-amber-400/30');
        } finally {
            loading = false;
        }
    };
    const timer = window.setInterval(refresh, 5000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) refresh(); });
    window.addEventListener('pagehide', () => window.clearInterval(timer), { once: true });
});

// Only show controls relevant to the selected assignment method in the approval editor.
// Without JavaScript, every field remains visible and the server still validates the selected mode.
document.querySelectorAll('[data-approval-step]').forEach((form) => {
    const mode = form.querySelector('[name="actor_mode"]');
    const update = () => {
        form.querySelectorAll('[data-actor-fields]').forEach((group) => {
            const visible = group.dataset.actorFields === mode.value;
            group.hidden = !visible;
            group.querySelectorAll('input, select').forEach((input) => input.disabled = !visible);
        });
    };
    mode.addEventListener('change', update);
    update();
});


document.querySelectorAll('[data-goods-form]').forEach((form) => {
    const rows = form.querySelector('[data-goods-rows]');
    const template = form.querySelector('[data-goods-template]');
    const add = form.querySelector('[data-add-goods]');
    if (!rows || !template || !add) return;
    const pasteToggle = form.querySelector('[data-toggle-goods-paste]');
    const pastePanel = form.querySelector('[data-goods-paste-panel]');
    const pasteInput = form.querySelector('[data-goods-paste]');
    const pasteStatus = form.querySelector('[data-goods-paste-status]');
    const fields = ['code', 'name', 'quantity', 'unit', 'pallet', 'posts', 'remarks'];
    const renumber = () => {
        rows.querySelectorAll('[data-goods-row]').forEach((row, index) => {
            row.querySelector('[data-row-number]').textContent = index + 1;
            row.querySelectorAll('input').forEach((input) => {
                input.name = input.name.replace(/items\[[^\]]+\]/, `items[${index}]`);
                const field = input.name.match(/\[([^\]]+)\]$/)[1];
                const labels = { code: 'Kode', name: 'Nama barang', quantity: 'Jumlah', unit: 'Satuan', pallet: 'Palet', posts: 'Pos', remarks: 'Keterangan' };
                input.setAttribute('aria-label', `${labels[field] || field} barang ${index + 1}`);
            });
            row.querySelector('[data-remove-goods]').disabled = rows.children.length <= 1;
        });
        add.disabled = rows.children.length >= 50;
    };
    add.addEventListener('click', () => {
        if (rows.children.length >= 50) return;
        rows.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__INDEX__', rows.children.length));
        renumber();
        rows.lastElementChild.querySelector('input').focus();
    });
    rows.addEventListener('click', (event) => {
        const button = event.target.closest('[data-remove-goods]');
        if (!button || rows.children.length <= 1) return;
        button.closest('[data-goods-row]').remove();
        renumber();
    });
    const normalizeHeader = (value) => value.toLowerCase().replace(/[^a-z0-9]/g, '');
    const headerFields = {
        no: null, number: null, code: 'code', kode: 'code', goodsdescription: 'name', description: 'name',
        namabarang: 'name', item: 'name', quantity: 'quantity', qty: 'quantity', jumlah: 'quantity',
        unit: 'unit', satuan: 'unit', pallet: 'pallet', palet: 'pallet', posts: 'posts', post: 'posts',
        tiang: 'posts', remarks: 'remarks', remark: 'remarks', catatan: 'remarks', keterangan: 'remarks',
    };
    const parseNumber = (value) => {
        const compact = value.trim().replace(/\s/g, '');
        if (/^-?\d{1,3}(,\d{3})+(\.\d+)?$/.test(compact)) return compact.replaceAll(',', '');
        return compact.replace(',', '.');
    };
    const importPastedRows = () => {
        const matrix = pasteInput.value.replace(/\r/g, '').split('\n')
            .map((line) => line.split('\t').map((cell) => cell.trim()))
            .filter((cells) => cells.some(Boolean));
        if (!matrix.length) {
            pasteStatus.textContent = 'Tempel minimal satu baris dari Excel.';
            pasteInput.focus();
            return;
        }
        const normalized = matrix[0].map(normalizeHeader);
        const hasHeader = normalized.some((header) => Object.hasOwn(headerFields, header));
        const columnMap = {};
        if (hasHeader) {
            normalized.forEach((header, index) => {
                const field = headerFields[header];
                if (field) columnMap[index] = field;
            });
            matrix.shift();
        } else {
            const offset = matrix[0].length >= 8 && /^\d+$/.test(matrix[0][0]) ? 1 : 0;
            fields.forEach((field, index) => columnMap[index + offset] = field);
        }
        const imported = matrix.slice(0, 50).map((cells) => {
            const item = {};
            Object.entries(columnMap).forEach(([index, field]) => item[field] = cells[index] ?? '');
            item.quantity = parseNumber(item.quantity ?? '');
            return item;
        }).filter((item) => fields.some((field) => item[field]));
        if (!imported.length || imported.some((item) => !item.name || !item.quantity || !item.unit)) {
            pasteStatus.textContent = 'Periksa kolom Nama barang, Jumlah, dan Satuan.';
            return;
        }
        rows.innerHTML = '';
        imported.forEach((item, index) => {
            rows.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__INDEX__', index));
            const row = rows.lastElementChild;
            fields.forEach((field) => {
                const input = row.querySelector(`[name$="[${field}]"]`);
                if (input) input.value = item[field] ?? '';
            });
        });
        renumber();
        pasteStatus.textContent = `${imported.length} baris barang berhasil diimpor.`;
        pastePanel.hidden = true;
    };
    pasteToggle?.addEventListener('click', () => {
        pastePanel.hidden = false;
        pasteInput.focus();
    });
    form.querySelector('[data-close-goods-paste]')?.addEventListener('click', () => pastePanel.hidden = true);
    form.querySelector('[data-import-goods]')?.addEventListener('click', importPastedRows);
    renumber();
});

document.querySelectorAll('[data-goods-form]').forEach((form) => {
    const updateDifference = () => {
        const net = Number(form.querySelector('[data-net-weight]')?.value || 0);
        const gross = Number(form.querySelector('[data-gross-weight]')?.value || 0);
        form.querySelectorAll('[data-weight-difference]').forEach((output) => output.value = Math.max(0, gross - net).toFixed(2));
    };
    form.addEventListener('input', updateDifference);
    updateDifference();
});


// Keep inactive type fields out of browser validation and submitted form data.
document.querySelectorAll('[data-goods-form]').forEach((form) => {
    const type = form.querySelector('#type');
    if (form.hasAttribute('data-material-form')) return;
    const syncType = () => {
        if (type.dataset.documentTypeRoute && type.value === 'DISPOSAL') {
            const target = new URL(type.dataset.documentTypeRoute, window.location.origin);
            target.searchParams.set('type', 'DISPOSAL');
            window.location.assign(target.href);
            return;
        }
        form.querySelectorAll('[data-type-panel]').forEach((panel) => {
            panel.hidden = !panel.dataset.typePanel.split(',').includes(type.value);
            panel.disabled = panel.hidden;
        });
        form.querySelectorAll('[data-type-field]').forEach((group) => {
            group.hidden = !group.dataset.typeField.split(',').includes(type.value);
            group.querySelectorAll('input, select, textarea').forEach((input) => input.disabled = group.hidden);
        });
        const disposal = type.value === 'DISPOSAL';
        form.querySelector('[data-type-hint]').textContent = disposal
            ? 'Input Timbang 1 (Truck Kosong). PPC mengisi Timbang 2 (Truck Isi) melalui unique number sebelum approval Procurement dimulai.'
            : 'Scrap mengikuti alur persetujuan Procurement, HRD, lalu pemeriksaan Security.';
        const submitApproval = form.querySelector('[data-submit-approval]');
        const saveDraft = form.querySelector('[data-save-draft]');
        submitApproval.hidden = disposal;
        submitApproval.disabled = disposal;
        saveDraft.textContent = disposal ? 'Simpan Disposal' : 'Simpan sebagai draf';
    };
    type.addEventListener('change', syncType);
    syncType();
});

document.querySelectorAll('[data-security-photo-manager]').forEach((manager) => {
    const list = manager.querySelector('[data-security-photo-list]');
    const template = manager.querySelector('[data-security-photo-template]');
    const add = manager.querySelector('[data-add-security-photo]');
    const count = manager.querySelector('[data-security-photo-count]');
    const sync = () => {
        const rows = [...list.querySelectorAll('[data-security-photo-row]')];
        rows.forEach((row, index) => row.querySelector('[data-security-photo-number]').textContent = index + 1);
        const selected = rows.filter((row) => row.querySelector('[data-security-photo-input]').files.length).length;
        count.textContent = `${selected}/10 foto`;
        add.disabled = rows.length >= 10;
    };
    add.addEventListener('click', () => {
        if (list.children.length >= 10) return;
        list.insertAdjacentHTML('beforeend', template.innerHTML);
        sync();
        list.lastElementChild.querySelector('[data-security-photo-input]').click();
    });
    list.addEventListener('change', (event) => {
        const input = event.target.closest('[data-security-photo-input]');
        if (!input) return;
        const preview = input.closest('[data-security-photo-row]').querySelector('[data-security-photo-preview]');
        if (preview.dataset.objectUrl) URL.revokeObjectURL(preview.dataset.objectUrl);
        const file = input.files[0];
        preview.hidden = !file;
        if (file) {
            preview.dataset.objectUrl = URL.createObjectURL(file);
            preview.src = preview.dataset.objectUrl;
        }
        sync();
    });
    list.addEventListener('click', (event) => {
        const remove = event.target.closest('[data-remove-security-photo]');
        if (!remove) return;
        const row = remove.closest('[data-security-photo-row]');
        const preview = row.querySelector('[data-security-photo-preview]');
        if (preview.dataset.objectUrl) URL.revokeObjectURL(preview.dataset.objectUrl);
        row.remove();
        sync();
    });
    sync();
});

import './pwa';


document.querySelectorAll('[data-disposal-note-select]').forEach((select) => {
    const preview = select.closest('footer').querySelector('[data-disposal-note-preview]');
    const update = () => {
        preview.textContent = select.selectedOptions[0]?.dataset.note || 'Pilih note pada dropdown di atas.';
    };
    select.addEventListener('change', update);
    update();
});


document.querySelectorAll('[data-document-type-route]').forEach((select) => {
    if (select.closest('[data-goods-form]')) return;
    select.addEventListener('change', () => {
        const target = new URL(select.dataset.documentTypeRoute, window.location.origin);
        target.searchParams.set('type', select.value);
        window.location.assign(target.href);
    });
});
