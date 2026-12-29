<?php
// ================================
// actions.php
//
// Tämä tiedosto hoitaa kaikki toiminnot
// mitä käyttäjä voi tehdä sovelluksessa.
//
// Esimerkiksi:
// - Rekisteröityminen ja kirjautuminen
// - Uloskirjautuminen
// - Profiilin päivitys ja poisto
// - Salasanan vaihto
// - Tehtävien lisäys, muokkaus ja poisto
// - Tehtävän tilan muutos (ei aloitettu,
//   käynnissä, valmis)
//
// Käyttäjä ei avaa tätä tiedostoa suoraan
// selaimessa — lomakkeet ja napit lähettävät
// tänne tietoa taustalla.
// ================================

// Etsitään zombie-config-kansio — tarkistetaan ensin kaksi tasoa ylös, sitten kolme
// App-kansio on yhden tason syvemmällä kuin juuritiedostot
$cfgDir = is_dir(dirname(dirname(__DIR__)) . '/zombie-config')
    ? dirname(dirname(__DIR__)) . '/zombie-config'
    : dirname(dirname(dirname(__DIR__))) . '/zombie-config';
require_once $cfgDir . '/session-config.php'; // Istuntoasetukset ENSIN
require_once $cfgDir . '/db.php';             // Tietokantayhteys

// ===========================================================
// REKISTERÖINNIN BOTTISUOJAUKSEN RAJAT
// Määritellään ennen reititystä, koska reititys kutsuu funktioita heti
// ===========================================================
const REGISTER_MIN_SECONDS  = 3; // Nopeammin lähetetty lomake hylätään
const REGISTER_MAX_PER_HOUR = 3; // Montako tiliä samasta IP-osoitteesta voi luoda tunnissa
const INVITE_MAX_FAILURES   = 10; // Montako epäonnistunutta kutsuyritystä samasta IP-osoitteesta sallitaan 15 minuutissa
const LOGIN_MAX_FAILURES    = 10; // Montako epäonnistunutta kirjautumista samasta IP-osoitteesta sallitaan 15 minuutissa

// ===========================================================
// TOIMINNON REITITYS
// ===========================================================
// Luetaan mitä toimintoa pyydetään
// Lomakkeet lähettävät sen piilokenttänä: $_POST['action']
// Tehtävänapit lähettävät sen osoitteen lopussa: ?action=start
$action = $_POST['action'] ?? $_GET['action'] ?? null; // Jos kumpikaan ei löydy, $action saa arvon null

// Tarkistetaan istunnon vanheneminen — vain jos käyttäjä on kirjautunut sisään
if (isset($_SESSION['user_id'])) { // isset tarkistaa onko user_id tallennettu istuntoon eli onko kirjauduttu
    if (!validateSessionTimeout()) { // validateSessionTimeout() on db.php:ssä. Palauttaa false jos tunti kulunut viimeisestä toiminnasta ja istunto vanhentunut
        $_SESSION['error'] = 'Kirjautuminen on vanhentunut. Kirjaudu uudelleen.'; // Tallennetaan virheilmoitus istuntoon
        header('Location: ../index.php'); // Ohjataan kirjautumissivulle kun istunto on vanhentunut
        exit; // Pysäytetään koodin suoritus heti — ilman tätä PHP jatkaisi eteenpäin
    }
}

// Katsotaan mitä toimintoa pyydettiin ja kutsutaan oikeaa funktiota
switch ($action) { // switch on kuin monta if-else:ä peräkkäin — siistimpi tapa
    case 'register': handleRegister(); break; // Jos action on 'register', kutsutaan rekisteröintifunktiota
    case 'login':    handleLogin();    break; // Jos action on 'login', kutsutaan kirjautumisfunktiota
    case 'logout':   handleLogout();   break; // Jos action on 'logout', kutsutaan uloskirjautumisfunktiota
    case 'update_profile': handleUpdateProfile(); break; // Jos action on 'update_profile', kutsutaan profiilin päivitysfunktiota
    case 'change_password': handleChangePassword(); break; // Jos action on 'change_password', kutsutaan salasanan vaihtofunktiota
    case 'delete_account':  handleDeleteAccount();  break; // Jos action on 'delete_account', kutsutaan tilin poiston funktiota
    case 'admin_change_role': handleAdminChangeRole(); break; // Admin vaihtaa käyttäjän roolin
    case 'admin_delete_user': handleAdminDeleteUser(); break; // Admin poistaa käyttäjän tilin
    case 'admin_toggle_lock': handleAdminToggleLock(); break; // Admin lukitsee tai avaa käyttäjän tilin
    case 'admin_create_invite': handleAdminCreateInvite(); break; // Admin lähettää kutsun sähköpostilla
    case 'admin_revoke_invite': handleAdminRevokeInvite(); break; // Admin peruu avoimen kutsun
    case 'request_password_reset': handleRequestPasswordReset(); break; // Käyttäjä pyytää palautuslinkkiä etusivulta
    case 'complete_password_reset': handleCompletePasswordReset(); break; // Käyttäjä asettaa uuden salasanan linkistä
    case 'set_operation':    handleSetOperation();    break; // Vaihdetaan aktiivinen operaatio (sessioon)
    case 'add_operation':    handleAddOperation();    break; // Luodaan uusi operaatio
    case 'edit_operation':   handleEditOperation();   break; // Muokataan olemassa olevaa operaatiota
    case 'delete_operation': handleDeleteOperation(); break; // Poistetaan tyhjä operaatio
    default:                                  // Jos action on jotain muuta, käsitellään tehtävätoiminnot
        handleTaskAction($action);            // Kutsutaan tehtävätoimintofunktiota — add, start, done, undo, delete
        break;
}

// ===========================================================
// APUFUNKTIO — KENTTIEN TALLENNUS VIRHEEN VARALLE
// ===========================================================
function saveFormData($username, $email) {
    $_SESSION['form_username'] = $username; // Tallennetaan käyttäjänimi sessioon jotta se palautuu lomakkeelle
    $_SESSION['form_email']    = $email;    // Tallennetaan sähköposti sessioon jotta se palautuu lomakkeelle
    // Salasanoja ei koskaan tallenneta sessioon tietoturvan takia
}

// ===========================================================
// APUFUNKTIOT — IP-KOHTAISET YRITYSRAJAT
// ===========================================================
// Laskee montako kertaa tapahtuma on kirjattu samasta IP:stä viimeisen 15 minuutin aikana
function countRecentEvents($event, $ip) {
    global $conn;
    $stmt = $conn->prepare(
        "SELECT COUNT(*) AS cnt FROM logs
         WHERE event = ?
         AND ip_address = ?
         AND timestamp > (NOW() - INTERVAL 15 MINUTE)"
    );
    $stmt->bind_param('ss', $event, $ip);
    $stmt->execute();
    $count = (int) $stmt->get_result()->fetch_assoc()['cnt'];
    $stmt->close();
    return $count;
}

// Kirjaa epäonnistuneen yrityksen lokiin. $user = null jos käyttäjää ei tunnistettu
function logFailure($event, $ip, $user = null) {
    global $conn;
    $userId   = $user['id'] ?? null;
    $username = $user['username'] ?? 'Tuntematon käyttäjä';
    $stmt = $conn->prepare('INSERT INTO logs (user_id, username, event, ip_address) VALUES (?, ?, ?, ?)');
    $stmt->bind_param('isss', $userId, $username, $event, $ip);
    $stmt->execute();
    $stmt->close();
}

// Hylkää kutsun. Sama viesti aina: puuttuva, väärä, vanhentunut, peruttu ja käytetty kutsu
function rejectInvite($ip) {
    logFailure('invite_failed', $ip);
    $_SESSION['invite_rejected'] = true; // rekisteroidy.js unohtaa koodin
    $_SESSION['error'] = 'Kutsu ei ole voimassa';
    header('Location: ../rekisteroidy.php');
    exit;
}

