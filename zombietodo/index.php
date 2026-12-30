<?php
// ================================
// index.php — pääsivu, joka sisältää kirjautumislomakkeen. Tili luodaan kutsulinkillä sivulla rekisteroidy.php
// ================================
// Etsitään zombie-config-kansio — tarkistetaan ensin yksi taso ylös, sitten kaksi
// Paikallisesti kansio on yhden tason päässä, palvelimella kahden
$cfgDir = is_dir(dirname(__DIR__) . '/zombie-config')
    ? dirname(__DIR__) . '/zombie-config'
    : dirname(dirname(__DIR__)) . '/zombie-config';
require_once $cfgDir . '/session-config.php'; // Istuntoasetukset ENSIN
require_once $cfgDir . '/db.php';             // Tietokantayhteys

// Haetaan mahdollisesti tallennetut kenttien arvot sessiosta
// Nämä täytetään takaisin lomakkeelle jos kirjautuminen epäonnistui
$form_login_email = $_SESSION['form_login_email'] ?? ''; // Sähköposti palautetaan kirjautumiskenttään virheen jälkeen
unset($_SESSION['form_login_email']); // Poistetaan sessiosta heti ettei näy enää seuraavalla latauksella

// ===========================================================
// HORROR QUOTE API
// ===========================================================
$apiKey = $_ENV['API_NINJAS_KEY'] ?? ''; // Haetaan API-avain .env tiedostosta $_ENV muuttujan kautta. Jos avainta ei löydy, käytetään tyhjää merkkijonoa.
$quoteText = "The signal has been lost..."; // Oletusteksti joka näytetään jos API-haku epäonnistuu.

// Sitaatti haetaan enintään kerran 10 minuutissa ja säilytetään palvelimen väliaikaiskansiossa.
// Näin botit eivät voi kuluttaa API-kiintiötä tai hidastaa sivua lataamalla sitä toistuvasti.
$quoteCache = sys_get_temp_dir() . '/zombietodo_quote_' . md5(__DIR__) . '.txt';
$cachedQuote = is_file($quoteCache) ? (string) @file_get_contents($quoteCache) : '';
if ($cachedQuote !== '') {
    $quoteText = $cachedQuote; // Näytetään viimeksi haettu sitaatti, myös silloin kun uusi haku epäonnistuu
}
$quoteIsFresh = is_file($quoteCache) && time() - (int) @filemtime($quoteCache) < 600; // 600 s = 10 min

if ($apiKey !== '' && !$quoteIsFresh) { // Tehdään API-kutsu vain jos avain on asetettu .env-tiedostossa ja sitaatti on vanhentunut
    @touch($quoteCache); // Merkitään haku tehdyksi heti, jotta samaan aikaan tulevat lataukset eivät tee omaa hakua
    $curl = curl_init(); // Alustetaan cURL-yhteys ulkoista API-pyyntöä varten.

    curl_setopt_array($curl, [ // Määritellään cURL-asetukset taulukossa.
        CURLOPT_URL => "https://api.api-ninjas.com/v2/randomquotes", // API-osoite josta haetaan satunnainen sitaatti.
        CURLOPT_RETURNTRANSFER => true, // Palauttaa API-vastauksen tekstinä muuttujaan tulostamisen sijaan.
        CURLOPT_TIMEOUT => 5, // Enintään 5 sekuntia — sen jälkeen näytetään oletusteksti eikä sivu jumitu.
        CURLOPT_HTTPHEADER => [ // Lähetetään HTTP-headerit API-palvelulle.
            "X-Api-Key: $apiKey" // Lähetetään API-avain headerissa API-palvelun tunnistautumista varten.
        ]
    ]);

    $response = curl_exec($curl); // Suoritetaan API-pyyntö ja tallennetaan vastaus muuttujaan.
    $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE); // Tarkistetaan HTTP-statuskoodi — 200 tarkoittaa onnistunutta vastausta.
    if ($response !== false && $httpCode === 200) { // Tarkistetaan että API palautti onnistuneen vastauksen.
        $quoteData = json_decode($response, true); // Muutetaan JSON-muotoinen vastaus PHP-taulukoksi.

        if (!empty($quoteData[0]['quote'])) { // Tarkistetaan että vastauksessa löytyy quote-kenttä.
            $quoteText = $quoteData[0]['quote']; // Tallennetaan API:lta saatu sitaatti muuttujaan.
            @file_put_contents($quoteCache, $quoteText, LOCK_EX); // Talteen seuraavia latauksia varten
        }
    }
}

