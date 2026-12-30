'use strict';
// tasks.js — tehtävät, operaatiot ja kooste

function getCSRF() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') : '';
}

// Päivittää tehtävälistan ilman sivulatausta
async function refreshTasks() {
    const prevScroll = window.scrollY;
    const box = document.querySelector('.todo-box');
    if (!box) return;

    // Safari: estää sivun hyppimisen päivityksen aikana
    const isSafari = /^((?!chrome|android).)*safari/i.test(navigator.userAgent);
    if (isSafari) { box.style.height = box.offsetHeight + 'px'; box.style.overflow = 'hidden'; }

    const html = await fetch('app/partial-tasks.php', {
        headers: { 'X-CSRF-Token': getCSRF() }
    }).then(function(r) { return r.text(); });

    const form = box.querySelector('form');

    // Päivitetään muokkausikkunan päätehtävävalikon vaihtoehdot
    const tmp = document.createElement('div');
    tmp.innerHTML = html;
    const optsUpdate = tmp.querySelector('#parentOptionsUpdate');
    const store = document.getElementById('parentOptionsStore');
    if (optsUpdate && store) {
        const fresh = optsUpdate.content ? optsUpdate.content : optsUpdate;
        store.innerHTML = '';
        Array.prototype.forEach.call(fresh.querySelectorAll ? fresh.querySelectorAll('option') : [], function(opt) {
            store.content.appendChild(opt.cloneNode(true));
        });
    }

    box.innerHTML = (form ? form.outerHTML : '') + html;

    // Napit vaihtuivat, joten tapahtumat kiinnitetään uudelleen
    attachTaskEvents();
    setupEnterKey();
    setupFormSubmit();
    applySectionLimits();

    setTimeout(function() {
        const inp = document.querySelector('.input-area input[name="task"]');
        if (inp) { try { inp.focus({ preventScroll: true }); } catch(e) { inp.focus(); } }
    }, 0);

    if (isSafari) { box.style.height = ''; box.style.overflow = ''; }

    // Odotetaan, että selain ehtii piirtää uuden sisällön
    requestAnimationFrame(function() {
        requestAnimationFrame(function() { window.scrollTo(0, prevScroll); });
    });
}



// Toimintonapit
// Jumpscare-efekti
let _jumpScareSuppressRemaining = 0;
const JUMP_SCARE_SUPPRESS_COUNT = 5;

function triggerJumpScare(chance = 0.22) {
    if (_jumpScareSuppressRemaining > 0) {
        _jumpScareSuppressRemaining--;
        return;
    }

    if (Math.random() > chance) return;

    const scare = document.getElementById('jumpScare');
    if (!scare) return;

    scare.classList.remove('active');
    void scare.offsetWidth;
    scare.classList.add('active');

    _jumpScareSuppressRemaining = JUMP_SCARE_SUPPRESS_COUNT;
}

function attachTaskEvents() {
    document.querySelectorAll('.actions button').forEach(function(el) {
        el.addEventListener('click', async function(e) {
            e.preventDefault();
            e.stopPropagation();
            const action = el.dataset.action;
            const id     = el.dataset.id;
            if (action === 'edit') { openEditModal(id); return; }

            if (action === 'start') {

                triggerJumpScare(0.16);

                const task = el.closest('.task');
                task.classList.add('anim-blood-splash');
                await new Promise(function(resolve) { setTimeout(resolve, 800); });
            }

            if (action === 'done') {

                triggerJumpScare(0.20);

                const task = el.closest('.task');
                task.classList.add('anim-grave-drop');
                await new Promise(function(resolve) { setTimeout(resolve, 1000); });
            }

            if (action === 'undo_start' || action === 'undo_done') {

                triggerJumpScare(0.24);

                const task = el.closest('.task');
                task.classList.add('anim-zombie-rise');
                await new Promise(function(resolve) { setTimeout(resolve, 900); });
            }

            if (action === 'delete') {
                const overlay = document.getElementById('bloodOverlay');
                const task = el.closest('.task');
                if (overlay) {
                    overlay.classList.remove('active');
                    overlay.offsetHeight;                   // Pakottaa animaation alkamaan alusta
                    overlay.classList.add('active');
                }
                task.style.transition = 'opacity 0.4s';
                task.style.opacity = '0';
                await new Promise(function(resolve) { setTimeout(resolve, 1000); });
                if (overlay) overlay.classList.remove('active');
            }

            showLoading();
            try {
                await fetch('app/actions.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                        'X-CSRF-Token': getCSRF()
                    },
                    body: 'action=' + action + '&id=' + id
                });
                await refreshTasks();
            } finally {
                hideLoading();
            }
        });
    });
}