// ===========================================================
// REKISTERÖINTI — vain kutsulla
// ===========================================================
function handleRegister() {
    global $conn; // Otetaan tietokantayhteys käyttöön. global-sana tarkoittaa että $conn viittaa siihen samaan $conn-muuttujaan joka on määritetty db.php:ssä

    // Tarkistetaan että pyyntö tulee lomakkeelta eikä suoraan osoitteesta
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405); // 405 = Method Not Allowed. Tämä kertoo selaimelle että GET-pyyntö ei ole sallittu
        exit('Method Not Allowed'); // Pysäytetään suoritus
    }

    // Tarkistetaan CSRF-token — varmistetaan että pyyntö tulee oikealta sivulta
    // Ilman tätä ulkopuolinen sivu voisi lähettää lomakkeen käyttäjän nimissä
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) { // ?? '' tarkoittaa: jos token puuttuu kokonaan, käytä tyhjää merkkijonoa
        http_response_code(403); // 403 = Forbidden — pääsy kielletty
        $_SESSION['error'] = 'Turvallisuusvirhe. Yritä uudelleen.';
        header('Location: ../rekisteroidy.php');
        exit;
    }

    // Luetaan lomakkeen kentät ja siivotaan välilyönnit reunoilta
    $username         = trim($_POST['username']         ?? ''); // trim() poistaa turhat välilyönnit alusta ja lopusta
    $email            = trim($_POST['email']            ?? ''); // ?? '' tarkoittaa: jos kenttä puuttuu, käytä tyhjää merkkijonoa
    $password         = $_POST['password']              ?? ''; // Salasanaa ei trimmata. Välilyönti voi olla tarkoituksellinen
    $password_confirm = $_POST['password_confirm']      ?? ''; // Salasanan toisto vahvistusta varten
    $terms            = $_POST['terms']                 ?? ''; // Käyttöehtojen ja tietosuojaselosteen hyväksyntä
    $invite           = $_POST['invite']                ?? ''; // Kutsukoodi — rekisteroidy.js lukee sen linkistä
    $inviteHash       = hash('sha256', is_string($invite) ? $invite : ''); // Tietokannassa on vain tiiviste

    // BOTTISUOJAUS 1 — hunajapurkki: ihminen ei näe website-kenttää, joten sen pitää olla tyhjä
    if (($_POST['website'] ?? '') !== '') {
        saveFormData($username, $email); // Tallennetaan kentät siltä varalta että selain täytti kentän ihmisen puolesta
        $_SESSION['error'] = 'Rekisteröinti ei onnistunut. Yritä uudelleen.'; // Ei kerrota syytä botille
        header('Location: ../rekisteroidy.php');
        exit;
    }

    // BOTTISUOJAUS 2 — aikaraja: lomakkeen avaamisesta pitää olla kulunut vähintään REGISTER_MIN_SECONDS
    $formOpened = $_SESSION['register_form_opened'] ?? null; // rekisteroidy.php tallentaa ajan. Null jos sivua ei ole avattu
    if ($formOpened === null || time() - $formOpened < REGISTER_MIN_SECONDS) {
        saveFormData($username, $email); // Tallennetaan täytetyt kentät jotta ne palautuvat lomakkeelle
        $_SESSION['error'] = 'Lomake lähetettiin liian nopeasti. Odota hetki ja yritä uudelleen.';
        header('Location: ../rekisteroidy.php');
        exit;
    }

    // BOTTISUOJAUS 3 — yritysraja: lasketaan montako tiliä samasta IP:stä on luotu viimeisen tunnin aikana
    $ip = $_SERVER['REMOTE_ADDR'] ?? null; // Käytetään myös lokituksessa alempana
    $stmt = $conn->prepare(
        "SELECT COUNT(*) AS cnt FROM logs
         WHERE event = 'register'
         AND ip_address = ?
         AND timestamp > (NOW() - INTERVAL 1 HOUR)"
    );
    $stmt->bind_param('s', $ip);
    $stmt->execute();
    $registrations = $stmt->get_result()->fetch_assoc()['cnt'];
    $stmt->close();

    if ($registrations >= REGISTER_MAX_PER_HOUR) {
        saveFormData($username, $email); // Tallennetaan täytetyt kentät jotta ne palautuvat lomakkeelle
        $_SESSION['error'] = 'Liian monta rekisteröitymistä. Yritä myöhemmin uudelleen.';
        header('Location: ../rekisteroidy.php');
        exit;
    }

    // YRITYSRAJA — liian monta epäonnistunutta kutsua samasta IP:stä
    if (countRecentEvents('invite_failed', $ip) >= INVITE_MAX_FAILURES) {
        saveFormData($username, $email);
        $_SESSION['error'] = 'Liian monta yritystä. Yritä myöhemmin uudelleen.';
        header('Location: ../rekisteroidy.php');
        exit;
    }

    // KUTSU — tarkistetaan ennen muita tietoja, jottei ilman kutsua voi selvittää mitkä tunnukset ovat käytössä
    // Lopullinen tarkistus tehdään alempana samassa transaktiossa tilin luonnin kanssa
    $stmt = $conn->prepare('SELECT id FROM invites WHERE token_hash = ? AND used_at IS NULL AND revoked_at IS NULL AND expires_at > NOW()');
    $stmt->bind_param('s', $inviteHash);
    $stmt->execute();
    $inviteRow = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$inviteRow) {
        rejectInvite($ip);
    }

    // Tarkistetaan että kaikki kentät on täytetty
    if (empty($username) || empty($email) || empty($password) || empty($password_confirm)) {
        saveFormData($username, $email); // Tallennetaan täytetyt kentät jotta ne palautuvat lomakkeelle
        $_SESSION['error'] = 'Täytä kaikki kentät.';
        header('Location: ../rekisteroidy.php');
        exit;
    }

    // Tarkistetaan että käyttöehdot ja tietosuojaseloste on hyväksytty. Sama ruksi kattaa molemmat
    if (empty($terms)) {
        saveFormData($username, $email); // Tallennetaan täytetyt kentät jotta ne palautuvat lomakkeelle
        $_SESSION['error'] = 'Sinun täytyy hyväksyä käyttöehdot ja tietosuojaseloste ennen rekisteröitymistä.';
        header('Location: ../rekisteroidy.php');
        exit;
    }

    // Tarkistetaan sähköpostin muoto — filter_var tarkistaa että se on oikea sähköpostiosoite
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        saveFormData($username, $email); // Tallennetaan täytetyt kentät jotta ne palautuvat lomakkeelle
        $_SESSION['error'] = 'Virheellinen sähköpostiosoite.';
        header('Location: ../rekisteroidy.php');
        exit;
    }

    // Tarkistetaan käyttäjänimen pituus — pitää olla 3–30 merkkiä
    if (strlen($username) < 3 || strlen($username) > 30) {
        saveFormData($username, $email); // Tallennetaan täytetyt kentät jotta ne palautuvat lomakkeelle
        $_SESSION['error'] = 'Käyttäjänimen pituuden pitää olla 3–30 merkkiä.';
        header('Location: ../rekisteroidy.php');
        exit;
    }

    // Tarkistetaan käyttäjänimen merkit — sallitaan vain kirjaimet, numerot, alaviiva ja viiva
    // Tämä estää myös <script>-tagit ja muun haitallisen syötteen käyttäjänimessä
    if (!preg_match('/^[a-zA-Z0-9_äöåÄÖÅ-]+$/u', $username)) {
        saveFormData($username, $email); // Tallennetaan täytetyt kentät jotta ne palautuvat lomakkeelle
        $_SESSION['error'] = 'Käyttäjänimessä on kiellettyjä merkkejä. Sallittu: kirjaimet, numerot, - ja _';
        header('Location: ../rekisteroidy.php');
        exit;
    }

    // Tarkistetaan salasanan pituus — pitää olla vähintään 10 merkkiä
    if (strlen($password) < 10) {
        saveFormData($username, $email); // Tallennetaan täytetyt kentät jotta ne palautuvat lomakkeelle
        $_SESSION['error'] = 'Salasanan pitää olla vähintään 10 merkkiä.';
        header('Location: ../rekisteroidy.php');
        exit;
    }

    // Tarkistetaan että salasanassa on vähintään yksi iso kirjain (A-Z ja Ä, Ö, Å)
    if (!preg_match('/[A-ZÄÖÅ]/u', $password)) {
        saveFormData($username, $email); // Tallennetaan täytetyt kentät jotta ne palautuvat lomakkeelle
        $_SESSION['error'] = 'Salasanassa pitää olla vähintään yksi iso kirjain.';
        header('Location: ../rekisteroidy.php');
        exit;
    }

    // Tarkistetaan että salasanassa on vähintään yksi pieni kirjain (a-z ja ä, ö, å)
    if (!preg_match('/[a-zäöå]/u', $password)) {
        saveFormData($username, $email); // Tallennetaan täytetyt kentät jotta ne palautuvat lomakkeelle
        $_SESSION['error'] = 'Salasanassa pitää olla vähintään yksi pieni kirjain.';
        header('Location: ../rekisteroidy.php');
        exit;
    }

    // Tarkistetaan että salasanassa on vähintään yksi numero (0-9)
    if (!preg_match('/[0-9]/', $password)) {
        saveFormData($username, $email); // Tallennetaan täytetyt kentät jotta ne palautuvat lomakkeelle
        $_SESSION['error'] = 'Salasanassa pitää olla vähintään yksi numero.';
        header('Location: ../rekisteroidy.php');
        exit;
    }

    // Tarkistetaan että salasanassa on vähintään yksi sallittu erikoismerkki
    // Sallitut erikoismerkit: ! @ # $ % ^ & * ( ) - _ = + ? . , ; : / \ | ~ ` ' "
    if (!preg_match('/[!@#$%^&*()\-_=+?.,:;\\/|~`\'"]/', $password)) {
        saveFormData($username, $email); // Tallennetaan täytetyt kentät jotta ne palautuvat lomakkeelle
        $_SESSION['error'] = 'Salasanassa pitää olla vähintään yksi erikoismerkki: ! @ # $ % ^ & * ( ) - _ = + ? . , ; : / | ~ ` \' "';
        header('Location: ../rekisteroidy.php');
        exit;
    }

    // Tarkistetaan että salasana ja sen toisto täsmäävät
    if ($password !== $password_confirm) {
        saveFormData($username, $email); // Tallennetaan täytetyt kentät jotta ne palautuvat lomakkeelle
        $_SESSION['error'] = 'Salasanat eivät täsmää.';
        header('Location: ../rekisteroidy.php');
        exit;
    }

    // Tarkistetaan onko sähköposti jo käytössä tietokannassa
    $stmt = $conn->prepare('SELECT id FROM users WHERE email = ?'); // Prepared statement suojaa SQL-injektiolta
    $stmt->bind_param('s', $email); // 's' tarkoittaa string eli merkkijono
    $stmt->execute();
    $stmt->store_result(); // Tallennetaan tulos muistiin jotta voidaan laskea rivit
    if ($stmt->num_rows > 0) { // Jos rivejä löytyy, sähköposti on jo käytössä
        saveFormData($username, $email); // Tallennetaan täytetyt kentät jotta ne palautuvat lomakkeelle
        $_SESSION['error'] = 'Käyttäjänimi tai sähköposti on jo käytössä.';
        $stmt->close();
        header('Location: ../rekisteroidy.php');
        exit;
    }
    $stmt->close();

    // Tarkistetaan onko käyttäjänimi jo käytössä tietokannassa
    $stmt = $conn->prepare('SELECT id FROM users WHERE username = ?');
    $stmt->bind_param('s', $username);
    $stmt->execute();
    $stmt->store_result();
    if ($stmt->num_rows > 0) { // Jos rivejä löytyy, käyttäjänimi on jo käytössä
        saveFormData($username, $email); // Tallennetaan täytetyt kentät jotta ne palautuvat lomakkeelle
        $_SESSION['error'] = 'Käyttäjänimi tai sähköposti on jo käytössä.';
        $stmt->close();
        header('Location: ../rekisteroidy.php');
        exit;
    }
    $stmt->close();

    // Hashataan salasana. Ei koskaan tallenneta selkokielisenä tietokantaan
    // PASSWORD_DEFAULT käyttää bcrypt-algoritmia joka on tällä hetkellä turvallisin vaihtoehto
    $hash = password_hash($password, PASSWORD_DEFAULT);

    // Tili luodaan ja kutsu merkitään käytetyksi samassa transaktiossa: joko molemmat onnistuvat tai kumpikaan ei
    $conn->begin_transaction();
    try {
        // FOR UPDATE lukitsee kutsurivin — toinen samanaikainen pyyntö odottaa ja näkee sitten kutsun käytettynä
        $stmt = $conn->prepare('SELECT id FROM invites WHERE token_hash = ? AND used_at IS NULL AND revoked_at IS NULL AND expires_at > NOW() FOR UPDATE');
        $stmt->bind_param('s', $inviteHash);
        $stmt->execute();
        $inviteRow = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$inviteRow) { // Kutsu ehdittiin käyttää tai perua tarkistusten aikana
            $conn->rollback();
            rejectInvite($ip);
        }

        // Tallennetaan uusi käyttäjä tietokantaan
        $stmt = $conn->prepare('INSERT INTO users (username, email, password) VALUES (?, ?, ?)');
        $stmt->bind_param('sss', $username, $email, $hash); // 'sss' = kolme merkkijonoa
        $stmt->execute();
        $newId = $conn->insert_id; // Haetaan juuri luodun käyttäjän id — insert_id antaa viimeksi lisätyn rivin numeron
        $stmt->close();

        // Merkitään kutsu käytetyksi
        $stmt = $conn->prepare('UPDATE invites SET used_at = NOW(), used_by = ? WHERE id = ?');
        $stmt->bind_param('ii', $newId, $inviteRow['id']);
        $stmt->execute();
        $stmt->close();

        // Kirjataan tapahtuma lokiin
        $stmt = $conn->prepare("INSERT INTO logs (user_id, username, event, ip_address) VALUES (?, ?, 'register', ?)");
        $stmt->bind_param('iss', $newId, $username, $ip); // $newId koska juuri luotu käyttäjä
        $stmt->execute();
        $stmt->close();

        $conn->commit();
    } catch (mysqli_sql_exception $e) {
        $conn->rollback(); // Perutaan kaikki — kutsu jää voimaan
        saveFormData($username, $email);
        if ($e->getCode() === 1062) { // 1062 = sähköposti ehdittiin ottaa käyttöön tarkistuksen jälkeen
            $_SESSION['error'] = 'Käyttäjänimi tai sähköposti on jo käytössä.';
        } else {
            error_log('Rekisteröinti epäonnistui: ' . $e->getMessage()); // Syy vain palvelimen lokiin
            $_SESSION['error'] = 'Rekisteröinti ei onnistunut. Yritä uudelleen.';
        }
        header('Location: ../rekisteroidy.php');
        exit;
    }

    // Uudistetaan session ID heti rekisteröinnin jälkeen
    // Tämä suojaa session fixation -hyökkäykseltä jossa hyökkääjä yrittää käyttää valmista session ID:tä
    session_regenerate_id(true); // true tarkoittaa että vanha sessiotiedosto poistetaan palvelimelta

    // Luodaan uusi CSRF-token rekisteröinnin jälkeen — vanha token ei enää kelpaa
    // Näin estetään CSRF-tokenin uudelleenkäyttö kun käyttäjän tila muuttuu anonyymistä kirjautuneeksi
    generateCSRFToken(true); // true pakottaa uuden tokenin luomisen

    // Kirjataan käyttäjä automaattisesti sisään rekisteröityessä ja tallennetaan tiedot sessioon
    $_SESSION['user_id']       = $newId;     // Käyttäjän id tietokannasta. Tätä käytetään kaikissa kyselyissä
    $_SESSION['username']      = $username;  // Käyttäjänimi näytetään tervetuloviestissä
    $_SESSION['role']          = 'user';     // Rooli — oletuksena 'user'. Tarvitaan admin-toiminnoissa vaiheessa 3
    $_SESSION['last_activity'] = time();     // Käynnistetään timeout-laskuri. Aika tallennetaan sekunteina
    $_SESSION['password_mark'] = sessionPasswordMark($hash); // Salasanan vaihto muualla päättää tämän istunnon

    // Ohjataan tehtäväsivulle jossa tehtävälista näkyy kirjautuneelle käyttäjälle
    header('Location: ../tasks.php');
    exit;
}

