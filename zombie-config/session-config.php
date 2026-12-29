<?php
// ================================
// session-config.php — istuntoasetukset tietokantayhteydelle ja HTTP-turvaheaderit
// ================================

// Tarkistetaan onko istunto käynnissä
// Jos ei ole, tehdään seuraavat asetukset
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', 1); // Hyväksytään vain itse luodut istunnot. Ulkopuoliset istunnot hylätään.
    ini_set('session.use_only_cookies', 1); // Istunto kulkee vain evästeillä, ei näy URL-osoitteessa
    ini_set('session.cookie_httponly', 1); // Eväste ei näy JavaScriptille, suojaa XSS-hyökkäyksiltä
    // Secure-eväste kulkee vain HTTPS-yhteydellä. Päätellään itse pyynnöstä, koska .env ladataan vasta db.php:ssä
    // eikä APP_ENV ole vielä tässä vaiheessa käytettävissä. Paikallisesti (http://localhost) suojaus jää pois, jotta kirjautuminen toimii.
    $isHttps = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
    ini_set('session.cookie_secure', $isHttps ? 1 : 0);
    ini_set('session.cookie_samesite', 'Strict'); // Lähetä eväste vain jos pyyntö tulee samalta sivustolta — ei koskaan ulkopuolelta
    ini_set('session.gc_maxlifetime', 3600); // Istunto vanhenee tunnin kuluttua
    ini_set('session.use_trans_sid', 0); //Estetään istuntotunnuksen näkyminen osoitepalkissa
    ini_set('session.cookie_lifetime', 0); // Eväste vanhenee, kun selain suljetaan
    session_name('Bub');  // Vaihdetaan istuntoevästeen oletusnimi PHPSESSID -> Bub. Zombie teemaan sopiva nimi.
    session_start(); // Käynnistetään istunto. Tämä on pakollista, jotta istunto toimii ja käyttäjätiedot säilyvät sivujen välillä.

}