?>
<!DOCTYPE html>
<html lang="fi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Zombie To-Do</title>
    <meta name="description" content="Zombie To-Do — selviä apokalypsistä hallitsemalla tehtäväsi. Kirjaudu sisään ja pidä zombit loitolla.">
    <link rel="canonical" href="https://zombietodo.jaricode.fi/">
    <link rel="icon" type="image/svg+xml" href="assets/img/favicon.svg">
    <link rel="apple-touch-icon" sizes="180x180" href="assets/img/apple-touch-icon.png">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <div class="blood"></div>
    <div class="container no-caret" >

        <img src="assets/img/Herokuva.webp" class="hero" alt="Zombie To-Do" width="1200" height="630"fetchpriority="high">

        <div class="wip-banner">🩸 THE UNDEAD ARE ORGANIZING TASKS... 🩸</div>

        <div class="quote-box">
            <div class="quote-title">☠ SURVIVOR MESSAGE ☠</div>
            <div id="quoteText">
                "<?= htmlspecialchars($quoteText) ?>"
            </div>
        </div>

        <h1>ZOMBIE LOGIN</h1>

        <?php if (!empty($_SESSION['error'])): ?>
            <div class="auth-error">
                <?= htmlspecialchars($_SESSION['error']); ?>
                <?php unset($_SESSION['error']); ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($_SESSION['success'])): ?>
            <div class="auth-success">
                <?= htmlspecialchars($_SESSION['success']); ?>
                <?php unset($_SESSION['success']); ?>
            </div>
        <?php endif; ?>

        <div class="auth-box">
            <h2 class="auth-title">Kirjaudu sisään</h2>
            <form method="POST" action="app/actions.php" autocomplete="off" data-loading>
                <input type="hidden" name="action" value="login">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCSRFToken(), ENT_QUOTES, 'UTF-8') ?>">
                <label>Sähköposti</label>
                <input type="email" name="email" value="<?= htmlspecialchars($form_login_email) ?>" placeholder="example@domain.com" required autocomplete="off">
                <label>Salasana</label>
                <div class="password-field">
                    <input type="password" name="password" placeholder="********" required minlength="10" maxlength="72" autocomplete="off">
                    <button type="button" class="password-eye" aria-label="Näytä salasana">👁️</button>
                </div>
                <button type="submit">Kirjaudu sisään 🔑</button>
                <button type="button" class="forgot-link" id="openResetModal">Vai unohtuiko salasanasi? 🧟</button>
            </form>
        </div>

        <p class="legal-links">
            <button type="button" class="link-btn">Käyttöehdot</button>
            <button type="button" class="link-btn">Tietosuojaseloste</button>
        </p>
    </div>

<div class="legal-overlay no-caret" id="resetModal" role="dialog" aria-modal="true" aria-labelledby="resetModalTitle">
    <div class="legal-modal">
        <div class="legal-header">
            <h2 id="resetModalTitle">SALASANAN PALAUTUS 🧟</h2>
            <button class="legal-close" aria-label="Sulje">✕</button>
        </div>
        <div class="legal-body">
            <p>Syötä käyttäjänimesi ja sähköpostiosoitteesi. Jos tiedot täsmäävät, lähetämme palautuslinkin sähköpostiisi.</p>

            <form action="app/actions.php" method="POST" data-loading>
                <input type="hidden" name="action" value="request_password_reset">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCSRFToken(), ENT_QUOTES, 'UTF-8') ?>">

                <label for="resetUsername">Käyttäjänimi</label>
                <input type="text" id="resetUsername" name="username" required autocomplete="off" placeholder="ZombieMaster91">

                <label for="resetEmailInput">Sähköposti</label>
                <input type="email" id="resetEmailInput" name="email" required autocomplete="off" placeholder="example@domain.com">

                <button type="submit" class="legal-close-btn">LÄHETÄ LINKKI 📧</button>
            </form>
        </div>
    </div>
</div>

<?php require __DIR__ . '/app/legal-modals.php'; // Käyttöehdot ja tietosuojaseloste, samat kuin kutsusivulla ?>
<script src="assets/js/ui.js"></script>
</body>
</html>