// ===========================================================
// KIRJAUTUMINEN
// ===========================================================
function handleLogin() {
    global $conn; // Otetaan tietokantayhteys käyttöön

    // Tarkistetaan että pyyntö tulee lomakkeelta eikä suoraan osoitteesta
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405); // 405 = Method Not Allowed
        exit('Method Not Allowed'); // Pysäytetään suoritus
    }

    // Tarkistetaan CSRF-token — varmistetaan että pyyntö tulee oikealta sivulta
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) { // Jos token puuttuu tai ei täsmää, estetään pääsy
        http_response_code(403); // 403 = Forbidden. Pääsy kielletty koska token ei kelpaa
        $_SESSION['error'] = 'Turvallisuusvirhe. Yritä uudelleen.';
        header('Location: ../index.php');
        exit;
    }

    // Luetaan lomakkeen kentät
    $email    = trim($_POST['email']    ?? ''); // trim() poistaa turhat välilyönnit
    $password = $_POST['password']      ?? ''; // Salasanaa ei trimmata

    // Tarkistetaan että kentät on täytetty
    if (empty($email) || empty($password)) {
        $_SESSION['error'] = 'Täytä sähköposti ja salasana.';
        header('Location: ../index.php');
        exit;
    }

    // Tarkistetaan sähköpostin muoto
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $_SESSION['error'] = 'Virheellinen sähköpostiosoite.';
        header('Location: ../index.php');
        exit;
    }

    // IP-kohtainen raja — estää saman salasanan kokeilun moneen tiliin
    $ip = $_SERVER['REMOTE_ADDR'] ?? null; // Käytetään myös lokituksessa alempana
    if (countRecentEvents('login_failed', $ip) >= LOGIN_MAX_FAILURES) {
        $_SESSION['error'] = 'Liian monta kirjautumisyritystä. Yritä myöhemmin uudelleen.'; // Sama viesti kuin lukitulla tilillä
        $_SESSION['form_login_email'] = $email;
        header('Location: ../index.php');
        exit;
    }

    // Haetaan käyttäjä tietokannasta sähköpostin perusteella
    // Haetaan myös brute force -sarakkeet lukituksen tarkistusta varten
    $stmt = $conn->prepare('SELECT id, username, password, role, login_attempts, login_locked_until, admin_locked FROM users WHERE email = ?'); // Valitaan kaikki tarvittavat sarakkeet yhdellä kyselyllä
    $stmt->bind_param('s', $email); // 's' = string eli merkkijono
    $stmt->execute();
    $result = $stmt->get_result(); // Haetaan kyselyn tulos
    $user   = $result->fetch_assoc(); // Haetaan rivi assosiatiivisena taulukkona
    $stmt->close();

    // ===========================================================
    // BRUTE FORCE -SUOJA
    // Tarkistetaan onko kirjautuminen lukittu liian monen väärän yrityksen takia
    // ===========================================================

    // Tarkistetaan onko käyttäjä olemassa ja onko lukitus voimassa
    if ($user && !empty($user['login_locked_until'])) {
        $lockedUntil = strtotime($user['login_locked_until']); // strtotime muuttaa päivämäärämerkkijonon sekunteina vertailua varten

        if (time() < $lockedUntil) { // Jos nykyinen aika on ennen lukituksen päättymistä, tili on vielä lukittu
            $_SESSION['error'] = 'Liian monta kirjautumisyritystä. Yritä myöhemmin uudelleen.'; // Ei paljasteta tarkkaa syytä tai odotusaikaa
            $_SESSION['form_login_email'] = $email; // Palautetaan sähköposti kenttään
            header('Location: ../index.php');
            exit;
        }

        // Lukitusaika on mennyt — nollataan laskuri automaattisesti
        $stmt = $conn->prepare('UPDATE users SET login_attempts = 0, login_locked_until = NULL WHERE email = ?');
        $stmt->bind_param('s', $email); // 's' = string
        $stmt->execute();
        $stmt->close();
        $user['login_attempts']     = 0;    // Päivitetään myös muistissa oleva arvo
        $user['login_locked_until'] = null; // Poistetaan lukitus muistissa olevasta arvosta
    }

    // Tarkistetaan käyttäjä ja salasana
    // Tärkeää: sama virheilmoitus molemmille tilanteille jotta ei paljasteta onko sähköposti olemassa
    if (!$user || !password_verify($password, $user['password'])) {
        logFailure('login_failed', $ip, $user); // Lasketaan IP-kohtaiseen rajaan

        // Kasvatetaan yritystenlaskuria vain jos käyttäjä löytyi tietokannasta
        // Jos käyttäjää ei löydy, ei tehdä tietokantakyselyä jottei paljasteta onko sähköposti olemassa
        if ($user) {
            $newAttempts = $user['login_attempts'] + 1; // Kasvatetaan laskuria yhdellä

            if ($newAttempts >= 5) { // Viides tai useampi väärä yritys — lukitaan tili
                $lockedUntil = date('Y-m-d H:i:s', time() + 15 * 60); // Lasketaan lukituksen päättymisaika — 15 minuuttia nykyhetkestä
                $stmt = $conn->prepare('UPDATE users SET login_attempts = ?, login_locked_until = ? WHERE email = ?');
                $stmt->bind_param('iss', $newAttempts, $lockedUntil, $email); // 'iss' = integer, string, string
                $stmt->execute();
                $stmt->close();
            } else { // Alle 5 yritystä — kasvatetaan laskuria mutta ei vielä lukita
                $stmt = $conn->prepare('UPDATE users SET login_attempts = ? WHERE email = ?');
                $stmt->bind_param('is', $newAttempts, $email); // 'is' = integer, string
                $stmt->execute();
                $stmt->close();
            }
        }

        // Kaikki saavat saman viestin — ei paljasteta onko sähköposti olemassa tai montako yritystä on jäljellä
        $_SESSION['error'] = 'Väärä sähköposti tai salasana.';
        $_SESSION['form_login_email'] = $email; // Palautetaan sähköposti kenttään jotta käyttäjän ei tarvitse kirjoittaa sitä uudelleen
        header('Location: ../index.php');
        exit;
    }

    // Salasana on oikein, mutta admin on voinut lukita tilin
    if (!empty($user['admin_locked'])) { // admin_locked = 1 tarkoittaa että admin on lukinnut tilin
        $_SESSION['error'] = 'Ylläpito on estänyt tilisi. ⛔'; // Geneerinen viesti — ei paljasteta tarkkaa syytä
        $_SESSION['form_login_email'] = $email; // Palautetaan sähköposti kenttään
        header('Location: ../index.php');
        exit;
    }

    // Kirjautuminen onnistui — nollataan yritystenlaskuri ja lukitus
    $stmt = $conn->prepare('UPDATE users SET login_attempts = 0, login_locked_until = NULL WHERE id = ?');
    $stmt->bind_param('i', $user['id']); // 'i' = integer
    $stmt->execute();
    $stmt->close();

    // Uudistetaan session ID kirjautumisen jälkeen
    // Tämä suojaa session fixation -hyökkäykseltä jossa hyökkääjä yrittää käyttää valmista session ID:tä
    session_regenerate_id(true); // true poistaa vanhan sessiotiedoston palvelimelta

    // Tallennetaan käyttäjän tiedot sessioon — käyttäjä on nyt kirjautunut sisään
    $_SESSION['user_id']       = $user['id'];       // Käyttäjän id — käytetään kaikissa tietokantakyselyissä
    $_SESSION['username']      = $user['username']; // Käyttäjänimi näytetään tervetuloviestissä
    $_SESSION['role']          = $user['role'];     // Rooli — tarvitaan admin-toiminnoissa vaiheessa 3
    $_SESSION['last_activity'] = time();            // Käynnistetään timeout-laskuri. Aika tallennetaan sekunteina
    $_SESSION['password_mark'] = sessionPasswordMark($user['password']); // Salasanan vaihto muualla päättää tämän istunnon

    // Luodaan uusi CSRF-token kirjautumisen jälkeen — vanha token ei enää kelpaa
    // Näin estetään CSRF-tokenin uudelleenkäyttö kirjautumisen jälkeen
    generateCSRFToken(true); // true pakottaa uuden tokenin luomisen

     // Kirjataan tapahtuma lokiin
    $stmt = $conn->prepare("INSERT INTO logs (user_id, username, event, ip_address) VALUES (?, ?, 'login', ?)");
    $ip = $_SERVER['REMOTE_ADDR'] ?? null;
    $stmt->bind_param('iss', $user['id'], $user['username'], $ip); // $user['id'] koska haettu tietokannasta
    $stmt->execute();
    $stmt->close();

    // Ohjataan tehtäväsivulle jossa tehtävälista näkyy kirjautuneelle käyttäjälle
    header('Location: ../tasks.php');
    exit;
}

//===========================================================
//SALASANAN PALAUTUSPYYNTÖ (etusivu)
//Käyttäjä syöttää käyttäjänimen + sähköpostin, saa palautuslinkin sähköpostiin
//===========================================================
function handleRequestPasswordReset() {
    global $conn;
    require_once __DIR__ . '/mail.php'; // Sähköpostin lähetysfunktio

    // Pyyntö vain POST
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        $_SESSION['error'] = 'Virheellinen pyyntö.';
        header('Location: ../index.php');
        exit;
    }

    // CSRF-tarkistus
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $_SESSION['error'] = 'Turvallisuusvirhe. Yritä uudelleen.';
        header('Location: ../index.php');
        exit;
    }

    // IP-osoite — käytetään brute force -tarkistuksessa ja lokituksessa
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';

    // ===========================================================
    // BRUTE FORCE -SUOJA — IP-pohjainen
    // Lasketaan montako palautuspyyntöä samasta IP:stä viimeisen 15 min aikana
    // ===========================================================
    $stmt = $conn->prepare(
        "SELECT COUNT(*) AS cnt FROM logs
         WHERE event = 'password_reset_requested'
         AND ip_address = ?
         AND timestamp > (NOW() - INTERVAL 15 MINUTE)"
    );
    $stmt->bind_param('s', $ip);
    $stmt->execute();
    $attempts = $stmt->get_result()->fetch_assoc()['cnt'];
    $stmt->close();

    // 5 pyyntöä / 15 min — sama raja kuin kirjautumisessa
    if ($attempts >= 5) {
        $_SESSION['error'] = 'Liian monta palautuspyyntöä. Yritä myöhemmin uudelleen.';
        header('Location: ../index.php');
        exit;
    }

    $username = trim($_POST['username'] ?? '');
    $email    = trim($_POST['email'] ?? '');

    // Sama viesti aina — ei paljasteta löytyikö käyttäjää (tietoturva)
    $genericMsg = 'Jos tiedot täsmäävät, palautuslinkki on lähetetty sähköpostiin.';

    // Haetaan käyttäjä jolla täsmää SEKÄ käyttäjänimi ETTÄ sähköposti
    $stmt = $conn->prepare('SELECT id, username, email FROM users WHERE username = ? AND email = ?');
    $stmt->bind_param('ss', $username, $email);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    // Kirjataan JOKAINEN pyyntö lokiin (myös epäonnistuneet) — brute force -laskuria varten
    // Jos käyttäjä löytyi, kirjataan hänen tietonsa; jos ei, user_id NULL ja username "Tuntematon käyttäjä"
    $logUserId   = $user['id'] ?? null;
    $logUsername = $user['username'] ?? 'Tuntematon käyttäjä';
    $stmt = $conn->prepare("INSERT INTO logs (user_id, username, event, ip_address) VALUES (?, ?, 'password_reset_requested', ?)");
    $stmt->bind_param('iss', $logUserId, $logUsername, $ip);
    $stmt->execute();
    $stmt->close();

    // Jos käyttäjää ei löydy — näytetään silti sama viesti, ei paljasteta mitään
    if (!$user) {
        $_SESSION['success'] = $genericMsg;
        header('Location: ../index.php');
        exit;
    }

    // Luodaan satunnainen token ja vanhenemisaika (1 tunti)
    $token     = bin2hex(random_bytes(32)); // 64 merkkiä
    $expiresAt = date('Y-m-d H:i:s', time() + 3600);

    // Poistetaan käyttäjän vanhat palautuspyynnöt ensin
    $stmt = $conn->prepare('DELETE FROM password_resets WHERE user_id = ?');
    $stmt->bind_param('i', $user['id']);
    $stmt->execute();
    $stmt->close();

    // Tallennetaan kantaan vain tiiviste — tietokannan vuotaessa palautuslinkkiä ei voi rakentaa
    $tokenHash = hash('sha256', $token);
    $stmt = $conn->prepare('INSERT INTO password_resets (user_id, token, expires_at) VALUES (?, ?, ?)');
    $stmt->bind_param('iss', $user['id'], $tokenHash, $expiresAt);
    $stmt->execute();
    $stmt->close();

 // Rakennetaan palautuslinkki .env:ssä määritellystä osoitteesta — ei luoteta selaimen Host-headeriin
    $baseUrl = rtrim($_ENV['APP_URL'] ?? '', '/'); // poistetaan mahdollinen kauttaviiva lopusta
    // Koodi on #-osassa, joten selain ei lähetä sitä osoitteen mukana eikä se päädy palvelimen lokeihin
    $resetLink = $baseUrl . '/reset-password.php#token=' . $token;

    // Lähetetään sähköposti
    sendResetEmail($user['email'], $user['username'], $resetLink);

    $_SESSION['success'] = $genericMsg;
    header('Location: ../index.php');
    exit;
}

