<?php
// ================================
// profile.php — käyttäjän profiilisivu, jossa käyttäjä voi muuttaa tietojaan, vaihtaa salasanansa tai poistaa tilinsä
// ================================
// Etsitään zombie-config-kansio — tarkistetaan ensin yksi taso ylös, sitten kaksi
// Paikallisesti kansio on yhden tason päässä, palvelimella kahden
$cfgDir = is_dir(dirname(__DIR__) . '/zombie-config')
    ? dirname(__DIR__) . '/zombie-config'
    : dirname(dirname(__DIR__)) . '/zombie-config';
require_once $cfgDir . '/session-config.php'; // Istuntoasetukset ENSIN
require_once $cfgDir . '/db.php';             // Tietokantayhteys

// Tarkistetaan että käyttäjä on kirjautunut sisään
// Kirjautumaton käyttäjä ohjataan takaisin kirjautumissivulle
if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

// Tarkistetaan istunnon vanheneminen
// Jos tunti on kulunut ilman toimintaa, kirjaudutaan ulos automaattisesti
if (!validateSessionTimeout()) {
    $_SESSION['error'] = 'Kirjautuminen on vanhentunut. Kirjaudu uudelleen.';
    header('Location: index.php');
    exit;
}

// Luodaan tai palautetaan CSRF-token sivun latauksen yhteydessä
generateCSRFToken();

// Apufunktio — suojaa XSS-hyökkäyksiltä muuttamalla erikoismerkit turvalliseen muotoon
function clean($v) { return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8'); }

// Haetaan kirjautuneen käyttäjän tiedot
$uid = intval($_SESSION['user_id']);
$user = $conn->prepare("SELECT username, email FROM users WHERE id=?");
$user->bind_param('i', $uid);
$user->execute();
$result = $user->get_result();
$userData = $result->fetch_assoc();

$username = $userData['username'] ?? '';
$email = $userData['email'] ?? '';
?>
<!DOCTYPE html>
<html lang="fi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Zombie Profile</title>
    <meta name="description" content="Zombie To-Do — muokkaa profiiliasi, vaihda salasana tai poista tilisi.">
    <link rel="icon" type="image/svg+xml" href="assets/img/favicon.svg">
    <link rel="apple-touch-icon" sizes="180x180" href="assets/img/apple-touch-icon.png">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>

    <div class="blood"></div>

    <div class="container no-caret">

        <img src="assets/img/Herokuva.webp" class="hero" alt="Zombie To-Do" width="1200" height="630" fetchpriority="high">

        <div class="header-bar">
            <span class="welcome-text">Tervetuloa, <?= htmlspecialchars($_SESSION['username']) ?>!</span>
            <div class="header-links">
                <a href="tasks.php" class="header-link">Tehtävälista&nbsp;⚔️</a>
                <?php if (($_SESSION['role'] ?? '') === 'admin'): ?>
                    <a href="admin.php" class="header-link">Admin&#8209;paneeli&nbsp;⚙️</a>
                <?php endif; ?>
                <form method="POST" action="app/actions.php" data-loading>
                    <input type="hidden" name="action" value="logout">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCSRFToken(), ENT_QUOTES, 'UTF-8') ?>">
                    <button type="submit" class="header-link">Kirjaudu&nbsp;ulos&nbsp;❌</button>
                </form>
            </div>
        </div>

        <h1>ZOMBIE UPDATE</h1>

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
            <h2 class="auth-title">Zombie Profiili</h2>

            <form method="POST" action="app/actions.php" autocomplete="off" data-loading>
                <input type="hidden" name="action" value="update_profile">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCSRFToken(), ENT_QUOTES, 'UTF-8') ?>">

                <label>Käyttäjänimi</label>
                <input type="text" name="username" placeholder="<?= clean($username) ?>" required autocomplete="off" minlength="3" maxlength="30">

                <label>Sähköposti</label>
                <input type="email" name="email" placeholder="<?= clean($email) ?>" required autocomplete="off">

                <button type="submit">Tallenna muutokset 🧠</button>
            </form>
        </div>

        <div class="auth-box">
            <h2 class="auth-title">Vaihda salasana 🔒</h2>

            <form method="POST" action="app/actions.php" data-loading>
                <input type="hidden" name="action" value="change_password">
                 <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCSRFToken(), ENT_QUOTES, 'UTF-8') ?>">

                <label>Vanha salasana</label>
                <div class="password-field">
                    <input type="password" name="old_password" placeholder="********" required autocomplete="off">
                    <button type="button" class="password-eye" aria-label="Näytä salasana">👁️</button>
                </div>

                <label>Uusi salasana</label>
                <div class="password-field">
                    <input type="password" name="new_password" placeholder="********" required autocomplete="off" minlength="10" maxlength="72">
                    <button type="button" class="password-eye" aria-label="Näytä salasana">👁️</button>
                </div>

                <label>Uusi salasana uudelleen</label>
                <div class="password-field">
                    <input type="password" name="new_password2" placeholder="********" required autocomplete="off" minlength="10" maxlength="72">
                    <button type="button" class="password-eye" aria-label="Näytä salasana">👁️</button>
                </div>

                <button type="submit">Vaihda salasana 🔒</button>
            </form>
        </div>

        <div class="auth-box">
            <h2 class="auth-title">Poista tili 🪦</h2>

            <form method="POST" action="app/actions.php" autocomplete="off" data-loading>
                <input type="hidden" name="action" value="delete_account">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCSRFToken(), ENT_QUOTES, 'UTF-8') ?>">

                <label>Käyttäjänimi</label>
                <input type="text" name="confirm_username" placeholder="<?= clean($username) ?>" required autocomplete="off" minlength="3" maxlength="30">

                <label>Sähköposti</label>
                <input type="email" name="confirm_email" placeholder="<?= clean($email) ?>" required autocomplete="off">

                <label>Vahvista salasana</label>
                <div class="password-field">
                    <input type="password" name="confirm_password" placeholder="********" required autocomplete="off">
                    <button type="button" class="password-eye" aria-label="Näytä salasana">👁️</button>
                </div>

                <button type="submit">Poista tili pysyvästi 🩸</button>
            </form>
        </div>

    </div>

    <script src="assets/js/ui.js"></script>

</body>
</html>