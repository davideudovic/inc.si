-- 2026-12-04: global newsletter sign-up ("E-novice"). System template, edited in Content → Templates → Newsletter.
-- Shown as a band above the footer on every page (except hide_paths) and insertable in content with {{block:newsletter}}.
-- Submissions go through POST /obrazec as form "newsletter" and are stored in Forms (no external provider yet).
INSERT INTO templates (name, tkey, body, data, is_active, is_system) VALUES ('Newsletter', 'newsletter',
'<div class="newsletter">
<div class="newsletter-text">
<p class="eyebrow">E-novice</p>
<h2>Ne zamudite naslednjega dogodka.</h2>
<p>Prijavite se na e-novice in prvi izveste za izobraževalne večere, predavanja in nove vsebine o kriptosredstvih.</p>
</div>
<form class="form newsletter-form" action="/obrazec" data-form="newsletter" data-success="Prijava je uspela. Vabila na dogodke in novice vam bomo pošiljali na vaš e-poštni naslov.">
<div class="newsletter-fields">
<label class="form-field"><span class="label">E-pošta<span class="req">*</span></span><input type="email" name="email" autocomplete="email" placeholder="ime@primer.si" required></label>
<button type="submit" class="btn btn-primary">Prijava na e-novice</button>
</div>
<label class="form-check form-consent"><input type="checkbox" name="consent" value="da" required> <span>Soglašam, da se za namene obveščanja do preklica moje osebne podatke obdeluje skladno s <a href="https://incrementum.si/zasebnost/">Pravili varstva podatkov</a>. Privolitev lahko kadarkoli prekličem s klikom na povezavo "Odjava" v e-sporočilu.<span class="req">*</span></span></label>
</form>
</div>',
'{"show_footer": "1", "hide_paths": "/posvet\\n/posvet/hvala"}', 1, 1);