//===========================================================
//SALASANAN VAIHTO PALAUTUSLINKISTÄ (vaihe 2)
//Käyttäjä on tullut sähköpostin linkistä, asettaa uuden salasanan
//===========================================================
function handleCompletePasswordReset() {
    global $conn;

    // Pyyntö vain POST
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        $_SESSION['reset_error'] = 'Virheellinen pyyntö.';
        header('Location: ../index.php');
        exit;
    }

    $token            = $_POST['token'] ?? '';
    $password         = $_POST['password'] ?? '';
    $password_confirm = $_POST['password_confirm'] ?? '';

    $tokenHash        = hash('sha256', is_string($token) ? $token : ''); // Kannassa on vain tiiviste

    // Apufunktio: ohjaa takaisin reset-sivulle virheviestin kanssa (reset-password.js muistaa koodin)
    $backToReset = function($msg) {
        $_SESSION['reset_error'] = $msg;
        header('Location: ../reset-password.php');
        exit;
    };

    // CSRF-tarkistus
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $backToReset('Turvallisuusvirhe. Yritä uudelleen.');
    }

    // Tarkistetaan token UUDELLEEN kannasta — ei luoteta siihen että se oli kelvollinen sivua ladattaessa
    $stmt = $conn->prepare('SELECT user_id, expires_at FROM password_resets WHERE token = ?');
    $stmt->bind_param('s', $tokenHash);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    // Token puuttuu, väärä tai vanhentunut
    if (!$row || strtotime($row['expires_at']) <= time()) {
        $_SESSION['reset_error'] = 'Palautuslinkki on vanhentunut tai virheellinen. Pyydä uusi linkki.';
        $_SESSION['reset_rejected'] = true; // reset-password.js unohtaa koodin
        header('Location: ../reset-password.php');
        exit;
    }

    $userId = $row['user_id'];

    // Salasanan vahvuustarkistukset — samat kuin rekisteröinnissä ja salasanan vaihdossa
    if (strlen($password) < 10) {
        $backToReset('Salasanan pitää olla vähintään 10 merkkiä.');
    }
    if (!preg_match('/[A-Z]/', $password)) {
        $backToReset('Salasanassa pitää olla vähintään yksi iso kirjain.');
    }
    if (!preg_match('/[a-z]/', $password)) {
        $backToReset('Salasanassa pitää olla vähintään yksi pieni kirjain.');
    }
    if (!preg_match('/[0-9]/', $password)) {
        $backToReset('Salasanassa pitää olla vähintään yksi numero.');
    }
    if (!preg_match('/[^A-Za-z0-9]/', $password)) {
        $backToReset('Salasanassa pitää olla vähintään yksi erikoismerkki.');
    }
    if ($password !== $password_confirm) {
        $backToReset('Salasanat eivät täsmää.');
    }

    // Hashataan ja päivitetään salasana
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $conn->prepare('UPDATE users SET password = ? WHERE id = ?');
    $stmt->bind_param('si', $hash, $userId);
    $stmt->execute();
    $stmt->close();

    // Poistetaan käytetty token — kertakäyttöinen
    $stmt = $conn->prepare('DELETE FROM password_resets WHERE user_id = ?');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $stmt->close();

    // Haetaan käyttäjänimi lokitusta varten
    $stmt = $conn->prepare('SELECT username FROM users WHERE id = ?');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $u = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    // Lokitus
    $stmt = $conn->prepare("INSERT INTO logs (user_id, username, event, ip_address) VALUES (?, ?, 'password_reset_completed', ?)");
    $ip = $_SERVER['REMOTE_ADDR'] ?? null;
    $stmt->bind_param('iss', $userId, $u['username'], $ip);
    $stmt->execute();
    $stmt->close();

    // Ohjataan kirjautumissivulle onnistumisviestillä
    $_SESSION['success'] = 'Salasana vaihdettu. Voit nyt kirjautua sisään. 🔑';
    header('Location: ../index.php');
    exit;
}

// ===========================================================
// ULOSKIRJAUTUMINEN
// ===========================================================
function handleLogout() {
   global $conn; // Otetaan tietokantayhteys käyttöön

    // Tarkistetaan CSRF-token — estää ulkopuolista kirjaamasta käyttäjän ulos
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        http_response_code(403); // 403 = Forbidden — pääsy kielletty
        $_SESSION['error'] = 'Turvallisuusvirhe. Yritä uudelleen.';
        header('Location: ../index.php');
        exit;
    }

     // Kirjataan tapahtuma lokiin ENNEN istunnon tuhoamista
    // session_unset() tyhjentää $_SESSION['user_id'] joten lokitus pitää tehdä ensin
    $stmt = $conn->prepare("INSERT INTO logs (user_id, username, event, ip_address) VALUES (?, ?, 'logout', ?)");
    $ip = $_SERVER['REMOTE_ADDR'] ?? null;
    $uid = intval($_SESSION['user_id']);
    $username = $_SESSION['username'];
    $stmt->bind_param('iss', $uid, $username, $ip);
    $stmt->execute();
    $stmt->close();

    session_unset();   // Tyhjennetään kaikki istunnon tiedot muistista
    session_destroy(); // Tuhotaan istunto kokonaan palvelimelta

    // Poistetaan eväste selaimesta asettamalla vanhenemisaika menneisyyteen
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 3600, $params['path'], $params['domain'], $params['secure'], $params['httponly']);

    // Käynnistetään uusi istunto onnistumisviestiä varten
    session_start();
    $_SESSION['success'] = 'Uloskirjautuminen onnistui. Nähdään taas! 🧟';

    header('Location: ../index.php'); // Ohjataan kirjautumissivulle
    exit;
}

// ===========================================================
// PROFIILIN PÄIVITYS — käyttäjänimi ja sähköposti
// ===========================================================
function handleUpdateProfile() {
    global $conn; // Otetaan tietokantayhteys käyttöön

    // Tarkistetaan että pyyntö tulee lomakkeelta eikä suoraan osoitteesta
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405); // 405 = Method Not Allowed
        exit('Method Not Allowed');
    }

    // Tarkistetaan kirjautuminen — kirjautumaton käyttäjä ei pääse muokkaamaan profiilia
    if (!isset($_SESSION['user_id'])) {
        header('Location: ../index.php');
        exit;
    }

    // Tarkistetaan CSRF-token — varmistetaan että pyyntö tulee oikealta sivulta
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        http_response_code(403); // 403 = Forbidden — pääsy kielletty
        $_SESSION['error'] = 'Turvallisuusvirhe. Yritä uudelleen.';
        header('Location: ../profile.php');
        exit;
    }

    $uid = intval($_SESSION['user_id']); // Kirjautuneen käyttäjän id

    // Luetaan lomakkeen kentät ja siivotaan välilyönnit reunoilta
    $username = trim($_POST['username'] ?? ''); // trim() poistaa turhat välilyönnit alusta ja lopusta
    $email    = trim($_POST['email']    ?? ''); // ?? '' tarkoittaa: jos kenttä puuttuu, käytä tyhjää merkkijonoa

    // Tarkistetaan että molemmat kentät on täytetty
    if (empty($username) || empty($email)) {
        $_SESSION['error'] = 'Täytä kaikki kentät.';
        header('Location: ../profile.php');
        exit;
    }

    // Tarkistetaan sähköpostin muoto — filter_var tarkistaa että se on oikea sähköpostiosoite
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $_SESSION['error'] = 'Virheellinen sähköpostiosoite.';
        header('Location: ../profile.php');
        exit;
    }

    // Tarkistetaan käyttäjänimen pituus — pitää olla 3–30 merkkiä
    if (strlen($username) < 3 || strlen($username) > 30) {
        $_SESSION['error'] = 'Käyttäjänimen pituuden pitää olla 3–30 merkkiä.';
        header('Location: ../profile.php');
        exit;
    }

    // Tarkistetaan käyttäjänimen merkit — sallitaan vain kirjaimet, numerot, alaviiva ja viiva
    // Sama regex kuin rekisteröinnissä — estää myös haitallisen syötteen
    if (!preg_match('/^[a-zA-Z0-9_äöåÄÖÅ-]+$/u', $username)) {
        $_SESSION['error'] = 'Käyttäjänimessä on kiellettyjä merkkejä. Sallittu: kirjaimet, numerot, - ja _';
        header('Location: ../profile.php');
        exit;
    }

    // Tarkistetaan onko sähköposti jo käytössä toisella käyttäjällä
    // AND id != ? jättää oman tilin pois hausta — saa pitää saman sähköpostin
    $stmt = $conn->prepare('SELECT id FROM users WHERE email = ? AND id != ?');
    $stmt->bind_param('si', $email, $uid); // 'si' = string, integer
    $stmt->execute();
    $stmt->store_result();
    if ($stmt->num_rows > 0) {
        $_SESSION['error'] = 'Sähköposti on jo käytössä toisella käyttäjällä.';
        $stmt->close();
        header('Location: ../profile.php');
        exit;
    }
    $stmt->close();

    // Tarkistetaan onko käyttäjänimi jo käytössä toisella käyttäjällä
    $stmt = $conn->prepare('SELECT id FROM users WHERE username = ? AND id != ?');
    $stmt->bind_param('si', $username, $uid); // Oma tili jätetään pois hausta
    $stmt->execute();
    $stmt->store_result();
    if ($stmt->num_rows > 0) {
        $_SESSION['error'] = 'Käyttäjänimi on jo käytössä toisella käyttäjällä.';
        $stmt->close();
        header('Location: ../profile.php');
        exit;
    }
    $stmt->close();

    // Päivitetään tiedot tietokantaan
    $stmt = $conn->prepare('UPDATE users SET username = ?, email = ? WHERE id = ?');
    $stmt->bind_param('ssi', $username, $email, $uid); // 'ssi' = string, string, integer
    $stmt->execute();
    $stmt->close();

    // Päivitetään sessioon tallennettu käyttäjänimi — näkyy heti tervetuloviestissä ja yläpalkissa
    $_SESSION['username'] = $username;

    // Kirjataan tapahtuma lokiin
    $stmt = $conn->prepare("INSERT INTO logs (user_id, username, event, ip_address) VALUES (?, ?, 'account_updated', ?)");
    $ip = $_SERVER['REMOTE_ADDR'] ?? null; // Käyttäjän IP-osoite tapahtuman hetkellä
    $stmt->bind_param('iss', $uid, $username, $ip); // 'iss' = integer, string, string
    $stmt->execute();
    $stmt->close();

    // Onnistumisviesti ja uudelleenohjaus profiilisivulle
    $_SESSION['success'] = 'Tiedot päivitetty onnistuneesti! 🧟';
    header('Location: ../profile.php');
    exit;
}

// ===========================================================
// SALASANAN VAIHTO
// ===========================================================
function handleChangePassword() {
    global $conn; // Otetaan tietokantayhteys käyttöön

    // Tarkistetaan että pyyntö tulee lomakkeelta eikä suoraan osoitteesta
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405); // 405 = Method Not Allowed
        exit('Method Not Allowed');
    }

    // Tarkistetaan kirjautuminen — kirjautumaton käyttäjä ei pääse vaihtamaan salasanaa
    if (!isset($_SESSION['user_id'])) {
        header('Location: ../index.php');
        exit;
    }

    // Tarkistetaan CSRF-token — varmistetaan että pyyntö tulee oikealta sivulta
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        http_response_code(403); // 403 = Forbidden — pääsy kielletty
        $_SESSION['error'] = 'Turvallisuusvirhe. Yritä uudelleen.';
        header('Location: ../profile.php');
        exit;
    }

    $uid = intval($_SESSION['user_id']); // Kirjautuneen käyttäjän id

    // Luetaan lomakkeen kentät — salasanoja ei trimmata koska välilyönti voi olla tarkoituksellinen
    $old_password     = $_POST['old_password']  ?? '';
    $new_password     = $_POST['new_password']  ?? '';
    $new_password2    = $_POST['new_password2'] ?? '';

    // Tarkistetaan että kaikki kolme kenttää on täytetty
    if (empty($old_password) || empty($new_password) || empty($new_password2)) {
        $_SESSION['error'] = 'Täytä kaikki kentät.';
        header('Location: ../profile.php');
        exit;
    }

    // Haetaan nykyinen salasanahash tietokannasta
    $stmt = $conn->prepare('SELECT password FROM users WHERE id = ?');
    $stmt->bind_param('i', $uid); // 'i' = integer eli kokonaisluku
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    $stmt->close();

    // Jos käyttäjää ei löydy tietokannasta — istunto on vanhentunut tai tili poistettu
    if (!$user) {
        session_unset();   // Tyhjennetään istunnon tiedot
        session_destroy(); // Tuhotaan istunto palvelimelta
        header('Location: ../index.php');
        exit;
    }

    // Tarkistetaan vanha salasana — käyttäjä todistaa henkilöllisyytensä
    if (!password_verify($old_password, $user['password'])) {
        $_SESSION['error'] = 'Vanha salasana on väärin.';
        header('Location: ../profile.php');
        exit;
    }

    // Tarkistetaan ettei uusi salasana ole sama kuin vanha
    if (password_verify($new_password, $user['password'])) {
        $_SESSION['error'] = 'Uusi salasana ei saa olla sama kuin vanha salasana.';
        header('Location: ../profile.php');
        exit;
    }

    // Tarkistetaan salasanan pituus — pitää olla vähintään 10 merkkiä
    if (strlen($new_password) < 10) {
        $_SESSION['error'] = 'Salasanan pitää olla vähintään 10 merkkiä.';
        header('Location: ../profile.php');
        exit;
    }

    // Tarkistetaan että salasanassa on vähintään yksi iso kirjain (A-Z ja Ä, Ö, Å)
    if (!preg_match('/[A-ZÄÖÅ]/u', $new_password)) {
        $_SESSION['error'] = 'Salasanassa pitää olla vähintään yksi iso kirjain.';
        header('Location: ../profile.php');
        exit;
    }

    // Tarkistetaan että salasanassa on vähintään yksi pieni kirjain (a-z ja ä, ö, å)
    if (!preg_match('/[a-zäöå]/u', $new_password)) {
        $_SESSION['error'] = 'Salasanassa pitää olla vähintään yksi pieni kirjain.';
        header('Location: ../profile.php');
        exit;
    }

    // Tarkistetaan että salasanassa on vähintään yksi numero (0-9)
    if (!preg_match('/[0-9]/', $new_password)) {
        $_SESSION['error'] = 'Salasanassa pitää olla vähintään yksi numero.';
        header('Location: ../profile.php');
        exit;
    }

    // Tarkistetaan että salasanassa on vähintään yksi sallittu erikoismerkki
    // Sama lista kuin rekisteröinnissä: ! @ # $ % ^ & * ( ) - _ = + ? . , ; : / \ | ~ ` ' "
    if (!preg_match('/[!@#$%^&*()\-_=+?.,:;\\/|~`\'"]/', $new_password)) {
        $_SESSION['error'] = 'Salasanassa pitää olla vähintään yksi erikoismerkki: ! @ # $ % ^ & * ( ) - _ = + ? . , ; : / | ~ ` \' "';
        header('Location: ../profile.php');
        exit;
    }

    // Tarkistetaan että uusi salasana ja sen toisto täsmäävät
    if ($new_password !== $new_password2) {
        $_SESSION['error'] = 'Uudet salasanat eivät täsmää.';
        header('Location: ../profile.php');
        exit;
    }

    // Hashataan uusi salasana — ei koskaan tallenneta selkokielisenä tietokantaan
    $hash = password_hash($new_password, PASSWORD_DEFAULT);

    // Tallennetaan uusi salasana tietokantaan
    $stmt = $conn->prepare('UPDATE users SET password = ? WHERE id = ?');
    $stmt->bind_param('si', $hash, $uid); // 'si' = string, integer
    $stmt->execute();
    $stmt->close();

     // Kirjataan tapahtuma lokiin
    $stmt = $conn->prepare("INSERT INTO logs (user_id, username, event, ip_address) VALUES (?, ?, 'password_changed', ?)");
    $ip = $_SERVER['REMOTE_ADDR'] ?? null; // Käyttäjän IP-osoite tapahtuman hetkellä
    $username = $_SESSION['username'];
    $stmt->bind_param('iss', $uid, $username, $ip);
    $stmt->execute();
    $stmt->close();

    // Uudistetaan session ID salasanan vaihdon jälkeen turvallisuussyistä
    // Jos vanha istunto on vuotanut, se ei enää toimi
    $_SESSION['password_mark'] = sessionPasswordMark($hash); // Tämä istunto jatkuu, kaikki muut päättyvät
    session_regenerate_id(true); // true poistaa vanhan sessiotiedoston palvelimelta

    // Luodaan uusi CSRF-token — vanha ei enää kelpaa uudistetun istunnon kanssa
    generateCSRFToken(true); // true pakottaa uuden tokenin luomisen

    $_SESSION['success'] = 'Salasana vaihdettu onnistuneesti! 🔐';
    header('Location: ../profile.php');
    exit;
}

