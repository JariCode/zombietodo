'use strict';
// admin.js — admin-paneelin toiminnot

function getCSRF() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') : '';
}

// Käyttäjälista
async function refreshUsers(form) {
    const scroll = document.querySelector('.admin-user-scroll');
    if (!scroll) return;

    const prevScroll = window.scrollY;

    // Safari-korjaus — estää sivun hyppimisen päivityksen aikana
    const isSafari = /^((?!chrome|android).)*safari/i.test(navigator.userAgent);
    if (isSafari) { scroll.style.height = scroll.offsetHeight + 'px'; scroll.style.overflow = 'hidden'; }

    const formData = new FormData(form);
    formData.append('type', 'users');

    showLoading();
    try {
        const res = await fetch('app/partial-admin.php', {
            method: 'POST',
            headers: { 'X-CSRF-Token': getCSRF() },
            body: formData
        });

        const html = await res.text();
        scroll.innerHTML = html;
    } finally {
        hideLoading();
        if (isSafari) { scroll.style.height = ''; scroll.style.overflow = ''; }
    }

    requestAnimationFrame(function() {
        requestAnimationFrame(function() { window.scrollTo(0, prevScroll); });
    });
}

// Lokitapahtumat
async function refreshLogs(form) {
    const scroll = document.querySelector('.admin-log-scroll');
    if (!scroll) return;

    const prevScroll = window.scrollY;

    // Safari-korjaus — estää sivun hyppimisen päivityksen aikana
    const isSafari = /^((?!chrome|android).)*safari/i.test(navigator.userAgent);
    if (isSafari) { scroll.style.height = scroll.offsetHeight + 'px'; scroll.style.overflow = 'hidden'; }

    const formData = new FormData(form);
    formData.append('type', 'logs');

    const userFilterInput = document.querySelector('input[name="user_filter"]');
    const userForm = userFilterInput ? userFilterInput.closest('form') : null;
    const userSearch = userForm ? userForm.querySelector('input[name="user_search"]') : null;
    if (userSearch && userSearch.value) {
        formData.append('user_search', userSearch.value);
    }

    showLoading();
    try {
        const res = await fetch('app/partial-admin.php', {
            method: 'POST',
            headers: { 'X-CSRF-Token': getCSRF() },
            body: formData
        });

        const html = await res.text();
        scroll.innerHTML = html;
    } finally {
        hideLoading();
        if (isSafari) { scroll.style.height = ''; scroll.style.overflow = ''; }
    }

    requestAnimationFrame(function() {
        requestAnimationFrame(function() { window.scrollTo(0, prevScroll); });
    });
}

// Suodatuslomakkeet lähetetään ilman sivulatausta
function setupAdminForms() {
    const forms = document.querySelectorAll('form');

    forms.forEach(function(form) {
        if (form.querySelector('input[name="user_filter"]')) {
            form.addEventListener('submit', function(e) {
                e.preventDefault();
                refreshUsers(form);
            });
        }

        if (form.querySelector('input[name="log_filter"]')) {
            form.addEventListener('submit', function(e) {
                e.preventDefault();
                refreshLogs(form);
            });
        }
    });
}

// Sisääntuloanimaatio
function startAdminIntro() {

    const intro = document.getElementById('adminIntro');

    if (!intro) return;

    const status = intro.querySelector('.admin-status');

    const messages = [
        'Loading containment systems...',
        'Scanning infected database...',
        'Checking zombie activity...',
        'Access granted...'
    ];

    let i = 0;

    const interval = setInterval(function() {

        i++;

        if (i >= messages.length) {
            clearInterval(interval);
            return;
        }

        status.textContent = messages[i];

    }, 700);

    setTimeout(function() {
        intro.remove();
    }, 5000);
}

// Päivämäärävalitsimet
const finnishLocale = {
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
};
flatpickr('#logFrom', {
    dateFormat: 'd.m.Y',
    allowInput: false,
    static: true,
    disableMobile: true,
    altInput: true, 
    altFormat: 'd.m.Y',
    locale: finnishLocale
});

flatpickr('#logTo', {
    dateFormat: 'd.m.Y',
    allowInput: false,
    static: true,
    disableMobile: true,
    altInput: true,
    altFormat: 'd.m.Y',    
    locale: finnishLocale
});

