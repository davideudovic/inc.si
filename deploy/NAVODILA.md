# inc.si | namestitev na cPanel in opravila po nalaganju

Koda: repozitorij na GitHubu; vsak push na `main` jo z GitHub Actions namesti na strežnik (`.github/workflows/deploy.yml`).
Enkrat ročno: `inc-si-uploads-<datum>.zip` (slike in PDF-ji, niso v repozitoriju) in `inc-si-baza-<datum>.sql` (baza).
Gostovanje: cPanel, celoten projekt v `public_html`. Datoteka `.htaccess` v `public_html` vse zahteve
neopazno pošlje v mapo `public/`; naslovi ostanejo `https://inc.si/...`, vse ostale mape (config, src, storage ...) pa so zaklenjene.

## A. Namestitev (enkrat)

### 1. PHP 8.4
- *MultiPHP Manager*: za inc.si izberite **PHP 8.4**. Starejši PHP ne deluje (čiščenje HTML uporablja `Dom\HTMLDocument`, ki obstaja šele v 8.4).
- *Select PHP Version* (CloudLinux) ali *EasyApache* razširitve:
  - obvezne: `pdo_mysql`, `mbstring`, `intl`, `gd`, `sodium`, `curl`, `dom`/`xml`, `zip`, `fileinfo`;
  - priporočena: `imagick`.
- *MultiPHP INI Editor* za inc.si:
  - `upload_max_filesize = 64M`, `post_max_size = 64M`;
  - `memory_limit = 256M`, `max_execution_time = 120`;
  - `display_errors = Off`.

### 2. Obstoječa vsebina `public_html`
- V *File Manager* preverite, kaj je zdaj v `public_html`. Če je tam stara stran (npr. WordPress), jo najprej shranite:
  - ustvarite mapo `public_html_old` v domači mapi (izven `public_html`);
  - vanjo premaknite vso staro vsebino `public_html`;
  - mapo `.well-known` in morebitni `cgi-bin` pustite v `public_html`.
- Stare baze WordPress ne brišite, dokler nova stran ne deluje.

### 3. Prva namestitev kode z GitHuba
1. **Ključ SSH za GitHub** (lokalno, v terminalu WSL):
   ```bash
   ssh-keygen -t ed25519 -N "" -C "github-deploy-inc.si" -f ~/inc-si-deploy
   ```
   Nastaneta `~/inc-si-deploy` (zasebni) in `~/inc-si-deploy.pub` (javni).
2. **cPanel → SSH Access → Manage SSH Keys → Import Key**: ime `github-deploy`, prilepite vsebino `inc-si-deploy.pub`.
   Nato pri ključu kliknite **Manage → Authorize**.
3. **Prstni odtis strežnika** (lokalno): `ssh-keyscan -p PORT STREŽNIK`. `PORT` in `STREŽNIK` najdete v cPanel → SSH Access (ali pri ponudniku).
4. **GitHub → repozitorij → Settings → Secrets and variables → Actions**:
   - *Secrets*:
     - `SSH_HOST`: strežnik;
     - `SSH_PORT`: port SSH;
     - `SSH_USER`: cPanel uporabniško ime;
     - `SSH_PRIVATE_KEY`: celotna vsebina datoteke `~/inc-si-deploy`;
     - `SSH_KNOWN_HOSTS`: izpis iz koraka 3.
   - *Variables*:
     - `DEPLOY_PATH`: `/home/UPORABNIK/public_html`;
     - `PHP_BIN`: pot do PHP 8.4, običajno `/opt/cpanel/ea-php84/root/usr/bin/php`.
5. Po uspešnem prvem nalaganju zasebni ključ `~/inc-si-deploy` lokalno izbrišite (ostane samo v GitHub Secrets).
6. **GitHub → Actions → Deploy → Run workflow**.
   - Prvič se samo naložijo datoteke; baza še ni nastavljena, zato delovni tok javi opozorilo o manjkajočem `config/env.php`. To je pričakovano.
   - Nato `public_html` vsebuje mape `bin`, `config`, `public`, `src` ... in datoteko `.htaccess`.
