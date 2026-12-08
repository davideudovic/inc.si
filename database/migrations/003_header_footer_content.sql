-- Header: centred logo only. Footer: content from incgrowth.eu (links removed, to be edited later).
UPDATE templates SET body = '', data = '{"logo_media_id": "", "logo_align": "center", "nav": "", "cta_label": "", "cta_url": ""}' WHERE tkey = 'header';
UPDATE templates SET body = '<div class="footer-grid">
<div class="footer-col">
<p class="footer-brand">INCREMENTUM</p>
<p>Incrementum d.o.o.<br>Špruha 19<br>1236 Trzin, Slovenija</p>
<p>Spletno mesto incgrowth.eu upravlja podjetje Incrementum in je namenjeno komercialni predstavitvi njegovih storitev. Več informacij najdete na incrementum.si.</p>
<p class="footer-social">LinkedIn · Facebook · Instagram · YouTube · X</p>
</div>
<div class="footer-col">
<h4>Kontakt</h4>
<ul>
<li>+386 41 344 973</li>
<li>info@incrementum.si</li>
<li>www.incrementum.si</li>
</ul>
</div>
<div class="footer-col">
<h4>Dovoljenja in nadzor</h4>
<p>Reguliran ponudnik storitev v zvezi s kriptosredstvi v EU. Delujemo skladno z uredbo MiCA pod nadzorom Agencije za trg vrednostnih papirjev (ATVP).</p>
</div>
<div class="footer-col">
<h4>Strani</h4>
<ul>
<li>Licenca</li>
<li>Strategije</li>
<li>Ekipa</li>
<li>Mnenja</li>
<li>Gradivo</li>
<li>Rezultati INC+</li>
<li>Strategija CORE</li>
<li>Grafi strategij</li>
<li>Kripto ideje 2026</li>
<li>Tržni semafor</li>
<li>Indikatorji kriptotrga</li>
<li>Vrednotenje kriptotrga</li>
<li>On-chain kazalniki</li>
<li>Vpliv inflacije na prihranke</li>
</ul>
</div>
<div class="footer-col">
<h4>Dokumenti</h4>
<ul>
<li>Cenik</li>
<li>Splošni pogoji poslovanja</li>
<li>Pravilnik o reševanju pritožb</li>
<li>Pravilnik o oceni primernosti strank</li>
<li>Vloga za pritožbe</li>
<li>Povzetek politike skrbništva</li>
<li>Politika obvladovanja nasprotij interesov</li>
</ul>
</div>
</div>
<div class="footer-legal">
<p>Rezultati INC+ prikazujejo dejansko uspešnost strategije. Rezultati CORE do 1. junija 2026 so hipotetični rezultati preizkusa strategije na preteklih podatkih in ne predstavljajo dejanskih donosov vlagateljev. Rezultati po tem datumu prikazujejo dejansko uspešnost strategije. Pretekla in hipotetična donosnost ne zagotavljata prihodnjih rezultatov.</p>
<p><strong>Opozorilo o tveganjih:</strong> Vlaganje v kriptosredstva vključuje visoko stopnjo tveganja, tudi možnost izgube celotnega vložka. Cene kriptosredstev lahko močno nihajo in se izjemno hitro spremenijo. Pretekli donosi niso pokazatelj prihodnjih rezultatov.</p>
<p class="footer-bottom"><span>© {year} Incrementum d.o.o. Vse pravice pridržane.</span> <span class="cookie-settings" data-cookie-settings>Nastavitve piškotkov</span></p>
</div>' WHERE tkey = 'footer';