// ===========================================================
// TILIN POISTO
// ===========================================================
function handleDeleteAccount() {
    global $conn; // Otetaan tietokantayhteys käyttöön

    // Tarkistetaan että pyyntö tulee lomakkeelta eikä suoraan osoitteesta
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405); // 405 = Method Not Allowed
        exit('Method Not Allowed');
    }

    // Tarkistetaan kirjautuminen — kirjautumaton käyttäjä ei pääse poistamaan tiliä
    if (!isset($_SESSION['user_id'])) {
        header('Location: ../index.php');
        exit;
    }

    // Tarkistetaan CSRF-token — varmistetaan että pyyntö tulee oikealta sivulta
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        http_response_code(403); // 403 = Forbidden — pääsy kielletty
        $_SESSION['error'] = 'Turvallisuusvirhe. Yritä uudelleen.';
        header('Location: ../profile.php');
        exit;
    }

    $uid = intval($_SESSION['user_id']); // Kirjautuneen käyttäjän id

    // Luetaan lomakkeen kentät
    $confirm_username = trim($_POST['confirm_username'] ?? ''); // Käyttäjänimi vahvistukseksi
    $confirm_email    = trim($_POST['confirm_email']    ?? ''); // Sähköposti vahvistukseksi
    $confirm_password = $_POST['confirm_password']      ?? ''; // Salasanaa ei trimmata

    // Tarkistetaan että kaikki kentät on täytetty
    if (empty($confirm_username) || empty($confirm_email) || empty($confirm_password)) {
        $_SESSION['error'] = 'Täytä kaikki kentät.';
        header('Location: ../profile.php');
        exit;
    }

    // Haetaan käyttäjän tiedot tietokannasta
    $stmt = $conn->prepare('SELECT username, email, password, role FROM users WHERE id = ?');
    $stmt->bind_param('i', $uid); // 'i' = integer eli kokonaisluku
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    $stmt->close();

    // Jos käyttäjää ei löydy tietokannasta — istunto on vanhentunut tai tili poistettu
    if (!$user) {
        session_unset();
        session_destroy();
        header('Location: ../index.php');
        exit;
    }

    // ADMIN-SUOJA — admin ei voi poistaa omaa tiliään profiilisivulta
    if ($user['role'] === 'admin') {
        $_SESSION['error'] = 'Admin ei voi poistaa omaa tiliään. ⛔';
        header('Location: ../profile.php');
        exit;
    }

    // Tarkistetaan että käyttäjänimi täsmää — käyttäjä vahvistaa henkilöllisyytensä
    if ($confirm_username !== $user['username']) {
        $_SESSION['error'] = 'Käyttäjänimi ei täsmää.';
        header('Location: ../profile.php');
        exit;
    }

    // Tarkistetaan että sähköposti täsmää
    if ($confirm_email !== $user['email']) {
        $_SESSION['error'] = 'Sähköposti ei täsmää.';
        header('Location: ../profile.php');
        exit;
    }

    // Tarkistetaan salasana — viimeinen vahvistus ennen pysyvää poistoa
    if (!password_verify($confirm_password, $user['password'])) {
        $_SESSION['error'] = 'Väärä salasana. Tiliä ei poistettu.';
        header('Location: ../profile.php');
        exit;
    }

   // Kirjataan tapahtuma lokiin ENNEN käyttäjän poistoa
    // ON DELETE SET NULL muuttaa user_id:n NULL:ksi mutta lokimerkintä ja username säilyvät
    $stmt = $conn->prepare("INSERT INTO logs (user_id, username, event, ip_address) VALUES (?, ?, 'account_deleted_user', ?)");
    $ip = $_SERVER['REMOTE_ADDR'] ?? null;
    $stmt->bind_param('iss', $uid, $user['username'], $ip);
    $stmt->execute();
    $stmt->close();

    // Poistetaan käyttäjä tietokannasta
    // ON DELETE CASCADE poistaa käyttäjän tehtävät, ON DELETE SET NULL säilyttää lokimerkinnät
    $stmt = $conn->prepare('DELETE FROM users WHERE id = ?');
    $stmt->bind_param('i', $uid);
    $stmt->execute();
    $stmt->close();

    // Tuhotaan istunto — sama koodi kuin handleLogout():ssa
    session_unset();   // Tyhjennetään kaikki istunnon tiedot muistista
    session_destroy(); // Tuhotaan istunto kokonaan palvelimelta

    // Poistetaan eväste selaimesta asettamalla vanhenemisaika menneisyyteen
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 3600, $params['path'], $params['domain'], $params['secure'], $params['httponly']);

    // Käynnistetään uusi istunto onnistumisviestiä varten
    session_start();
    $_SESSION['success'] = 'Tilisi on poistettu pysyvästi. Nähdään hautuumaalla. 💀';

    header('Location: ../index.php'); // Ohjataan etusivulle jossa viesti näkyy
    exit;
}

// ===========================================================
// APUFUNKTIO — VARMISTA ETTÄ OPERAATIO KUULUU KÄYTTÄJÄLLE
// Tarkistaa AINA kannasta suoraan, ei luoteta annettuun arvoon sellaisenaan.
// Palauttaa operaation rivin (id, name, description, color) tai null.
// ===========================================================
function op_findOwned($conn, $operationId, $userId) {
    $operationId = intval($operationId);
    if ($operationId <= 0) return null;
    $stmt = $conn->prepare('SELECT id, name, description, color FROM operations WHERE id=? AND user_id=?');
    $stmt->bind_param('ii', $operationId, $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

// Validoi hex-väri muotoa #rrggbb. Palauttaa siistityn värin tai null jos virheellinen/tyhjä.
function op_validColor($raw) {
    $raw = trim((string)$raw);
    if ($raw === '') return null;
    if (!preg_match('/^#[0-9a-fA-F]{6}$/', $raw)) return null;
    return strtolower($raw);
}

// ===========================================================
// OPERAATIOTOIMINNOT — vain kirjautuneille käyttäjille
// Operaatiot ovat "projekteja" joiden alle tehtävät ryhmitellään.
// ===========================================================

// Vaihdetaan istunnon aktiivinen operaatio
function handleSetOperation() {
    header('Content-Type: application/json; charset=utf-8');
    global $conn;

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Method Not Allowed']);
        exit;
    }
    if (!isset($_SESSION['user_id'])) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Ei kirjautunut']);
        exit;
    }
    $csrfToken = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!verifyCSRFToken($csrfToken)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'CSRF TOKEN INVALID']);
        exit;
    }

    $userId = intval($_SESSION['user_id']);
    $operationId = intval($_POST['operation_id'] ?? 0);

    // Omistajuustarkistus AINA kannasta — POST-arvoon ei luoteta sellaisenaan
    $op = op_findOwned($conn, $operationId, $userId);
    if (!$op) {
        echo json_encode(['success' => false, 'error' => 'Operaatiota ei löydy.']);
        exit;
    }

    $_SESSION['active_operation'] = (int)$op['id'];

    // Muistetaan valinta kantaan yli uloskirjautumisen — käytetään aktiivisena seuraavalla kirjautumisella
    $lastOpId = (int)$op['id'];
    $stmt = $conn->prepare('UPDATE users SET last_operation_id=? WHERE id=?');
    $stmt->bind_param('ii', $lastOpId, $userId);
    $stmt->execute();
    $stmt->close();

    echo json_encode(['success' => true]);
    exit;
}

