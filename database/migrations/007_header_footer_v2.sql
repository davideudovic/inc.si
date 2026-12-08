-- Header: centred logo + phone (left) + CTA (right) + section navigation. Footer: CGP negative with links (design rules 1.1).
UPDATE templates SET data = '{"logo_media_id": "", "logo_align": "center", "sticky": "1", "phone": "041 344 973", "nav": "Strategije|/#strategije\\nZakaj Incrementum|/#zakaj\\nPotek|/#potek\\nEkipa|/#ekipa\\nVprašanja|/#faq\\nKontakt|/#kontakt", "cta_label": "Brezplačen posvet", "cta_url": "/#kontakt"}' WHERE tkey = 'header';
UPDATE templates SET body = '<div class="footer-grid">
<div class="footer-col">
<a class="footer-logo" href="/"><img src="/assets/brand/logo-incrementum-negative.png" alt="Incrementum – domov" width="874" height="299" loading="lazy"></a>
<p>Incrementum d.o.o.<br>Špruha 19<br>1236 Trzin, Slovenija</p>
<p>Profesionalno upravljamo portfelje kriptosredstev od leta 2018.</p>
<nav class="footer-social" aria-label="Družbena omrežja">
<a href="https://www.linkedin.com/company/incrementuminvestments" target="_blank" rel="noopener" aria-label="Incrementum na LinkedInu">LinkedIn</a>
<a href="https://www.facebook.com/IncrementumInvest/" target="_blank" rel="noopener" aria-label="Incrementum na Facebooku">Facebook</a>
<a href="https://www.instagram.com/inc.slo/" target="_blank" rel="noopener" aria-label="Incrementum na Instagramu">Instagram</a>
<a href="https://www.youtube.com/channel/UCd1Qw1UFKZRLMfT_zI1XUjA" target="_blank" rel="noopener" aria-label="Incrementum na YouTubu">YouTube</a>
<a href="https://twitter.com/Incrementumslo" target="_blank" rel="noopener" aria-label="Incrementum na omrežju X">X</a>
</nav>
</div>
<div class="footer-col">
<h4>Kontakt</h4>
<ul>
<li><a href="tel:+38641344973">+386 41 344 973</a></li>
<li><a href="mailto:info@incrementum.si">info@incrementum.si</a></li>
<li><a href="/#kontakt">Prijava na brezplačen posvet</a></li>
</ul>
</div>
<div class="footer-col footer-license">
<h4>Dovoljenja in nadzor</h4>
<p>Reguliran ponudnik storitev v zvezi s kriptosredstvi v EU. Delujemo skladno z uredbo MiCA pod nadzorom Agencije za trg vrednostnih papirjev (ATVP).</p>
<p><strong>Dovoljenje ATVP</strong><br>št. 4092-1/2025-20, izdano 6. 11. 2025</p>
</div>
<div class="footer-col">
<h4>Na strani</h4>
<ul>
<li><a href="/#strategije">Strategije</a></li>
<li><a href="/#zakaj">Zakaj Incrementum</a></li>
<li><a href="/#potek">Potek sodelovanja</a></li>
<li><a href="/#ekipa">Ekipa</a></li>
<li><a href="/#faq">Pogosta vprašanja</a></li>
<li><a href="/#kontakt">Kontakt</a></li>
</ul>
</div>
<div class="footer-col">
<h4>Dokumenti</h4>
<ul>
<li><a href="https://incrementum.si/wp-content/uploads/2026/03/cenik-incrementum-11.3.2026.v2.pdf" target="_blank" rel="noopener">Cenik</a></li>
<li><a href="https://incrementum.si/wp-content/uploads/2026/03/splosni-pogoji-poslovanja-17.11.2025v2.pdf" target="_blank" rel="noopener">Splošni pogoji poslovanja</a></li>
<li><a href="https://incrementum.si/wp-content/uploads/2025/11/06_2025-pravilnik-o-resevanju-pritozb.pdf" target="_blank" rel="noopener">Pravilnik o reševanju pritožb</a></li>
<li><a href="https://incrementum.si/wp-content/uploads/2026/03/pravilnik-presoja-primernosti-strank-v1.pdf" target="_blank" rel="noopener">Pravilnik o oceni primernosti strank</a></li>
<li><a href="https://incrementum.si/wp-content/uploads/2025/11/06.1-priloga-vzorec.pdf" target="_blank" rel="noopener">Vloga za pritožbe</a></li>
<li><a href="https://incrementum.si/wp-content/uploads/2025/11/povzetek-politike-skrbnistva.pdf" target="_blank" rel="noopener">Povzetek politike skrbništva</a></li>
<li><a href="https://incrementum.si/wp-content/uploads/2026/03/politika-obvladovanja-nasprotij-interesov-v3.pdf" target="_blank" rel="noopener">Politika obvladovanja nasprotij interesov</a></li>
</ul>
</div>
</div>
<div class="footer-legal">
<p>Rezultati INC+ prikazujejo dejansko uspešnost strategije. Rezultati CORE do 1. junija 2026 so hipotetični rezultati preizkusa strategije na preteklih podatkih in ne predstavljajo dejanskih donosov vlagateljev. Rezultati po tem datumu prikazujejo dejansko uspešnost strategije. Pretekla in hipotetična donosnost ne zagotavljata prihodnjih rezultatov.</p>
<p><strong>Opozorilo o tveganjih:</strong> Vlaganje v kriptosredstva vključuje visoko stopnjo tveganja, tudi možnost izgube celotnega vložka. Cene kriptosredstev lahko močno nihajo in se izjemno hitro spremenijo. Pretekli donosi niso pokazatelj prihodnjih rezultatov.</p>
<p class="footer-bottom"><span>© {year} Incrementum d.o.o. Vse pravice pridržane.</span> <span class="cookie-settings" data-cookie-settings>Nastavitve piškotkov</span></p>
</div>' WHERE tkey = 'footer';
