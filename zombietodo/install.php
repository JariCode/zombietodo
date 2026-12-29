<?php
// ================================
// install.php
//
// Tämä tiedosto luo tietokantataulut
// sovelluksen asennuksen yhteydessä ja
// päivittää vanhan tietokannan uuteen versioon.
//
// Vanhassa tietokannassa lisätään vain se mikä
// puuttuu. Käyttäjiä, tehtäviä tai muita tietoja
// ei poisteta eikä muuteta. Tiedoston voi ajaa
// turvallisesti uudelleen.
//
// Ajetaan selaimessa:
// sivusto.fi/install.php
//
// TÄRKEÄÄ: Poista tämä tiedosto palvelimelta
// asennuksen jälkeen. Jos tiedosto jää
// palvelimelle, kuka tahansa voi avata sen
// selaimessa.
// ================================
// Etsitään zombie-config-kansio — tarkistetaan ensin yksi taso ylös, sitten kaksi
// Paikallisesti kansio on yhden tason päässä, palvelimella kahden
$cfgDir = is_dir(dirname(__DIR__) . '/zombie-config')
    ? dirname(__DIR__) . '/zombie-config'
    : dirname(dirname(__DIR__)) . '/zombie-config';
require_once $cfgDir . '/session-config.php'; // Istuntoasetukset ENSIN
require_once $cfgDir . '/db.php';             // Tietokantayhteys