7. **Slike in PDF-ji**: v *File Manager* naložite `inc-si-uploads-<datum>.zip` v `public_html` in ga razširite (*Extract*). Napolni `public_html/public/uploads/`.
8. V *File Manager* vklopite *Settings → Show Hidden Files* in preverite, da je `public_html/.htaccess` tam.
   Če cPanel vanj doda svoj blok (`# php -- BEGIN cPanel-generated handler`), ga pustite: delovni tok ga ohrani.

### 4. Baza
1. *Manage My Databases*: ustvarite bazo (npr. `UPORABNIK_incsi`) in uporabnika z močnim geslom, ga dodajte k bazi z **ALL PRIVILEGES**.
2. *phpMyAdmin*: izberite novo bazo → *Import* → `inc-si-baza-<datum>.sql`.

### 5. Nastavitve (`config/env.php`)
V *File Manager*:
1. skopirajte `public_html/deploy/env.php.example` v `public_html/config/env.php`;
2. vpišite `DB_NAME`, `DB_USER` (s cPanel predpono, npr. `UPORABNIK_incsi`) in `DB_PASS`; `DB_HOST` ostane `localhost`;
3. `APP_DEBUG` mora ostati `0`;
4. pravice datoteke `600`;
5. **GitHub → Actions → Deploy → Run workflow** še enkrat: zdaj preveri bazo in zažene morebitne migracije.

### 6. HTTPS
- *SSL/TLS Status*: zaženite **AutoSSL** za `inc.si` in `www.inc.si`. DNS mora kazati na ta strežnik.
- `.htaccess` preusmeri `http://` in `www.` na `https://inc.si`. Dokler potrdila ni, brskalnik pokaže opozorilo, zato AutoSSL zaženite takoj.

### 7. Cron (pošiljanje avtomatskih e-mailov, tržni podatki)
*Cron Jobs* → nov opravilo, **vsakih 5 minut** (`*/5 * * * *`):
```
/usr/local/bin/php /home/UPORABNIK/public_html/bin/cron.php >/dev/null 2>&1
```
`UPORABNIK` je vaše cPanel uporabniško ime. Če cron ne teče, poskusite PHP pot `/opt/cpanel/ea-php84/root/usr/bin/php`. Pot mora biti PHP 8.4.

### 8. Hiter preizkus
- `https://inc.si` se odpre s pravim videzom (pisave, slike).
- `https://inc.si/neobstaja` vrne stran 404 iz CMS-ja.
- Te morajo vrniti 403 ali 404 (ne vsebine):
  - `https://inc.si/config/env.php`
  - `https://inc.si/storage/`
  - `https://inc.si/deploy/NAVODILA.md`
  - `https://inc.si/composer.json`
- `https://inc.si/public/posvet` preusmeri na `https://inc.si/posvet`.
- `https://inc.si/humanadminportal/` pokaže prijavo.

## B. Opravila po nalaganju

Vrstni red je pomemben: točke 1 do 3 opravite takoj.

1. **Geslo.** Prijavite se v `/humanadminportal/` (vaš e-naslov in isto začasno geslo kot lokalno) in v *My account* takoj nastavite novo geslo.
2. **Pošiljanje e-pošte.**
   - V bazi so lokalne nastavitve (Mailpit, `127.0.0.1:1025`). Dokler jih ne zamenjate, se ne pošlje noben e-mail: e-knjige, potrditve in obvestila o obrazcih.
   - *Settings → Email & forms*: vnesite SMTP strežnik, port, šifriranje, uporabnika in geslo ter pošljite testni e-mail.
   - Pošiljatelj je `info@incrementum.si`. Domena incrementum.si mora zato v **SPF/DKIM** dovoliti ta SMTP strežnik, sicer bodo sporočila v neželeni pošti. Preverite tudi DMARC.
3. **Ključ za šifriranje.**
   - `storage/app.key` se na strežniku ustvari sam ob prvem shranjevanju gesla SMTP.
   - Shranite ga v varnostno kopijo. Brez njega se shranjena gesla (SMTP) ne dajo prebrati.