// Luodaan uusi operaatio
function handleAddOperation() {
    header('Content-Type: application/json; charset=utf-8');
    global $conn;

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Method Not Allowed']);
        exit;
    }
    if (!isset($_SESSION['user_id'])) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Ei kirjautunut']);
        exit;
    }
    $csrfToken = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!verifyCSRFToken($csrfToken)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'CSRF TOKEN INVALID']);
        exit;
    }

    $userId      = intval($_SESSION['user_id']);
    $name        = trim($_POST['name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $colorRaw    = $_POST['color'] ?? '';

    if ($name === '') {
        echo json_encode(['success' => false, 'error' => 'Operaation nimi ei voi olla tyhjä.']);
        exit;
    }
    if (mb_strlen($name) > 100) {
        echo json_encode(['success' => false, 'error' => 'Nimi saa olla enintään 100 merkkiä.']);
        exit;
    }
    if (mb_strlen($description) > 255) {
        echo json_encode(['success' => false, 'error' => 'Kuvaus saa olla enintään 255 merkkiä.']);
        exit;
    }
    // Väri validoidaan tiukasti — vain #rrggbb hyväksytään, muuten tallennetaan NULL
    $color = op_validColor($colorRaw);
    if ($colorRaw !== '' && $color === null) {
        echo json_encode(['success' => false, 'error' => 'Virheellinen väri.']);
        exit;
    }
    $descriptionVal = $description !== '' ? $description : null;

    $stmt = $conn->prepare('INSERT INTO operations (user_id, name, description, color) VALUES (?, ?, ?, ?)');
    $stmt->bind_param('isss', $userId, $name, $descriptionVal, $color);
    $stmt->execute();
    $newId = $conn->insert_id;
    $stmt->close();

    // Uusi operaatio otetaan heti aktiiviseksi — muistetaan myös kantaan yli uloskirjautumisen
    $_SESSION['active_operation'] = $newId;
    $lastOpStmt = $conn->prepare('UPDATE users SET last_operation_id=? WHERE id=?');
    $lastOpStmt->bind_param('ii', $newId, $userId);
    $lastOpStmt->execute();
    $lastOpStmt->close();

    echo json_encode(['success' => true, 'operation' => [
        'id' => $newId, 'name' => $name, 'description' => $description, 'color' => $color
    ]]);
    exit;
}

// Muokataan olemassa olevaa operaatiota
function handleEditOperation() {
    header('Content-Type: application/json; charset=utf-8');
    global $conn;

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Method Not Allowed']);
        exit;
    }
    if (!isset($_SESSION['user_id'])) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Ei kirjautunut']);
        exit;
    }
    $csrfToken = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!verifyCSRFToken($csrfToken)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'CSRF TOKEN INVALID']);
        exit;
    }

    $userId      = intval($_SESSION['user_id']);
    $operationId = intval($_POST['id'] ?? 0);
    $name        = trim($_POST['name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $colorRaw    = $_POST['color'] ?? '';

    // Omistajuustarkistus AINA kannasta ENNEN muokkausta
    $op = op_findOwned($conn, $operationId, $userId);
    if (!$op) {
        echo json_encode(['success' => false, 'error' => 'Operaatiota ei löydy.']);
        exit;
    }

    if ($name === '') {
        echo json_encode(['success' => false, 'error' => 'Operaation nimi ei voi olla tyhjä.']);
        exit;
    }
    if (mb_strlen($name) > 100) {
        echo json_encode(['success' => false, 'error' => 'Nimi saa olla enintään 100 merkkiä.']);
        exit;
    }
    if (mb_strlen($description) > 255) {
        echo json_encode(['success' => false, 'error' => 'Kuvaus saa olla enintään 255 merkkiä.']);
        exit;
    }
    $color = op_validColor($colorRaw);
    if ($colorRaw !== '' && $color === null) {
        echo json_encode(['success' => false, 'error' => 'Virheellinen väri.']);
        exit;
    }
    $descriptionVal = $description !== '' ? $description : null;

    $stmt = $conn->prepare('UPDATE operations SET name=?, description=?, color=? WHERE id=? AND user_id=?');
    $stmt->bind_param('sssii', $name, $descriptionVal, $color, $operationId, $userId);
    $stmt->execute();
    $stmt->close();

    echo json_encode(['success' => true, 'operation' => [
        'id' => $operationId, 'name' => $name, 'description' => $description, 'color' => $color
    ]]);
    exit;
}

// Poistetaan operaatio — sallittu vain jos siinä ei ole yhtään tehtävää
function handleDeleteOperation() {
    header('Content-Type: application/json; charset=utf-8');
    global $conn;

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Method Not Allowed']);
        exit;
    }
    if (!isset($_SESSION['user_id'])) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Ei kirjautunut']);
        exit;
    }
    $csrfToken = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!verifyCSRFToken($csrfToken)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'CSRF TOKEN INVALID']);
        exit;
    }

    $userId      = intval($_SESSION['user_id']);
    $operationId = intval($_POST['id'] ?? 0);

    // Omistajuustarkistus AINA kannasta ENNEN poistoa
    $op = op_findOwned($conn, $operationId, $userId);
    if (!$op) {
        echo json_encode(['success' => false, 'error' => 'Operaatiota ei löydy.']);
        exit;
    }

    // Sallitaan poisto vain jos operaatiossa ei ole yhtään tehtävää
    $stmt = $conn->prepare('SELECT COUNT(*) AS cnt FROM tasks WHERE operation_id=? AND user_id=?');
    $stmt->bind_param('ii', $operationId, $userId);
    $stmt->execute();
    $taskCount = intval($stmt->get_result()->fetch_assoc()['cnt']);
    $stmt->close();

    if ($taskCount > 0) {
        echo json_encode(['success' => false, 'error' => 'Operaatiossa on tehtäviä — tyhjennä se ensin']);
        exit;
    }

    $stmt = $conn->prepare('DELETE FROM operations WHERE id=? AND user_id=?');
    $stmt->bind_param('ii', $operationId, $userId);
    $stmt->execute();
    $stmt->close();

    // Jos poistettu operaatio oli aktiivinen, nollataan sessio — tasks.php valitsee seuraavan
    if (!empty($_SESSION['active_operation']) && (int)$_SESSION['active_operation'] === $operationId) {
        unset($_SESSION['active_operation']);
    }

    echo json_encode(['success' => true]);
    exit;
}

// ===========================================================
// TEHTÄVÄTOIMINNOT — vain kirjautuneille käyttäjille
// ===========================================================
function handleTaskAction($action) {
    header('Content-Type: application/json; charset=utf-8'); // Kerrotaan selaimelle että vastaus on JSON-dataa eikä HTML — estää selainta tulkitsemasta ja suorittamasta vastauksen sisältöä HTML:nä
    global $conn; // Otetaan tietokantayhteys käyttöön

    // Tarkistetaan että pyyntö tulee POST-metodilla — GET-pyynnöt eivät ole sallittuja tilanmuutoksiin
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405); // 405 = Method Not Allowed
        echo json_encode(['success' => false, 'error' => 'Method Not Allowed']);
        exit;
    }

    // Tarkistetaan kirjautuminen — kirjautumaton käyttäjä ei pääse tekemään mitään
    if (!isset($_SESSION['user_id'])) {
        http_response_code(403); // 403 = Forbidden — pääsy kielletty
        echo json_encode(['success' => false, 'error' => 'Ei kirjautunut']);
        exit;
    }

    // CSRF luetaan POST-bodysta tai X-CSRF-Token-headerista
    // tasks.js lähettää tokenin headerissa, lomakkeet POST-bodyssa
    $csrfToken = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!verifyCSRFToken($csrfToken)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'CSRF TOKEN INVALID']);
        exit;
    }

    $user_id = intval($_SESSION['user_id']); // Kirjautuneen käyttäjän id
    $id = intval($_POST['id'] ?? 0);    //Tehtävä id POST-datasta.

    // ===========================================================
    // LISÄÄ TEHTÄVÄ
    // Luetaan teksti POST-datasta, tarkistetaan ettei ole tyhjä
    // ja tallennetaan tietokantaan ei aloitettu -tilassa
    // ===========================================================
    if ($action === 'add') {
        $task = trim($_POST['task'] ?? ''); // Luetaan teksti ja poistetaan välilyönnit reunoilta
        if ($task === '') { echo json_encode(['success' => false]); exit; } // Tyhjiä tehtäviä ei sallita

          // Tarkistetaan ettei tehtävä ylitä tietokannan 255 merkin rajaa
        if (mb_strlen($task) > 255) {
            echo json_encode(['success' => false, 'error' => 'Tehtävä saa olla enintään 255 merkkiä.']);
            exit;
        }

        // Tehtävä tallennetaan istunnon aktiiviseen operaatioon. Operaatio tarkistetaan
        // AINA kannasta — sessioarvoon ei luoteta sellaisenaan.
        $activeOperationId = intval($_SESSION['active_operation'] ?? 0);
        $op = op_findOwned($conn, $activeOperationId, $user_id);
        if (!$op) {
            echo json_encode(['success' => false, 'error' => 'Valitse tai luo operaatio ensin.']);
            exit;
        }
        $operationId = (int)$op['id'];

        $stmt = $conn->prepare("INSERT INTO tasks (user_id, operation_id, text, status, created_at) VALUES (?, ?, ?, 'not_started', NOW())");
        $stmt->bind_param('iis', $user_id, $operationId, $task); // 'iis' = integer, integer, string
        $stmt->execute();
        $stmt->close();
        echo json_encode(['success' => true]);
        exit;
    }

    // ===========================================================
    // HAE TEHTÄVÄ MUOKKAUSTA VARTEN
    // Haetaan tehtävän tiedot tietokannasta JSON-muodossa
    // tasks.js täyttää tiedot muokkausmodaliin
    // ===========================================================
    if ($action === 'get_task' && $id > 0) {
        $stmt = $conn->prepare('SELECT id, text, hours, parent_id, status, started_at, done_at FROM tasks WHERE id=? AND user_id=?');
        $stmt->bind_param('ii', $id, $user_id); // user_id tarkistus — käyttäjä ei voi hakea toisen tehtäviä
        $stmt->execute();
        $result = $stmt->get_result();
        $task = $result->fetch_assoc(); // Haetaan tehtävä  taulukkona
        $stmt->close();
        if (!$task) { // Jos tehtävää ei löydy tai se kuuluu toiselle käyttäjälle
            echo json_encode(['success' => false, 'error' => 'Tehtävää ei löydy']);
            exit;
        }
        echo json_encode(['success' => true, 'task' => $task]); // Palautetaan tehtävän tiedot JSON-muodossa
        exit;
    }

    // ===========================================================
    // MUOKKAA TEHTÄVÄ
    // Päivitetään tehtävän teksti ja aikaleimät tietokantaan
    // Tyhjä arvo tallennetaan NULL:na
    // ===========================================================
    if ($action === 'edit_task' && $id > 0) {
        $text       = trim($_POST['text']       ?? ''); // Luetaan teksti ja poistetaan välilyönnit
        $started_at = trim($_POST['started_at'] ?? ''); // Aloitusaika Flatpickrista
        $done_at    = trim($_POST['done_at']    ?? ''); // Valmistumisaika Flatpickrista
        $hoursRaw   = trim($_POST['hours']      ?? ''); // Tunnit — pilkku sallitaan desimaalierottimena
        $parentRaw  = $_POST['parent_id'] ?? '';        // Päätehtävän valinta alasvetovalikosta (tyhjä = ei muutosta pois)

        // Haetaan muokattavan tehtävän oma operaatio — myös vahvistaa omistajuuden.
        // Päätehtävä pitää löytyä samasta operaatiosta.
        $ownChk = $conn->prepare('SELECT operation_id FROM tasks WHERE id=? AND user_id=?');
        $ownChk->bind_param('ii', $id, $user_id);
        $ownChk->execute();
        $ownRow = $ownChk->get_result()->fetch_assoc();
        $ownChk->close();
        if (!$ownRow) {
            echo json_encode(['success' => false, 'error' => 'Tehtävää ei löydy']);
            exit;
        }
        $taskOperationId = $ownRow['operation_id'] !== null ? (int)$ownRow['operation_id'] : null;

        if ($text === '') { // Tarkistetaan että teksti ei ole tyhjä
            echo json_encode(['success' => false, 'error' => 'Teksti ei voi olla tyhjä']);
            exit;
        }

        // Tarkistetaan ettei tehtävä ylitä tietokannan 255 merkin rajaa — sama kuin lisäyksessä
        if (mb_strlen($text) > 255) {
            echo json_encode(['success' => false, 'error' => 'Tehtävä saa olla enintään 255 merkkiä.']);
            exit;
        }

        // Käsitellään tunnit — tyhjä = 0, pilkku pisteeksi
        $hoursRaw = str_replace(',', '.', $hoursRaw);
        if ($hoursRaw === '') {
            $hours = 0.0;
        } elseif (is_numeric($hoursRaw)) {
            $hours = (float)$hoursRaw;
        } else {
            echo json_encode(['success' => false, 'error' => 'Tunnit pitää olla numero.']);
            exit;
        }
        if ($hours < 0 || $hours > 999.99) {
            echo json_encode(['success' => false, 'error' => 'Tunnit pitää olla välillä 0–999,99.']);
            exit;
        }

        // Käsitellään päätehtävän valinta — 0 = päätehtävä (NULL)
        $parent_id = intval($parentRaw);
        if ($parent_id === $id) {
            echo json_encode(['success' => false, 'error' => 'Tehtävä ei voi olla oma päätehtävänsä.']);
            exit;
        }
        if ($parent_id > 0) {
            // Varmistetaan että valittu päätehtävä on olemassa, kuuluu käyttäjälle
            // JA on samassa operaatiossa kuin muokattava tehtävä — ei ristiin operaatioiden.
            $chk = $conn->prepare('SELECT id FROM tasks WHERE id=? AND user_id=? AND operation_id <=> ?');
            $chk->bind_param('iii', $parent_id, $user_id, $taskOperationId);
            $chk->execute();
            $exists = $chk->get_result()->num_rows > 0;
            $chk->close();
            if (!$exists) {
                echo json_encode(['success' => false, 'error' => 'Valittua päätehtävää ei löydy.']);
                exit;
            }
            // Estetään kiertosilmukka: kuljetaan valitun päätehtävän ketjua ylöspäin.
            // Jos matkalla tulee vastaan muokattava tehtävä itse, syntyisi silmukka (esim. A→B→C→A),
            // joka rikkoisi tuntisummauksen (ääretön rekursio). Torjutaan se.
            $ancestor = $parent_id;
            $safety = 0; // Turvaraja ettei jää ikuiseen luuppiin jos data on jo valmiiksi rikki
            while ($ancestor !== null && $safety < 1000) {
                if ((int)$ancestor === $id) {
                    echo json_encode(['success' => false, 'error' => 'Tehtävää ei voi asettaa oman alitehtävänsä alle.']);
                    exit;
                }
                // Haetaan seuraavan tason ylätehtävä
                $up = $conn->prepare('SELECT parent_id FROM tasks WHERE id=? AND user_id=?');
                $up->bind_param('ii', $ancestor, $user_id);
                $up->execute();
                $row = $up->get_result()->fetch_assoc();
                $up->close();
                $ancestor = ($row && $row['parent_id'] !== null) ? (int)$row['parent_id'] : null;
                $safety++;
            }
            $parentVal = $parent_id;
        } else {
            $parentVal = null; // Päätehtävä
        }

        // Tarkistetaan päivämäärien muoto — sallitaan vain tyhjä tai YYYY-MM-DD HH:MM
        function isValidDatetime($val) {
            if ($val === '') return true; // Tyhjä on ok — tarkoittaa ei asetettu
            $d = DateTime::createFromFormat('Y-m-d H:i', $val);
            return $d && $d->format('Y-m-d H:i') === $val; // Tarkistetaan että muoto täsmää
        }

        if (!isValidDatetime($started_at) || !isValidDatetime($done_at)) {
            echo json_encode(['success' => false, 'error' => 'Virheellinen päivämäärä.']);
            exit;
        }

        // Tarkistetaan ettei valmistumisaika ole ennen aloitusaikaa
        if ($started_at !== '' && $done_at !== '' && $done_at < $started_at) {
            echo json_encode(['success' => false, 'error' => 'Valmistumisaika ei voi olla ennen aloitusaikaa.']);
            exit;
        }
        
        // Tyhjä arvo tallennetaan NULL:na tietokantaan — ei tallenneta tyhjää merkkijonoa
        $started_at = $started_at !== '' ? $started_at : null;
        $done_at    = $done_at    !== '' ? $done_at    : null;

        // Päätellään tehtävän tila aikaleimoista, jotta muutos näkyy heti oikeassa listassa.
        if ($done_at !== null) {
            $status = 'done';
        } elseif ($started_at !== null) {
            $status = 'in_progress';
        } else {
            $status = 'not_started';
        }

        $stmt = $conn->prepare('UPDATE tasks SET text=?, hours=?, parent_id=?, started_at=?, done_at=?, status=? WHERE id=? AND user_id=?');
        $stmt->bind_param('sdisssii', $text, $hours, $parentVal, $started_at, $done_at, $status, $id, $user_id); // 'd'=tunnit, parent_id voi olla NULL
        $stmt->execute();
        $stmt->close();
        echo json_encode(['success' => true]);
        exit;
    }

    // ===========================================================
    // ALOITA TEHTÄVÄ
    // Siirretään ei aloitetusta käynnissä olevaksi
    // Tallennetaan aloitusaika automaattisesti
    // ===========================================================
    if ($action === 'start' && $id > 0) {
        $stmt = $conn->prepare("UPDATE tasks SET status='in_progress', started_at=NOW() WHERE id=? AND user_id=?");
        $stmt->bind_param('ii', $id, $user_id); // user_id tarkistus — käyttäjä ei voi muokata toisen tehtäviä
        $stmt->execute();
        $stmt->close();
        echo json_encode(['success' => true]);
        exit;
    }

    // ===========================================================
    // MERKITSE VALMIIKSI
    // Siirretään käynnissä olevasta valmiiksi
    // Tallennetaan valmistumisaika automaattisesti
    // ===========================================================
    if ($action === 'done' && $id > 0) {
        $stmt = $conn->prepare("UPDATE tasks SET status='done', done_at=NOW() WHERE id=? AND user_id=?");
        $stmt->bind_param('ii', $id, $user_id);
        $stmt->execute();
        $stmt->close();
        echo json_encode(['success' => true]);
        exit;
    }

    // ===========================================================
    // UNDO START
    // Palautetaan käynnissä oleva takaisin ei aloitetuksi
    // Tyhjennetään aloitusaika
    // ===========================================================
    if ($action === 'undo_start' && $id > 0) {
        $stmt = $conn->prepare("UPDATE tasks SET status='not_started', started_at=NULL WHERE id=? AND user_id=?");
        $stmt->bind_param('ii', $id, $user_id);
        $stmt->execute();
        $stmt->close();
        echo json_encode(['success' => true]);
        exit;
    }

    // ===========================================================
    // UNDO DONE
    // Palautetaan valmis takaisin käynnissä olevaksi
    // Tyhjennetään valmistumisaika
    // ===========================================================
    if ($action === 'undo_done' && $id > 0) {
        $stmt = $conn->prepare("UPDATE tasks SET status='in_progress', done_at=NULL WHERE id=? AND user_id=?");
        $stmt->bind_param('ii', $id, $user_id);
        $stmt->execute();
        $stmt->close();
        echo json_encode(['success' => true]);
        exit;
    }

    // ===========================================================
    // POISTA TEHTÄVÄ
    // Poistetaan tehtävä pysyvästi tietokannasta
    // ===========================================================
    if ($action === 'delete' && $id > 0) {
        $stmt = $conn->prepare('DELETE FROM tasks WHERE id=? AND user_id=?');
        $stmt->bind_param('ii', $id, $user_id); // user_id tarkistus — käyttäjä ei voi poistaa toisen tehtäviä
        $stmt->execute();
        $stmt->close();
        echo json_encode(['success' => true]);
        exit;
    }

    // ===========================================================
    // KOOSTE — palautetaan kaikki käyttäjän tehtävät JSON-listana
    // koostemodalia varten (tuntikooste + aikajana rakennetaan JS:ssä).
    // ===========================================================
    if ($action === 'summary') {
        // Kooste rajataan istunnon aktiiviseen operaatioon. Operaatio tarkistetaan
        // AINA kannasta — sessioarvoon ei luoteta sellaisenaan.
        $activeOperationId = intval($_SESSION['active_operation'] ?? 0);
        $op = op_findOwned($conn, $activeOperationId, $user_id);
        if (!$op) {
            echo json_encode(['success' => true, 'tasks' => []]); // Ei aktiivista operaatiota — tyhjä kooste
            exit;
        }
        $operationId = (int)$op['id'];

        $stmt = $conn->prepare('SELECT id, text, parent_id, hours, status, started_at, done_at, created_at FROM tasks WHERE user_id=? AND operation_id=? ORDER BY id ASC');
        $stmt->bind_param('ii', $user_id, $operationId);
        $stmt->execute();
        $res = $stmt->get_result();
        $tasks = [];
        while ($row = $res->fetch_assoc()) {
            $tasks[] = [
                'id'         => (int)$row['id'],
                'text'       => $row['text'],
                'parent_id'  => $row['parent_id'] !== null ? (int)$row['parent_id'] : null,
                'hours'      => (float)$row['hours'],
                'status'     => $row['status'],
                'started_at' => $row['started_at'],
                'done_at'    => $row['done_at'],
                'created_at' => $row['created_at'],
            ];
        }
        $stmt->close();
        echo json_encode(['success' => true, 'tasks' => $tasks]);
        exit;
    }

    // Tuntematon toiminto — ohjataan etusivulle
    header('Location: ../index.php');
    exit;
}