// Hallintaikkunan avaus
document.addEventListener('click', function(e) {
    const btn = e.target.closest('.admin-btn-edit:not(.invite-revoke)');
    if (!btn) return;

    const row = btn.closest('tr');
    const id = btn.dataset.id;
    const username = row.querySelector('td:nth-child(1)').textContent.replace('🔒', '').trim();
    const email = row.querySelector('td:nth-child(2)').textContent;
    const role = row.querySelector('td:nth-child(3)').textContent.trim().toLowerCase();

    const isLocked = btn.dataset.locked === '1';
    const lockStatusEl = document.getElementById('lockStatus');
    lockStatusEl.textContent = isLocked
        ? 'Käyttäjän ' + username + ' tili on tällä hetkellä lukittu. Käyttäjä ei voi kirjautua sisään.'
        : 'Käyttäjän ' + username + ' tili on tällä hetkellä auki. Käyttäjä voi kirjautua normaalisti.';
    lockStatusEl.classList.toggle('is-locked', isLocked);
    document.getElementById('lockSubmit').textContent = isLocked ? 'AVAA 🔓' : 'LUKITSE 🔒';

    document.getElementById('roleTargetId').value = id;
    document.getElementById('lockTargetId').value = id;
    document.getElementById('deleteTargetId').value = id;

    document.getElementById('adminModalUser').textContent = username + ' — ' + email;
    document.getElementById('editRole').value = role === 'admin' ? 'admin' : 'user';

    document.getElementById('deleteUsername').value = '';
    document.getElementById('deleteUsername').placeholder = username;
    document.getElementById('deleteEmail').value = '';
    document.getElementById('deleteEmail').placeholder = email;

    document.getElementById('deleteWarning').textContent = 'Oletko varma, että haluat poistaa käyttäjän ' + username + '? Tätä toimintoa ei voi peruuttaa.';

    document.getElementById('adminModalError').textContent = '';
    document.getElementById('roleMessage').textContent = '';
    document.getElementById('lockMessage').textContent = '';
    document.getElementById('deleteMessage').textContent = '';

    resetConfirmButtons();

    document.getElementById('adminModal').classList.add('open');
    document.body.classList.add('modal-open');
});

// Vahvistusnappien nollaus
function resetConfirmButtons() {
    document.getElementById('roleSubmit').classList.remove('hidden');
    document.getElementById('roleConfirm').classList.add('hidden');

    document.getElementById('lockSubmit').classList.remove('hidden');
    document.getElementById('lockConfirm').classList.add('hidden');

    document.getElementById('deleteSubmit').classList.remove('hidden');
    document.getElementById('deleteConfirm').classList.add('hidden');
}

// Hallintaikkunan sulkeminen
function closeAdminModal() {
    document.getElementById('adminModal').classList.remove('open');
    document.body.classList.remove('modal-open');
    resetConfirmButtons();
}

document.getElementById('adminModalClose').addEventListener('click', closeAdminModal);

document.getElementById('adminDeleteCancel').addEventListener('click', closeAdminModal);

document.getElementById('adminModal').addEventListener('click', function(e) {
    if (e.target === this) closeAdminModal();
});

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeAdminModal();
});

// Ensimmäinen klikkaus pyytää vahvistuksen, toinen lähettää lomakkeen
let modalMessageTimer = null;
function scheduleModalMessageClear() {
    clearTimeout(modalMessageTimer);
    modalMessageTimer = setTimeout(function() {
        ['roleMessage', 'deleteMessage', 'lockMessage'].forEach(function(id) {
            const el = document.getElementById(id);
            if (el) { el.textContent = ''; el.classList.remove('is-success'); }
        });
    }, 8000);
}