4. **Preizkus obrazcev na produkciji** (z vašim e-naslovom):
   - /posvet,
   - prijava na e-novice (noga),
   - /od-zlata-do-bitcoina,
   - /kam-investirati-2026.

   Preverite:
   - ali e-mail pride;
   - ali povezava za prenos PDF-ja deluje;
   - ali je vnos viden v *Forms*.

   Testne vnose nato izbrišite.
5. **Cron.**
   - Po 5 do 10 minutah na nadzorni plošči (*Live market data*) preverite čas zadnjega teka (»last run«).
   - Avtomatike pošiljajo samo, če cron teče.
6. **Sledenje in piškotki.**
   - V *Settings* so namesto pravih ID-jev vrednosti `G-XXXXXXXXXX`, `AW-0000000000`, Meta Pixel `000…`, LinkedIn `000…` in Bing UET `000…`.
   - Vnesite prave ID-je ali polja izpraznite.
   - Nato preverite pasico za piškotke in /piskotki.
7. **Uporabniki.**
   - Ostale osebe v *Users* so avtorji (samo profil, brez prijave).
   - Kdor bo urejal vsebine, naj dobi uporabnika z vlogo Editor in vabilo po e-pošti. Vabilo deluje šele po točki 2.
8. **API za AI.**
   - Lokalni ključi niso preneseni. Nov ključ ustvarite v *API*.
   - V *API → Instructions for AI → Site rules for AI assistants* še piše »Avoid … page CSS/JS«. Če želite, da AI uporablja CSS, to vrstico popravite.
9. **Varnostne kopije**: preverite, ali gostitelj dela dnevne kopije (*JetBackup* / *Backup*). Poleg tega občasno shranite izven strežnika:
   - bazo (phpMyAdmin → *Export*);
   - mapo `public/uploads/`;
   - `storage/app.key` in `config/env.php`.

   Enkrat preizkusite obnovo.
10. **Nadzor.**
    - Spremljanje dosegljivosti (npr. UptimeRobot na `https://inc.si`).
    - AutoSSL obnavlja potrdilo sam; v *SSL/TLS Status* preverite, da ni napak.
    - Občasen pregled *Metrics → Errors* v cPanel.

## C. Ko gre stran v živo (iskalniki)

Do tega trenutka je vklopljeno »Hide the whole site from search engines« (Settings → SEO): stran je dostopna, iskalniki pa je ne indeksirajo.

1. Končni pregled vsebin, pravnih strani, cenika in kontaktov.
2. *Settings → SEO*: izklopite **Hide the whole site from search engines**. Preverite, da `https://inc.si/robots.txt` ne vsebuje več `Disallow: /`.
3. **Google Search Console** in **Bing Webmaster Tools**:
   - dodajte domeno `inc.si`;
   - oddajte `https://inc.si/sitemap.xml`.
4. **Stara stran incgrowth.eu/slo:**
   - na starem strežniku nastavite trajne preusmeritve 301 na ustrezne nove naslove na inc.si (stran na stran, ne vse na domačo stran);
   - v Search Console prijavite selitev, če gre za isto lastništvo.
5. Po nekaj dneh v *404 & Redirects* preverite, katere stare povezave še prihajajo, in jim dodajte preusmeritve.

## D. Kasnejše posodobitve

- Spremembe gredo na strežnik same: **push na vejo `main`**. Potek vidite v GitHub → *Actions*.
- Delovni tok:
  - preveri sintakso PHP;
  - namesti knjižnice (`vendor/`);
  - naloži kodo;
  - pred morebitnimi migracijami baze naredi varnostno kopijo v `storage/backups/` (zadnjih 10);
  - zažene migracije in preveri, ali se `https://inc.si` odpre.
- Nikoli ne povozi: `config/env.php`, `storage/`, `public/uploads/`, `public/cache/`, `.well-known`, nastavitev PHP (`.user.ini`) in drugih datotek v `public_html`, ki niso del projekta.
- **Če gre kaj narobe:**
  - kodo vrnete z `git revert <commit>` in push;
  - bazo obnovite iz `storage/backups/` (Terminal):
    `gunzip < ~/public_html/storage/backups/<datoteka>.sql.gz | mysql -u UPORABNIK_incsi -p UPORABNIK_incsi`.
- Ročna varnostna kopija baze kadarkoli: `php ~/public_html/bin/db-backup.php rocno`.
