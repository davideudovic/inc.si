# inc.si | namestitev na cPanel in opravila po nalaganju

Koda: repozitorij na GitHubu. Strežnik vsaki 2 minuti preveri `main` in nov commit namesti sam (`bin/deploy-pull.sh`);
GitHub Actions (`.github/workflows/check.yml`) samo preveri kodo. GitHub se na strežnik ne more povezati (požarni zid gostitelja).
Enkrat ročno: `inc-si-uploads-<datum>.zip` (slike in PDF-ji, niso v repozitoriju) in `inc-si-baza-<datum>.sql` (baza).
Gostovanje: cPanel, celoten projekt v `public_html`. Datoteka `.htaccess` v `public_html` vse zahteve
neopazno pošlje v mapo `public/`; naslovi ostanejo `https://inc.si/...`, vse ostale mape (config, src, storage ...) pa so zaklenjene.

## A. Namestitev (enkrat)

### 1. PHP 8.4 ali novejši (strežnik: 8.5)
- *Select PHP Version*: PHP **8.5** (preizkušeno; velja za cel račun). Starejši od 8.4 ne deluje (čiščenje HTML uporablja `Dom\HTMLDocument`).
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

### 3. Nalaganje kode z GitHuba (strežnik vleče)
1. **Ključ strežnika za branje repozitorija** (Terminal na strežniku):
   ```bash
   ssh-keygen -t ed25519 -N "" -C "incsi-server-pull" -f ~/.ssh/inc_si_github
   cat ~/.ssh/inc_si_github.pub
   ```
   Na GitHubu: repozitorij → *Settings → Deploy keys → Add deploy key*, ime `cPanel strežnik`, prilepite javni ključ, **brez** »Allow write access«.
2. V `~/.ssh/config` na strežniku:
   ```
   Host github-incsi
       HostName github.com
       User git
       IdentityFile ~/.ssh/inc_si_github
       IdentitiesOnly yes
   ```
3. Klon in Composer (enkrat):
   ```bash
   mkdir -p ~/inc-si-deploy && cd ~/inc-si-deploy
   git clone -q git@github-incsi:davideudovic/inc.si.git repo
   curl -sSL -o composer.phar https://getcomposer.org/download/latest-stable/composer.phar
   ```
4. Prva namestitev: `bash ~/inc-si-deploy/repo/bin/deploy-pull.sh --force` in `tail ~/inc-si-deploy/deploy.log`.
5. **Slike in PDF-ji** niso v repozitoriju: `inc-si-uploads-<datum>.zip` enkrat naložite v `public_html` in razširite.
6. *Cron Jobs*, vsaki 2 minuti (`*/2 * * * *`):
   ```
   bash /home/UPORABNIK/inc-si-deploy/repo/bin/deploy-pull.sh
   ```

### 4. Baza
1. *Manage My Databases*: ustvarite bazo (npr. `UPORABNIK_incsi`) in uporabnika z močnim geslom, ga dodajte k bazi z **ALL PRIVILEGES**.
2. *phpMyAdmin*: izberite novo bazo → *Import* → `inc-si-baza-<datum>.sql`.

### 5. Nastavitve (`config/env.php`)
V *File Manager*:
1. skopirajte `public_html/deploy/env.php.example` v `public_html/config/env.php`;
2. vpišite `DB_NAME`, `DB_USER` (s cPanel predpono, npr. `UPORABNIK_incsi`) in `DB_PASS`; `DB_HOST` ostane `localhost`;
3. `APP_DEBUG` mora ostati `0`;
4. pravice datoteke `600`;
5. Na strežniku `bash ~/inc-si-deploy/repo/bin/deploy-pull.sh --force`: zdaj preveri bazo in zažene morebitne migracije.

### 6. HTTPS
- *SSL/TLS Status*: zaženite **AutoSSL** za `inc.si` in `www.inc.si`. DNS mora kazati na ta strežnik.
- `.htaccess` preusmeri `http://` in `www.` na `https://inc.si`. Dokler potrdila ni, brskalnik pokaže opozorilo, zato AutoSSL zaženite takoj.

### 7. Cron (pošiljanje avtomatskih e-mailov, tržni podatki)
*Cron Jobs* → nov opravilo, **vsakih 5 minut** (`*/5 * * * *`):
```
/opt/alt/php85/usr/bin/php /home/UPORABNIK/public_html/bin/cron.php >/dev/null 2>&1
```
`UPORABNIK` je vaše cPanel uporabniško ime. PHP mora biti ista različica kot spletna stran.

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
   - Na tem strežniku: SMTP strežnik **`vps-incrementum2.controlpanel.si`** (ne IP in ne `localhost`: certifikat velja samo za `*.controlpanel.si`), port 465, SSL/TLS.
   - DNS v Cloudflare: SPF vključuje `ip4:212.44.106.132`, DKIM iz cPanel → *Email Deliverability*, zapis `mail` → `212.44.106.132` (DNS only).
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

- **Push na vejo `main`**. V največ 2 minutah strežnik namesti nov commit.
- Dnevnik: `~/inc-si-deploy/deploy.log` (Terminal: `tail -20 ~/inc-si-deploy/deploy.log`).
- Strežnik ob vsakem novem commitu:
  - namesti knjižnice (`vendor/`);
  - preveri sintakso PHP s strežniškim PHP-jem (ob napaki ne spremeni ničesar);
  - prekopira kodo v `public_html`;
  - ohrani blok cPanel v `.htaccess`;
  - pred čakajočimi migracijami naredi kopijo baze v `storage/backups/` (zadnjih 10) in jih zažene; če kopija ne uspe, se ustavi;
  - naredi manjše velikosti novih slik za `srcset` (`bin/image-variants.php`);
  - preveri, da se `https://inc.si` odpre.
- GitHub → *Actions → Check* pokaže, ali je koda v redu (rdeče = strežnik tega commita ne bo namestil).
- Nikoli ne povozi: `config/env.php`, `storage/`, `public/uploads/`, `public/cache/`, `.well-known`, nastavitev PHP (`.user.ini`) in drugih datotek v `public_html`, ki niso del projekta.
- Takojšnja ponovna namestitev: `bash ~/inc-si-deploy/repo/bin/deploy-pull.sh --force`.
- Neuspel commit se ne poskuša znova vsaki 2 minuti: popravek pošljite kot nov commit ali poženite z `--force`.
- **Če gre kaj narobe:**
  - kodo vrnete z `git revert <commit>` in push;
  - bazo obnovite iz `storage/backups/`:
    `gunzip < ~/public_html/storage/backups/<datoteka>.sql.gz | mysql -u UPORABNIK_incsi -p UPORABNIK_incsi`.
- Ročna varnostna kopija baze: `php ~/public_html/bin/db-backup.php rocno`.