// ===========================================================
// ADMIN-TOIMINNOT — vain admin-roolille
// ===========================================================

//===========================================================
//ROOLIN VAIHTAMINEN/Admin voi vaihtaa käyttäjälle roolin user tai admin — mutta ei itseään
//===========================================================
function handleAdminChangeRole() {
    header('Content-Type: application/json; charset=utf-8'); // Vastaus on JSON — admin.js lukee sen
    global $conn;

    // Pyyntö tultava lomakkeelta
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Method Not Allowed']);
        exit;
    }

    // Kirjautumistarkistus
    if (!isset($_SESSION['user_id'])) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Ei kirjautunut.']);
        exit;
    }

    $adminId = intval($_SESSION['user_id']); // Toiminnon tekijän id

    // ADMIN-ROOLITARKISTUS — luetaan tekijän rooli SUORAAN KANNASTA, ei sessiosta
    $stmt = $conn->prepare('SELECT username, role FROM users WHERE id = ?');
    $stmt->bind_param('i', $adminId);
    $stmt->execute();
    $admin = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$admin || $admin['role'] !== 'admin') {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Ei oikeuksia tähän toimintoon. ⛔']);
        exit;
    }

    // CSRF-tarkistus — fetch lähettää headerissa, lomake POST-bodyssa
    $csrfToken = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!verifyCSRFToken($csrfToken)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Turvallisuusvirhe. Yritä uudelleen.']);
        exit;
    }

    $targetId = intval($_POST['target_user_id'] ?? 0);
    $newRole  = $_POST['role'] ?? '';

    // ITSESUOJA — admin ei voi muuttaa omaa rooliaan
    if ($targetId === $adminId) {
        echo json_encode(['success' => false, 'error' => 'Et voi muuttaa omaa rooliasi. ⛔']);
        exit;
    }

    // Rooli vain 'user' tai 'admin' (whitelist)
    if (!in_array($newRole, ['user', 'admin'], true)) {
        echo json_encode(['success' => false, 'error' => 'Virheellinen rooli.']);
        exit;
    }

    if ($targetId <= 0) {
        echo json_encode(['success' => false, 'error' => 'Virheellinen kohdekäyttäjä.']);
        exit;
    }

    // Haetaan kohteen nykyinen rooli kannasta
    $stmt = $conn->prepare('SELECT username, role FROM users WHERE id = ?');
    $stmt->bind_param('i', $targetId);
    $stmt->execute();
    $target = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$target) {
        echo json_encode(['success' => false, 'error' => 'Käyttäjää ei löytynyt.']);
        exit;
    }

    // Ei turhaa päivitystä jos rooli on jo haluttu
    if ($target['role'] === $newRole) {
        echo json_encode(['success' => false, 'error' => 'Käyttäjällä on jo tämä rooli.']);
        exit;
    }

    // VIIMEISEN ADMININ SUOJA — ainoaa adminia ei voi alentaa
    if ($target['role'] === 'admin' && $newRole === 'user') {
        $stmt = $conn->prepare("SELECT COUNT(*) AS admin_count FROM users WHERE role = 'admin'");
        $stmt->execute();
        $adminCount = intval($stmt->get_result()->fetch_assoc()['admin_count']);
        $stmt->close();

        if ($adminCount <= 1) {
            echo json_encode(['success' => false, 'error' => 'Et voi alentaa järjestelmän ainoaa ylläpitäjää. Anna ensin admin-oikeudet toiselle käyttäjälle. ⛔']);
            exit;
        }
    }

    // Päivitetään rooli
    $stmt = $conn->prepare('UPDATE users SET role = ? WHERE id = ?');
    $stmt->bind_param('si', $newRole, $targetId);
    $stmt->execute();
    $stmt->close();

    // LOKITUS — tekijä user_id/username, kohde target_user_id
    $stmt = $conn->prepare("INSERT INTO logs (user_id, username, event, ip_address, target_user_id) VALUES (?, ?, 'role_changed', ?, ?)");
    $ip = $_SERVER['REMOTE_ADDR'] ?? null;
    $stmt->bind_param('issi', $adminId, $admin['username'], $ip, $targetId);
    $stmt->execute();
    $stmt->close();

    // Onnistuminen — viesti näytetään modalissa, lista päivitetään JS:llä
    $roleText = $newRole === 'admin' ? 'Admin' : 'Käyttäjä';
    echo json_encode([
        'success' => true,
        'message' => 'Käyttäjän ' . $target['username'] . ' rooliksi vaihdettiin: ' . $roleText . '. 🧟'
    ]);
    exit;
}
//===========================================================
//KÄYTTÄJÄTILIN LUKITUS / AVAUS
//Admin voi lukita tai avata toisen käyttäjän tilin — mutta ei omaa tiliään
//Sama toiminto hoitaa molemmat: lukittu (1) ↔ auki (0)
//===========================================================
function handleAdminToggleLock() {
    header('Content-Type: application/json; charset=utf-8'); // Vastaus on JSON — admin.js lukee sen
    global $conn;

    // Pyyntö tultava lomakkeelta
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Method Not Allowed']);
        exit;
    }

    // Kirjautumistarkistus
    if (!isset($_SESSION['user_id'])) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Ei kirjautunut.']);
        exit;
    }

    $adminId = intval($_SESSION['user_id']); // Toiminnon tekijän id

    // ADMIN-ROOLITARKISTUS — luetaan tekijän rooli SUORAAN KANNASTA, ei sessiosta
    $stmt = $conn->prepare('SELECT username, role FROM users WHERE id = ?');
    $stmt->bind_param('i', $adminId);
    $stmt->execute();
    $admin = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$admin || $admin['role'] !== 'admin') {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Ei oikeuksia tähän toimintoon. ⛔']);
        exit;
    }

    // CSRF-tarkistus — fetch lähettää headerissa, lomake POST-bodyssa
    $csrfToken = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!verifyCSRFToken($csrfToken)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Turvallisuusvirhe. Yritä uudelleen.']);
        exit;
    }

    $targetId = intval($_POST['target_user_id'] ?? 0);

    // ITSESUOJA — admin ei voi lukita omaa tiliään
    if ($targetId === $adminId) {
        echo json_encode(['success' => false, 'error' => 'Et voi lukita omaa tiliäsi. ⛔']);
        exit;
    }

    if ($targetId <= 0) {
        echo json_encode(['success' => false, 'error' => 'Virheellinen kohdekäyttäjä.']);
        exit;
    }

    // Haetaan kohteen nykyinen lukitustila kannasta
    $stmt = $conn->prepare('SELECT username, admin_locked FROM users WHERE id = ?');
    $stmt->bind_param('i', $targetId);
    $stmt->execute();
    $target = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$target) {
        echo json_encode(['success' => false, 'error' => 'Käyttäjää ei löytynyt.']);
        exit;
    }

    // Käännetään tila: jos lukittu (1) → avataan (0), jos auki (0) → lukitaan (1)
    $newLocked = intval($target['admin_locked']) === 1 ? 0 : 1;

    // VIIMEISEN ADMININ SUOJA — ainoaa adminia ei voi lukita (muuten kukaan ei pääse avaamaan)
    // Tarkistetaan vain kun ollaan lukitsemassa (newLocked = 1), ei kun avataan
    if ($newLocked === 1) {
        $stmt = $conn->prepare("SELECT role FROM users WHERE id = ?");
        $stmt->bind_param('i', $targetId);
        $stmt->execute();
        $targetRole = $stmt->get_result()->fetch_assoc()['role'] ?? '';
        $stmt->close();

        if ($targetRole === 'admin') {
            $stmt = $conn->prepare("SELECT COUNT(*) AS admin_count FROM users WHERE role = 'admin'");
            $stmt->execute();
            $adminCount = intval($stmt->get_result()->fetch_assoc()['admin_count']);
            $stmt->close();

            if ($adminCount <= 1) {
                echo json_encode(['success' => false, 'error' => 'Et voi lukita järjestelmän ainoaa ylläpitäjää. ⛔']);
                exit;
            }
        }
    }

    // Päivitetään lukitustila kantaan
    $stmt = $conn->prepare('UPDATE users SET admin_locked = ? WHERE id = ?');
    $stmt->bind_param('ii', $newLocked, $targetId);
    $stmt->execute();
    $stmt->close();

    // Valitaan lokitapahtuma sen mukaan lukittiinko vai avattiinko
    $event = $newLocked === 1 ? 'account_locked_admin' : 'account_unlocked_admin';

    // LOKITUS — tekijä user_id/username, kohde target_user_id
    $stmt = $conn->prepare("INSERT INTO logs (user_id, username, event, ip_address, target_user_id) VALUES (?, ?, ?, ?, ?)");
    $ip = $_SERVER['REMOTE_ADDR'] ?? null;
    $stmt->bind_param('isssi', $adminId, $admin['username'], $event, $ip, $targetId);
    $stmt->execute();
    $stmt->close();

    // Onnistuminen — viesti näytetään modalissa, lista päivitetään JS:llä
    $tilaText = $newLocked === 1 ? 'lukittu' : 'avattu';
    echo json_encode([
        'success' => true,
        'locked'  => $newLocked, // Uusi tila — admin.js päivittää napin ja tilatekstin tällä
        'message' => 'Käyttäjän ' . $target['username'] . ' tili on nyt ' . $tilaText . '. 🔒'
    ]);
    exit;
}