// Roolin vaihto
document.getElementById('adminRoleForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    const confirmBtn = document.getElementById('roleConfirm');
    const roleMessage = document.getElementById('roleMessage');

    if (confirmBtn.classList.contains('hidden')) {
        const roleSelect = document.getElementById('editRole');
        const roleText = roleSelect.options[roleSelect.selectedIndex].text;
        const username = document.getElementById('adminModalUser').textContent.split(' — ')[0];
        roleMessage.textContent = 'Vaihdetaanko ' + username + ' rooliksi ' + roleText + '?';
        document.getElementById('roleSubmit').classList.add('hidden');
        confirmBtn.classList.remove('hidden');
        return;
    }

    const formData = new FormData(this);
    showLoading();
    try {
        const res = await fetch('app/actions.php', {
            method: 'POST',
            headers: { 'X-CSRF-Token': getCSRF() },
            body: formData
        });
        const data = await res.json();

        if (data.success) {
            roleMessage.textContent = data.message || 'Rooli vaihdettu.';
            roleMessage.classList.add('is-success');
        } else {
            roleMessage.textContent = data.error || 'Toiminto epäonnistui.';
            roleMessage.classList.remove('is-success');
        }

        scheduleModalMessageClear();
        resetConfirmButtons();

      if (data.success) {
            const userFilterInput = document.querySelector('input[name="user_filter"]');
            const userForm = userFilterInput ? userFilterInput.closest('form') : null;
            if (userForm) refreshUsers(userForm);

            const logFilterInput = document.querySelector('input[name="log_filter"]');
            const logForm = logFilterInput ? logFilterInput.closest('form') : null;
            if (logForm) refreshLogs(logForm);
        }
    } catch (err) {
        roleMessage.textContent = 'Verkkovirhe. Yritä uudelleen.';
        roleMessage.classList.remove('is-success');
        scheduleModalMessageClear();
        resetConfirmButtons();
    } finally {
        hideLoading();
    }
});

// Tilin lukitus ja avaus
document.getElementById('adminLockForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    const confirmBtn = document.getElementById('lockConfirm');
    const lockMessage = document.getElementById('lockMessage');

    if (confirmBtn.classList.contains('hidden')) {
        const username = document.getElementById('adminModalUser').textContent.split(' — ')[0];
        lockMessage.textContent = 'Vahvista tilin lukitustilan muutos käyttäjälle ' + username + '.';
        document.getElementById('lockSubmit').classList.add('hidden');
        confirmBtn.classList.remove('hidden');
        return;
    }

    const formData = new FormData(this);
    showLoading();
    try {
        const res = await fetch('app/actions.php', {
            method: 'POST',
            headers: { 'X-CSRF-Token': getCSRF() },
            body: formData
        });
        const data = await res.json();

        if (data.success) {
            lockMessage.textContent = data.message || 'Lukitustila muutettu.';
            lockMessage.classList.add('is-success');

            const username = document.getElementById('adminModalUser').textContent.split(' — ')[0];
            const isLocked = data.locked === 1;
            const lockStatusEl = document.getElementById('lockStatus');
            lockStatusEl.textContent = isLocked
                ? 'Käyttäjän ' + username + ' tili on tällä hetkellä lukittu. Käyttäjä ei voi kirjautua sisään.'
                : 'Käyttäjän ' + username + ' tili on tällä hetkellä auki. Käyttäjä voi kirjautua normaalisti.';
            lockStatusEl.classList.toggle('is-locked', isLocked);
            document.getElementById('lockSubmit').textContent = isLocked ? 'AVAA 🔓' : 'LUKITSE 🔒';
        } else {
            lockMessage.textContent = data.error || 'Toiminto epäonnistui.';
            lockMessage.classList.remove('is-success');
        }

        scheduleModalMessageClear();
        resetConfirmButtons();

        if (data.success) {
            const userFilterInput = document.querySelector('input[name="user_filter"]');
            const userForm = userFilterInput ? userFilterInput.closest('form') : null;
            if (userForm) refreshUsers(userForm);

            const logFilterInput = document.querySelector('input[name="log_filter"]');
            const logForm = logFilterInput ? logFilterInput.closest('form') : null;
            if (logForm) refreshLogs(logForm);
        }
    } catch (err) {
        lockMessage.textContent = 'Verkkovirhe. Yritä uudelleen.';
        lockMessage.classList.remove('is-success');
        scheduleModalMessageClear();
        resetConfirmButtons();
    } finally {
        hideLoading();
    }
});

