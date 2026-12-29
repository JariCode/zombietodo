<?php
// ================================
// legal-modals.php — käyttöehdot ja tietosuojaseloste
//
// Sama sisältö näytetään etusivulla (index.php) ja kutsusivulla
// (rekisteroidy.php), joten tekstit muutetaan vain täällä.
// ui.js avaa ja sulkee ikkunat.
// ================================
?>
<!-- KÄYTTÖEHDOT — Modal -->
<div class="legal-overlay no-caret" id="legalTerms" role="dialog" aria-modal="true" aria-labelledby="legalTermsTitle">
    <div class="legal-modal">
        <div class="legal-header">
            <h2 id="legalTermsTitle">KÄYTTÖEHDOT 📜</h2>
            <button class="legal-close" aria-label="Sulje">✕</button>
        </div>
        <div class="legal-body">

            <p><small>Päivitetty viimeksi: 29.12.2026</small></p>

            <h3>1. YLEISTÄ</h3>
            <p>Zombie To-Do on yksityishenkilön ylläpitämä maksuton harrasteprojekti. Palvelun käytöstä ei peritä maksua, eikä sen jatkuvaa saatavuutta taata. Ylläpitäjä voi muuttaa palvelua tai lopettaa sen. Lopettamisesta pyritään ilmoittamaan käyttäjille etukäteen.</p>
            <p>Zombie To-Do -palvelun käyttö edellyttää näiden käyttöehtojen hyväksymistä. Palvelun käyttäminen tarkoittaa, että käyttäjä sitoutuu noudattamaan näitä ehtoja.</p>

            <h3>2. KÄYTTÄJÄTILI</h3>
            <p>Käyttäjän tulee olla vähintään 18-vuotias. Käyttäjätilin voi luoda vain ylläpitäjän lähettämällä kutsulla. Kutsu on henkilökohtainen, sitä ei saa luovuttaa muille, sen voi käyttää kerran ja se on voimassa 24 tuntia. Ylläpitäjä voi perua käyttämättömän kutsun. Käyttäjätunnus ja salasana ovat henkilökohtaisia, eikä niitä tule luovuttaa muille. Käyttäjä vastaa kaikesta tilinsä kautta tapahtuvasta toiminnasta ja pitää tietonsa ajantasaisina profiilisivun kautta.</p>

            <h3>3. SISÄLLÖN KÄYTTÖ</h3>
            <p>Käyttäjä omistaa itse luomansa sisällön (tehtävät ja merkinnät) ja saa vapaasti kopioida, viedä tai käyttää sitä haluamallaan tavalla. Palvelun ulkoasu, koodi ja muu sovelluksen oma sisältö on suojattu tekijänoikeuksin, eikä niitä saa kopioida tai hyödyntää kaupallisesti ilman lupaa.</p>

            <h3>4. HENKILÖTIETOJEN KÄSITTELY</h3>
            <p>Rekisteröitymisen yhteydessä käyttäjä hyväksyy Zombie To-Do -palvelun tietosuojaselosteen. Tietosuojaseloste määrittelee, mitä tietoja kerätään ja miten niitä käsitellään EU:n yleisen tietosuoja-asetuksen (2016/679) mukaisesti.</p>

            <h3>5. PALVELUN KÄYTTÖ</h3>
            <p>Palvelua tulee käyttää lain ja hyvän tavan mukaisesti. Häiritsevä, haitallinen, laiton tai muulla tavoin sopimaton toiminta voi johtaa käyttäjätilin lukitsemiseen tai poistamiseen ilman erillistä varoitusta.</p>

            <h3>6. VASTUUNRAJOITUS</h3>
            <p>Palvelu tarjotaan "sellaisena kuin se on" ilman takuita saatavuudesta, virheettömyydestä tai keskeytymättömyydestä. Ylläpitäjä ei vastaa tietojen katoamisesta, palvelun käyttökatkoista tai muista vahingoista, jotka aiheutuvat palvelun käytöstä. Kuluttajan pakottavaan lainsäädäntöön perustuvat oikeudet pysyvät voimassa.</p>

            <h3>7. SOVELLETTAVA LAKI JA ERIMIELISYYDET</h3>
            <p>Näihin käyttöehtoihin sovelletaan Suomen lakia. Erimielisyydet pyritään ratkaisemaan ensisijaisesti neuvottelemalla. Riidat ratkaistaan Itä-Uudenmaan käräjäoikeudessa tai kuluttaja-asemassa olevan käyttäjän kotipaikan käräjäoikeudessa. Kuluttaja voi saattaa asian myös kuluttajariitalautakunnan ratkaistavaksi (kuluttajariita.fi).</p>

            <h3>8. MUUTOKSET EHTOIHIN</h3>
            <p>Palvelun ylläpitäjä voi päivittää käyttöehtoja tarvittaessa. Muutokset astuvat voimaan kun ne julkaistaan palvelussa. Voimassa oleva versio on aina nähtävillä palvelun etusivulla.</p>

            <h3>9. YHTEYSTIEDOT</h3>
            <p>Kysymyksissä tai epäselvyyksissä voi ottaa yhteyttä palvelun ylläpitäjään:</p>
            <p>JariCode<br>Sähköposti: jaricode@elisanet.fi</p>

        </div>
        <div class="legal-footer">
            <button class="legal-close-btn">SULJE 🔒</button>
        </div>
    </div>
