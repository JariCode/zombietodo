'use strict';
// ui.js — kaikkien sivujen yhteiset toiminnot

// Salasanan näyttö ja piilotus
document.querySelectorAll('.password-field .password-eye').forEach(function(btn) {
    btn.addEventListener('click', function() {
        const input = btn.parentElement.querySelector('input');
        if (!input) return;

        const isHidden = input.type === 'password';
        input.type = isHidden ? 'text' : 'password';

        btn.setAttribute('aria-label', isHidden ? 'Piilota salasana' : 'Näytä salasana');
    });
});

// Virhe- ja onnistumisviestien häivytys
document.querySelectorAll('.auth-error, .auth-success').forEach(function(msg) {
    setTimeout(function() {
        msg.style.transition = 'opacity 1s';
        msg.style.opacity = '0';
        setTimeout(function() {
            if (msg && msg.parentNode) {
                msg.parentNode.removeChild(msg);
            }
        }, 1000);
    }, 8000);
});

// Käyttöehtojen, tietosuojaselosteen ja salasanan palautuksen ikkunat
document.querySelectorAll('.link-btn').forEach(function(btn) {
    btn.addEventListener('click', function() {
        const type = btn.textContent.trim().toLowerCase().startsWith('käyttöehdot') ? 'terms' : 'privacy';
        openLegalModal(type);
    });
});

const openResetBtn = document.getElementById('openResetModal');
if (openResetBtn) {
    openResetBtn.addEventListener('click', function() {
        const overlay = document.getElementById('resetModal');
        if (!overlay) return;
        overlay.classList.add('open');
        document.body.classList.add('modal-open');
    });
}

function openLegalModal(type) {
    const id = type === 'terms' ? 'legalTerms' : 'legalPrivacy';
    const overlay = document.getElementById(id);
    if (!overlay) return;
    overlay.classList.add('open');
    document.body.classList.add('modal-open');

    const body = overlay.querySelector('.legal-body');
    if (body) body.scrollTop = 0;
}

function closeLegalModal(overlay) {
    if (!overlay) return;
    overlay.classList.remove('open');
    document.body.classList.remove('modal-open');
}

document.querySelectorAll('.legal-overlay').forEach(function(overlay) {
    const closeBtn = overlay.querySelector('.legal-close');
    if (closeBtn) {
        closeBtn.addEventListener('click', function() { closeLegalModal(overlay); });
    }
    const closeFooterBtn = overlay.querySelector('.legal-close-btn');
    if (closeFooterBtn) {
        closeFooterBtn.addEventListener('click', function() { closeLegalModal(overlay); });
    }
    overlay.addEventListener('click', function(e) {
        if (e.target === overlay) closeLegalModal(overlay);
    });
});

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        document.querySelectorAll('.legal-overlay.open').forEach(function(overlay) {
            closeLegalModal(overlay);
        });
    }
});

// Latausindikaattori. Tyylit tulevat style.css:stä, koska CSP estää inline-tyylit
function ensureLoadingOverlay() {
    let overlay = document.getElementById('loadingOverlay');
    if (overlay) return overlay;

    overlay = document.createElement('div');
    overlay.id = 'loadingOverlay';
    overlay.className = 'loading-overlay';
    overlay.setAttribute('aria-hidden', 'true');
    overlay.setAttribute('role', 'status');

    const spinner = document.createElement('div');
    spinner.className = 'loading-spinner';

    const text = document.createElement('div');
    text.className = 'loading-text';
    text.textContent = 'Ladataan...';

    overlay.appendChild(spinner);
    overlay.appendChild(text);
    document.body.appendChild(overlay);

    return overlay;
}

// Viive (ms), jotta nopeat pyynnöt eivät välähdytä latausindikaattoria
const LOADING_SHOW_DELAY_MS = 350;

let loadingShowTimeoutId = null;

// immediate=true näyttää indikaattorin heti. Käytetään lomakkeissa, jotka lataavat sivun uudelleen
function showLoading(immediate) {
    if (loadingShowTimeoutId) {
        clearTimeout(loadingShowTimeoutId);
        loadingShowTimeoutId = null;
    }

    const overlay = ensureLoadingOverlay();

    if (immediate) {
        overlay.classList.add('active');
        overlay.setAttribute('aria-hidden', 'false');
        return;
    }

    loadingShowTimeoutId = setTimeout(function() {
        loadingShowTimeoutId = null;
        overlay.classList.add('active');
        overlay.setAttribute('aria-hidden', 'false');
    }, LOADING_SHOW_DELAY_MS);
}

// Kutsutaan aina finally-lohkossa, ettei indikaattori jää päälle
function hideLoading() {
    if (loadingShowTimeoutId) {
        clearTimeout(loadingShowTimeoutId);
        loadingShowTimeoutId = null;
    }
    const overlay = document.getElementById('loadingOverlay');
    if (!overlay) return;
    overlay.classList.remove('active');
    overlay.setAttribute('aria-hidden', 'true');
}

// Selain voi palauttaa sivun välimuistista taaksepäin-napilla
ensureLoadingOverlay();
window.addEventListener('pageshow', hideLoading);

// Lomakkeet, jotka lataavat sivun uudelleen (data-loading)
document.querySelectorAll('form[data-loading]').forEach(function(form) {
    form.addEventListener('submit', function() {
        showLoading(true);
    });
});