//===========================================================
//KÄYTTÄJÄN POISTAMINEN
//Admin voi poistaa käyttäjän tilin — mutta ei itseään eikä viimeistä adminia
//===========================================================
function handleAdminDeleteUser() {
    header('Content-Type: application/json; charset=utf-8'); // Vastaus on JSON — admin.js lukee sen
    global $conn;

    // Pyyntö tultava lomakkeelta
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Method Not Allowed']);
        exit;
    }

    // Kirjautumistarkistus
    if (!isset($_SESSION['user_id'])) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Ei kirjautunut.']);
        exit;
    }

    $adminId = intval($_SESSION['user_id']); // Toiminnon tekijän id

    // ADMIN-ROOLITARKISTUS — luetaan tekijän rooli SUORAAN KANNASTA, ei sessiosta
    $stmt = $conn->prepare('SELECT username, role FROM users WHERE id = ?');
    $stmt->bind_param('i', $adminId);
    $stmt->execute();
    $admin = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$admin || $admin['role'] !== 'admin') {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Ei oikeuksia tähän toimintoon. ⛔']);
        exit;
    }

    // CSRF-tarkistus — fetch lähettää headerissa, lomake POST-bodyssa
    $csrfToken = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!verifyCSRFToken($csrfToken)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Turvallisuusvirhe. Yritä uudelleen.']);
        exit;
    }

    // Luetaan kohde ja vahvistuskentät
    $targetId         = intval($_POST['target_user_id'] ?? 0);
    $confirmUsername  = trim($_POST['confirm_username'] ?? '');
    $confirmEmail     = trim($_POST['confirm_email'] ?? '');

    // ITSESUOJA — admin ei voi poistaa omaa tiliään tämän kautta
    if ($targetId === $adminId) {
        echo json_encode(['success' => false, 'error' => 'Admin ei voi poistaa omaa tiliään. ⛔']);
        exit;
    }

    // Kohde-id:n validointi
    if ($targetId <= 0) {
        echo json_encode(['success' => false, 'error' => 'Virheellinen kohdekäyttäjä.']);
        exit;
    }

    // Haetaan kohteen tiedot kannasta
    $stmt = $conn->prepare('SELECT username, email, role FROM users WHERE id = ?');
    $stmt->bind_param('i', $targetId);
    $stmt->execute();
    $target = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$target) {
        echo json_encode(['success' => false, 'error' => 'Käyttäjää ei löytynyt.']);
        exit;
    }

    // VAHVISTUS — admin kirjoittaa kohteen käyttäjänimen ja sähköpostin oikein
    // Lisävarmistus vahinkopoistoa vastaan
    if ($confirmUsername !== $target['username'] || $confirmEmail !== $target['email']) {
        echo json_encode(['success' => false, 'error' => 'Käyttäjänimi tai sähköposti ei täsmää.']);
        exit;
    }

    // VIIMEISEN ADMININ SUOJA — ainoaa adminia ei voi poistaa
    // Järjestelmässä on aina oltava vähintään yksi admin
    if ($target['role'] === 'admin') {
        $stmt = $conn->prepare("SELECT COUNT(*) AS admin_count FROM users WHERE role = 'admin'");
        $stmt->execute();
        $adminCount = intval($stmt->get_result()->fetch_assoc()['admin_count']);
        $stmt->close();

        if ($adminCount <= 1) {
            echo json_encode(['success' => false, 'error' => 'Et voi poistaa järjestelmän ainoaa ylläpitäjää. ⛔']);
            exit;
        }
    }

    // LOKITUS ENNEN POISTOA — kohteen nimi tallennetaan username-kenttään tekstinä
    // koska target_user_id nollaantuu poistossa (ON DELETE SET NULL), jolloin
    // JOIN ei enää löytäisi kohteen nimeä. Nimi "jäädytetään" lokiriville.
    $stmt = $conn->prepare("INSERT INTO logs (user_id, username, event, ip_address, target_user_id) VALUES (?, ?, 'account_deleted_admin', ?, ?)");
    $ip = $_SERVER['REMOTE_ADDR'] ?? null;
    $stmt->bind_param('issi', $adminId, $target['username'], $ip, $targetId);
    $stmt->execute();
    $stmt->close();

    // Poistetaan käyttäjä — ON DELETE CASCADE poistaa myös tehtävät ja palautuspyynnöt
    $stmt = $conn->prepare('DELETE FROM users WHERE id = ?');
    $stmt->bind_param('i', $targetId);
    $stmt->execute();
    $stmt->close();

    // Onnistuminen — viesti näytetään modalissa, lista päivitetään JS:llä
    echo json_encode([
        'success' => true,
        'message' => 'Käyttäjä ' . $target['username'] . ' poistettu pysyvästi. 🪦'
    ]);
    exit;
}

// ===========================================================
// KUTSUT — YHTEINEN TARKISTUS
// Kutsujen luonti ja peruminen vaativat POST-pyynnön, ylläpitäjän
// oikeuden (luetaan kannasta, ei sessiosta) ja CSRF-tokenin.
// Palauttaa ylläpitäjän tiedot tai lopettaa suorituksen JSON-virheeseen.
// ===========================================================
function requireInviteAdmin() {
    global $conn;
    header('Content-Type: application/json; charset=utf-8'); // Vastaus on JSON — admin.js lukee sen

    $fail = function($code, $msg) {
        http_response_code($code);
        echo json_encode(['success' => false, 'error' => $msg]);
        exit;
    };

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') $fail(405, 'Method Not Allowed');
    if (!isset($_SESSION['user_id'])) $fail(403, 'Ei kirjautunut.');

    $adminId = intval($_SESSION['user_id']); // Käyttäjä vain istunnosta
    $stmt = $conn->prepare('SELECT id, username, role, admin_locked FROM users WHERE id = ?');
    $stmt->bind_param('i', $adminId);
    $stmt->execute();
    $admin = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$admin || $admin['role'] !== 'admin' || !empty($admin['admin_locked'])) {
        $fail(403, 'Ei oikeuksia tähän toimintoon. ⛔');
    }
    if (!verifyCSRFToken($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
        $fail(403, 'Turvallisuusvirhe. Yritä uudelleen.');
    }
    return $admin;
}

// Kirjaa kutsun luonnin tai perumisen lokiin. Kutsuttavan osoitetta ei kirjata
function logInviteEvent($admin, $event) {
    global $conn;
    $ip = $_SERVER['REMOTE_ADDR'] ?? null;
    $stmt = $conn->prepare('INSERT INTO logs (user_id, username, event, ip_address) VALUES (?, ?, ?, ?)');
    $stmt->bind_param('isss', $admin['id'], $admin['username'], $event, $ip);
    $stmt->execute();
    $stmt->close();
}

// ===========================================================
// KUTSUN LÄHETYS
// Linkki menee vain kutsuttavan sähköpostiin. Sitä ei näytetä adminille,
// ja tietokantaan jää vain tiiviste.
// ===========================================================
function handleAdminCreateInvite() {
    global $conn;
    $admin = requireInviteAdmin();

    $email = trim($_POST['invite_email'] ?? ''); // Käytetään vain lähetykseen, ei tallenneta
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['success' => false, 'error' => 'Virheellinen sähköpostiosoite.']);
        exit;
    }

    // Linkin osoite tulee .env:stä kuten salasanan palautuksessa — ei luoteta selaimen Host-headeriin
    $baseUrl = rtrim($_ENV['APP_URL'] ?? '', '/');
    if ($baseUrl === '') {
        echo json_encode(['success' => false, 'error' => 'APP_URL puuttuu palvelimen asetuksista.']);
        exit;
    }

    $code = bin2hex(random_bytes(32)); // 64 merkkiä
    $hash = hash('sha256', $code);

    $stmt = $conn->prepare('INSERT INTO invites (token_hash, created_by, created_at, expires_at) VALUES (?, ?, NOW(), NOW() + INTERVAL 24 HOUR)');
    $stmt->bind_param('si', $hash, $admin['id']);
    $stmt->execute();
    $inviteId = $conn->insert_id;
    $stmt->close();

    // Koodi on #-osassa, joten se ei päädy palvelimen lokeihin
    $link = $baseUrl . '/rekisteroidy.php#kutsu=' . $code;

    require_once __DIR__ . '/mail.php';
    if (!sendInviteEmail($email, $admin['username'], $link)) {
        // Lähetys epäonnistui — poistetaan kutsu, jottei listaan jää kutsua jota kukaan ei saanut
        $stmt = $conn->prepare('DELETE FROM invites WHERE id = ?');
        $stmt->bind_param('i', $inviteId);
        $stmt->execute();
        $stmt->close();
        echo json_encode(['success' => false, 'error' => 'Sähköpostin lähetys epäonnistui. Kutsua ei luotu. Yritä uudelleen.']);
        exit;
    }

    logInviteEvent($admin, 'invite_created');
    echo json_encode(['success' => true, 'message' => 'Kutsu #' . $inviteId . ' lähetetty.']);
    exit;
}

// ===========================================================
// KUTSUN PERUMINEN
// ===========================================================
function handleAdminRevokeInvite() {
    global $conn;
    $admin = requireInviteAdmin();
    $inviteId = intval($_POST['invite_id'] ?? 0);

    // Vain avoimen kutsun voi perua. Ehto on samassa kyselyssä, jottei juuri käytettyä kutsua merkitä perutuksi
    $stmt = $conn->prepare('UPDATE invites SET revoked_at = NOW() WHERE id = ? AND used_at IS NULL AND revoked_at IS NULL AND expires_at > NOW()');
    $stmt->bind_param('i', $inviteId);
    $stmt->execute();
    $revoked = $stmt->affected_rows === 1;
    $stmt->close();

    if (!$revoked) {
        echo json_encode(['success' => false, 'error' => 'Kutsu ei ole enää avoin.']);
        exit;
    }

    logInviteEvent($admin, 'invite_revoked');
    echo json_encode(['success' => true, 'message' => 'Kutsu #' . $inviteId . ' peruttu.']);
    exit;
}