// Näytä lisää -nappi. Avattu tila säilyy muuttujassa listan päivityksen yli
const SECTION_VISIBLE_LIMIT = 5;
const sectionExpanded = { 'not-started': false, 'in-progress': false, 'done-title': false };

function sectionKeyFor(list) {
    const heading = list.previousElementSibling;
    if (!heading) return null;
    if (heading.classList.contains('not-started')) return 'not-started';
    if (heading.classList.contains('in-progress')) return 'in-progress';
    if (heading.classList.contains('done-title')) return 'done-title';
    return null;
}

function applySectionLimit(list) {
    const key = sectionKeyFor(list);
    if (!key) return;

    const existingBtn = list.nextElementSibling;
    if (existingBtn && existingBtn.classList && existingBtn.classList.contains('section-toggle-btn')) {
        existingBtn.remove();
    }

    const tasks = Array.prototype.filter.call(list.children, function(el) { return el.classList.contains('task'); });
    const total = tasks.length;

    if (total <= SECTION_VISIBLE_LIMIT) {
        tasks.forEach(function(t) { t.classList.remove('task-hidden'); });
        return;
    }

    const expanded = !!sectionExpanded[key];
    tasks.forEach(function(t, i) {
        t.classList.toggle('task-hidden', !expanded && i >= SECTION_VISIBLE_LIMIT);
    });

    const hiddenCount = total - SECTION_VISIBLE_LIMIT;
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'section-toggle-btn';
    btn.textContent = expanded ? 'Näytä vähemmän 🪦' : 'Näytä lisää (' + hiddenCount + ') 🧟';
    btn.addEventListener('click', function() {
        sectionExpanded[key] = !sectionExpanded[key];
        applySectionLimit(list);
    });
    list.insertAdjacentElement('afterend', btn);
}

function applySectionLimits() {
    document.querySelectorAll('.todo-box > .task-list').forEach(applySectionLimit);
}

// Enter lähettää lisäyslomakkeen
function setupEnterKey() {
    const input = document.querySelector('.input-area input');
    if (!input) return;
    input.addEventListener('keydown', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            const form = document.querySelector('.input-area');
            if (form && form.requestSubmit) form.requestSubmit();
            else if (form) form.submit();
        }
    });
}

// Tehtävän lisäys
function setupFormSubmit() {
    const form = document.querySelector('form.input-area');
    if (!form) return;
    form.addEventListener('submit', async function(e) {
        e.preventDefault();
        showLoading();
        try {
            const res = await fetch('app/actions.php', {
                method: 'POST',
                body: new FormData(e.target)
            });

            const data = await res.json();

            if (!data.success) {
                const oldErr = document.querySelector('.auth-error');
                if (oldErr) oldErr.remove();
                const err = document.createElement('div');
                err.className = 'auth-error';
                err.textContent = data.error || 'Tehtävän lisääminen epäonnistui.';
                document.querySelector('h1').insertAdjacentElement('afterend', err);
                setTimeout(function() {
                    err.style.transition = 'opacity 1s';
                    err.style.opacity = '0';
                    setTimeout(function() { err.remove(); }, 1000);
                }, 3000);
                return;
            }
            e.target.reset();

            await refreshTasks();

            const newest = document.querySelector('.task-list .task');
            if (newest) {
                newest.classList.add('anim-zombie-spawn');
            }
        } finally {
            hideLoading();
        }
    });
}

// Kursori lisäyskenttään
function focusInput() {
    const inp = document.querySelector('.input-area input');
    if (!inp) return;
    try { inp.focus({ preventScroll: true }); } catch(e) { inp.focus(); }
}

