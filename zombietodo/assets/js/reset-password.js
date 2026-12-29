'use strict';
// ================================
// reset-password.js
//
// Lukee salasanan palautuskoodin linkin #-osasta ja
// lisää sen lomakkeeseen. #-osa ei koskaan lähde
// palvelimelle osoitteen mukana, joten koodi ei
// päädy lokeihin. Toimii samoin kuin rekisteroidy.js.
//
// Palvelin tarkistaa koodin aina itse.
// ================================
(function() {
    const STORAGE_KEY = 'zombie_palautus';
    const VALID_CODE = /^[a-f0-9]{64}$/;

    const box = document.getElementById('resetBox');
    const notice = document.getElementById('resetNotice');
    const field = document.getElementById('resetToken');
    if (!box || !notice || !field) return;

    // sessionStorage voi olla estetty selaimen asetuksissa — sivu toimii silti ilman sitä
    function store(code) { try { sessionStorage.setItem(STORAGE_KEY, code); } catch (e) { /* ei käytössä */ } }
    function forget() { try { sessionStorage.removeItem(STORAGE_KEY); } catch (e) { /* ei käytössä */ } }
    function stored() { try { return sessionStorage.getItem(STORAGE_KEY) || ''; } catch (e) { return ''; } }

    // Lukee koodin osoiteriviltä ja poistaa sen siitä, ettei se jää selaushistoriaan
    function takeCodeFromUrl() {
        const code = new URLSearchParams(window.location.hash.slice(1)).get('token') || '';
        if (code) history.replaceState(null, '', window.location.pathname);
        return code.trim().toLowerCase();
    }

    function show(code) {
        const ok = VALID_CODE.test(code);
        field.value = ok ? code : '';
        box.hidden = !ok;
        notice.hidden = ok;
    }

    // Palvelin hylkäsi edellisen koodin — unohdetaan se
    if (document.body.dataset.resetRejected === '1') forget();

    const fromUrl = takeCodeFromUrl();
    if (fromUrl) store(fromUrl);
    show(fromUrl || stored());

    // Uusi palautuslinkki voidaan avata samaan välilehteen ilman sivulatausta
    window.addEventListener('hashchange', function() {
        const code = takeCodeFromUrl();
        if (!code) return;
        store(code);
        show(code);
    });
})();
