<?php
// ================================
// rekisteroidy.php — tilin luonti kutsulinkillä
//
// Kutsukoodi on linkin #-osassa (rekisteroidy.php#kutsu=KOODI), joten
// selain ei lähetä sitä palvelimelle sivua avattaessa eikä se päädy lokeihin.
// rekisteroidy.js lukee koodin ja lisää sen lomakkeeseen.
// Kutsu tarkistetaan aina palvelimella: app/actions.php, handleRegister()
// ================================
// Etsitään zombie-config-kansio — tarkistetaan ensin yksi taso ylös, sitten kaksi
// Paikallisesti kansio on yhden tason päässä, palvelimella kahden
$cfgDir = is_dir(dirname(__DIR__) . '/zombie-config')
    ? dirname(__DIR__) . '/zombie-config'
    : dirname(dirname(__DIR__)) . '/zombie-config';
require_once $cfgDir . '/session-config.php'; // Istuntoasetukset ENSIN
require_once $cfgDir . '/db.php';             // Tietokantayhteys

// Haetaan kenttien arvot sessiosta, jos rekisteröinti epäonnistui
$form_username = $_SESSION['form_username'] ?? ''; // Käyttäjänimi palautetaan kenttään
$form_email    = $_SESSION['form_email']    ?? ''; // Sähköposti palautetaan kenttään

// Palvelin hylkäsi kutsun — rekisteroidy.js unohtaa koodin eikä näytä lomaketta uudelleen
$inviteRejected = !empty($_SESSION['invite_rejected']);
unset($_SESSION['form_username'], $_SESSION['form_email'], $_SESSION['invite_rejected']); // Poistetaan sessiosta heti ettei näy enää seuraavalla latauksella

// Bottisuojaus: tallennetaan aika jolloin lomake avattiin ensimmäisen kerran. actions.php hylkää liian nopean rekisteröitymisen
// Aikaa ei nollata uudella latauksella, jotta virheen korjaava käyttäjä ei joudu odottamaan uudelleen
if (!isset($_SESSION['register_form_opened'])) {
    $_SESSION['register_form_opened'] = time();
}
?>
<!DOCTYPE html>
<html lang="fi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>Zombie Recruit</title>
    <meta name="description" content="Zombie To-Do — tilin luonti kutsulla.">
    <link rel="icon" type="image/svg+xml" href="assets/img/favicon.svg">
    <link rel="apple-touch-icon" sizes="180x180" href="assets/img/apple-touch-icon.png">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body<?= $inviteRejected ? ' data-invite-rejected="1"' : '' ?>>
    <div class="blood"></div>

    <div class="container no-caret">
        <img src="assets/img/Herokuva.webp" class="hero" alt="Zombie To-Do" width="1200" height="630" fetchpriority="high">

        <h1>ZOMBIE RECRUIT</h1>

        <?php if (!empty($_SESSION['error'])): ?>
            <div class="auth-error">
                <?= htmlspecialchars($_SESSION['error']); ?>
                <?php unset($_SESSION['error']); ?>
            </div>
        <?php endif; ?>

        <div class="auth-box reset-invalid" id="inviteNotice">
            <div class="reset-invalid-icon">🧟</div>
            <h2 class="auth-title">Vain kutsutuille</h2>
            <p>Tilin voi luoda vain kutsulla.</p>
            <p>Avaa ylläpitäjältä saamasi kutsulinkki kokonaan.</p>
            <a href="index.php" class="reset-back-btn">↩ Takaisin kirjautumiseen</a>
        </div>

        <div class="auth-box" id="registerBox" hidden>
            <h2 class="auth-title">Rekisteröidy</h2>
            <form method="POST" action="app/actions.php" autocomplete="off" data-loading>
                <input type="hidden" name="action" value="register">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCSRFToken(), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="invite" id="inviteCode" value="">
                <div class="form-extra" aria-hidden="true">
                    <label for="registerWebsite">Jätä tämä kenttä tyhjäksi</label>
                    <input type="text" id="registerWebsite" name="website" value="" tabindex="-1" autocomplete="off">
                </div>
                <label>Käyttäjänimi</label>
                <input type="text" name="username" value="<?= htmlspecialchars($form_username) ?>" placeholder="ZombieMaster91" required minlength="3" maxlength="30" autocomplete="off">
                <label>Sähköposti</label>
                <input type="email" name="email" value="<?= htmlspecialchars($form_email) ?>" placeholder="example@domain.com" required autocomplete="off">
                <label>Salasana</label>
                <div class="password-field">
                    <input type="password" name="password" placeholder="********" required minlength="10" maxlength="72" autocomplete="off">
                    <button type="button" class="password-eye" aria-label="Näytä salasana">👁️</button>
                </div>
                <label>Toista salasana</label>
                <div class="password-field">
                    <input type="password" name="password_confirm" placeholder="********" required minlength="10" maxlength="72" autocomplete="off">
                    <button type="button" class="password-eye" aria-label="Näytä salasana">👁️</button>
                </div>
                <div class="checkbox-wrapper no-caret">
                    <label for="acceptPrivacyPolicy" class="checkbox-label">
                        <input type="checkbox" id="acceptPrivacyPolicy" name="terms" required>
                        Hyväksyn
                        <button type="button" class="link-btn">käyttöehdot</button> ja
                        <button type="button" class="link-btn">tietosuojaselosteen</button>.
                    </label>
                </div>
                <button type="submit">Rekisteröidy 🧟‍♂️</button>
            </form>
        </div>
    </div>

<?php require __DIR__ . '/app/legal-modals.php'; // Käyttöehdot ja tietosuojaseloste, samat kuin etusivulla ?>
<script src="assets/js/ui.js"></script>
<script src="assets/js/rekisteroidy.js"></script>
</body>
</html>