// Muokkausikkuna
let currentEditId = null;

function setupEditModal() {
    const overlay = document.getElementById('editModal');
    if (!overlay) return;
    document.getElementById('modalClose').addEventListener('click', closeEditModal);
    document.getElementById('modalCancel').addEventListener('click', closeEditModal);
    document.getElementById('modalSave').addEventListener('click', saveEdit);

    const parentSelEl = document.getElementById('editParent');
    if (parentSelEl) parentSelEl.addEventListener('change', updateParentLabel);

    overlay.addEventListener('click', function(e) {
        if (e.target === overlay) closeEditModal();
    });

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && overlay.classList.contains('open')) {
            closeEditModal();
        }
    });
}

// Näyttää valitun päätehtävän ilman sisennystä
function updateParentLabel() {
    const sel = document.getElementById('editParent');
    const label = document.getElementById('editParentLabel');
    if (!sel || !label) return;
    const opt = sel.options[sel.selectedIndex];
    const raw = opt ? opt.textContent : '';
    label.textContent = raw.replace(/^ +/, '');
}

function closeEditModal() {
    const m = document.getElementById('editModal');
    if (m) m.classList.remove('open');
    document.body.classList.remove('modal-open');
    currentEditId = null;
}

async function saveEdit() {
    const text = document.getElementById('editText').value.trim();
    if (!text) {
        document.getElementById('modalError').textContent = '⚠️ Tehtävän kuvaus ei voi olla tyhjä.';
        return;
    }
    // Muuntaa päivämäärän MySQL-muotoon
    function fpToMySQL(fp) {
        if (!fp || !fp.selectedDates.length) return '';
        const d = fp.selectedDates[0];
        const pad = function(n) { return n < 10 ? '0' + n : '' + n; };
        return d.getFullYear() + '-' + pad(d.getMonth()+1) + '-' + pad(d.getDate())
             + ' ' + pad(d.getHours()) + ':' + pad(d.getMinutes());
    }
    const hours  = document.getElementById('editHours').value.trim();
    const parent = document.getElementById('editParent').value;
    const body = new URLSearchParams({
        text:       text,
        hours:      hours,
        parent_id:  parent,
        started_at: fpToMySQL(fpStarted),
        done_at:    fpToMySQL(fpDone)
    });
    body.append('action', 'edit_task');
    body.append('id', currentEditId);
    showLoading();
    try {
        const res = await fetch('app/actions.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-Token': getCSRF() },
            body: body.toString()
        });
        const data = await res.json();
        if (data.success) { closeEditModal(); await refreshTasks(); }
        else { document.getElementById('modalError').textContent = '⚠️ ' + (data.error || 'Tallentaminen epäonnistui.'); }
    } finally {
        hideLoading();
    }
}

// Flatpickr alustetaan vasta, kun ikkuna avataan
let fpStarted = null;
let fpDone = null;
let fpOutsideClickHandler = null;

function closeFlatpickrOnOutsideClick(instance) {
    if (!instance) return;

    if (fpOutsideClickHandler) {
        document.removeEventListener('mousedown', fpOutsideClickHandler, true);
        fpOutsideClickHandler = null;
    }

    fpOutsideClickHandler = function(e) {
        const calendar = instance.calendarContainer;
        const input    = instance.input;
        const altInput = instance.altInput;
        const clickedInsideCalendar = calendar && calendar.contains(e.target);
        const clickedInput = input && input.contains(e.target);
        const clickedAltInput = altInput && altInput.contains(e.target);

        if (!clickedInsideCalendar && !clickedInput && !clickedAltInput) {
            instance.close();
        }
    };

    document.addEventListener('mousedown', fpOutsideClickHandler, true); // true = capture-vaihe
}