// Tilin poisto
document.getElementById('adminDeleteForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    const confirmBtn = document.getElementById('deleteConfirm');
    const deleteMessage = document.getElementById('deleteMessage');

    if (confirmBtn.classList.contains('hidden')) {
        const username = document.getElementById('adminModalUser').textContent.split(' — ')[0];
        deleteMessage.textContent = 'Käyttäjä ' + username + ' poistetaan pysyvästi. Vahvista toiminto.';
        document.getElementById('deleteSubmit').classList.add('hidden');
        confirmBtn.classList.remove('hidden');
        return;
    }

    const formData = new FormData(this);
    showLoading();
    try {
        const res = await fetch('app/actions.php', {
            method: 'POST',
            headers: { 'X-CSRF-Token': getCSRF() },
            body: formData
        });
        const data = await res.json();

        if (data.success) {
            deleteMessage.textContent = data.message || 'Käyttäjä poistettu.';
            deleteMessage.classList.add('is-success');

            document.getElementById('adminModalUser').textContent = '';
            document.getElementById('roleTargetId').value = '';
            document.getElementById('lockTargetId').value = '';
            document.getElementById('deleteTargetId').value = '';
            document.getElementById('deleteUsername').value = '';
            document.getElementById('deleteUsername').placeholder = '';
            document.getElementById('deleteEmail').value = '';
            document.getElementById('deleteEmail').placeholder = '';

            const userFilterInput = document.querySelector('input[name="user_filter"]');
            const userForm = userFilterInput ? userFilterInput.closest('form') : null;
            if (userForm) refreshUsers(userForm);

            const logFilterInput = document.querySelector('input[name="log_filter"]');
            const logForm = logFilterInput ? logFilterInput.closest('form') : null;
            if (logForm) refreshLogs(logForm);
        } else {
            deleteMessage.textContent = data.error || 'Toiminto epäonnistui.';
            deleteMessage.classList.remove('is-success');
        }

        scheduleModalMessageClear();
        resetConfirmButtons();
    } catch (err) {
        deleteMessage.textContent = 'Verkkovirhe. Yritä uudelleen.';
        deleteMessage.classList.remove('is-success');
        scheduleModalMessageClear();
        resetConfirmButtons();
    } finally {
        hideLoading();
    }
});

// Kutsut
const inviteMessage = document.getElementById('inviteMessage');

function showInviteMessage(text, ok) {
    inviteMessage.textContent = text;
    inviteMessage.classList.toggle('is-success', ok);
}

async function refreshInvites() {
    const list = document.getElementById('inviteList');
    const formData = new FormData();
    formData.append('type', 'invites');
    try {
        const res = await fetch('app/partial-admin.php', {
            method: 'POST',
            headers: { 'X-CSRF-Token': getCSRF() },
            body: formData
        });
        if (!res.ok) throw new Error('HTTP ' + res.status);
        list.innerHTML = await res.text(); // Palvelimen valmiiksi suojaama HTML, kuten muissa taulukoissa
    } catch (err) {
        list.textContent = 'Kutsujen lataus epäonnistui. Päivitä sivu.';
    }
}

function refreshLogTable() {
    const input = document.querySelector('input[name="log_filter"]');
    if (input) refreshLogs(input.closest('form'));
}

async function postInvite(formData) {
    showLoading(true);
    try {
        const res = await fetch('app/actions.php', {
            method: 'POST',
            headers: { 'X-CSRF-Token': getCSRF() },
            body: formData
        });
        return await res.json();
    } catch (err) {
        return { success: false, error: 'Verkkovirhe. Yritä uudelleen.' };
    } finally {
        hideLoading();
    }
}

document.getElementById('inviteForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    const data = await postInvite(new FormData(this));
    showInviteMessage(data.success ? data.message : (data.error || 'Toiminto epäonnistui.'), data.success);
    if (!data.success) return; // Osoite jää kenttään, jotta lähetystä voi yrittää uudelleen
    document.getElementById('inviteEmail').value = '';
    refreshInvites();
    refreshLogTable();
});

// Kutsun peruminen
document.getElementById('inviteList').addEventListener('click', async function(e) {
    const btn = e.target.closest('.invite-revoke');
    if (!btn) return;

    if (!btn.classList.contains('is-confirming')) {
        btn.classList.add('is-confirming');
        btn.textContent = 'VAHVISTA ❌';
        return;
    }

    const formData = new FormData();
    formData.append('action', 'admin_revoke_invite');
    formData.append('invite_id', btn.dataset.inviteId);
    const data = await postInvite(formData);
    showInviteMessage(data.success ? data.message : (data.error || 'Toiminto epäonnistui.'), data.success);
    refreshInvites();
    if (data.success) refreshLogTable();
});

// Käynnistys
setupAdminForms();
startAdminIntro();
refreshInvites();
