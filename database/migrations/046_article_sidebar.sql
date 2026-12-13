-- Article sidebar (2026-12-13): system template shown beside every article (Novice, Izobraževalno).
-- Desktop: right column, sticks under the header while reading; mobile: under the article. Edited in Admin → Templates.
-- {{block:newsletter}} inserts the newsletter form from Forms → Forms, so it stays one form with one consent text.
INSERT INTO templates (name, tkey, body, data, is_active, is_system)
SELECT 'Article sidebar', 'article-aside', '<div class="aside-card aside-card--posvet">
<img src="/uploads/2026/12/posvet-ekipa.webp" alt="Svetovalca Incrementuma s stranko pri posvetu" data-media-id="222" width="1200" height="675" loading="lazy">
<div class="aside-card-body">
<p class="eyebrow">Brezplačen posvet</p>
<h2>Pogovorimo se o vaših naložbah.</h2>
<p>Vprašanja po branju? Naši svetovalci vam pomagajo najti pot, ki ustreza vašim ciljem.</p>
<a class="btn btn-primary" href="/posvet" data-track="Stranska pasica: posvet">Prijava na posvet</a>
</div>
</div>
<div class="aside-card aside-card--newsletter">
<img src="/uploads/2026/12/izobrazevalni-vecer-za-vlagatelje.webp" alt="Izobraževalni večer za vlagatelje" data-media-id="9" width="700" height="466" loading="lazy">
<div class="aside-card-body">
{{block:newsletter}}
</div>
</div>', '{}', 1, 1 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM templates WHERE tkey = 'article-aside');