function initFlatpickr() {
    const startedInput = document.getElementById('editStarted');
    const doneInput    = document.getElementById('editDone');

    if (!startedInput || !doneInput) return;

    const commonOpts = {
        enableTime: true,
        dateFormat: 'Y-m-d H:i',
        altInput: true,
        altFormat: 'd.m.Y H:i',
        time_24hr: true,
        allowInput: false,
        disableMobile: true,

        locale: {
            firstDayOfWeek: 1,
            weekdays: {
                shorthand: ['Su','Ma','Ti','Ke','To','Pe','La'],
                longhand:  ['Sunnuntai','Maanantai','Tiistai','Keskiviikko','Torstai','Perjantai','Lauantai']
            },
            months: {
                shorthand: ['Tam','Hel','Maa','Huh','Tou','Kes','Hei','Elo','Syy','Lok','Mar','Jou'],
                longhand:  ['Tammikuu','Helmikuu','Maaliskuu','Huhtikuu','Toukokuu','Kesäkuu',
                            'Heinäkuu','Elokuu','Syyskuu','Lokakuu','Marraskuu','Joulukuu']
            }
        }
    };

    // Alustetaan vain kerran, muuten päivämäärät katoavat
    if (!fpStarted) {
        fpStarted = flatpickr(startedInput, Object.assign({}, commonOpts, {
            onOpen: [function() { closeFlatpickrOnOutsideClick(fpStarted); }],
            onClose: [function() {
                if (fpOutsideClickHandler) {
                    document.removeEventListener('mousedown', fpOutsideClickHandler, true);
                    fpOutsideClickHandler = null;
                }
            }]
        }));
    }

    if (!fpDone) {
        fpDone = flatpickr(doneInput, Object.assign({}, commonOpts, {
            onOpen: [function() { closeFlatpickrOnOutsideClick(fpDone); }],
            onClose: [function() {
                if (fpOutsideClickHandler) {
                    document.removeEventListener('mousedown', fpOutsideClickHandler, true);
                    fpOutsideClickHandler = null;
                }
            }]
        }));
    }
}

// Avaa muokkausikkunan ja hakee tehtävän tiedot
async function openEditModal(id) {
    currentEditId = id;

    initFlatpickr();

    document.getElementById('modalError').textContent = '';

    showLoading();
    let data;
    try {
        const res = await fetch('app/actions.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-CSRF-Token': getCSRF()
            },
            body: 'action=get_task&id=' + id
        });
        data = await res.json();
    } finally {
        hideLoading();
    }
    if (!data.success) return;

    const t = data.task;

    document.getElementById('editText').value = t.text || '';

    const hoursVal = parseFloat(t.hours || 0);
    document.getElementById('editHours').value = hoursVal ? String(hoursVal).replace('.', ',') : '';

    // Tehtävä ei voi olla oma päätehtävänsä
    const parentSel = document.getElementById('editParent');
    const store = document.getElementById('parentOptionsStore');
    parentSel.innerHTML = '';
    Array.prototype.forEach.call(store.content.querySelectorAll('option'), function(opt) {
        if (opt.getAttribute('data-id') === String(id)) return;
        parentSel.appendChild(opt.cloneNode(true));
    });
    parentSel.value = (t.parent_id !== null && t.parent_id !== undefined) ? String(t.parent_id) : '0';
    updateParentLabel();

    if (fpStarted) {
        if (t.started_at) fpStarted.setDate(t.started_at, false);
        else fpStarted.clear();
    }

    if (fpDone) {
        if (t.done_at) fpDone.setDate(t.done_at, false);
        else fpDone.clear();
    }

    document.getElementById('editModal').classList.add('open');
    document.body.classList.add('modal-open');

    setTimeout(function() {
        document.getElementById('editText').focus();
    }, 50);
}

// Käynnistys
attachTaskEvents();
setupEnterKey();
setupFormSubmit();
applySectionLimits();
focusInput();
setupEditModal();
setupKoosteModal();
setupOperationBar();

// Operaatiot
let operationEditingId = null; // null = luodaan uusi, muuten muokataan tätä id:tä

function updateOperationColor() {
    const select = document.getElementById('operationSelect');
    if (!select) return;
    const opt = select.options[select.selectedIndex];
    const color = (opt && opt.dataset.color) ? opt.dataset.color : '#880000';
    // CSP estää inline-tyylit, joten väri asetetaan JS:llä
    select.style.borderLeftColor = color;
    select.style.boxShadow = '0 0 6px ' + color;
}