</div>

<!-- ============================================
     TIETOSUOJASELOSTE — Modal
     Avautuu kun käyttäjä klikkaa "tietosuojaseloste"-linkkiä rekisteröintilomakkeessa
     ============================================ -->
<div class="legal-overlay no-caret" id="legalPrivacy" role="dialog" aria-modal="true" aria-labelledby="legalPrivacyTitle">
    <div class="legal-modal">
        <div class="legal-header">
            <h2 id="legalPrivacyTitle">Tietosuojaseloste 🔒</h2>
            <button class="legal-close" aria-label="Sulje">✕</button>
        </div>
        <div class="legal-body">
            <p><small>Päivitetty viimeksi: 29.12.2026</small></p>

            <h3>1. REKISTERINPITÄJÄ</h3>
            <p>JariCode<br>Sähköposti: jaricode@elisanet.fi<br>Kotisivu: <a href="https://jaricode.fi" target="_blank" rel="noopener">jaricode.fi</a></p>
            
            <h3>2. REKISTERIN NIMI</h3>
            <p>Zombie To-Do – käyttäjärekisteri</p>

            <h3>3. KÄSITTELYN TARKOITUS JA OIKEUSPERUSTE</h3>
            <p>Henkilötietoja käsitellään Zombie To-Do -palvelun tarjoamiseksi, käyttäjien tunnistamiseksi, kirjautumisen mahdollistamiseksi sekä palvelun turvallisuuden varmistamiseksi.</p>
            <p>Käsittely perustuu EU:n yleisen tietosuoja-asetuksen artiklan 6(1)(b) mukaiseen sopimuksen täytäntöönpanoon, joka syntyy käyttäjän rekisteröityessä palveluun. Lokitietojen käsittely perustuu artiklan 6(1)(f) mukaiseen oikeutettuun etuun palvelun turvallisuuden varmistamiseksi.</p>
            <p>Palvelu on tarkoitettu vähintään 18-vuotiaille käyttäjille.</p>
            <p>Käyttäjätilin voi luoda vain ylläpitäjän kutsulla. Kutsuttavan sähköpostiosoitetta käytetään ainoastaan kutsun lähettämiseen. Kutsujen lähettäminen ja hallinta perustuu artiklan 6(1)(f) mukaiseen oikeutettuun etuun: palvelun käyttäjäkunta halutaan rajata kutsuttuihin. Osoitteen antaa ylläpitäjä.</p>
            <p>IP-osoitetta käytetään myös rekisteröitymisten, epäonnistuneiden kutsujen, kirjautumisyritysten ja salasanan palautuspyyntöjen rajoittamiseen.</p>

            <h3>4. KÄSITELTÄVÄT HENKILÖTIEDOT</h3>
            <p>
                – Käyttäjänimi<br>
                – Sähköpostiosoite<br>
                – Salasana (tallennetaan ainoastaan suojatussa muodossa eikä sitä voi palauttaa selkokielisenä)<br>
                – Käyttäjän rooli (peruskäyttäjä tai ylläpitäjä)<br>
                – Tilin lukitustila<br>
                – Kirjautumisyritysten määrä ja mahdollinen lukitusaika<br>
                – Tilin luonti- ja päivityspäivä<br>
                – IP-osoite (lokitapahtumien yhteydessä)<br>
                – Lokitiedot kirjautumisesta, epäonnistuneista kirjautumis- ja kutsuyrityksistä sekä sovelluksen toiminnoista<br>
                – Kutsuttavan sähköpostiosoite kutsun lähetyksen ajan (ei tallenneta sovelluksen tietokantaan)<br>
                – Kutsun luonti-, vanhenemis-, käyttö- ja perumisaika sekä tieto kutsun luojasta ja käyttäjästä<br>
                – Käyttäjän luomat tehtävät teksteineen ja aikaleimoineen<br>
                – Salasanan palautuspyynnöt palautuksen keston ajan
            </p>

            <h3>5. EVÄSTEET</h3>
            <p>Palvelu käyttää yhtä välttämätöntä istuntoevästettä, jonka avulla käyttäjä pysyy kirjautuneena ja palvelun turvallinen käyttö mahdollistuu. Eväste ei sisällä henkilötietoja vaan ainoastaan satunnaisen istuntotunnisteen.</p>
            <p>Eväste on välttämätön palvelun toiminnalle, joten sähköisen viestinnän palveluista annetun lain (917/2014) § 205 mukaan sen käyttö ei vaadi erillistä suostumusta. Palvelu ei käytä evästeitä seurantaan, analytiikkaan eikä mainontaan, eikä sivustolla ole kolmansien osapuolten evästeitä.</p>

            <h3>6. TIETOJEN LUOVUTUS JA SIIRTO</h3>
            <p>Tietoja ei luovuteta kolmansille osapuolille markkinointia, analytiikkaa tai muita rekisterinpitäjän omasta käytöstä riippumattomia tarkoituksia varten.</p>
            <p>Sovelluksen tekninen toteutus edellyttää, että tietoja käsittelee tietojenkäsittelijän roolissa Planeetta Internet Oy (Domainhotelli), joka tarjoaa palvelun käyttämän palvelimen, tietokannan ja sähköpostien lähetyksen salasanan palautuksen ja kutsujen yhteydessä. Palvelin sijaitsee Suomessa Helsingissä. Planeetta Internet Oy:n tarjoaman palvelinympäristön osalta tietoja ei siirretä EU:n tai ETA-alueen ulkopuolelle.</p>
            <p>Sovelluksessa oleva Bub-AI-avustaja käyttää OpenAI:n tarjoamaa tekoälypalvelua. Kun käyttäjä lähettää viestin Bubille, viestin sisältö sekä käyttäjän tällä hetkellä aktiiviseen operaatioon liittyvä tehtäväkonteksti voidaan lähettää OpenAI:lle vastauksen muodostamista varten. Tehtäväkonteksti voi sisältää tehtävien nimiä, tehtävien tiloja ja tehtäviin kirjattuja tuntimääriä. Bubille ei lähetetä tietokannan sisäisiä tunnisteita eikä muiden käyttäjien tietoja.</p>
            <p>Bub voi käyttää OpenAI:n tarjoamaa verkkohakua ajantasaisen tiedon etsimiseen. Verkkohakua voidaan käyttää esimerkiksi nykyisiin tapahtumiin, henkilöihin, uutisiin tai muihin muuttuviin tietoihin liittyvissä kysymyksissä. Verkkohakukyselyyn ei tarkoituksellisesti sisällytetä Zombie To-Do -sovelluksen yksityisiä tietoja, kuten käyttäjän tehtäviä, operaation nimeä, käyttäjätietoja tai muita sovelluksen sisäisiä tietoja. Verkkohakuun voidaan välittää käyttäjän esittämä kysymys siinä määrin kuin se on ajantasaisen tiedon etsimiseksi tarpeellista.</p>
            <p>OpenAI käsittelee näitä tietoja palvelun tuottamiseksi OpenAI:n omien palveluehtojen ja tietojenkäsittelykäytäntöjen mukaisesti. Bub-palvelun käyttö on vapaaehtoista, eikä käyttäjän tarvitse käyttää Bub-AI-avustajaa Zombie To-Do -palvelun muun toiminnallisuuden käyttämiseksi.</p>
            
            <h3>7. TIETOJEN SÄILYTYSAIKA</h3>
            <p>Käyttäjätilin tiedot, tehtävät ja salasana poistetaan välittömästi tilin poistamisen yhteydessä.</p>
            <p>Bub-AI-avustajan keskusteluhistoriasta säilytetään enintään 30 viimeisintä viestiä käyttäjää kohden. Vanhemmat viestit poistetaan automaattisesti uusien viestien tallentamisen yhteydessä. Keskusteluhistoria poistetaan kokonaan käyttäjätilin poistamisen yhteydessä.</p>
            <p>Lokimerkinnät (käyttäjänimi, IP-osoite ja tapahtumatyyppi) säilytetään enintään 12 kuukautta tapahtuman jälkeen palvelun turvallisuuden ja väärinkäytösten selvittämisen vuoksi, minkä jälkeen ne poistetaan automaattisesti.</p>
            <p>Salasanan palautuslinkki vanhenee tunnissa ja sitä voi käyttää vain kerran.</p>
            <p>Kutsulinkki vanhenee 24 tunnissa ja sitä voi käyttää vain kerran. Kutsun tiedot poistetaan automaattisesti, kun kutsun vanhenemisesta on kulunut 30 päivää. Kutsuttavan sähköpostiosoitetta ei tallenneta sovelluksen tietokantaan, mutta se voi jäädä sähköpostipalvelimen lokeihin ja lähettäjän tai vastaanottajan postilaatikkoon.</p>

            <h3>8. REKISTERIN SUOJAUS</h3>
            <p>Kaikki yhteydet palveluun on suojattu HTTPS-salauksella. Salasanat tallennetaan suojatussa muodossa eikä niitä voi palauttaa selkokielisinä. Rekisterin käsittelyssä noudatetaan huolellisuutta, ja tiedot suojataan asianmukaisesti niin, ettei niihin pääse kukaan ulkopuolinen käsiksi. Henkilötietoja käsittelee ainoastaan rekisterinpitäjä, jota sitoo vaitiolovelvollisuus.</p>

            <h3>9. REKISTERÖIDYN OIKEUDET</h3>
            <p>Käyttäjällä on EU:n yleisen tietosuoja-asetuksen mukaiset oikeudet:</p>
            <p>
                – Oikeus tarkastaa omat tiedot<br>
                – Oikeus pyytää tietojen oikaisua<br>
                – Oikeus pyytää tietojen poistamista<br>
                – Oikeus rajoittaa käsittelyä<br>
                – Oikeus siirtää tiedot toiseen palveluun (tietojen siirrettävyys)<br>
                – Oikeus tehdä valitus valvontaviranomaiselle
            </p>
            <p>Käyttäjä voi tarkastella, muokata ja poistaa omat tietonsa itse palvelun profiilisivulla. Muut pyynnöt käsitellään sähköpostitse, ja niihin vastataan kuukauden kuluessa.</p>

            <h3>10. AUTOMAATTINEN PÄÄTÖKSENTEKO</h3>
            <p>Palvelu ei käytä henkilötietojen automaattista käsittelyä tai profilointia päätöksentekoon, jolla olisi vaikutuksia käyttäjään. Palvelu voi kuitenkin väärinkäytösten estämiseksi rajoittaa automaattisesti ja tilapäisesti rekisteröitymistä, kirjautumista ja salasanan palautuspyyntöjä.</p>

            <h3>11. TIETOPYYNNÖT JA HENKILÖLLISYYDEN VARMISTUS</h3>
            <p>Tietopyynnöt lähetetään sähköpostitse osoitteeseen jaricode@elisanet.fi. Pyynnössä tulee mainita käyttäjänimi ja rekisteröity sähköpostiosoite. Henkilöllisyys varmistetaan tarkistamalla, että annetut tiedot täsmäävät tietokannan tietoihin.</p>
            <p>Pyytäjälle toimitettavat tiedot lähetetään aina rekisteröityyn sähköpostiosoitteeseen, jolloin oikea tilin haltija vastaanottaa tiedot myös tilanteessa, jossa pyyntö olisi tullut väärin perustein. Siirrettävyyspyynnössä tiedot toimitetaan koneluettavassa muodossa.</p>
            <p>Rekisterinpitäjä vastaa tietopyyntöihin sovelluksen tietokantaan tallennetuista tiedoista. Pyynnöt, jotka koskevat palveluntarjoajan käyttämän palvelinympäristön (Planeetta Internet Oy / Domainhotelli) teknisiä lokeja, käyttäjä ohjataan tekemään suoraan Domainhotellille heidän tietosuojakäytäntönsä mukaisesti.</p>

            <h3>12. VALVONTAVIRANOMAINEN</h3>
            <p>Tietosuojavaltuutetun toimisto<br>Käyntiosoite: Lintulahdenkuja 4, 00530 Helsinki<br>Postiosoite: PL 800, 00531 Helsinki<br>Sähköposti: tietosuoja@tietosuoja.fi<br>Puhelin: 029 566 6700<br>Verkkosivu: <a href="https://tietosuoja.fi" target="_blank" rel="noopener">tietosuoja.fi</a></p>

            <h3>13. TIETOSUOJASELOSTEEN MUUTOKSET</h3>
            <p>Rekisterinpitäjä voi päivittää tätä tietosuojaselostetta tarvittaessa. Voimassa oleva versio on aina nähtävillä palvelun etusivulla, ja päivitetty seloste tulee voimaan, kun se on julkaistu palvelussa.</p>

        </div>
        <div class="legal-footer">
            <button class="legal-close-btn">SULJE 🔒</button>
        </div>
    </div>
</div>