// Tarkistaa onko taulu jo olemassa
function tableExists($conn, $table) {
    $stmt = $conn->prepare('SELECT COUNT(*) AS cnt FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
    $stmt->bind_param('s', $table);
    $stmt->execute();
    $found = $stmt->get_result()->fetch_assoc()['cnt'] > 0;
    $stmt->close();
    return $found;
}

$isNewInstall   = !tableExists($conn, 'users');   // Uusi asennus vai vanhan tietokannan päivitys
$invitesMissing = !tableExists($conn, 'invites'); // Kutsutaulu puuttuu ennen kutsurekisteröintiä tehdyistä tietokannoista
$addedEvents    = [];                             // Lokiin lisätyt uudet tapahtumatyypit

try {

// ===========================================================
// LUODAAN TIETOKANTATAULUT
// ===========================================================

// Käyttäjätaulu — tallentaa rekisteröityneet käyttäjät
$conn->query("
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,          -- Käyttäjätunniste, joka kasvaa automaattisesti
    username VARCHAR(50) NOT NULL,              -- Käyttäjätunnus, joka ei saa olla tyhjä. Maksimi 50 merkkiä.
    email VARCHAR(100) NOT NULL UNIQUE,         -- Sähköpostiosoite, uniikki — ei saa olla sama kuin toisella käyttäjällä
    password VARCHAR(255) NOT NULL,             -- Salasana, tallennetaan hashattuna. Maksimi 255 merkkiä.
    role ENUM('user','admin') NOT NULL DEFAULT 'user', -- Käyttäjätaso, oletuksena 'user'
    login_attempts INT NOT NULL DEFAULT 0,      -- Väärät kirjautumisyritykset — nollataan onnistuneen kirjautumisen jälkeen
    login_locked_until DATETIME NULL,           -- Kirjautumislukituksen päättymisaika — NULL tarkoittaa ei lukittu
    admin_locked TINYINT(1) NOT NULL DEFAULT 0,  -- Adminin asettama lukitus: 0 = ei lukittu, 1 = lukittu. Estää kirjautumisen kunnes admin avaa.
    last_operation_id INT NULL,                 -- Viimeksi valittu operaatio — muistetaan yli uloskirjautumisen. FK lisätään erikseen alla, koska operations-taulua ei ole vielä tässä vaiheessa.
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, -- Käyttäjätiedot luotiin, asetetaan automaattisesti nykyhetkeen
    updated_at TIMESTAMP NULL ON UPDATE CURRENT_TIMESTAMP -- Käyttäjätiedot päivitettiin, asetetaan automaattisesti nykyhetkeen
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

// Operaatiotaulu — käyttäjän projektit ("operaatiot") joiden alle tehtävät ryhmitellään
$conn->query("
CREATE TABLE IF NOT EXISTS operations (
    id INT AUTO_INCREMENT PRIMARY KEY,          -- Jokaiselle operaatiolle oma numero, kasvaa automaattisesti
    user_id INT NOT NULL,                       -- Kenen operaatio on, pakollinen
    name VARCHAR(100) NOT NULL,                 -- Operaation nimi, maksimissaan 100 merkkiä, pakollinen
    description VARCHAR(255) NULL,              -- Vapaaehtoinen lyhyt kuvaus, maksimissaan 255 merkkiä
    color VARCHAR(7) NULL,                      -- Vapaaehtoinen tunnusväri hex-muodossa, esim. #cc0000
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, -- Milloin operaatio luotiin, täyttyy automaattisesti
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE -- Jos käyttäjä poistetaan, poistetaan myös hänen operaationsa
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

// users.last_operation_id -> operations(id) lisätään vasta nyt, koska operations-taulua
// ei ollut vielä olemassa kun users luotiin. ON DELETE SET NULL — jos viimeksi valittu
// operaatio poistetaan, kenttä vain nollautuu eikä mikään kaadu.
// Vain uudessa asennuksessa — vanhassa tietokannassa viittaus on jo olemassa.
if ($isNewInstall) {
$conn->query("
ALTER TABLE users
    ADD FOREIGN KEY (last_operation_id) REFERENCES operations(id) ON DELETE SET NULL
");
}

// Tehtävätaulu — tallentaa käyttäjien tehtävät
$conn->query("
CREATE TABLE IF NOT EXISTS tasks (
    id INT AUTO_INCREMENT PRIMARY KEY,          -- Jokaiselle tehtävälle oma numero, kasvaa automaattisesti
    user_id INT NOT NULL,                       -- Minkä käyttäjän tehtävä on, pakollinen
    operation_id INT NULL,                      -- Mihin operaatioon (projektiin) tehtävä kuuluu
    text VARCHAR(255) NOT NULL,                 -- Tehtävän teksti, maksimissaan 255 merkkiä, pakollinen
    parent_id INT NULL,                         -- Päätehtävän id — NULL = päätehtävä. Alitehtävällä voi olla omia alitehtäviä
    hours DECIMAL(5,2) NOT NULL DEFAULT 0,      -- Tehtävälle kirjatut tunnit, syötetään muokkausmodalissa. Enintään 999.99
    status ENUM('not_started','in_progress','done') NOT NULL DEFAULT 'not_started', -- Tehtävän tila, oletuksena ei aloitettu
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, -- Milloin tehtävä luotiin, täyttyy automaattisesti
    started_at DATETIME NULL,                   -- Milloin tehtävä aloitettiin, täytetään kun tila muuttuu käynnissä olevaksi
    done_at DATETIME NULL,                      -- Milloin tehtävä valmistui, täytetään kun tila muuttuu valmiiksi
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE, -- Jos käyttäjä poistetaan, poistetaan myös kaikki hänen tehtävänsä
    FOREIGN KEY (operation_id) REFERENCES operations(id) ON DELETE CASCADE, -- Jos operaatio poistetaan, poistetaan myös sen tehtävät (poisto sallitaan sovelluksessa vain tyhjälle operaatiolle)
    FOREIGN KEY (parent_id) REFERENCES tasks(id) ON DELETE SET NULL -- Jos päätehtävä poistetaan, alitehtävistä tulee itsenäisiä (parent_id nollataan), ei poisteta
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

// Bub AI -keskustelutaulu — tallentaa käyttäjän Bub-keskustelun viestit
$conn->query("
CREATE TABLE IF NOT EXISTS bub_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,          -- Jokaiselle viestille oma numero
    user_id INT NOT NULL,                       -- Minkä käyttäjän viesti on, pakollinen
    role ENUM('user','assistant') NOT NULL,     -- Viestin lähettäjä: käyttäjä tai Bub
    message TEXT NOT NULL,                      -- Viestin sisältö
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, -- Milloin viesti tallennettiin

    INDEX idx_bub_user_created (user_id, created_at),

    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

// Bub AI - rate limiter
$conn->query("
CREATE TABLE IF NOT EXISTS bub_rate_limits (
    user_id INT PRIMARY KEY,
    request_count INT NOT NULL DEFAULT 0,
    window_started_at DATETIME NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

// Lokitaulu — tallentaa käyttäjien tapahtumat
$conn->query("
CREATE TABLE IF NOT EXISTS logs (
    id INT AUTO_INCREMENT PRIMARY KEY,          -- Jokaiselle lokimerkinnälle oma numero, kasvaa automaattisesti
    user_id INT NULL,                           -- Kuka teki toiminnon, NULL jos käyttäjä poistettu
    username VARCHAR(50) NULL,                  -- Käyttäjänimi tapahtuman hetkellä — säilyy vaikka käyttäjä poistetaan
    event ENUM(
        'register',                             -- Käyttäjä rekisteröityi
        'login',                                -- Käyttäjä kirjautui sisään
        'logout',                               -- Käyttäjä kirjautui ulos
        'account_updated',                      -- Käyttäjä päivitti tilitietojaan
        'password_changed',                     -- Käyttäjä vaihtoi salasanansa profiilisivulta
        'account_deleted_user',                 -- Käyttäjä poisti oman tilinsä
        'password_reset_requested',             -- Käyttäjä pyysi salasanan palautusta
        'password_reset_completed',             -- Käyttäjä vaihtoi salasanan palautuslinkin kautta
        'account_locked_admin',                 -- Admin lukitsi käyttäjän tilin
        'account_unlocked_admin',               -- Admin avasi lukituksen käyttäjän tililtä
        'account_deleted_admin',                -- Admin poisti käyttäjän tilin
        'role_changed',                         -- Admin vaihtoi käyttäjän roolia
        'login_failed',                         -- Epäonnistunut kirjautuminen — IP-rajoitusta varten
        'invite_created',                       -- Admin loi kutsun
        'invite_revoked',                       -- Admin perui kutsun
        'invite_failed'                         -- Tiliä yritettiin luoda ilman kelvollista kutsua — IP-rajoitusta varten
    ) NOT NULL,
    ip_address VARCHAR(45) NULL,                -- Käyttäjän IP-osoite tapahtuman hetkellä
    target_user_id INT NULL,                    -- Ketä toiminto koski admin-toiminnoissa, NULL jos ei kohdistunut kehenkään
    timestamp DATETIME DEFAULT CURRENT_TIMESTAMP, -- Milloin tapahtuma tapahtui, täyttyy automaattisesti
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,   -- Jos käyttäjä poistetaan, user_id muuttuu NULL:ksi mutta lokimerkintä säilyy
    FOREIGN KEY (target_user_id) REFERENCES users(id) ON DELETE SET NULL -- Jos kohdehenkilö poistetaan, target_user_id muuttuu NULL:ksi mutta lokimerkintä säilyy
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

// Salasanan palautustaulu — tallentaa salasanan palautuspyynnöt
$conn->query("
CREATE TABLE IF NOT EXISTS password_resets (
    id INT AUTO_INCREMENT PRIMARY KEY,          -- Jokaiselle palautuspyynnölle oma numero, kasvaa automaattisesti
    user_id INT NOT NULL,                       -- Minkä käyttäjän palautuspyyntö on, pakollinen
    token CHAR(64) NOT NULL,                    -- Satunnainen 64 merkkiä pitkä avain joka lähetetään sähköpostiin
    expires_at DATETIME NOT NULL,               -- Milloin palautuslinkki vanhenee, tunnin kuluttua luomisesta
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE -- Jos käyttäjä poistetaan, poistetaan myös hänen palautuspyyntönsä
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

// Kutsutaulu — tilin voi luoda vain kutsulla
$conn->query("
CREATE TABLE IF NOT EXISTS invites (
    id INT AUTO_INCREMENT PRIMARY KEY,          -- Kutsun numero, näkyy admin-paneelissa
    token_hash CHAR(64) NOT NULL UNIQUE,        -- Kutsukoodin SHA-256-tiiviste. Itse koodia ei tallenneta
    created_by INT NULL,                        -- Kuka kutsun loi, NULL jos tili on poistettu
    created_at DATETIME NOT NULL,               -- Milloin kutsu luotiin
    expires_at DATETIME NOT NULL,               -- Milloin kutsu vanhenee, 24 tuntia luonnista
    used_at DATETIME NULL,                      -- Milloin kutsulla luotiin tili, NULL = käyttämätön
    used_by INT NULL,                           -- Kenen tili kutsulla luotiin
    revoked_at DATETIME NULL,                   -- Milloin admin perui kutsun, NULL = ei peruttu
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (used_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

// ===========================================================
// VANHAN TIETOKANNAN PÄIVITYS
// CREATE TABLE IF NOT EXISTS ei muuta olemassa olevaa taulua, joten
// lokin uudet tapahtumatyypit lisätään erikseen nykyisten perään
// ===========================================================
$result = $conn->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'logs' AND COLUMN_NAME = 'event'");
$eventType = $result->fetch_assoc()['COLUMN_TYPE']; // Esim. enum('register','login',...)

foreach (['login_failed', 'invite_created', 'invite_revoked', 'invite_failed'] as $event) {
    if (!str_contains($eventType, "'" . $event . "'")) {
        $addedEvents[] = $event;
    }
}

if ($addedEvents) {
    // Arvot tulevat tietokannasta ja yllä olevasta listasta, eivät käyttäjältä
    $newType = substr($eventType, 0, -1) . ",'" . implode("','", $addedEvents) . "')";
    $conn->query("ALTER TABLE logs MODIFY event $newType NOT NULL");
}

} catch (mysqli_sql_exception $e) {
    error_log('install.php epäonnistui: ' . $e->getMessage()); // Syy vain palvelimen lokiin
    http_response_code(500);
    die('Tietokannan päivitys epäonnistui. Nykyisiä tietoja ei poistettu. Tarkista palvelimen virheloki.');
}

// Ilmoitetaan onnistumisesta
if ($isNewInstall) {
    echo 'Taulut luotu onnistuneesti. Poista tämä tiedosto palvelimelta.';
} elseif ($invitesMissing || $addedEvents) {
    echo 'Tietokanta päivitetty onnistuneesti. Nykyiset tiedot säilyivät. Poista tämä tiedosto palvelimelta.';
} else {
    echo 'Tietokanta on jo ajan tasalla. Poista tämä tiedosto palvelimelta.';
}