function updateOperationInfo() {
    const select = document.getElementById('operationSelect');
    const wrap = document.getElementById('operationSelectWrap');
    if (!select || !wrap) return;
    const opt = select.options[select.selectedIndex];
    const description = (opt && opt.dataset.description) ? opt.dataset.description.trim() : '';
    if (description) {
        wrap.setAttribute('data-tooltip', description);
    } else {
        wrap.removeAttribute('data-tooltip');
    }
}

function openOperationModal(mode, data) {
    operationEditingId = mode === 'edit' ? data.id : null;
    document.getElementById('operationModalTitle').textContent = mode === 'edit' ? '✏️ Muokkaa operaatiota' : '🧟 Uusi operaatio';
    document.getElementById('operationModalError').textContent = '';
    document.getElementById('opName').value = mode === 'edit' ? (data.name || '') : '';
    document.getElementById('opDescription').value = mode === 'edit' ? (data.description || '') : '';
    const color = mode === 'edit' ? (data.color || '') : '';
    document.getElementById('opColorHex').value = color;
    markSelectedSwatch(color);
    updateColorPreview(color);

    document.getElementById('operationModal').classList.add('open');
    document.body.classList.add('modal-open');
    setTimeout(function() { document.getElementById('opName').focus(); }, 50);
}

function closeOperationModal() {
    const m = document.getElementById('operationModal');
    if (m) m.classList.remove('open');
    document.body.classList.remove('modal-open');
    operationEditingId = null;
}

function markSelectedSwatch(color) {
    document.querySelectorAll('#opColorRow .op-swatch').forEach(function(sw) {
        sw.classList.toggle('selected', sw.dataset.color.toLowerCase() === String(color).toLowerCase());
    });
}

function updateColorPreview(color) {
    const preview = document.getElementById('opColorPreview');
    if (!preview) return;
    if (/^#[0-9a-fA-F]{6}$/.test(color)) {
        preview.style.backgroundColor = color;
    } else {
        preview.style.backgroundColor = '#777777';
    }
}

async function saveOperation() {
    const name = document.getElementById('opName').value.trim();
    if (!name) {
        document.getElementById('operationModalError').textContent = '⚠️ Operaation nimi ei voi olla tyhjä.';
        return;
    }
    const description = document.getElementById('opDescription').value.trim();
    const color = document.getElementById('opColorHex').value.trim();

    const body = new URLSearchParams({ name: name, description: description, color: color });
    body.append('action', operationEditingId ? 'edit_operation' : 'add_operation');
    if (operationEditingId) body.append('id', operationEditingId);

    showLoading();
    let data;
    try {
        const res = await fetch('app/actions.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-Token': getCSRF() },
            body: body.toString()
        });
        data = await res.json();
    } finally {
        hideLoading();
    }
    if (data.success) {
        closeOperationModal();
        window.location.reload();
    } else {
        document.getElementById('operationModalError').textContent = '⚠️ ' + (data.error || 'Tallentaminen epäonnistui.');
    }
}

// Vain tyhjän operaation voi poistaa. Palvelin tarkistaa sen
async function deleteActiveOperation() {
    const select = document.getElementById('operationSelect');
    if (!select) return;
    const id = select.value;

    showLoading();
    let data;
    try {
        const res = await fetch('app/actions.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-Token': getCSRF() },
            body: 'action=delete_operation&id=' + encodeURIComponent(id)
        });
        data = await res.json();
    } finally {
        hideLoading();
    }
    if (data.success) {
        const overlay = document.getElementById('bloodOverlay');
        const bar = document.querySelector('.operation-bar');
        if (overlay) {
            overlay.classList.remove('active');
            overlay.offsetHeight; // Pakottaa animaation alkamaan alusta
            overlay.classList.add('active');
        }
        if (bar) {
            bar.style.transition = 'opacity 0.4s';
            bar.style.opacity = '0';
        }
        await new Promise(function(resolve) { setTimeout(resolve, 1000); });
        window.location.reload();
    } else {
        const oldErr = document.querySelector('.auth-error');
        if (oldErr) oldErr.remove();
        const err = document.createElement('div');
        err.className = 'auth-error';
        err.textContent = data.error || 'Operaation poisto epäonnistui.';
        document.querySelector('h1').insertAdjacentElement('afterend', err);
        setTimeout(function() {
            err.style.transition = 'opacity 1s';
            err.style.opacity = '0';
            setTimeout(function() { err.remove(); }, 1000);
        }, 3000);
    }
}

