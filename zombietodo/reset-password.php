<?php
// ================================
// reset-password.php — Salasanan nollaus-sivu
// ================================

// Etsitään zombie-config-kansio — tarkistetaan ensin yksi taso ylös, sitten kaksi
// Paikallisesti kansio on yhden tason päässä, palvelimella kahden
$cfgDir = is_dir(dirname(__DIR__) . '/zombie-config')
    ? dirname(__DIR__) . '/zombie-config'
    : dirname(dirname(__DIR__)) . '/zombie-config';
require_once $cfgDir . '/session-config.php'; // Istuntoasetukset ENSIN
require_once $cfgDir . '/db.php';             // Tietokantayhteys

// Palautuskoodi on linkin #-osassa (reset-password.php#token=KOODI), joten se ei tule palvelimelle
// sivua avattaessa. reset-password.js lisää sen lomakkeeseen, ja actions.php tarkistaa sen.
$resetRejected = !empty($_SESSION['reset_rejected']); // Palvelin hylkäsi koodin — ei näytetä lomaketta uudelleen
unset($_SESSION['reset_rejected']);

// Haetaan mahdollinen virhe/onnistumisviesti sessiosta (lomakkeen lähetyksen jälkeen)
$resetError   = $_SESSION['reset_error']   ?? '';
$resetSuccess = $_SESSION['reset_success'] ?? '';
unset($_SESSION['reset_error'], $_SESSION['reset_success']);

?>
<!DOCTYPE html>
<html lang="fi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Zombie Reset</title>
    <meta name="description" content="Zombie To-Do — salasanan palautus."> <!-- Selaimen ja hakukoneiden kuvausteksti -->
    <link rel="icon" type="image/png" href="assets/img/favicon.png">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body<?= $resetRejected ? ' data-reset-rejected="1"' : '' ?>>
    <!-- Veriantimaatio -->
    <div class="blood"></div>

    <div class="container no-caret">
        <img src="assets/img/Herokuva.webp" class="hero" alt="Zombie To-Do" width="1200" height="630" fetchpriority="high">

        <h1>ZOMBIE RESET</h1>

        <?php if ($resetError !== ''): ?>
            <div class="auth-error"><?= htmlspecialchars($resetError) ?></div>
        <?php endif; ?>

        <?php if ($resetSuccess !== ''): ?>
            <div class="auth-success"><?= htmlspecialchars($resetSuccess) ?></div>
        <?php endif; ?>

        <!-- Salasanan vaihtolomake. Piilossa kunnes reset-password.js löytää koodin linkistä. Koodi tarkistetaan aina palvelimella -->
            <div class="auth-box" id="resetBox" hidden>
                <h2 class="auth-title">Aseta uusi salasana</h2>
                <form method="POST" action="app/actions.php" autocomplete="off" data-loading>
                    <input type="hidden" name="action" value="complete_password_reset">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCSRFToken(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="token" id="resetToken" value=""> <!-- reset-password.js täyttää -->

                    <label>Uusi salasana</label>
                    <div class="password-field">
                        <input type="password" name="password" placeholder="********" required minlength="10" maxlength="72" autocomplete="off">
                        <button type="button" class="password-eye" aria-label="Näytä salasana">👁️</button>
                    </div>

                    <label>Toista uusi salasana</label>
                    <div class="password-field">
                        <input type="password" name="password_confirm" placeholder="********" required minlength="10" maxlength="72" autocomplete="off">
                        <button type="button" class="password-eye" aria-label="Näytä salasana">👁️</button>
                    </div>

                    <button type="submit">Vaihda salasana 🔑</button>
                </form>
            </div>
            <!-- Koodi ei kelpaa tai puuttuu -->
            <div class="auth-box reset-invalid" id="resetNotice">
                <div class="reset-invalid-icon">🧟</div>
                <h2 class="auth-title">Linkki ei kelpaa</h2>
                <p>Palautuslinkki on vanhentunut tai jo käytetty.</p>
                <p>Voit pyytää uuden linkin kirjautumissivulta.</p>
                <a href="index.php" class="reset-back-btn">↩ Takaisin kirjautumiseen</a>
            </div>
    </div>
<!-- JavaScript -->
    <script src="assets/js/ui.js"></script>
    <script src="assets/js/reset-password.js"></script>
</body>
</html>