function setupOperationBar() {
    const select = document.getElementById('operationSelect');
    const editBtn = document.getElementById('operationEditBtn');
    const deleteBtn = document.getElementById('operationDeleteBtn');
    const createFirstBtn = document.getElementById('operationCreateFirst');
    const overlay = document.getElementById('operationModal');

    if (select) {
        updateOperationColor();
        updateOperationInfo();
        let previousValue = select.value;

        select.addEventListener('change', async function() {
            if (select.value === '__new__') {
                select.value = previousValue;
                openOperationModal('create', {});
                return;
            }
            showLoading();
            let data;
            try {
                const res = await fetch('app/actions.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-Token': getCSRF() },
                    body: 'action=set_operation&operation_id=' + encodeURIComponent(select.value)
                });
                data = await res.json();
            } finally {
                hideLoading();
            }
            if (data.success) {
                previousValue = select.value;
                window.location.reload();
            } else {
                select.value = previousValue;
            }
        });
    }

    if (editBtn) {
        editBtn.addEventListener('click', function() {
            if (!select) return;
            const opt = select.options[select.selectedIndex];
            if (!opt || opt.value === '__new__') return;
            openOperationModal('edit', {
                id: opt.value,
                name: opt.textContent.trim(),
                description: opt.dataset.description || '',
                color: opt.dataset.color || '#cc0000'
            });
        });
    }

    if (deleteBtn) {
        deleteBtn.addEventListener('click', deleteActiveOperation);
    }

    if (createFirstBtn) {
        createFirstBtn.addEventListener('click', function() { openOperationModal('create', {}); });
    }

    if (overlay) {
        document.getElementById('operationModalClose').addEventListener('click', closeOperationModal);
        document.getElementById('operationModalCancel').addEventListener('click', closeOperationModal);
        document.getElementById('operationModalSave').addEventListener('click', saveOperation);
        overlay.addEventListener('click', function(e) { if (e.target === overlay) closeOperationModal(); });
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && overlay.classList.contains('open')) closeOperationModal();
        });

        document.querySelectorAll('#opColorRow .op-swatch').forEach(function(sw) {
            sw.addEventListener('click', function() {
                document.getElementById('opColorHex').value = sw.dataset.color;
                markSelectedSwatch(sw.dataset.color);
                updateColorPreview(sw.dataset.color);
            });
        });
        document.getElementById('opColorHex').addEventListener('input', function() {
            markSelectedSwatch(this.value);
            updateColorPreview(this.value);
        });
    }
}

// Kooste
function k_fmtHours(h) { h = Math.round(parseFloat(h || 0) * 100) / 100; return String(h).replace('.', ','); }

function k_fmtDur(secs) {
    const mins = Math.round(secs / 60), h = Math.floor(mins / 60), m = mins % 60;
    if (h > 0 && m > 0) return h + ' t ' + m + ' min';
    if (h > 0) return h + ' t';
    return m + ' min';
}

function k_esc(s) { const d = document.createElement('div'); d.textContent = s == null ? '' : s; return d.innerHTML; }

function k_subtree(id, childrenByParent, byId, visited) {
    visited = visited || {};
    if (visited[id]) return 0; // Silmukkasuoja — ei lasketa samaa kahdesti
    visited[id] = true;
    let sum = parseFloat(byId[id].hours || 0);
    (childrenByParent[id] || []).forEach(function(k) { sum += k_subtree(k.id, childrenByParent, byId, visited); });
    return sum;
}

function k_renderChildren(parentId, depth, childrenByParent, byId, visited) {
    let html = '';
    (childrenByParent[parentId] || []).forEach(function(kid) {
        if (visited[kid.id]) return; // Silmukkasuoja — sama tehtävä ei toistu
        visited[kid.id] = true;
        html += '<div class="kooste-subrow" data-depth="' + depth + '"><span class="kooste-subname">↳ ' + k_esc(kid.text) +
                '</span><span class="kooste-subhours">' + k_fmtHours(kid.hours) + ' h</span></div>';
        html += k_renderChildren(kid.id, depth + 1, childrenByParent, byId, visited);
    });
    return html;
}


function k_build(tasks) {
    const byId = {}, childrenByParent = {};
    tasks.forEach(function(t) { byId[t.id] = t; });
    tasks.forEach(function(t) {
        if (t.parent_id !== null && t.parent_id !== undefined)
            (childrenByParent[t.parent_id] = childrenByParent[t.parent_id] || []).push(t);
    });
    const roots = tasks.filter(function(t) { return t.parent_id === null || t.parent_id === undefined; });

    let grand = 0;
    roots.forEach(function(r) { grand += k_subtree(r.id, childrenByParent, byId); });

    let html = '<div class="kooste-total">Selviytymisaika yhteensä: <strong>' + k_fmtHours(grand) + ' h</strong></div>';

    html += '<h3 class="kooste-heading in-progress">⏳ Tuntikooste</h3>';
    if (roots.length === 0) {
        html += '<p class="empty-hint">Ei tehtäviä koostettavaksi.</p>';
    } else {
        html += '<div class="kooste-list">';
        roots.forEach(function(root) {
            const total = k_fmtHours(k_subtree(root.id, childrenByParent, byId));
            html += '<div class="kooste-group"><div class="kooste-row"><div class="kooste-name">' + k_esc(root.text) + '</div><div class="kooste-hours">';
            html += '<span class="k-total">' + total + ' h</span>';
            html += '</div></div>';
            // Silmukkasuoja per juuri — päätehtävä merkitään käsitellyksi ennen alipuun piirtoa
            const visited = {}; visited[root.id] = true;
            const childrenHtml = k_renderChildren(root.id, 1, childrenByParent, byId, visited);
            if (childrenHtml) {
                html += '<div class="kooste-children">' + childrenHtml + '</div>';
            }
            html += '</div>';
        });
        html += '</div>';
    }

    html += '<h3 class="kooste-heading done-title">🩸 Kestopalkit</h3>';
    const DAY = 24 * 60 * 60 * 1000;
    const dayStart = function(str) {
        const d = new Date(str.replace(' ', 'T'));
        return new Date(d.getFullYear(), d.getMonth(), d.getDate()).getTime();
    };
    const tl = [];
    tasks.forEach(function(t) {
        if (!t.started_at) return;
        const startDay = dayStart(t.started_at);
        // Loppupäivä: valmistumispäivä jos on, muuten tänään. Inklusiivinen (+1 päivä kestoon).
        const endDay = t.done_at ? dayStart(t.done_at) : dayStart(new Date().toISOString());
        const dur = Math.round((Math.max(startDay, endDay) - startDay) / DAY) + 1;
        tl.push({
            id: t.id,
            text: t.text,
            status: t.status,
            hours: k_subtree(t.id, childrenByParent, byId),
            startDay: startDay,
            endDay: Math.max(startDay, endDay),
            durationDays: dur,
            doneAt: t.done_at ? dayStart(t.done_at) : null
        });
    });

    // Käynnissä olevat ylimpänä, valmiit alempana
    tl.sort(function(a, b) {
        if (a.status !== b.status) {
            if (a.status === 'in_progress') return -1;
            if (b.status === 'in_progress') return 1;
            return 0;
        }
        if (a.status === 'in_progress') {
            return b.startDay - a.startDay;
        }
        const aDone = a.doneAt !== null ? a.doneAt : a.endDay;
        const bDone = b.doneAt !== null ? b.doneAt : b.endDay;
        return bDone - aDone;
    });

    if (tl.length === 0) {
        html += '<p class="empty-hint">Ei aloitettuja tehtäviä kestopalkkeihin.</p>';
    } else {
        const fd = function(ts) { const d = new Date(ts), p = function(n){return n<10?'0'+n:n;}; return p(d.getDate())+'.'+p(d.getMonth()+1)+'.'; };
        const maxDur = tl.reduce(function(m, t) { return Math.max(m, t.durationDays); }, 1);

        html += '<div class="tl-list">';
        tl.forEach(function(t) {
            const pct = Math.max(4, Math.round(t.durationDays / maxDur * 100)); // vähintään 4 % jotta lyhytkin näkyy
            const durLabel = (t.durationDays === 1 ? '1 pv' : t.durationDays + ' pv') + ' · ' + k_fmtHours(t.hours) + ' h';
            html += '<div class="tl-row status-' + k_esc(t.status) + '">' +
                      '<div class="tl-rowtop">' +
                        '<span class="tl-name">' + k_esc(t.text) + '</span>' +
                        '<span class="tl-range">' + fd(t.startDay) + '–' + fd(t.endDay) + '</span>' +
                      '</div>' +
                      '<div class="tl-meter"><div class="tl-fill" data-pct="' + pct + '"></div></div>' +
                      '<div class="tl-dur">' + durLabel + '</div>' +
                    '</div>';
        });
        html += '</div>';

        // Tulosteessa aikajana näytetään listana
        html += '<div class="timeline-print">';
        tl.forEach(function(t) {
            const range = fd(t.startDay) + '–' + fd(t.endDay);
            html += '<div class="tlp-row status-' + k_esc(t.status) + '">' +
                    '<span class="tlp-name">' + k_esc(t.text) + '</span>' +
                    '<span class="tlp-range">' + range + '</span>' +
                    '<span class="tlp-hours">' + k_fmtHours(t.hours) + ' h</span></div>';
        });
        html += '</div>';
    }

    document.getElementById('koosteContent').innerHTML = html;

    // CSP estää inline-tyylit, joten leveydet ja sisennykset asetetaan JS:llä
    document.querySelectorAll('#koosteContent .kooste-subrow[data-depth]').forEach(function(el) {
        const depth = parseInt(el.getAttribute('data-depth'), 10) || 1;
        el.style.marginLeft = (depth * 18) + 'px';
    });
    document.querySelectorAll('#koosteContent .tl-fill[data-pct]').forEach(function(el) {
        el.style.width = (parseInt(el.getAttribute('data-pct'), 10) || 0) + '%';
    });

    return;
}

async function openKooste() {
    const content = document.getElementById('koosteContent');
    content.innerHTML = '<p class="empty-hint">Ladataan…</p>';

    const opNameEl = document.getElementById('koosteOpName');
    if (opNameEl) {
        const select = document.getElementById('operationSelect');
        const opt = select ? select.options[select.selectedIndex] : null;
        const opText = opt ? opt.text : '';
        opNameEl.textContent = opText;
        opNameEl.hidden = !opText;
        const color = (opt && opt.dataset.color) ? opt.dataset.color : '#cc8833';
        opNameEl.style.borderLeftColor = color;
        opNameEl.style.boxShadow = '0 0 6px ' + color;
    }

    document.getElementById('koosteModal').classList.add('open');
    document.body.classList.add('modal-open');
    showLoading();
    try {
        const res = await fetch('app/actions.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-Token': getCSRF() },
            body: 'action=summary'
        });
        const data = await res.json();
        if (data.success) k_build(data.tasks);
        else content.innerHTML = '<p class="empty-hint">Koosteen lataus epäonnistui.</p>';
    } catch (e) {
        content.innerHTML = '<p class="empty-hint">Koosteen lataus epäonnistui.</p>';
    } finally {
        hideLoading();
    }
}

function closeKooste() {
    const m = document.getElementById('koosteModal');
    if (m) m.classList.remove('open');
    document.body.classList.remove('modal-open');
}

function setupKoosteModal() {
    const openBtn = document.getElementById('openKooste');
    const overlay = document.getElementById('koosteModal');
    if (!openBtn || !overlay) return;
    openBtn.addEventListener('click', openKooste);
    document.getElementById('koosteClose').addEventListener('click', closeKooste);
    document.getElementById('koosteCancel').addEventListener('click', closeKooste);
    const printBtn = document.getElementById('koostePrint');
    if (printBtn) printBtn.addEventListener('click', function() { window.print(); });
    overlay.addEventListener('click', function(e) { if (e.target === overlay) closeKooste(); });
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && overlay.classList.contains('open')) closeKooste();
    });
}